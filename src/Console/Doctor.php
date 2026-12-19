<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Console;

use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Contracts\AtlasPresenter;
use Dgtlss\Atlas\Contracts\DocumentPresenter;
use Dgtlss\Atlas\Contracts\JsonTransformer;
use Dgtlss\Atlas\Contracts\MarkdownTransformer;
use Dgtlss\Atlas\Contracts\PageProvider;
use Dgtlss\Atlas\Discovery\Store;
use Dgtlss\Atlas\Http\IndexController;
use Dgtlss\Atlas\Http\Negotiator;
use Dgtlss\Atlas\Preview\Reader;
use Dgtlss\Atlas\Preview\Routes;
use Dgtlss\Atlas\Support\HtmlDocument;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

final class Doctor
{
    public function __construct(private Routes $routes, private AtlasManager $atlas, private Negotiator $negotiator) {}

    public function problems(): iterable
    {
        $all = app('router')->getRoutes();
        foreach ([null, ...$this->routes->all()] as $route) {
            $label = $route?->getName() ?? $route?->uri() ?? 'defaults';
            try {
                $o = $this->atlas->optionsFor($route);
                $extract = $o['extract'];
                if (isset($extract['include'])) {
                    HtmlDocument::expression($extract['include']);
                }
                foreach ($extract['exclude'] ?? [] as $selector) {
                    HtmlDocument::expression($selector);
                }
                $presenter = $o['presenter'];
                if ($presenter && ! is_a($presenter, AtlasPresenter::class, true) && ! is_a($presenter, DocumentPresenter::class, true)) {
                    yield "$label: invalid presenter";
                }
                if (! is_a($o['json_transformer'], JsonTransformer::class, true) || ! is_a($o['markdown_transformer'], MarkdownTransformer::class, true)) {
                    yield "$label: invalid transformers";
                }
                $cache = $o['cache'];
                $invalidStore = isset($cache['store']) && ! config('cache.stores.'.$cache['store']);
                if ($invalidStore || ! in_array($cache['scope'] ?? 'anonymous', ['anonymous', 'public'], true)
                    || ! is_int($cache['ttl'] ?? 600) || ($cache['ttl'] ?? 600) < 1
                    || ! is_array($cache['vary'] ?? []) || ! is_bool($cache['enabled'] ?? false)) {
                    yield "$label: invalid cache settings";
                }
                if (array_diff($route->defaults['_atlas']['formats'] ?? config('atlas.default_formats'), $o['formats'])) {
                    yield "$label: unknown format";
                }
                if ($route && is_array($o['discovery'])) {
                    $this->routes->get($route->getName() ?? '');
                    $headerOnly = ! $this->negotiator->parameter($o);
                    $static = ($o['discovery']['full'] ?? false) && config('atlas.negotiation.accept_header', true);
                    if (! in_array('markdown', $o['formats'], true) || ($headerOnly && ! $static)) {
                        yield "$label: cannot publish Markdown";
                    }
                    if ($route->parameterNames() && ! config('atlas.discovery.providers')) {
                        yield "$label: no provider for route parameters";
                    }
                }
            } catch (Throwable $e) {
                yield "$label: ".$e->getMessage();
            }
        }
        foreach (config('atlas.discovery.providers', []) as $provider) {
            if (! is_a($provider, PageProvider::class, true)) {
                yield "Invalid provider: $provider";
            }
        }
        foreach (['max_pages', 'max_bytes', 'max_tokens'] as $setting) {
            $limit = config("atlas.discovery.$setting");
            if (! is_int($limit) || $limit < 1) {
                yield "Invalid discovery $setting";
            }
        }
        app(Store::class)->directory();
        Reader::origin();
        foreach (['llms.txt', 'sitemap.md', 'llms-full.txt', 'atlas/pages/'.str_repeat('a', 64).'.md'] as $file) {
            if (file_exists(public_path($file))) {
                yield "Static file shadows /$file";
            }
            try {
                $match = $all->match(Request::create('/'.$file));
            } catch (NotFoundHttpException) {
                continue;
            }
            if (! $match->isFallback && ! str_starts_with($match->getActionName(), IndexController::class)) {
                yield "Route conflicts with /$file";
            }
        }
    }
}
