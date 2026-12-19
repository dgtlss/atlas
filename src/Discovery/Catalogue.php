<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Discovery;

use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Contracts\PageProvider;
use Dgtlss\Atlas\Http\Negotiator;
use Dgtlss\Atlas\Preview\Routes;
use RuntimeException;

final class Catalogue implements PageProvider
{
    public function __construct(private Routes $routes, private AtlasManager $atlas, private Negotiator $negotiator) {}

    public function pages(): iterable
    {
        foreach ($this->routes->all() as $route) {
            $settings = $route->defaults['_atlas']['discovery'] ?? false;
            if (is_array($settings) && ! $route->parameterNames() && ! ($settings['provider_only'] ?? false)) {
                yield ['route' => $route->getName() ?? '', 'params' => [], 'required' => $settings['required'] ?? false];
            }
        }
        foreach (config('atlas.discovery.providers', []) as $provider) {
            if (! is_a($provider, PageProvider::class, true) || $provider === self::class) {
                throw new RuntimeException("Invalid page provider: $provider");
            }
            yield from app($provider)->pages();
        }
    }

    public function approved(array $page, bool $full): array
    {
        $route = $this->routes->get($page['route']);
        $options = $this->atlas->optionsFor($route);
        $policy = $options['discovery'];
        if (! is_array($policy)) {
            throw new RuntimeException('Route lacks discovery approval.');
        }
        if (($policy['published'] ?? true) !== true || ($page['published'] ?? true) !== true) {
            throw new RuntimeException('Unpublished.');
        }
        if (! in_array('markdown', $options['formats'], true)) {
            throw new RuntimeException('Markdown is disabled.');
        }
        $settings = array_replace($policy, $page);
        $settings['full'] = $full && ($policy['full'] ?? false) === true && ($page['full'] ?? true) === true;
        $settings['static'] = $this->negotiator->parameter($options) === null;
        if ($settings['static'] && (! $settings['full'] || ! config('atlas.negotiation.accept_header', true))) {
            throw new RuntimeException('Header-only route requires Accept, full approval and --full for a static copy.');
        }

        return $settings;
    }

    public function collect(): array
    {
        if (! $this->atlas->enabled() || config('atlas.discovery.enabled') !== true) {
            throw new RuntimeException('Enable Atlas discovery explicitly before building.');
        }
        $pages = [];
        foreach ($this->pages() as $page) {
            if (count($pages) >= config('atlas.discovery.max_pages')) {
                throw new RuntimeException('Page limit exceeded.');
            }
            $policy = app('router')->getRoutes()->getByName($page['route'] ?? '')?->defaults['_atlas']['discovery'] ?? [];
            $page['required'] = ($page['required'] ?? false) || ($policy['required'] ?? false);
            $pages[] = $page;
        }

        return $pages;
    }
}
