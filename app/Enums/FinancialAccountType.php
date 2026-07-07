<?php

namespace App\Enums;

enum FinancialAccountType: string
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Receivable = 'receivable';
    case Payable = 'payable';
    case Mixed = 'mixed';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Kas',
            self::Bank => 'Bank',
            self::Receivable => 'Piutang',
            self::Payable => 'Hutang',
            self::Mixed => 'Campuran',
            self::None => 'Tidak Ada',
        };
    }
}
