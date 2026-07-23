<?php

namespace App\Services\Policy\Pricing\Strategies;

use App\Services\Policy\Pricing\Contracts\PricingCandidate;
use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingStrategy;
use App\Services\Policy\Pricing\PricingConfiguration;

final readonly class StandardPriceStrategy implements PricingStrategy
{
    public function __construct(private PricingConfiguration $configuration) {}

    public function name(): string
    {
        return 'standard';
    }

    public function candidate(PricingContext $context): ?PricingCandidate
    {
        if ($context->sourceSnapshot || $context->requestedUnitPrice !== null) {
            return new PricingCandidate(
                strategy: $this->name(),
                priority: 10,
                operation: PricingCandidate::OPERATION_REPLACE_PRICE,
                value: $context->requestedUnitPrice ?? $context->referencePrice,
                reasonCode: $context->sourceSnapshot
                    ? 'PRICING.HISTORICAL_SNAPSHOT_PRESERVED'
                    : 'PRICING.REQUESTED_V2_PRICE_APPLIED',
                stackable: false,
                exclusiveGroup: 'standard-price',
                metadata: [
                    'price_source' => $context->sourceSnapshot
                        ? 'historical_sale_item_snapshot'
                        : 'requested_v2_compatible_price',
                ]
            );
        }

        $rule = $this->configuration->batchRule($context);
        if ($rule !== null) {
            [$operation, $value] = $this->ruleEffect($rule, $context->referencePrice);

            return new PricingCandidate(
                strategy: $this->name(),
                priority: 10,
                operation: $operation,
                value: $value,
                reasonCode: 'PRICING.BATCH_RULE_APPLIED',
                stackable: false,
                exclusiveGroup: 'standard-price',
                metadata: [
                    'price_source' => 'dynamic_batch_rule',
                    'rule_id' => $rule['id'] ?? null,
                    'medicine_stock_id' => $context->medicineStockId(),
                    'stock_identity' => $context->stockIdentity(),
                    'batch_number' => $context->batchNumber(),
                ]
            );
        }

        return new PricingCandidate(
            strategy: $this->name(),
            priority: 10,
            operation: PricingCandidate::OPERATION_REPLACE_PRICE,
            value: $context->referencePrice,
            reasonCode: 'PRICING.V2_PRODUCT_PRICE_APPLIED',
            stackable: false,
            exclusiveGroup: 'standard-price',
            metadata: ['price_source' => $context->referenceSource]
        );
    }

    /**
     * @param  array<string, mixed>  $rule
     * @return array{string, float}
     */
    private function ruleEffect(array $rule, float $referencePrice): array
    {
        if (is_numeric($rule['fixed_price'] ?? null)) {
            return [
                PricingCandidate::OPERATION_REPLACE_PRICE,
                max((float) $rule['fixed_price'], 0),
            ];
        }

        if (is_numeric($rule['discount_amount'] ?? null)) {
            return [
                PricingCandidate::OPERATION_NOMINAL_DISCOUNT,
                min(max((float) $rule['discount_amount'], 0), $referencePrice),
            ];
        }

        return [
            PricingCandidate::OPERATION_PERCENT_DISCOUNT,
            min(max((float) ($rule['discount_percent'] ?? 0), 0), 100),
        ];
    }
}
