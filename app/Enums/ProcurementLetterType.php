<?php

namespace App\Enums;

enum ProcurementLetterType: string
{
    case Regular = 'regular';
    case Precursor = 'precursor';
    case MedicalDevice = 'alkes';
    case Bmhp = 'bmhp';

    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Obat Reguler',
            self::Precursor => 'Obat Tertentu / Prekursor',
            self::MedicalDevice => 'Alkes',
            self::Bmhp => 'BMHP',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Regular => 'REGULER',
            self::Precursor => 'PREKURSOR',
            self::MedicalDevice => 'ALKES',
            self::Bmhp => 'BMHP',
        };
    }

    public function badgeTone(): string
    {
        return match ($this) {
            self::Regular => 'blue',
            self::Precursor => 'violet',
            self::MedicalDevice => 'cyan',
            self::Bmhp => 'emerald',
        };
    }

    public function documentTypeCode(): string
    {
        return match ($this) {
            self::Regular => 'REGULAR_DRUG_ORDER',
            self::Precursor => 'PRECURSOR_ORDER',
            self::MedicalDevice => 'MEDICAL_DEVICE_ORDER',
            self::Bmhp => 'BMHP_ORDER',
        };
    }

    public function templateScopeCode(): string
    {
        return match ($this) {
            self::Regular => 'regular_drug',
            self::Precursor => 'precursor',
            self::MedicalDevice, self::Bmhp => 'medical_device',
        };
    }

    /** @return array<int, ProductType> */
    public function expectedProductTypes(): array
    {
        return match ($this) {
            self::Regular, self::Precursor => [
                ProductType::Medicine,
                ProductType::Vitamin,
                ProductType::Herbal,
                ProductType::Supplement,
            ],
            self::MedicalDevice => [ProductType::MedicalDevice],
            self::Bmhp => [ProductType::Bmhp],
        };
    }

    public function accepts(ProductType $productType): bool
    {
        return in_array($productType, $this->expectedProductTypes(), true);
    }
}
