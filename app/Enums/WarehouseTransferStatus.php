<?php

namespace App\Enums;

enum WarehouseTransferStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Shipped = 'shipped';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Diminta',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Shipped => 'Dikirim',
            self::Received => 'Diterima',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
