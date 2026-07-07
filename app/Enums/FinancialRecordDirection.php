<?php

namespace App\Enums;

enum FinancialRecordDirection: string
{
    case Income = 'income';
    case Expense = 'expense';
    case Payable = 'payable';
    case Receivable = 'receivable';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::Income => 'Pemasukan',
            self::Expense => 'Pengeluaran',
            self::Payable => 'Hutang',
            self::Receivable => 'Piutang',
            self::Reversal => 'Pembalik Transaksi',
        };
    }
}
