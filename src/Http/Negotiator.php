<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Http;

use Dgtlss\Atlas\Rendering\Registry;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\AcceptHeader;

final class Negotiator
{
    public function __construct(private Registry $registry) {}

    public function parameter(array $options): ?string
    {
        $param = $options['query_parameter'] ?? false;

        return config('atlas.negotiation.allow_query_parameter', true) && is_string($param) && $param !== '' ? $param : null;
    }

    public function choose(Request $request, array $options): ?string
    {
        $key = $this->parameter($options);
        if ($key !== null) {
            $value = $request->query->all()[$key] ?? null;
            if (is_string($value) && in_array(strtolower($value), $options['formats'], true)) {
                return strtolower($value);
            }
        }
        if (! config('atlas.negotiation.accept_header', true)) {
            return null;
        }
        $candidates = [];
        foreach ($this->registry->types() as $name => $type) {
            if (in_array($name, $options['formats'], true)) {
                $candidates[explode(';', $type)[0]] = $name;
            }
        }
        $header = AcceptHeader::fromString($request->headers->get('Accept', ''));
        $weights = [];
        $best = null;
        $q = 0;
        foreach ($header->all() as $item) {
            $type = strtolower($item->getValue());
            $weights[$type] = $item->getQuality();
            if (isset($candidates[$type]) && $item->getQuality() > $q && $item->getQuality() <= 1) {
                $best = $candidates[$type];
                $q = $item->getQuality();
            }
        }
        $html = $weights['text/html'] ?? $weights['text/*'] ?? $weights['*/*'] ?? 0;

        // An explicit type is more specific than a range of equal quality.
        return $q > $html || ($q === $html && ! isset($weights['text/html'])) ? $best : null;
    }
}
