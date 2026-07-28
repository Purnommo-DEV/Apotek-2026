<?php

namespace App\Services\Regulatory\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RegulatoryShadowResult implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $legacy
     * @param  array<string, mixed>  $target
     * @param  list<array{path: string, legacy: mixed, target: mixed}>  $differences
     */
    public function __construct(
        public string $comparisonUid,
        public string $status,
        public array $legacy,
        public array $target,
        public array $differences,
        public int $durationMs
    ) {}

    public function matches(): bool
    {
        return $this->status === 'match';
    }

    public function toArray(): array
    {
        return [
            'comparison_uid' => $this->comparisonUid,
            'status' => $this->status,
            'legacy' => $this->legacy,
            'target' => $this->target,
            'difference_count' => count($this->differences),
            'differences' => $this->differences,
            'duration_ms' => $this->durationMs,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
