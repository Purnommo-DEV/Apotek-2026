<?php

namespace App\Enums;

enum MedicalRecordAttachmentCategory: string
{
    case Laboratory = 'laboratory';
    case Radiology = 'radiology';
    case Consent = 'consent';
    case Referral = 'referral';
    case Photo = 'photo';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Laboratory => 'Laboratorium',
            self::Radiology => 'Radiologi',
            self::Consent => 'Persetujuan',
            self::Referral => 'Rujukan',
            self::Photo => 'Foto Klinis',
            self::Other => 'Lainnya',
        };
    }
}
