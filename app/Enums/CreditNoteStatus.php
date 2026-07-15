<?php

namespace App\Enums;

enum CreditNoteStatus: string
{
    case Active = 'active';
    case Partial = 'partial';
    case Used = 'used';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Aktif',
            self::Partial => 'Terpakai Sebagian',
            self::Used => 'Terpakai',
            self::Expired => 'Kedaluwarsa',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function isUsable(): bool
    {
        return in_array($this, [self::Active, self::Partial], true);
    }
}
