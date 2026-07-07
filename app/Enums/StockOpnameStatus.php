<?php

namespace App\Enums;

enum StockOpnameStatus: string
{
    case PendingApproval = 'pending_approval';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::PendingApproval => 'Menunggu Approval',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
