<?php

namespace App\Enums;

enum AttendanceRequestType: string
{
    case Leave = 'leave';
    case Permit = 'permit';
    case Overtime = 'overtime';

    public function label(): string
    {
        return match ($this) {
            self::Leave => 'Cuti',
            self::Permit => 'Izin',
            self::Overtime => 'Lembur',
        };
    }
}
