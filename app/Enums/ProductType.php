<?php

namespace App\Enums;

enum ProductType: string
{
    case Medicine = 'medicine';
    case MedicalDevice = 'medical_device';
    case Bmhp = 'bmhp';
    case Vitamin = 'vitamin';
    case Herbal = 'herbal';
    case Supplement = 'supplement';
    case Cosmetic = 'cosmetic';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Medicine => 'Obat',
            self::MedicalDevice => 'Alat Kesehatan',
            self::Bmhp => 'BMHP',
            self::Vitamin => 'Vitamin',
            self::Herbal => 'Herbal',
            self::Supplement => 'Suplemen',
            self::Cosmetic => 'Kosmetik',
            self::Other => 'Produk Lainnya',
        };
    }
}
