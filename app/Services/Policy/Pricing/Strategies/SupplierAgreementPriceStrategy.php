<?php

namespace App\Services\Policy\Pricing\Strategies;

final readonly class SupplierAgreementPriceStrategy extends ConfiguredContextPricingStrategy
{
    public function name(): string
    {
        return 'supplier_agreement';
    }

    protected function reasonCode(): string
    {
        return 'PRICING.SUPPLIER_AGREEMENT_APPLIED';
    }
}
