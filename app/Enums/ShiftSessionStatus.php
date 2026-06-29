<?php

namespace App\Enums;

enum ShiftSessionStatus: string
{
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aktif',
            self::Closed => 'Tutup',
        };
    }
}
