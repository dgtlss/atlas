<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Rendering;

use Closure;
use Dgtlss\Atlas\Contracts\CacheRevision;
use Dgtlss\Atlas\Support\AtlasContext;
use Dgtlss\Atlas\Transformers\DefaultMarkdownTransformer;
use Illuminate\Cache\CacheManager;

final class PayloadCache
{
    public function __construct(private CacheManager $cache) {}

    public function remember(AtlasContext $ctx, ?object $presenter, Closure $render): array
    {
        $options = $ctx->options()['cache'];
        $request = $ctx->request();
        $response = $ctx->response();
        $headers = $response->headers;
        $preview = $request->attributes->has('_atlas_previous');
        $scope = $options['scope'] ?? 'anonymous';
        if ($scope !== 'anonymous' && ($scope !== 'public' || ! $headers->hasCacheControlDirective('public'))) {
            return $render();
        }
        // Symfony gives ordinary responses 'no-cache, private' even without an explicit policy.
        if ((! $preview && (! ($options['enabled'] ?? false) || ($options['ttl'] ?? 600) < 1)) ||
            $headers->hasCacheControlDirective('no-store') || $request->headers->hasCacheControlDirective('no-store') ||
            ($headers->hasCacheControlDirective('private') && $headers->get('Cache-Control') !== 'no-cache, private') ||
            $request->headers->has('Authorization') || $request->cookies->count() || $headers->getCookies() ||
            $request->user() || in_array('*', $response->getVary(), true)) {
            return $render();
        }

        $revision = '';
        if ($presenter instanceof CacheRevision && ($revision = $presenter->revision($ctx)) === null) {
            return $render();
        }
        $vary = [];
        foreach ($response->getVary() as $name) {
            $vary[$name] = $request->header($name);
        }
        foreach ($options['vary'] ?? [] as $key) {
            if ($key === 'locale' || $key === 'user') {
                continue;
            }
            $vary[$key] = $request->header(str_starts_with($key, 'header:') ? substr($key, 7) : $key);
        }
        $key = hash('sha256', serialize([$ctx->url(), $ctx->format(), app()->getLocale(), $ctx->metadata(), $ctx->options(),
            config('atlas.metadata.include_frontmatter'), config('atlas.renderers'), $vary, $revision, hash('sha256', $ctx->html())]));
        if ($preview) {
            // Never reuse custom code without an explicit revision.
            if (! $presenter instanceof CacheRevision && ($presenter || $ctx->options()['markdown_transformer'] !== DefaultMarkdownTransformer::class)) {
                return $render();
            }
            $old = $request->attributes->get('_atlas_previous');
            if (($old['fingerprint'] ?? null) === $key) {
                return [$old['body'], ['fingerprint' => $key, 'reused' => true, 'root' => $old['root'], 'title' => $old['source_title'], 'warnings' => []]];
            }
            [$body,$info] = $render();

            return [$body, $info + ['fingerprint' => $key]];
        }

        return $this->cache->store($options['store'] ?? null)->remember('atlas:v2:'.$key, $options['ttl'] ?? 600, $render);
    }
}
