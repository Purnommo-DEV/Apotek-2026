<?php

namespace App\Services\Policy\Batch\Contracts;

use App\Enums\BatchRiskType;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class BatchRisk implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $evidence
     */
    public function __construct(
        public BatchRiskType $type,
        public bool $active,
        public string $severity,
        public array $evidence
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'active' => $this->active,
            'severity' => $this->severity,
            'evidence' => $this->evidence,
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
