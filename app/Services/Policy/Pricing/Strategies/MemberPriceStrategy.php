<?php

namespace App\Services\Policy\Pricing\Strategies;

use App\Services\Policy\Pricing\Contracts\PricingCandidate;
use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingStrategy;
use App\Services\Policy\Pricing\PricingConfiguration;

final readonly class MemberPriceStrategy implements PricingStrategy
{
    public function __construct(private PricingConfiguration $configuration) {}

    public function name(): string
    {
        return 'member';
    }

    public function candidate(PricingContext $context): ?PricingCandidate
    {
        if ($context->sourceSnapshot
            || ! $this->configuration->strategyEnabled($this->name())
            || ! (bool) ($context->membership['active'] ?? false)) {
            return null;
        }

        $discount = (float) ($context->membership['discount_percent'] ?? 0);
        if ($discount <= 0) {
            return null;
        }

        return new PricingCandidate(
            strategy: $this->name(),
            priority: 60,
            operation: PricingCandidate::OPERATION_PERCENT_DISCOUNT,
            value: min($discount, 100),
            reasonCode: 'PRICING.MEMBER_PRICE_APPLIED',
            metadata: [
                'membership_id' => $context->membership['id'] ?? null,
                'membership_level_id' => $context->membership['level_id'] ?? null,
            ]
        );
    }
}
