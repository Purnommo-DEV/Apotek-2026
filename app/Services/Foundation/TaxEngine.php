<?php

namespace App\Services\Foundation;

use App\Enums\TaxClass;
use App\Models\Medicine;
use App\Models\Supplier;

class TaxEngine
{
    public const MODE_INCLUDE = 'include';

    public const MODE_EXCLUDE = 'exclude';

    public const MODE_NONE = 'none';

    public function __construct(private readonly PolicyEngine $policyEngine) {}

    /**
     * @return array{tax_base: float, tax_percent: float, tax_amount: float, line_total: float, tax_mode: string, tax_class: string}
     */
    public function purchaseLine(Medicine $medicine, Supplier $supplier, float $amountAfterDiscount): array
    {
        $taxClass = $this->taxClass($medicine);
        $mode = $this->policyEngine->taxOverrideEnabled() && filled($supplier->default_tax_mode)
            ? (string) $supplier->default_tax_mode
            : $this->policyEngine->purchaseTaxPolicy();

        if (! $this->policyEngine->purchaseTaxEnabled() || ! $supplier->is_pkp || ! $taxClass->isTaxable()) {
            return $this->calculate($amountAfterDiscount, 0, self::MODE_NONE, $taxClass);
        }

        return $this->calculate(
            $amountAfterDiscount,
            $this->policyEngine->defaultPurchaseTaxPercent(),
            $mode,
            $taxClass
        );
    }

    /**
     * @return array{tax_base: float, tax_percent: float, tax_amount: float, line_total: float, tax_mode: string, tax_class: string}
     */
    public function saleLine(Medicine $medicine, float $amountAfterDiscount): array
    {
        $taxClass = $this->taxClass($medicine);

        if (! $this->policyEngine->salesTaxEnabled() || ! $taxClass->isTaxable()) {
            return $this->calculate($amountAfterDiscount, 0, self::MODE_NONE, $taxClass);
        }

        return $this->calculate(
            $amountAfterDiscount,
            $this->policyEngine->defaultSalesTaxPercent(),
            $this->policyEngine->salesTaxPolicy(),
            $taxClass
        );
    }

    public function salesTaxPercentFor(Medicine $medicine): float
    {
        return $this->policyEngine->salesTaxEnabled() && $this->taxClass($medicine)->isTaxable()
            ? $this->policyEngine->defaultSalesTaxPercent()
            : 0.0;
    }

    public function salesTaxModeFor(Medicine $medicine): string
    {
        return $this->policyEngine->salesTaxEnabled() && $this->taxClass($medicine)->isTaxable()
            ? $this->policyEngine->salesTaxPolicy()
            : self::MODE_NONE;
    }

    /**
     * @return array{tax_base: float, tax_percent: float, tax_amount: float, line_total: float, tax_mode: string, tax_class: string}
     */
    public function calculate(float $amountAfterDiscount, float $taxPercent, string $mode, ?TaxClass $taxClass = null): array
    {
        $taxClass ??= TaxClass::Taxable;
        $precision = $this->precision();
        $amountAfterDiscount = round(max($amountAfterDiscount, 0), 2);
        $mode = $this->normalizeMode($mode);
        $taxPercent = $mode === self::MODE_NONE ? 0.0 : round(max($taxPercent, 0), 2);

        if ($taxPercent <= 0 || $mode === self::MODE_NONE) {
            return [
                'tax_base' => $amountAfterDiscount,
                'tax_percent' => 0.0,
                'tax_amount' => 0.0,
                'line_total' => $amountAfterDiscount,
                'tax_mode' => self::MODE_NONE,
                'tax_class' => $taxClass->value,
            ];
        }

        if ($mode === self::MODE_INCLUDE) {
            $rawTaxBase = $amountAfterDiscount / (1 + ($taxPercent / 100));
            $taxAmount = $this->roundTax($amountAfterDiscount - $rawTaxBase);
            $taxBase = round($amountAfterDiscount - $taxAmount, $precision);

            return [
                'tax_base' => $taxBase,
                'tax_percent' => $taxPercent,
                'tax_amount' => $taxAmount,
                'line_total' => $amountAfterDiscount,
                'tax_mode' => self::MODE_INCLUDE,
                'tax_class' => $taxClass->value,
            ];
        }

        $taxAmount = $this->roundTax($amountAfterDiscount * ($taxPercent / 100));

        return [
            'tax_base' => $amountAfterDiscount,
            'tax_percent' => $taxPercent,
            'tax_amount' => $taxAmount,
            'line_total' => round($amountAfterDiscount + $taxAmount, 2),
            'tax_mode' => self::MODE_EXCLUDE,
            'tax_class' => $taxClass->value,
        ];
    }

    /**
     * @return array{discount_amount: float, tax_base: float, tax_percent: float, tax_mode: string, tax_amount: float, line_total: float}
     */
    public function prorateSnapshot(
        float $returnQuantity,
        float $sourceQuantity,
        float $sourceDiscountAmount,
        float $sourceTaxBase,
        float $sourceTaxPercent,
        string $sourceTaxMode,
        float $sourceTaxAmount,
        float $sourceLineTotal
    ): array {
        $ratio = $sourceQuantity > 0 ? $returnQuantity / $sourceQuantity : 0.0;
        $precision = $this->precision();

        return [
            'discount_amount' => round(max($sourceDiscountAmount, 0) * $ratio, 2),
            'tax_base' => round(max($sourceTaxBase, 0) * $ratio, $precision),
            'tax_percent' => round(max($sourceTaxPercent, 0), 2),
            'tax_mode' => $this->normalizeMode($sourceTaxMode),
            'tax_amount' => round(max($sourceTaxAmount, 0) * $ratio, $precision),
            'line_total' => round(max($sourceLineTotal, 0) * $ratio, 2),
        ];
    }

    private function taxClass(Medicine $medicine): TaxClass
    {
        $taxClass = $medicine->tax_class;

        if ($taxClass instanceof TaxClass) {
            return $taxClass;
        }

        if (is_string($taxClass) && TaxClass::tryFrom($taxClass) !== null) {
            return TaxClass::from($taxClass);
        }

        return TaxClass::Taxable;
    }

    private function normalizeMode(string $mode): string
    {
        return in_array($mode, [self::MODE_INCLUDE, self::MODE_EXCLUDE, self::MODE_NONE], true)
            ? $mode
            : self::MODE_EXCLUDE;
    }

    private function roundTax(float $amount): float
    {
        $precision = $this->precision();
        $factor = 10 ** $precision;

        return match ($this->policyEngine->taxRoundingMethod()) {
            'floor' => floor($amount * $factor) / $factor,
            'ceil' => ceil($amount * $factor) / $factor,
            default => round($amount, $precision),
        };
    }

    private function precision(): int
    {
        return $this->policyEngine->taxDecimalPrecision();
    }
}
