<?php

namespace App\Services\Policy\Pricing\Strategies;

final readonly class ClearancePriceStrategy extends ConfiguredContextPricingStrategy
{
    public function name(): string
    {
        return 'clearance';
    }

    protected function reasonCode(): string
    {
        return 'PRICING.CLEARANCE_APPLIED';
    }
}
