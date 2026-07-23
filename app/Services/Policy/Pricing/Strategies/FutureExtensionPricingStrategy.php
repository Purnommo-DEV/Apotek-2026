<?php

namespace App\Services\Policy\Pricing\Strategies;

use App\Services\Policy\Pricing\Contracts\PricingCandidate;
use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingStrategy;

final readonly class FutureExtensionPricingStrategy implements PricingStrategy
{
    public function name(): string
    {
        return 'future_extension';
    }

    public function candidate(PricingContext $context): ?PricingCandidate
    {
        return null;
    }
}
