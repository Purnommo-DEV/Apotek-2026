<?php

namespace App\Enums;

enum OpeningStockSource: string
{
    case OpeningBalance = 'opening_balance';
    case SystemMigration = 'system_migration';
    case InitialStock = 'initial_stock';
    case InitialStockOpname = 'initial_stock_opname';
    case NoDocument = 'no_document';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::OpeningBalance => 'Opening Balance',
            self::SystemMigration => 'Migrasi Sistem',
            self::InitialStock => 'Stock Awal',
            self::InitialStockOpname => 'Stock Opname Awal',
            self::NoDocument => 'Tanpa Dokumen',
            self::Other => 'Lainnya',
        };
    }
}
