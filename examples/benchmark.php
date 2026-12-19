<?php

declare(strict_types=1);

use Dgtlss\Atlas\Contracts\PageProvider;
use Dgtlss\Atlas\Contracts\TokenEstimator;
use Dgtlss\Atlas\Discovery\Builder;
use Dgtlss\Atlas\Support\AtlasContext;
use Dgtlss\Atlas\Transformers\DefaultMarkdownTransformer;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

final class AtlasBenchmarkPages implements PageProvider
{
    public function pages(): iterable
    {
        for ($i = 0; $i < 100; $i++) {
            yield ['route' => 'atlas.benchmark', 'params' => ['page' => $i]];
        }
    }
}

$html = file_get_contents(__DIR__.'/guide.html');
function measureAtlas(string $name, Closure $run): void
{
    memory_reset_peak_usage();
    $start = hrtime(true);
    $info = $run();
    printf("%s %.1f ms, %.1f MiB peak, %s\n", $name, (hrtime(true) - $start) / 1e6, memory_get_peak_usage(true) / 1048576, $info);
}

measureAtlas('100 conversions', function () use ($html) {
    $transformer = new DefaultMarkdownTransformer;
    $request = Request::create('/guide');
    $response = new Response($html);
    $tokens = 0;
    for ($i = 0; $i < 100; $i++) {
        $ctx = new AtlasContext($request, $response, null, 'markdown', [], [], 'http://localhost/guide');
        $tokens += app(TokenEstimator::class)->count($transformer->transform($html, $ctx));
    }

    return "$tokens approximate body tokens";
});

foreach (Route::getRoutes() as $route) {
    unset($route->defaults['_atlas']['discovery']);
}
Route::get('/atlas-benchmark/{page}', fn () => response($html)->setPublic())->name('atlas.benchmark')->atlas(['discovery' => ['full' => true]]);
Route::getRoutes()->refreshNameLookups();
config(['atlas.discovery.enabled' => true, 'atlas.discovery.providers' => [AtlasBenchmarkPages::class], 'atlas.discovery.path' => sys_get_temp_dir().'/atlas-benchmark-'.bin2hex(random_bytes(6))]);
measureAtlas('100-page dry run', function () {
    [, $messages] = app(Builder::class)->start(['strict' => true, 'full' => true, 'queue' => false, 'incremental' => false, 'max_bytes' => 5000000, 'max_tokens' => 1000000, 'check' => false, 'dry-run' => true]);

    return $messages[count($messages) - 2];
});
