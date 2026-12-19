<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Preview;

use Dgtlss\Atlas\Contracts\TokenEstimator;
use InvalidArgumentException;
use Yethee\Tiktoken\EncoderProvider;

final class Tokens
{
    private array $encoders = [];

    public function estimator(?string $model): TokenEstimator
    {
        if (! $model) {
            return app(TokenEstimator::class);
        }
        if (! class_exists(EncoderProvider::class)) {
            throw new InvalidArgumentException('Install yethee/tiktoken for --model.');
        }

        return $this->encoders[$model] ??= new ModelCounter($model, (new EncoderProvider)->getForModel($model));
    }
}
