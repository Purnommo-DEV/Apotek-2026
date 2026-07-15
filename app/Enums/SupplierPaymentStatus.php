<?php

namespace App\Enums;

enum SupplierPaymentStatus: string
{
    case Draft = 'draft';
    case Verified = 'verified';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Verified => 'Diverifikasi',
            self::PartiallyPaid => 'Dibayar Sebagian',
            self::Paid => 'Lunas',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Verified => 'blue',
            self::PartiallyPaid => 'orange',
            self::Paid => 'emerald',
            self::Cancelled => 'rose',
        };
    }

    public function isSettled(): bool
    {
        return in_array($this, [self::PartiallyPaid, self::Paid], true);
    }
}
