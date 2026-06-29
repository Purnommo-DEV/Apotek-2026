<?php

namespace App\Enums;

enum SaleStatus: string
{
    case Paid = 'paid';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Lunas',
            self::Voided => 'Dibatalkan',
        };
    }
}
