<?php

namespace App\Enums;

enum PatientGender: string
{
    case Male = 'male';
    case Female = 'female';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'Laki-laki',
            self::Female => 'Perempuan',
            self::Other => 'Lainnya',
        };
    }
}
