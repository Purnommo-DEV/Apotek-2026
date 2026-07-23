<?php

namespace App\Services\Policy\Pricing\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PricingComparison implements Arrayable, JsonSerializable
{
    /**
     * @param  list<array{field: string, reference: mixed, candidate: mixed}>  $differences
     */
    public function __construct(
        public bool $matches,
        public array $differences
    ) {}

    /**
     * @param  array<string, mixed>  $reference
     * @param  array<string, mixed>  $candidate
     */
    public static function compare(array $reference, array $candidate): self
    {
        $differences = [];

        foreach (['unit_price', 'discount_percent', 'discount_amount', 'tax_amount', 'line_total'] as $field) {
            $left = round((float) ($reference[$field] ?? 0), 2);
            $right = round((float) ($candidate[$field] ?? 0), 2);
            if ($left !== $right) {
                $differences[] = [
                    'field' => $field,
                    'reference' => $left,
                    'candidate' => $right,
                ];
            }
        }

        return new self($differences === [], $differences);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'matches' => $this->matches,
            'difference_count' => count($this->differences),
            'differences' => $this->differences,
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
