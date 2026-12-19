<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Discovery;

use Closure;
use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Preview\Routes;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use RuntimeException;

/** Share only the intersection of Columbus's Mappable routes and the live Atlas catalogue. */
final class ColumbusAdapter
{
    public function __construct(private Store $store, private Routes $routes, private AtlasManager $atlas) {}

    /** Run Columbus against concrete, published URLs only, never a model wildcard. */
    public function withApprovedRoutes(Closure $run): mixed
    {
        if (! app()->runningInConsole()) {
            throw new RuntimeException('Columbus integration is console-only.');
        }
        $original = Route::getFacadeRoot();
        $copy = new Router(app('events'), app());
        foreach (array_unique(iterator_to_array($this->urls())) as $url) {
            if (! str_starts_with($url, rtrim(config('app.url'), '/').'/')) {
                throw new RuntimeException('Rebuild the catalogue for this host.');
            }
            $path = parse_url($url, PHP_URL_PATH);
            $copy->get($path, fn () => abort(404))->middleware('Mappable')->name('atlas.columbus.'.hash('sha256', $url));
        }
        if (! count($copy->getRoutes())) {
            throw new RuntimeException('No approved Columbus URLs.');
        }
        try {
            Route::swap($copy);

            return $run();
        } finally {
            Route::swap($original);
        }
    }

    public function urls(): iterable
    {
        if (! $this->atlas->enabled() || ! config('atlas.discovery.enabled')) {
            return;
        }
        foreach ($this->store->read($this->store->current())['pages'] as $page) {
            $route = app('router')->getRoutes()->getByName($page['route']);
            $policy = $route->defaults['_atlas']['discovery'] ?? null;
            if (! is_array($policy) || ($policy['published'] ?? true) !== true || ! $this->routes->optedIn($route)) {
                continue;
            }
            $mappable = array_intersect(['Mappable', 'mappable'], $route->middleware());
            if ($mappable || ($policy['columbus'] ?? false) === true) {
                yield $page['url'];
            }
        }
    }
}
