<?php

namespace App\Services\Policy\Adapters;

use App\Services\Policy\Contracts\ReadOnlyPolicyAdapter;
use App\Services\Policy\Support\ReadOnlyPolicyEngine;

final readonly class SystemSettingPolicyAdapter implements ReadOnlyPolicyAdapter
{
    public function __construct(private ReadOnlyPolicyEngine $policyEngine) {}

    public function name(): string
    {
        return 'system_setting';
    }

    /**
     * @return array<string, mixed>
     */
    public function compatibilityPolicy(): array
    {
        return [
            'stock_minus_policy' => $this->policyEngine->stockMinusPolicy(),
            'prescription_policy' => $this->policyEngine->prescriptionPolicy(),
            'pricing_policy' => $this->policyEngine->pricingPolicy(),
            'purchase_tax_policy' => $this->policyEngine->purchaseTaxPolicy(),
            'sales_tax_policy' => $this->policyEngine->salesTaxPolicy(),
            'purchase_tax_enabled' => $this->policyEngine->purchaseTaxEnabled(),
            'sales_tax_enabled' => $this->policyEngine->salesTaxEnabled(),
            'tax_override_enabled' => $this->policyEngine->taxOverrideEnabled(),
            'tax_rate' => $this->policyEngine->defaultTaxRate(),
            'tax_rounding_method' => $this->policyEngine->taxRoundingMethod(),
            'tax_decimal_precision' => $this->policyEngine->taxDecimalPrecision(),
            'rounding_policy' => $this->policyEngine->roundingPolicy(),
            'rounding_method' => $this->policyEngine->roundingMethod(),
            'transaction_rounding_policy' => $this->policyEngine->transactionRoundingPolicy(),
            'sales_discount_enabled' => $this->policyEngine->bool('enable_sales_discount', true),
            'reserved_stock_enabled' => $this->policyEngine->bool('enable_reserved_stock', true),
        ];
    }

    public function roundTransactionTotal(float $amount): float
    {
        $policy = $this->policyEngine->transactionRoundingPolicy();
        if ($policy === 'none') {
            return round($amount, 2);
        }

        $block = (float) str_replace('nearest_', '', $policy);

        return $block > 0
            ? round(round($amount / $block) * $block, 2)
            : round($amount, 2);
    }
}
