<?php

namespace App\Enums;

enum AttendanceRecordStatus: string
{
    case CheckedIn = 'checked_in';
    case OnBreak = 'on_break';
    case CheckedOut = 'checked_out';

    public function label(): string
    {
        return match ($this) {
            self::CheckedIn => 'Check In',
            self::OnBreak => 'Break',
            self::CheckedOut => 'Check Out',
        };
    }
}
