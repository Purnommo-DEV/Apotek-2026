<?php

namespace App\Enums;

enum SimulationScenarioType: string
{
    case NearExpiredDiscount = 'near_expired_discount';
    case PricingPolicy = 'pricing_policy';
    case MarginPolicy = 'margin_policy';
    case ApprovalThreshold = 'approval_threshold';
    case PromotionPolicy = 'promotion_policy';
    case MemberPolicy = 'member_policy';
    case SupplierAgreement = 'supplier_agreement';
    case SafetyStock = 'safety_stock';
    case ReorderPoint = 'reorder_point';
    case FefoPolicy = 'fefo_policy';
    case WarehousePolicy = 'warehouse_policy';
    case BatchHealth = 'batch_health';
    case Composite = 'composite';
}
