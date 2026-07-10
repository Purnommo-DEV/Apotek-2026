<?php

namespace App\Enums;

enum DocumentRegistryStatus: string
{
    case Generated = 'generated';
    case Published = 'published';
    case Archived = 'archived';
    case Superseded = 'superseded';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Generated => 'Generated',
            self::Published => 'Published',
            self::Archived => 'Archived',
            self::Superseded => 'Superseded',
            self::Voided => 'Voided',
        };
    }
}
