<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Preview;

use Dgtlss\Atlas\Contracts\TokenEstimator;
use Yethee\Tiktoken\Encoder;

final class ModelCounter implements TokenEstimator
{
    public function __construct(private string $model, private Encoder $encoder) {}

    public function count(string $content): int
    {
        return count($this->encoder->encode($content));
    }

    public function label(): string
    {
        return $this->model.' ('.$this->encoder->getEncoding().')';
    }
}
