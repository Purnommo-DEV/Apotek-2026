<?php

declare(strict_types=1);

namespace Tests\Simulation;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class QueueDelayProbeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $marker) {}

    public function handle(): void
    {
        Cache::put($this->marker, now()->toISOString(), 600);
    }
}
