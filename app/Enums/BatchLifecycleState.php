<?php

namespace App\Enums;

enum BatchLifecycleState: string
{
    case Created = 'CREATED';
    case Ordered = 'ORDERED';
    case Received = 'RECEIVED';
    case QualityCheck = 'QUALITY_CHECK';
    case Available = 'AVAILABLE';
    case Reserved = 'RESERVED';
    case Allocated = 'ALLOCATED';
    case Picked = 'PICKED';
    case Sold = 'SOLD';
    case CustomerReturn = 'CUSTOMER_RETURN';
    case SupplierReturn = 'SUPPLIER_RETURN';
    case Quarantine = 'QUARANTINE';
    case Damaged = 'DAMAGED';
    case NearExpired = 'NEAR_EXPIRED';
    case Expired = 'EXPIRED';
    case Destroyed = 'DESTROYED';
    case Archived = 'ARCHIVED';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Dibuat',
            self::Ordered => 'Dipesan',
            self::Received => 'Diterima',
            self::QualityCheck => 'Pemeriksaan Kualitas',
            self::Available => 'Tersedia',
            self::Reserved => 'Direservasi',
            self::Allocated => 'Dialokasikan',
            self::Picked => 'Diambil',
            self::Sold => 'Terjual',
            self::CustomerReturn => 'Retur Pelanggan',
            self::SupplierReturn => 'Retur Supplier',
            self::Quarantine => 'Karantina',
            self::Damaged => 'Rusak',
            self::NearExpired => 'Mendekati Kedaluwarsa',
            self::Expired => 'Kedaluwarsa',
            self::Destroyed => 'Dimusnahkan',
            self::Archived => 'Diarsipkan',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Destroyed, self::Archived], true);
    }
}
