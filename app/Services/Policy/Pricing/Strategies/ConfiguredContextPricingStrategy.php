<?php

namespace App\Services\Policy\Pricing\Strategies;

use App\Services\Policy\Pricing\Contracts\PricingCandidate;
use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingStrategy;
use App\Services\Policy\Pricing\PricingConfiguration;

abstract readonly class ConfiguredContextPricingStrategy implements PricingStrategy
{
    public function __construct(private PricingConfiguration $configuration) {}

    abstract protected function reasonCode(): string;

    public function candidate(PricingContext $context): ?PricingCandidate
    {
        if ($context->sourceSnapshot || ! $this->configuration->strategyEnabled($this->name())) {
            return null;
        }

        $adjustments = $context->operationalContext['pricing_strategy_adjustments'] ?? [];
        $adjustment = is_array($adjustments) ? ($adjustments[$this->name()] ?? null) : null;
        if (! is_array($adjustment) || ! (bool) ($adjustment['eligible'] ?? true)) {
            return null;
        }

        [$operation, $value] = $this->effect($adjustment);
        if ($operation === null || $value <= 0) {
            return null;
        }

        return new PricingCandidate(
            strategy: $this->name(),
            priority: 50,
            operation: $operation,
            value: $value,
            reasonCode: $this->reasonCode(),
            stackable: (bool) ($adjustment['stackable'] ?? true),
            exclusiveGroup: isset($adjustment['exclusive_group'])
                ? (string) $adjustment['exclusive_group']
                : null,
            metadata: [
                'reference' => $adjustment['reference'] ?? null,
                'effective_from' => $adjustment['effective_from'] ?? null,
                'effective_to' => $adjustment['effective_to'] ?? null,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $adjustment
     * @return array{string|null, float}
     */
    private function effect(array $adjustment): array
    {
        if (is_numeric($adjustment['fixed_price'] ?? null)) {
            return [PricingCandidate::OPERATION_REPLACE_PRICE, max((float) $adjustment['fixed_price'], 0)];
        }

        if (is_numeric($adjustment['discount_percent'] ?? null)) {
            return [
                PricingCandidate::OPERATION_PERCENT_DISCOUNT,
                min(max((float) $adjustment['discount_percent'], 0), 100),
            ];
        }

        if (is_numeric($adjustment['discount_amount'] ?? null)) {
            return [PricingCandidate::OPERATION_NOMINAL_DISCOUNT, max((float) $adjustment['discount_amount'], 0)];
        }

        return [null, 0];
    }
}
