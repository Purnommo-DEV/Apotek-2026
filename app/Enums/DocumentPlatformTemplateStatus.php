<?php

namespace App\Enums;

enum DocumentPlatformTemplateStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Active = 'active';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::InReview => 'Menunggu Review',
            self::Approved => 'Disetujui',
            self::Active => 'Aktif',
            self::Retired => 'Tidak Aktif',
        };
    }
}
