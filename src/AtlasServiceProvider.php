<?php

declare(strict_types=1);

namespace Dgtlss\Atlas;

use Dgtlss\Atlas\Console\Operations;
use Dgtlss\Atlas\Contracts\TokenEstimator;
use Dgtlss\Atlas\Http\IndexController;
use Dgtlss\Atlas\Http\Middleware\TransformAtlasResponse;
use Dgtlss\Atlas\Http\PreviewController;
use Dgtlss\Atlas\Preview\Approximate;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;

class AtlasServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bindIf(TokenEstimator::class, Approximate::class);
        if (! $this->app->configurationIsCached()) {
            $defaults = require __DIR__.'/../config/atlas.php';
            $this->app['config']->set('atlas', AtlasManager::merge($defaults, $this->app['config']->get('atlas', [])));
        }

        $this->app->singleton(AtlasManager::class, function ($app): AtlasManager {
            return new AtlasManager($app, $app['config'], $app['cache']);
        });
    }

    public function boot(Router $router): void
    {
        $this->publishes([
            __DIR__.'/../config/atlas.php' => config_path('atlas.php'),
        ], 'atlas-config');

        if ($this->app->runningInConsole()) {
            $this->commands(array_map(fn ($name) => new Operations($name), ['routes', 'doctor', 'preview', 'generate']));
        }
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'atlas');
        if (! $this->app->routesAreCached()) {
            if (config('atlas.discovery.enabled') === true) {
                foreach (['llms.txt' => 'llms', 'llms-full.txt' => 'full', 'sitemap.md' => 'sitemap', 'atlas/pages/{hash}.md' => 'page'] as $uri => $key) {
                    $router->get($uri, IndexController::class)->where('hash', '[a-f0-9]{64}')->name('atlas.'.$key);
                }
            }
            if (config('atlas.preview.enabled') && $this->app->environment('local')) {
                $router->get('_atlas', PreviewController::class)->middleware(config('atlas.preview.middleware'))->name('atlas.preview');
            }
        }
        $router->aliasMiddleware('atlas', TransformAtlasResponse::class);

        LaravelRoute::macro('atlas', function (array $options = []) {
            $existing = (array) ($this->defaults['_atlas'] ?? []);
            $merged = AtlasManager::merge($existing, $options);

            $this->defaults('_atlas', $merged);
            if (! in_array('atlas', $this->middleware(), true)) {
                $this->middleware('atlas');
            }

            return $this;
        });
    }
}
