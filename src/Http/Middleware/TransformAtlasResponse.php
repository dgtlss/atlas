<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Http\Middleware;

use Closure;
use Dgtlss\Atlas\AtlasManager;
use Dgtlss\Atlas\Http\Negotiator;
use Illuminate\Http\Request;

class TransformAtlasResponse
{
    public function __construct(protected AtlasManager $atlas) {}

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (! $this->atlas->enabled() || ! in_array($request->method(), ['GET', 'HEAD'], true)) {
            return $response;
        }
        $options = $this->atlas->optionsFor($request->route());
        if (! $this->atlas->shouldRun($request, $options) || ! $this->atlas->transformable($response, $options) ||
            (! $request->isMethod('HEAD') && trim((string) $response->getContent()) === '' && ! $options['presenter'])) {
            return $response;
        }
        $vary = array_map('strtolower', $response->getVary());
        if (config('atlas.negotiation.accept_header', true) && ! array_intersect(['*', 'accept'], $vary)) {
            $response->setVary('Accept', false);
        }
        $format = $this->atlas->negotiateFormat($request, $options);
        if ($format) {
            return $this->atlas->makeResponse($request, $response, $format, $options);
        }
        if (config('atlas.headers.links') && config('atlas.discovery.enabled') && is_array($options['discovery']) &&
            ($options['discovery']['published'] ?? true) === true && $response->headers->hasCacheControlDirective('public') &&
            ! $response->headers->hasCacheControlDirective('no-store') && ! $response->headers->getCookies() && ! $request->user()) {
            $param = app(Negotiator::class)->parameter($options);
            $url = $this->atlas->canonicalUrl($request, $options);
            if ($param && in_array('markdown', $options['formats'], true)) {
                $href = $url.(str_contains($url, '?') ? '&' : '?').rawurlencode($param).'=markdown';
                $response->headers->set('Link', '<'.$href.'>; rel="alternate"; type="text/markdown"', false);
            }
            $response->headers->set('Link', '<'.url('/llms.txt').'>; rel="describedby"', false);
        }

        return $response;
    }
}
