<?php

namespace App\Enums;

enum SalePaymentMethod: string
{
    case Cash = 'cash';
    case Qris = 'qris';
    case Transfer = 'transfer';
    case DebitCard = 'debit_card';
    case CreditCard = 'credit_card';
    case EWallet = 'e_wallet';
    case Credit = 'credit';
    case Mixed = 'mixed';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Tunai',
            self::Qris => 'QRIS',
            self::Transfer => 'Transfer',
            self::DebitCard => 'Kartu Debit',
            self::CreditCard => 'Kartu Kredit',
            self::EWallet => 'E-Wallet',
            self::Credit => 'Kredit Pasien',
            self::Mixed => 'Campuran',
        };
    }
}
