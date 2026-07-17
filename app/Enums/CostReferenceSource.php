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
            self::PurchaseHistory => 'Riwayat Pembelian',
            self::OpeningStock => 'Saldo Awal Stok',
            self::Manual => 'Input Manual',
            self::None => 'Belum Ada',
        };
    }
}
