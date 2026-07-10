<?php

namespace App\Enums;

enum SupplierReturnReason: string
{
    case Damaged = 'damaged';
    case Expired = 'expired';
    case NearExpired = 'near_expired';
    case WrongProduct = 'wrong_product';
    case WrongQuantity = 'wrong_quantity';
    case PackagingDamaged = 'packaging_damaged';
    case ManufacturerRecall = 'manufacturer_recall';
    case ProductionDefect = 'production_defect';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Damaged => 'Barang Rusak',
            self::Expired => 'Barang Expired',
            self::NearExpired => 'Near Expired',
            self::WrongProduct => 'Salah Produk',
            self::WrongQuantity => 'Salah Qty',
            self::PackagingDamaged => 'Kemasan Rusak',
            self::ManufacturerRecall => 'Recall Pabrik',
            self::ProductionDefect => 'Cacat Produksi',
            self::Other => 'Lainnya',
        };
    }
}
