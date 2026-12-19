<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Discovery;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

final class PublishBatch implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $id) {}

    public function handle(Builder $builder): void
    {
        $builder->queued($this->id, null);
    }
}
