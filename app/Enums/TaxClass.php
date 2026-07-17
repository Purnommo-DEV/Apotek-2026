<?php

namespace App\Enums;

enum TaxClass: string
{
    case Taxable = 'taxable';
    case NonTaxable = 'non_taxable';
    case TaxExempt = 'tax_exempt';

    public function label(): string
    {
        return match ($this) {
            self::Taxable => 'Kena Pajak',
            self::NonTaxable => 'Tidak Kena Pajak',
            self::TaxExempt => 'Bebas Pajak',
        };
    }

    public function isTaxable(): bool
    {
        return $this === self::Taxable;
    }
}
