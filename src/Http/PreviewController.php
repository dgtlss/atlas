<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Http;

use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Preview\Routes;
use Illuminate\Http\Request;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

final class PreviewController
{
    public function __invoke(Request $request, Routes $routes, AtlasManager $atlas)
    {
        abort_unless(app()->environment('local') && config('atlas.preview.enabled') && $atlas->enabled(), 404);
        abort_unless($request->user()?->can('viewAtlas'), 403);
        $rows = array_values(array_filter($routes->listings(), fn ($r) => $r['name'] && str_contains($r['methods'], 'GET')));
        $selected = collect($rows)->firstWhere('name', $request->query->all()['page'] ?? null) ?? ($rows[0] ?? null);
        $params = $reports = $warnings = [];
        $error = null;
        if ($selected) {
            $route = app('router')->getRoutes()->getByName($selected['name']);
            $args = [];
            foreach ($route->parameterNames() as $key) {
                $value = $request->input("params.$key");
                $params[$key] = is_string($value) ? mb_substr($value, 0, 250) : '';
                if ($params[$key] !== '') {
                    $args[] = "--param=$key=".$params[$key];
                }
            }
            if (! $params || $request->has('params')) {
                foreach (['html', ...array_intersect(['markdown', 'json'], explode(',', $selected['formats']))] as $format) {
                    try {
                        // A separate console process cannot inherit this authenticated session.
                        $process = new Process([
                            (new PhpExecutableFinder)->find(), base_path('artisan'),
                            'atlas:preview', '--no-ansi', '--report', "--format=$format",
                            ...$args, '--', $selected['name'],
                        ], base_path());
                        $process->setTimeout(15)->mustRun();
                        $report = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
                        $reports[$format] = $report;
                        $warnings = array_unique([...$warnings, ...$report['warnings']]);
                    } catch (Throwable) {
                        $error = 'Anonymous preview unavailable. Check access and route parameters with atlas:preview.';
                        $reports = [];
                        break;
                    }
                }
            }
            if ($selected['discovery'] !== 'approved') {
                $warnings[] = 'This route has no publication approval.';
            }
            if ($selected['discovery'] === 'approved' && ! in_array('markdown', explode(',', $selected['formats']), true)) {
                $warnings[] = 'Publication requires Markdown support.';
            }
            if ($selected['query'] === 'off') {
                $warnings[] = 'Header-only URLs require full approval and a static copy for publication.';
            }
            if (! config('atlas.discovery.enabled')) {
                $warnings[] = 'Discovery is disabled.';
            }
        }

        return response()->view('atlas::preview', compact('rows', 'selected', 'params', 'reports', 'warnings', 'error'), 200, [
            'Cache-Control' => 'private, no-store', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'no-referrer',
            'Content-Security-Policy' => "default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'",
        ]);
    }
}
