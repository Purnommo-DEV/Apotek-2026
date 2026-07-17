<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Initial = 'initial';
    case OpeningStock = 'opening_stock';
    case AdjustmentIn = 'adjustment_in';
    case AdjustmentOut = 'adjustment_out';
    case Correction = 'correction';
    case Opname = 'opname';
    case Purchase = 'purchase';
    case PurchaseReturn = 'purchase_return';
    case Sale = 'sale';
    case SaleReturn = 'sale_return';
    case SaleVoid = 'sale_void';
    case TransferIn = 'transfer_in';
    case TransferOut = 'transfer_out';

    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Saldo Awal',
            self::OpeningStock => 'Saldo Awal Stok',
            self::AdjustmentIn => 'Penyesuaian Masuk',
            self::AdjustmentOut => 'Penyesuaian Keluar',
            self::Correction => 'Koreksi Saldo',
            self::Opname => 'Stok Opname',
            self::Purchase => 'Pembelian',
            self::PurchaseReturn => 'Retur Pembelian',
            self::Sale => 'Penjualan',
            self::SaleReturn => 'Retur Penjualan',
            self::SaleVoid => 'Pembatalan Penjualan',
            self::TransferIn => 'Transfer Masuk',
            self::TransferOut => 'Transfer Keluar',
        };
    }
}
