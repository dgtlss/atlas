<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Support;

final class Format
{
    public const MARKDOWN = 'markdown';

    public const JSON = 'json';

    public const TYPES = ['markdown' => 'text/markdown; charset=UTF-8', 'json' => 'application/json', 'text' => 'text/plain; charset=UTF-8', 'jsonl' => 'application/x-ndjson'];

    public static function all(): array
    {
        return array_keys(self::TYPES);
    }

    public static function mimeType(string $format): ?string
    {
        return self::TYPES[$format] ?? null;
    }

    public static function acceptValue(string $format): ?string
    {
        return isset(self::TYPES[$format]) ? explode(';', self::TYPES[$format])[0] : null;
    }
}
