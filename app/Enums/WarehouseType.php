<?php

namespace App\Enums;

enum WarehouseType: string
{
    case Central = 'central';
    case Branch = 'branch';

    public function label(): string
    {
        return match ($this) {
            self::Central => 'Gudang Pusat',
            self::Branch => 'Gudang Cabang',
        };
    }
}
