<?php

declare(strict_types=1);

namespace Dgtlss\Atlas;

final readonly class AtlasDocument
{
    public function __construct(
        public ?string $title,
        public string $url,
        public string $content,
        public string $summary = '',
        public array $headings = [],
        public array $metadata = [],
        public ?string $locale = null,
        public ?string $text = null,
    ) {}

    public function payload(): array
    {
        return ['title' => $this->title, 'url' => $this->url, 'content' => $this->content, 'summary' => $this->summary, 'headings' => $this->headings, 'metadata' => $this->metadata];
    }
}
