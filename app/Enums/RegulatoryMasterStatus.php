<?php

namespace App\Enums;

enum RegulatoryMasterStatus: string
{
    case Draft = 'draft';
    case UnderReview = 'under_review';
    case Active = 'active';
    case Suspended = 'suspended';
    case Retired = 'retired';

    public function isUsable(): bool
    {
        return $this === self::Active;
    }
}
