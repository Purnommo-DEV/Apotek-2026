<?php

namespace App\Services\Policy\Simulation;

use App\Services\Policy\Simulation\Contracts\SimulationComparison;
use App\Services\Policy\Simulation\Contracts\SimulationImpact;

final class SimulationComparisonService
{
    /** @var array<string, string> */
    private const METRICS = [
        'revenue' => 'financial.projected_revenue',
        'profit' => 'financial.projected_profit',
        'margin_percent' => 'financial.projected_margin_percent',
        'discount_cost' => 'financial.projected_discount_cost',
        'expiry_loss' => 'financial.projected_expiry_loss',
        'cash_flow' => 'financial.projected_cash_flow',
        'outstanding_delta' => 'financial.projected_outstanding_delta',
        'shortage_quantity' => 'inventory.projected_shortage_quantity',
        'safety_stock_quantity' => 'inventory.safety_stock_quantity',
        'reorder_point_quantity' => 'inventory.reorder_point_quantity',
        'stock_turnover_ratio' => 'operational.stock_turnover_ratio',
        'near_expiry_reduction_quantity' => 'operational.near_expiry_reduction_quantity',
        'warehouse_utilization_percent' => 'operational.warehouse_utilization_percent',
        'supplier_dependency_percent' => 'operational.highest_supplier_dependency_percent',
    ];

    /** @var list<string> */
    private const LOWER_IS_BETTER = [
        'discount_cost',
        'expiry_loss',
        'outstanding_delta',
        'shortage_quantity',
        'supplier_dependency_percent',
    ];

    /** @var list<string> */
    private const HIGHER_IS_BETTER = [
        'revenue',
        'profit',
        'margin_percent',
        'cash_flow',
        'stock_turnover_ratio',
        'near_expiry_reduction_quantity',
    ];

    public function compare(SimulationImpact $impact): SimulationComparison
    {
        $currentSource = [
            'financial' => $impact->financial['current'] ?? [],
            'inventory' => $impact->inventory['current'] ?? [],
            'operational' => $impact->operational['current'] ?? [],
        ];
        $simulatedSource = [
            'financial' => $impact->financial['simulated'] ?? [],
            'inventory' => $impact->inventory['simulated'] ?? [],
            'operational' => $impact->operational['simulated'] ?? [],
        ];
        $current = [];
        $simulated = [];
        $nominal = [];
        $percentage = [];
        $directions = [];

        foreach (self::METRICS as $metric => $path) {
            $current[$metric] = data_get($currentSource, $path);
            $simulated[$metric] = data_get($simulatedSource, $path);
            $nominal[$metric] = $this->difference($current[$metric], $simulated[$metric]);
            $percentage[$metric] = $this->percentage($current[$metric], $simulated[$metric]);
            $directions[$metric] = $this->direction($metric, $nominal[$metric]);
        }

        $matches = collect($nominal)->every(
            fn (?float $difference): bool => $difference === null || abs($difference) < 0.01
        );

        return new SimulationComparison(
            matches: $matches,
            current: $current,
            simulated: $simulated,
            nominalDifferences: $nominal,
            percentageDifferences: $percentage,
            impactDirections: $directions
        );
    }

    private function difference(mixed $current, mixed $simulated): ?float
    {
        if (! is_numeric($current) || ! is_numeric($simulated)) {
            return null;
        }

        return round((float) $simulated - (float) $current, 2);
    }

    private function percentage(mixed $current, mixed $simulated): ?float
    {
        if (! is_numeric($current) || ! is_numeric($simulated) || abs((float) $current) < 0.000001) {
            return null;
        }

        return round((((float) $simulated - (float) $current) / abs((float) $current)) * 100, 2);
    }

    private function direction(string $metric, ?float $difference): string
    {
        if ($difference === null) {
            return 'not_comparable';
        }
        if (abs($difference) < 0.01) {
            return 'unchanged';
        }
        if (in_array($metric, self::HIGHER_IS_BETTER, true)) {
            return $difference > 0 ? 'favorable' : 'unfavorable';
        }
        if (in_array($metric, self::LOWER_IS_BETTER, true)) {
            return $difference < 0 ? 'favorable' : 'unfavorable';
        }

        return 'changed_review_required';
    }
}
