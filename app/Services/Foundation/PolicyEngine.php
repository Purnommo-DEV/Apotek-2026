<?php

namespace App\Services\Foundation;

use App\Services\System\SystemSettingService;

class PolicyEngine
{
    /**
     * @var array<string, mixed>|null
     */
    private ?array $settings = null;

    public function __construct(private readonly SystemSettingService $systemSettingService) {}

    public function stockMinusPolicy(): string
    {
        return $this->string('stock_minus_policy', 'approval', ['deny', 'approval', 'allow']);
    }

    public function prescriptionPolicy(): string
    {
        return $this->string('prescription_policy', 'approval', ['reject', 'warning', 'approval']);
    }

    public function pricingPolicy(): string
    {
        return $this->string('selling_price_policy', 'recommendation', ['manual', 'recommendation', 'automatic']);
    }

    public function purchaseTaxPolicy(): string
    {
        return $this->string('default_purchase_tax_policy', 'exclude', ['include', 'exclude', 'none']);
    }

    public function salesTaxPolicy(): string
    {
        return $this->string('default_sales_tax_policy', $this->string('tax_calculation', 'exclude', ['include', 'exclude']), ['include', 'exclude', 'none']);
    }

    public function purchaseTaxEnabled(): bool
    {
        return $this->bool('enable_purchase_tax', true);
    }

    public function salesTaxEnabled(): bool
    {
        return $this->bool('enable_sales_tax', true);
    }

    public function taxOverrideEnabled(): bool
    {
        return $this->bool('enable_tax_override', true);
    }

    public function defaultTaxRate(): float
    {
        return $this->number('default_tax_rate', $this->number('default_ppn', 11));
    }

    public function defaultPpnPercent(): float
    {
        return $this->defaultTaxRate();
    }

    public function defaultPurchaseTaxPercent(): float
    {
        return $this->defaultTaxRate();
    }

    public function defaultSalesTaxPercent(): float
    {
        return $this->defaultTaxRate();
    }

    public function defaultSupplierIsPkp(): bool
    {
        return $this->bool('default_supplier_is_pkp', false);
    }

    public function taxRoundingMethod(): string
    {
        return $this->string('tax_rounding_method', 'round', ['round', 'floor', 'ceil']);
    }

    public function taxDecimalPrecision(): int
    {
        return (int) $this->string('tax_decimal_precision', '2', ['0', '2', '4']);
    }

    public function defaultMarkupType(): string
    {
        return $this->string('default_markup_type', 'percent', ['percent', 'nominal']);
    }

    public function defaultMarkupValue(): float
    {
        return $this->number('default_markup_value', 25);
    }

    public function defaultMarginForClassification(?string $classification): float
    {
        $classification = $classification !== null && $classification !== '' ? $classification : 'produk_lainnya';
        $key = 'default_margin_'.$classification;
        $configured = $this->settings()[$key] ?? null;

        if ($configured !== null && $configured !== '') {
            return (float) $configured;
        }

        return (float) config('pharmacy.default_margin_by_classification.'.$classification, $this->defaultMarkupValue());
    }

    public function roundingPolicy(): string
    {
        return $this->string('price_rounding_policy', 'nearest_100', ['none', 'nearest_50', 'nearest_100', 'nearest_500', 'nearest_1000']);
    }

    public function roundingMethod(): string
    {
        return $this->string('price_rounding_method', 'math', ['up', 'down', 'math']);
    }

    public function transactionRoundingPolicy(): string
    {
        return $this->string('transaction_rounding', 'nearest_100', ['none', 'nearest_100', 'nearest_500', 'nearest_1000']);
    }

    public function supplierReturnPolicyWarningEnabled(): bool
    {
        return $this->bool('supplier_return_policy_warning_enabled', true);
    }

    public function customerReturnSameDayOnly(): bool
    {
        return $this->bool('customer_return_same_day_only', true);
    }

    public function customerReturnWindowDays(): int
    {
        if ($this->customerReturnSameDayOnly()) {
            return 1;
        }

        return max((int) $this->number('customer_return_window_days', 1), 1);
    }

    /**
     * @return array<string, bool>
     */
    public function customerReturnRequiredChecklist(): array
    {
        return [
            'invoice' => $this->bool('customer_return_requires_invoice', true),
            'receipt' => $this->bool('customer_return_requires_receipt', true),
            'packaging' => $this->bool('customer_return_requires_packaging', true),
            'seal' => $this->bool('customer_return_requires_seal', true),
            'box' => $this->bool('customer_return_requires_box', true),
            'accessories' => $this->bool('customer_return_requires_accessories', true),
        ];
    }

    public function customerReturnRequiresPharmacist(): bool
    {
        return $this->bool('customer_return_requires_pharmacist', true);
    }

    public function customerReturnRequiresOwner(): bool
    {
        return $this->bool('customer_return_requires_owner', true);
    }

    public function customerReturnOwnerThreshold(): float
    {
        return max($this->number('customer_return_owner_threshold', 1000000), 0);
    }

    public function creditNoteValidityDays(): int
    {
        return max((int) $this->number('credit_note_validity_days', 365), 0);
    }

    /**
     * @return list<int>
     */
    public function creditNoteReminderDays(): array
    {
        $raw = $this->string('credit_note_reminder_days', '90,60,30,7');

        return collect(explode(',', $raw))
            ->map(fn (string $value): int => (int) trim($value))
            ->filter(fn (int $value): bool => $value > 0)
            ->unique()
            ->sortDesc()
            ->values()
            ->all() ?: [90, 60, 30, 7];
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->settings()[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function number(string $key, float $default = 0): float
    {
        $value = $this->settings()[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return (float) $value;
    }

    /**
     * @param  list<string>  $allowed
     */
    public function string(string $key, string $default, array $allowed = []): string
    {
        $value = (string) ($this->settings()[$key] ?? $default);

        if ($allowed !== [] && ! in_array($value, $allowed, true)) {
            return $default;
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        if ($this->settings === null) {
            $this->settings = $this->systemSettingService->values();
        }

        return $this->settings;
    }
}
