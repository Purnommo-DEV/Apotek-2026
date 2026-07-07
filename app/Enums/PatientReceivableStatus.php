<?php

namespace App\Enums;

enum PatientReceivableStatus: string
{
    case Unpaid = 'unpaid';
    case Installment = 'installment';
    case Paid = 'paid';
    case Overdue = 'overdue';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Belum Dibayar',
            self::Installment => 'Cicilan',
            self::Paid => 'Lunas',
            self::Overdue => 'Jatuh Tempo',
        };
    }
}
