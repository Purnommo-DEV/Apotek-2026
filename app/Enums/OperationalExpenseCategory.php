<?php

namespace App\Enums;

enum OperationalExpenseCategory: string
{
    case Electricity = 'electricity';
    case Water = 'water';
    case Internet = 'internet';
    case Salary = 'salary';
    case Stationery = 'stationery';
    case Cleaning = 'cleaning';
    case Transportation = 'transportation';
    case Administration = 'administration';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Electricity => 'Listrik',
            self::Water => 'Air',
            self::Internet => 'Internet',
            self::Salary => 'Gaji',
            self::Stationery => 'ATK',
            self::Cleaning => 'Kebersihan',
            self::Transportation => 'Transportasi',
            self::Administration => 'Biaya Administrasi',
            self::Other => 'Biaya Operasional Lainnya',
        };
    }
}
