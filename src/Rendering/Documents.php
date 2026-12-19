<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Rendering;

use Dgtlss\Atlas\AtlasDocument;
use Dgtlss\Atlas\Contracts\AtlasPresenter;
use Dgtlss\Atlas\Contracts\DocumentPresenter;
use Dgtlss\Atlas\Support\AtlasContext;
use InvalidArgumentException;

final class Documents
{
    public function make(AtlasContext $context, ?object $presenter): AtlasDocument
    {
        if ($presenter instanceof DocumentPresenter) {
            return $presenter->present($context);
        }
        if ($presenter && ! $presenter instanceof AtlasPresenter) {
            throw new InvalidArgumentException('Invalid Atlas presenter');
        }
        $json = in_array($context->format(), ['json', 'jsonl'], true);
        $transformers = $context->options();
        if ($json) {
            $data = $presenter?->toJson($context) ?? app($transformers['json_transformer'])->transform($context->html(), $context);
        } else {
            $data = ['content' => $presenter?->toMarkdown($context) ?? app($transformers['markdown_transformer'])->transform($context->html(), $context)];
        }
        $doc = $presenter ? null : $context->document();

        return new AtlasDocument(
            $data['title'] ?? $doc?->title(), $data['url'] ?? $context->url(), $data['content'] ?? '',
            $data['summary'] ?? $doc?->summary() ?? '', $data['headings'] ?? $doc?->headings() ?? [],
            array_replace($context->metadata(), $data['metadata'] ?? []), app()->getLocale(), $context->format() === 'text' ? $doc?->primaryText() : null
        );
    }
}
