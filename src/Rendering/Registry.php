<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Rendering;

use Dgtlss\Atlas\AtlasDocument;
use Dgtlss\Atlas\Contracts\Renderer;
use Dgtlss\Atlas\Support\Format;
use InvalidArgumentException;

final class Registry
{
    public function types(): array
    {
        $types = Format::TYPES;
        $seen = array_map(fn ($t) => explode(';', $t)[0], $types);
        $seen[] = 'text/html';
        foreach (config('atlas.renderers', []) as $name => $config) {
            $type = strtolower($config['type'] ?? '');
            if (! preg_match('~^[a-z][a-z0-9_-]*$~D', $name) || isset($types[$name]) || $name === 'html' ||
                ! preg_match('~^[a-z0-9.+-]+/[a-z0-9.+-]+$~D', $type) || in_array($type, $seen, true) ||
                ! is_a($config['renderer'] ?? '', Renderer::class, true)) {
                throw new InvalidArgumentException("Invalid or duplicate Atlas renderer: $name");
            }
            $types[$name] = $type;
            $seen[] = $type;
        }

        return $types;
    }

    public function render(AtlasDocument $doc, string $format): string
    {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if ($format === 'json') {
            return json_encode($doc->payload(), $flags | JSON_PRETTY_PRINT);
        }
        if ($format === 'jsonl') {
            return json_encode($doc->payload(), $flags)."\n";
        }
        if ($format === 'text') {
            return $doc->text ?? $doc->content;
        }
        if ($format !== 'markdown') {
            return app(config('atlas.renderers.'.$format.'.renderer'))->render($doc);
        }
        if (! config('atlas.metadata.include_frontmatter', true)) {
            return $doc->content;
        }
        $lines = ['---'];
        foreach (['title', 'url', 'metadata'] as $key) {
            $lines[] = $key.': '.json_encode($doc->$key, $flags);
        }

        return implode("\n", $lines)."\n---\n\n".$doc->content;
    }
}
