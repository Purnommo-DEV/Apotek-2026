<?php

namespace App\Enums;

enum PatientQueueStatus: string
{
    case Waiting = 'waiting';
    case Called = 'called';
    case Serving = 'serving';
    case Finished = 'finished';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Menunggu',
            self::Called => 'Dipanggil',
            self::Serving => 'Dilayani',
            self::Finished => 'Selesai',
            self::Skipped => 'Dilewati',
            self::Cancelled => 'Dibatalkan',
        };
    }
}
