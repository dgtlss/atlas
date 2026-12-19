<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Preview;

use Dgtlss\Atlas\Contracts\TokenEstimator;

final class Approximate implements TokenEstimator
{
    public function count(string $content): int
    {
        return (int) ceil(mb_strlen($content, 'UTF-8') / 4);
    }

    public function label(): string
    {
        return 'approximate (4 characters/token)';
    }
}
