<?php

namespace App\Enums;

enum CreditNoteLedgerType: string
{
    case Registration = 'registration';
    case Usage = 'usage';
    case Adjustment = 'adjustment';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case OpeningBalance = 'opening_balance';

    public function label(): string
    {
        return match ($this) {
            self::Registration => 'Registrasi',
            self::Usage => 'Pemakaian',
            self::Adjustment => 'Penyesuaian',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
            self::OpeningBalance => 'Saldo Awal',
        };
    }
}
