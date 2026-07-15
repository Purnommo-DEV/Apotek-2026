<?php

namespace App\Enums;

enum SupplierInvoiceStatus: string
{
    case Draft = 'draft';
    case Registered = 'registered';
    case Verified = 'verified';
    case AwaitingPayment = 'awaiting_payment';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Registered => 'Diregistrasi',
            self::Verified => 'Diverifikasi',
            self::AwaitingPayment => 'Menunggu Pembayaran',
            self::PartiallyPaid => 'Sebagian Dibayar',
            self::Paid => 'Lunas',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Registered => 'blue',
            self::Verified => 'teal',
            self::AwaitingPayment => 'amber',
            self::PartiallyPaid => 'orange',
            self::Paid => 'emerald',
            self::Cancelled => 'rose',
        };
    }
}
