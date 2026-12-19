<?php

declare(strict_types=1);

namespace Dgtlss\Atlas;

use Dgtlss\Atlas\Http\Negotiator;
use Dgtlss\Atlas\Rendering\Documents;
use Dgtlss\Atlas\Rendering\PayloadCache;
use Dgtlss\Atlas\Rendering\Registry;
use Dgtlss\Atlas\Support\AtlasContext;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AtlasManager
{
    public function __construct(protected Container $container, protected Repository $config, protected CacheManager $cache) {}

    public function enabled(): bool
    {
        $allowed = $this->config->get('atlas.allowed_environments');

        return $this->config->get('atlas.enabled', true) && ($allowed === null || in_array(app()->environment(), (array) $allowed, true));
    }

    public static function merge(array $existing, array $options): array
    {
        foreach ($options as $key => $value) {
            if (is_array($value) && ! array_is_list($value) && is_array($existing[$key] ?? null)) {
                $value = self::merge($existing[$key], $value);
            }
            $existing[$key] = $value;
        }

        return $existing;
    }

    public function optionsFor(?Route $route): array
    {
        $local = $route->defaults['_atlas'] ?? [];
        $cache = array_key_exists('cache', $local) ? ($local['cache'] ?? false) : [];
        $local['cache'] = array_replace((array) config('atlas.cache', []), is_array($cache) ? $cache :
            (is_int($cache) ? ['enabled' => true, 'ttl' => $cache] : ['enabled' => $cache === true]));
        $options = self::merge([
            'formats' => config('atlas.default_formats', ['markdown', 'json']),
            'presenter' => null, 'metadata' => [], 'extract' => config('atlas.extract', []), 'discovery' => false,
            'query_parameter' => config('atlas.negotiation.query_parameter', 'atlas'),
            'markdown_transformer' => config('atlas.transformers.markdown'),
            'json_transformer' => config('atlas.transformers.json'),
        ], $local);
        $options['formats'] = array_values(array_intersect(array_map('strtolower', (array) $options['formats']), array_keys(app(Registry::class)->types())));

        return $options;
    }

    public function shouldRun(Request $request, array $options): bool
    {
        return $this->enabled() && $request->route() && in_array($request->method(), ['GET', 'HEAD'], true) && $options['formats'] !== [];
    }

    public function negotiateFormat(Request $request, array $options): ?string
    {
        return app(Negotiator::class)->choose($request, $options);
    }

    public function transformable(Response $response, array $options): bool
    {
        $h = $response->headers;
        if (! $response->isSuccessful() || in_array($response->getStatusCode(), [204, 205, 206], true) ||
            $response instanceof BinaryFileResponse || $response instanceof StreamedResponse ||
            $h->has('Content-Range') || $h->has('Content-Encoding') || $h->has('Content-Disposition')) {
            return false;
        }

        return $options['presenter'] || strtolower(trim(explode(';', $h->get('Content-Type', 'text/html'))[0])) === 'text/html';
    }

    public function canonicalUrl(Request $request, array $options): string
    {
        $query = $request->query();
        if (($key = app(Negotiator::class)->parameter($options)) !== null) {
            unset($query[$key]);
        }

        return $request->url().($query ? '?'.Arr::query($query) : '');
    }

    public function makeResponse(Request $request, Response $original, string $format, array $options): Response
    {
        $url = $this->canonicalUrl($request, $options);
        $body = '';
        if (! $request->isMethod('HEAD')) {
            $metadata = array_replace(config('atlas.metadata.defaults', []), $options['metadata'], ['route' => $request->route()?->getName(), 'method' => $request->method()]);
            $ctx = new AtlasContext($request, $original, $request->route(), $format, $options, array_filter($metadata, fn ($v) => $v !== null && $v !== ''), $url);
            $presenter = $options['presenter'] ? $this->container->make($options['presenter']) : null;
            [$body,$info] = (new PayloadCache($this->cache))->remember($ctx, $presenter, function () use ($ctx, $presenter, $format) {
                $doc = app(Documents::class)->make($ctx, $presenter);

                return [app(Registry::class)->render($doc, $format), $ctx->diagnostics() + ['title' => $doc->title, 'empty' => trim($doc->content) === '']];
            });
            $request->attributes->set('_atlas_info', $info);
        }
        $response = new Response($body, $original->getStatusCode());
        $h = $response->headers = clone $original->headers;
        foreach (['Content-Length', 'Content-MD5', 'Digest', 'Content-Digest', 'Repr-Digest', 'Last-Modified', 'ETag', 'Accept-Ranges', 'Transfer-Encoding'] as $key) {
            $h->remove($key);
        }
        $h->set('Content-Type', app(Registry::class)->types()[$format]);
        $h->set('X-Atlas-Format', $format);
        if (config('atlas.headers.source_url', true)) {
            $h->set('X-Atlas-Source-URL', $url);
        }
        if (config('atlas.headers.canonical', true)) {
            $h->set('Link', '<'.$url.'>; rel="canonical"', false);
        }

        return $response;
    }
}
