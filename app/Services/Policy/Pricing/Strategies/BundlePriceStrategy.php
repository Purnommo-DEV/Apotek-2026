<?php

namespace App\Services\Policy\Pricing\Strategies;

final readonly class BundlePriceStrategy extends ConfiguredContextPricingStrategy
{
    public function name(): string
    {
        return 'bundle';
    }

    protected function reasonCode(): string
    {
        return 'PRICING.BUNDLE_APPLIED';
    }
}
