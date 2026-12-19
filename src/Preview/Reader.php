<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Preview;

use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Http\Negotiator;
use Dgtlss\Atlas\Rendering\Registry;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use RuntimeException;

final class Reader
{
    public function __construct(private Routes $routes, private AtlasManager $atlas, private Negotiator $negotiator, private Registry $registry) {}

    public static function origin(): string
    {
        $base = rtrim(config('app.url'), '/');
        if (! filter_var($base, FILTER_VALIDATE_URL) || ! preg_match('~^https?://[^/?#@]+$~iD', $base)) {
            throw new RuntimeException('Set APP_URL to the public HTTP(S) origin.');
        }

        return $base;
    }

    public function read(string $name, array $params = [], string $format = 'markdown', ?string $locale = null, ?array $previous = null): array
    {
        $route = $this->routes->get($name);
        $options = $this->atlas->optionsFor($route);
        $param = $this->negotiator->parameter($options);
        if ($format !== 'html' && ! in_array($format, $options['formats'], true)) {
            throw new RuntimeException("Unavailable format: $format");
        }
        foreach ($params as $key => $value) {
            if (! in_array($key, $route->parameterNames(), true) || ! is_scalar($value) || preg_match('~[?#\x00-\x1F]~', (string) $value)) {
                throw new RuntimeException("Unexpected route parameter: $key");
            }
        }
        $base = self::origin();
        $generator = clone app('url');
        $generator->setRequest(Request::create($base));
        $canonical = $generator->route($name, $params);
        if (! str_starts_with($canonical, $base.'/') || strpbrk($canonical, '?#') !== false) {
            throw new RuntimeException('Only local routes without query strings can be previewed.');
        }
        $url = $canonical;
        $accept = 'text/html';
        if ($format !== 'html') {
            if ($param !== null) {
                $url .= '?'.rawurlencode($param).'='.$format;
                $accept = '*/*';
            } else {
                $accept = explode(';', $this->registry->types()[$format])[0];
            }
        }
        $request = Request::create($url, 'GET', [], [], [], ['HTTP_ACCEPT' => $accept]);
        if ($locale) {
            $request->headers->set('Accept-Language', $locale);
        }
        if (app('router')->getRoutes()->match($request)->getName() !== $name) {
            throw new RuntimeException('Route parameters matched another route.');
        }
        $original = app('request');
        $language = app()->getLocale();
        $auth = app('auth');
        $guard = $auth->getDefaultDriver();
        $request->attributes->set('_atlas_previous', $previous ?? []);
        try {
            $auth->forgetGuards();
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
            if ($locale) {
                app()->setLocale($locale);
            }
            $response = app(Kernel::class)->handle($request);
            $h = $response->headers;
            if ($response->getStatusCode() !== 200 || $request->route()?->getName() !== $name ||
                $h->has('Content-Encoding') || $h->has('Content-Disposition') ||
                ($format === 'html' ? ! str_starts_with((string) $h->get('Content-Type'), 'text/html') : $h->get('X-Atlas-Format') !== $format) ||
                ! is_string($response->getContent())) {
                throw new RuntimeException("No $format representation (HTTP ".$response->getStatusCode().').', $response->getStatusCode());
            }
            $info = $request->attributes->get('_atlas_info', []);
            if ($format !== 'html' && ! $info) {
                throw new RuntimeException('The route did not produce an Atlas document.');
            }
            $warnings = $info['warnings'] ?? [];
            if (! $h->hasCacheControlDirective('public') || $h->hasCacheControlDirective('private') || $h->hasCacheControlDirective('no-store')) {
                $warnings[] = 'Requires explicit Cache-Control: public on genuinely public pages only.';
            }
            if ($h->getCookies() || $h->has('Set-Cookie') || $request->user() || array_intersect(['*', 'cookie', 'authorization'], array_map('strtolower', $response->getVary()))) {
                $warnings[] = 'Personalised response or cookies. Use a stateless route.';
            }
            if ($info['empty'] ?? false) {
                $warnings[] = 'Empty content.';
            }

            return array_replace($info, [
                'url' => $canonical,
                'href' => $url,
                'format' => $format,
                'root' => $info['root'] ?? 'original',
                'body' => $response->getContent(),
                'warnings' => $warnings,
                'locale' => app()->getLocale(),
            ]);
        } finally {
            app()->instance('request', $original);
            Facade::clearResolvedInstance('request');
            app()->setLocale($language);
            $auth->shouldUse($guard);
            $auth->forgetGuards();
        }
    }
}
