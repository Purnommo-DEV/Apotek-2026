<?php

namespace App\Enums;

enum FinancialRecordStatus: string
{
    case Posted = 'posted';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Posted => 'Tercatat',
            self::Voided => 'Dibatalkan',
        };
    }
}
