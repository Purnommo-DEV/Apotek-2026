<?php

namespace App\Enums;

enum LoyaltyPointTransactionType: string
{
    case Earn = 'earn';
    case Redeem = 'redeem';
    case Adjustment = 'adjustment';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Earn => 'Perolehan',
            self::Redeem => 'Penukaran',
            self::Adjustment => 'Penyesuaian',
            self::Expired => 'Kadaluarsa',
        };
    }

    public function isDebit(): bool
    {
        return in_array($this, [self::Redeem, self::Expired], true);
    }
}
