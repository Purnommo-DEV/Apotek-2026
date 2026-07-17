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
            self::Expired => 'Barang Kedaluwarsa',
            self::NearExpired => 'Mendekati Kedaluwarsa',
            self::WrongProduct => 'Salah Produk',
            self::WrongQuantity => 'Jumlah Tidak Sesuai',
            self::PackagingDamaged => 'Kemasan Rusak',
            self::ManufacturerRecall => 'Penarikan Pabrik',
            self::ProductionDefect => 'Cacat Produksi',
            self::Other => 'Lainnya',
        };
    }
}
