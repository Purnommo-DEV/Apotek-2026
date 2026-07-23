<?php

namespace App\Services\Policy\Pricing\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PricingCandidate implements Arrayable, JsonSerializable
{
    public const OPERATION_REPLACE_PRICE = 'replace_price';

    public const OPERATION_PERCENT_DISCOUNT = 'percent_discount';

    public const OPERATION_NOMINAL_DISCOUNT = 'nominal_discount';

    public const OPERATION_LINE_DISCOUNT_PERCENT = 'line_discount_percent';

    public const OPERATION_DEFERRED = 'deferred';

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $strategy,
        public int $priority,
        public string $operation,
        public float $value,
        public string $reasonCode,
        public bool $stackable = true,
        public ?string $exclusiveGroup = null,
        public array $metadata = []
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'strategy' => $this->strategy,
            'priority' => $this->priority,
            'operation' => $this->operation,
            'value' => round($this->value, 4),
            'reason_code' => $this->reasonCode,
            'stackable' => $this->stackable,
            'exclusive_group' => $this->exclusiveGroup,
            'metadata' => $this->metadata,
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
