<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Transformers;

use Dgtlss\Atlas\Contracts\JsonTransformer;
use Dgtlss\Atlas\Support\AtlasContext;

class DefaultJsonTransformer implements JsonTransformer
{
    public function transform(string $html, AtlasContext $context): array
    {
        $content = app(DefaultMarkdownTransformer::class)->transform($html, $context);

        return [
            'title' => $context->title(),
            'url' => $context->url(),
            'content' => $content,
            'summary' => $context->document()->summary(),
            'headings' => $context->document()->headings(),
            'metadata' => $context->metadata(),
        ];
    }
}
