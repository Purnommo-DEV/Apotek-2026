<?php

namespace App\Services\Policy\Pricing\Strategies;

use App\Services\Policy\Pricing\Contracts\PricingCandidate;
use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingStrategy;
use App\Services\Policy\Pricing\PricingConfiguration;

final readonly class NearExpiredPriceStrategy implements PricingStrategy
{
    public function __construct(private PricingConfiguration $configuration) {}

    public function name(): string
    {
        return 'near_expired';
    }

    public function candidate(PricingContext $context): ?PricingCandidate
    {
        if ($context->sourceSnapshot || $context->expiredAt() === null) {
            return null;
        }

        $days = $context->effectiveAt
            ->startOfDay()
            ->diffInDays($context->expiredAt()->startOfDay(), false);
        if ($days < 0) {
            return null;
        }

        $tier = collect($this->configuration->nearExpiryTiers())
            ->first(fn (array $candidate): bool => $days <= (int) $candidate['max_days']);
        if (! is_array($tier) || (float) $tier['discount_percent'] <= 0) {
            return null;
        }

        return new PricingCandidate(
            strategy: $this->name(),
            priority: 20,
            operation: PricingCandidate::OPERATION_PERCENT_DISCOUNT,
            value: (float) $tier['discount_percent'],
            reasonCode: 'PRICING.NEAR_EXPIRY_TIER_APPLIED',
            metadata: [
                'days_to_expiry' => $days,
                'tier_max_days' => $tier['max_days'],
                'tier_label' => $tier['label'],
            ]
        );
    }
}
