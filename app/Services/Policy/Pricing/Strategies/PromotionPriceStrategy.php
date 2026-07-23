<?php

namespace App\Services\Policy\Pricing\Strategies;

use App\Services\Policy\Pricing\Contracts\PricingCandidate;
use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingStrategy;

final readonly class PromotionPriceStrategy implements PricingStrategy
{
    public function name(): string
    {
        return 'promotion';
    }

    public function candidate(PricingContext $context): ?PricingCandidate
    {
        if (! filled($context->operationalContext['promotion_id'] ?? null)) {
            return null;
        }

        return new PricingCandidate(
            strategy: $this->name(),
            priority: 90,
            operation: PricingCandidate::OPERATION_DEFERRED,
            value: 0,
            reasonCode: 'PRICING.PROMOTION_DEFERRED_TO_EXISTING_SERVICE',
            metadata: [
                'promotion_id' => $context->operationalContext['promotion_id'],
                'executor' => 'PromotionService',
            ]
        );
    }
}
