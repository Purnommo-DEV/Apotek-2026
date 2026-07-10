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
            self::Registration => 'Registration',
            self::Usage => 'Usage',
            self::Adjustment => 'Adjustment',
            self::Expired => 'Expired',
            self::Cancelled => 'Cancelled',
            self::OpeningBalance => 'Opening Balance',
        };
    }
}
