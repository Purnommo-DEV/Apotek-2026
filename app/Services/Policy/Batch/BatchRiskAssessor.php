<?php

namespace App\Services\Policy\Batch;

use App\Enums\BatchHealth;
use App\Enums\BatchRiskType;
use App\Services\Policy\Batch\Contracts\BatchRisk;

final class BatchRiskAssessor
{
    /**
     * @param  array<string, mixed>  $facts
     * @return list<BatchRisk>
     */
    public function assess(array $facts, BatchHealth $health): array
    {
        $current = round((float) ($facts['current_quantity'] ?? 0), 2);
        $initial = round((float) ($facts['initial_quantity'] ?? 0), 2);
        $sold = round((float) ($facts['sold_quantity'] ?? 0), 2);
        $returned = round((float) ($facts['returned_quantity'] ?? 0), 2);
        $destroyed = round((float) ($facts['destroyed_quantity'] ?? 0), 2);
        $minimum = round((float) ($facts['minimum_stock'] ?? 0), 2);
        $maximum = round((float) ($facts['maximum_stock'] ?? 0), 2);
        $daysInStock = max((int) ($facts['days_in_stock'] ?? 0), 0);

        return [
            new BatchRisk(
                BatchRiskType::NearExpired,
                in_array($health, [BatchHealth::NearExpired, BatchHealth::Expired], true),
                $health === BatchHealth::Expired ? 'critical' : 'high',
                ['health' => $health->value, 'expired_at' => $facts['expired_at'] ?? null]
            ),
            new BatchRisk(
                BatchRiskType::Supplier,
                ! (bool) ($facts['supplier_active'] ?? true),
                'high',
                ['supplier_id' => $facts['supplier_id'] ?? null, 'supplier_active' => $facts['supplier_active'] ?? null]
            ),
            new BatchRisk(
                BatchRiskType::Damage,
                (bool) ($facts['damaged'] ?? false) || $destroyed > 0,
                $destroyed > 0 ? 'critical' : 'high',
                ['damaged' => (bool) ($facts['damaged'] ?? false), 'destroyed_quantity' => $destroyed]
            ),
            new BatchRisk(
                BatchRiskType::Return,
                $returned > 0,
                'medium',
                ['returned_quantity' => $returned, 'initial_quantity' => $initial]
            ),
            new BatchRisk(
                BatchRiskType::SlowMoving,
                $current > 0 && $sold <= 0 && $daysInStock > 0,
                'low',
                ['days_in_stock' => $daysInStock, 'sold_quantity' => $sold, 'current_quantity' => $current]
            ),
            new BatchRisk(
                BatchRiskType::FastMoving,
                $sold > 0 && $minimum > 0 && $current <= $minimum,
                'medium',
                ['sold_quantity' => $sold, 'current_quantity' => $current, 'minimum_stock' => $minimum]
            ),
            new BatchRisk(
                BatchRiskType::Overstock,
                $maximum > 0 && $current > $maximum,
                'medium',
                ['current_quantity' => $current, 'maximum_stock' => $maximum]
            ),
            new BatchRisk(
                BatchRiskType::Understock,
                $minimum > 0 && $current <= $minimum && $sold > 0,
                'high',
                ['current_quantity' => $current, 'minimum_stock' => $minimum, 'sold_quantity' => $sold]
            ),
        ];
    }
}
