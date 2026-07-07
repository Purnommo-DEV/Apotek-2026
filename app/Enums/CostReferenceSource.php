<?php

namespace App\Enums;

enum CostReferenceSource: string
{
    case PurchaseHistory = 'purchase_history';
    case OpeningStock = 'opening_stock';
    case Manual = 'manual';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::PurchaseHistory => 'Purchase History',
            self::OpeningStock => 'Opening Stock',
            self::Manual => 'Manual',
            self::None => 'Belum Ada',
        };
    }
}
