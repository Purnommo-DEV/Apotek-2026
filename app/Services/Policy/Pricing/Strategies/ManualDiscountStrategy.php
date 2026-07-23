<?php

namespace App\Services\Policy\Pricing\Strategies;

use App\Services\Policy\Pricing\Contracts\PricingCandidate;
use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingStrategy;

final readonly class ManualDiscountStrategy implements PricingStrategy
{
    public function name(): string
    {
        return 'manual_discount';
    }

    public function candidate(PricingContext $context): ?PricingCandidate
    {
        if ($context->manualDiscountPercent <= 0) {
            return null;
        }

        return new PricingCandidate(
            strategy: $this->name(),
            priority: 80,
            operation: PricingCandidate::OPERATION_LINE_DISCOUNT_PERCENT,
            value: min($context->manualDiscountPercent, 100),
            reasonCode: 'PRICING.V2_MANUAL_DISCOUNT_APPLIED',
            stackable: false,
            exclusiveGroup: 'manual-line-discount'
        );
    }
}
