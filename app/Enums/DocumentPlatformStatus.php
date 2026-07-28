<?php

namespace App\Enums;

enum DocumentPlatformStatus: string
{
    case Draft = 'draft';
    case Previewed = 'previewed';
    case Generated = 'generated';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Issued = 'issued';
    case Archived = 'archived';
    case Superseded = 'superseded';
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Archived,
            self::Superseded,
            self::Cancelled,
        ], true);
    }

    public function locksContent(): bool
    {
        return in_array($this, [
            self::Generated,
            self::InReview,
            self::Approved,
            self::Issued,
            self::Archived,
            self::Superseded,
            self::Cancelled,
        ], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draf',
            self::Previewed => 'Pratinjau',
            self::Generated => 'Dibuat',
            self::InReview => 'Menunggu Review',
            self::Approved => 'Disetujui',
            self::Issued => 'Diterbitkan',
            self::Archived => 'Diarsipkan',
            self::Superseded => 'Digantikan',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
