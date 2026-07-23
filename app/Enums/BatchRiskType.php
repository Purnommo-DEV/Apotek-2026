<?php

namespace App\Enums;

enum BatchRiskType: string
{
    case NearExpired = 'NEAR_EXPIRED_RISK';
    case Supplier = 'SUPPLIER_RISK';
    case Damage = 'DAMAGE_RISK';
    case Return = 'RETURN_RISK';
    case SlowMoving = 'SLOW_MOVING_RISK';
    case FastMoving = 'FAST_MOVING_RISK';
    case Overstock = 'OVERSTOCK_RISK';
    case Understock = 'UNDERSTOCK_RISK';
}
