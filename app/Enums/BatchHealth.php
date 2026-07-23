<?php

namespace App\Enums;

enum BatchHealth: string
{
    case Healthy = 'HEALTHY';
    case NearExpired = 'NEAR_EXPIRED';
    case Expired = 'EXPIRED';
    case Reserved = 'RESERVED';
    case Blocked = 'BLOCKED';
    case Quarantine = 'QUARANTINE';
    case Damaged = 'DAMAGED';
    case Returned = 'RETURNED';
    case Destroyed = 'DESTROYED';

    public function label(): string
    {
        return match ($this) {
            self::Healthy => 'Sehat',
            self::NearExpired => 'Mendekati Kedaluwarsa',
            self::Expired => 'Kedaluwarsa',
            self::Reserved => 'Direservasi',
            self::Blocked => 'Diblokir',
            self::Quarantine => 'Karantina',
            self::Damaged => 'Rusak',
            self::Returned => 'Retur',
            self::Destroyed => 'Dimusnahkan',
        };
    }
}
