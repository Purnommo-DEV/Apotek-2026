<?php

namespace App\Enums;

enum ReturnOrderType: string
{
    case Sale = 'sale';
    case Purchase = 'purchase';

    public function label(): string
    {
        return match ($this) {
            self::Sale => 'Retur Penjualan',
            self::Purchase => 'Retur Pembelian',
        };
    }
}
