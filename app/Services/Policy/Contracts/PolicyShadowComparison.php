<?php

namespace App\Services\Policy\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PolicyShadowComparison implements Arrayable, JsonSerializable
{
    /**
     * @param  list<array{path: string, legacy: mixed, enterprise: mixed}>  $differences
     */
    public function __construct(
        public bool $matches,
        public array $differences,
        public CarbonImmutable $comparedAt
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'matches' => $this->matches,
            'difference_count' => count($this->differences),
            'differences' => $this->differences,
            'compared_at' => $this->comparedAt->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
