<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Initial = 'initial';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
    case Correction = 'correction';
    case Opname = 'opname';
    case Purchase = 'purchase';
    case Sale = 'sale';
    case SaleVoid = 'sale_void';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Saldo Awal',
            self::AdjustmentIn => 'Penyesuaian Masuk',
            self::AdjustmentOut => 'Penyesuaian Keluar',
            self::Correction => 'Koreksi Saldo',
            self::Opname => 'Stock Opname',
            self::Purchase => 'Pembelian',
            self::Sale => 'Penjualan',
            self::SaleVoid => 'Void Penjualan',
            self::TransferIn => 'Transfer Masuk',
            self::TransferOut => 'Transfer Keluar',
        };
    }
}
