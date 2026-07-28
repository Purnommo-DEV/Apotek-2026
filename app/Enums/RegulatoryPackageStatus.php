<?php

namespace App\Enums;

enum RegulatoryPackageStatus: string
{
    case Planned = 'planned';
    case Generated = 'generated';
    case Issued = 'issued';
    case Archived = 'archived';
    case Superseded = 'superseded';
    case Cancelled = 'cancelled';

    public function locksContent(): bool
    {
        return in_array($this, [
            self::Generated,
            self::Issued,
            self::Archived,
            self::Superseded,
            self::Cancelled,
        ], true);
    }
}
