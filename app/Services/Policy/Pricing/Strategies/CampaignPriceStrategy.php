<?php

namespace App\Services\Policy\Pricing\Strategies;

final readonly class CampaignPriceStrategy extends ConfiguredContextPricingStrategy
{
    public function name(): string
    {
        return 'campaign';
    }

    protected function reasonCode(): string
    {
        return 'PRICING.CAMPAIGN_APPLIED';
    }
}
