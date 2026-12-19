<?php

declare(strict_types=1);

namespace Dgtlss\Atlas\Discovery;

use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

final class BuildPage implements ShouldQueue
{
    use Batchable,\Illuminate\Queue\InteractsWithQueue,Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public function __construct(public string $id, public int $index) {}

    public function handle(Builder $builder): void
    {
        if (! $this->batch()?->cancelled()) {
            $builder->queued($this->id, $this->index);
        }
    }
}
