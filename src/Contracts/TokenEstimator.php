<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Contracts;

interface TokenEstimator
{
    public function count(string $content): int;

    public function label(): string;
}
