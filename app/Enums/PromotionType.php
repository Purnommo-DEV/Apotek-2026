<?php

namespace App\Enums;

enum PromotionType: string
{
    case Percent = 'percent';
    case Nominal = 'nominal';
    case BuyXGetY = 'buy_x_get_y';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Diskon Persen',
            self::Nominal => 'Diskon Nominal',
            self::BuyXGetY => 'Buy X Get Y',
        };
    }
}
