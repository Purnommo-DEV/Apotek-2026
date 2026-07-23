<?php

namespace App\Services\Policy\Simulation;

use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Simulation\Contracts\SimulationContext;
use App\Services\Policy\Simulation\Contracts\SimulationImpact;
use App\Services\Policy\Simulation\Contracts\SimulationScenario;

final class SimulationProjectionService
{
    /**
     * @param  array<string, mixed>  $candidateFacts
     * @param  array<string, float|int>  $candidateInputs
     */
    public function project(
        SimulationContext $context,
        SimulationScenario $scenario,
        PolicyDecision $candidateDecision,
        array $candidateFacts,
        array $candidateInputs
    ): SimulationImpact {
        $currentFinancial = $this->financialMetrics(
            $context->currentDecision,
            $context->operationalFacts,
            $context->baselineProjectionInputs
        );
        $simulatedFinancial = $this->financialMetrics(
            $candidateDecision,
            $candidateFacts,
            $candidateInputs
        );
        $currentInventory = $this->inventoryMetrics(
            $context->operationalFacts,
            $context->baselineProjectionInputs
        );
        $simulatedInventory = $this->inventoryMetrics($candidateFacts, $candidateInputs);
        $currentOperational = $this->operationalMetrics(
            $context->operationalFacts,
            $context->baselineProjectionInputs,
            $currentInventory
        );
        $simulatedOperational = $this->operationalMetrics(
            $candidateFacts,
            $candidateInputs,
            $simulatedInventory,
            $scenario->operationalOverrides
        );
        $currentBatch = $this->batchMetrics($context->operationalFacts);
        $simulatedBatch = $this->batchMetrics($candidateFacts);
        $financialDifference = $this->differences($currentFinancial, $simulatedFinancial);
        $inventoryDifference = $this->differences($currentInventory, $simulatedInventory);
        $operationalDifference = $this->differences($currentOperational, $simulatedOperational);
        $risks = $this->risks(
            $candidateDecision,
            $simulatedFinancial,
            $simulatedInventory,
            $simulatedOperational,
            $candidateFacts
        );
        $expirySaving = round(
            (float) $currentFinancial['projected_expiry_loss']
                - (float) $simulatedFinancial['projected_expiry_loss'],
            2
        );
        $profitDelta = $this->nullableDifference(
            $currentFinancial['projected_profit'],
            $simulatedFinancial['projected_profit']
        );
        $opportunity = $this->opportunity($profitDelta, $expirySaving, $inventoryDifference);

        return new SimulationImpact(
            financial: [
                'current' => $currentFinancial,
                'simulated' => $simulatedFinancial,
                'difference' => $financialDifference,
                'posting_performed' => false,
            ],
            operational: [
                'current' => $currentOperational,
                'simulated' => $simulatedOperational,
                'difference' => $operationalDifference,
                'workflow_executed' => false,
            ],
            inventory: [
                'current' => $currentInventory,
                'simulated' => $simulatedInventory,
                'difference' => $inventoryDifference,
                'stock_mutation_performed' => false,
                'stock_lock_acquired' => false,
            ],
            batch: [
                'current' => $currentBatch,
                'simulated' => $simulatedBatch,
                'allocation_performed' => false,
                'lifecycle_snapshot_created' => false,
            ],
            ownerDashboard: [
                'scenario_id' => $scenario->scenarioId,
                'scenario_name' => $scenario->name,
                'policy_outcome' => $candidateDecision->outcome->value,
                'projected_revenue' => $simulatedFinancial['projected_revenue'],
                'projected_profit' => $simulatedFinancial['projected_profit'],
                'projected_margin_percent' => $simulatedFinancial['projected_margin_percent'],
                'expected_expiry_loss_saving' => $expirySaving,
                'projected_profit_difference' => $profitDelta,
                'top_risk' => $risks[0]['message'] ?? null,
                'top_opportunity' => $opportunity,
                'reporting_projection' => [
                    'current' => [
                        'revenue' => $currentFinancial['projected_revenue'],
                        'profit' => $currentFinancial['projected_profit'],
                        'expiry_loss' => $currentFinancial['projected_expiry_loss'],
                    ],
                    'simulated' => [
                        'revenue' => $simulatedFinancial['projected_revenue'],
                        'profit' => $simulatedFinancial['projected_profit'],
                        'expiry_loss' => $simulatedFinancial['projected_expiry_loss'],
                    ],
                    'source' => 'simulation_result',
                ],
                'dashboard_mutation_performed' => false,
                'reporting_mutation_performed' => false,
                'advisory_only' => true,
            ],
            risks: $risks
        );
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, float|int>  $inputs
     * @return array<string, mixed>
     */
    private function financialMetrics(PolicyDecision $decision, array $facts, array $inputs): array
    {
        $lines = collect($decision->pricingDecision['lines'] ?? []);
        $basketUnits = round((float) $lines->sum(
            fn (array $line): float => (float) ($line['base_quantity'] ?? $line['quantity'] ?? 0)
        ), 2);
        $netSalesBasket = round((float) $lines->sum(
            fn (array $line): float => (float) ($line['net_unit_price'] ?? 0)
                * (float) ($line['quantity'] ?? 0)
        ), 2);
        $knownCostBasket = round((float) $lines->sum(function (array $line): float {
            $cost = $line['cost_reference']['value'] ?? null;

            return is_numeric($cost) ? (float) $cost * (float) ($line['quantity'] ?? 0) : 0.0;
        }), 2);
        $missingCostReferences = $lines->filter(
            fn (array $line): bool => ! is_numeric($line['cost_reference']['value'] ?? null)
        )->count();
        $grandTotalBasket = round((float) ($decision->financialDecision['grand_total'] ?? 0), 2);
        $dynamicDiscountBasket = round((float) ($decision->pricingDecision['dynamic_discount_total'] ?? 0), 2);
        $baseDemand = (float) ($facts['demand']['projected_units'] ?? 0);
        $nearExpiryQuantity = (float) ($facts['batch']['near_expiry_quantity'] ?? 0);
        $sellThroughPercent = (float) ($inputs['near_expiry_sell_through_percent'] ?? 0);
        $incrementalUnits = round(min(
            $nearExpiryQuantity * ($sellThroughPercent / 100),
            $nearExpiryQuantity
        ), 2);
        $projectedUnits = round($baseDemand + $incrementalUnits, 2);
        $scale = $basketUnits > 0 ? $projectedUnits / $basketUnits : 0.0;
        $revenue = round($netSalesBasket * $scale, 2);
        $grossReceipts = round($grandTotalBasket * $scale, 2);
        $knownCost = round($knownCostBasket * $scale, 2);
        $profit = $missingCostReferences === 0 ? round($revenue - $knownCost, 2) : null;
        $margin = $profit !== null && $revenue > 0 ? round(($profit / $revenue) * 100, 2) : null;
        $expiredValue = (float) ($facts['batch']['expired_value'] ?? 0);
        $nearExpiryValue = (float) ($facts['batch']['near_expiry_value'] ?? 0);
        $expiryLoss = round(
            $expiredValue + ($nearExpiryValue * (1 - ($sellThroughPercent / 100))),
            2
        );
        $cashRealization = (float) ($inputs['cash_realization_percent'] ?? 100);
        $cashFlow = round($grossReceipts * ($cashRealization / 100), 2);

        return [
            'currency' => (string) ($decision->financialDecision['currency'] ?? 'IDR'),
            'projection_days' => (int) ($inputs['projection_days'] ?? 30),
            'demand_source' => $facts['demand']['source'] ?? 'unavailable',
            'basket_units' => $basketUnits,
            'projected_units' => $projectedUnits,
            'incremental_near_expiry_units' => $incrementalUnits,
            'projected_revenue' => $revenue,
            'projected_gross_receipts' => $grossReceipts,
            'projected_known_cost' => $knownCost,
            'projected_profit' => $profit,
            'projected_margin_percent' => $margin,
            'projected_discount_cost' => round($dynamicDiscountBasket * $scale, 2),
            'projected_expiry_loss' => $expiryLoss,
            'projected_cash_flow' => $cashFlow,
            'projected_outstanding_delta' => round($grossReceipts - $cashFlow, 2),
            'existing_outstanding_amount' => round((float) ($facts['financial']['outstanding_amount'] ?? 0), 2),
            'cost_reference_complete' => $missingCostReferences === 0,
            'missing_cost_reference_count' => $missingCostReferences,
            'calculation_source' => 'policy_decision_and_live_read_only_facts',
            'posting_performed' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, float|int>  $inputs
     * @return array<string, mixed>
     */
    private function inventoryMetrics(array $facts, array $inputs): array
    {
        $available = (float) ($facts['inventory']['available_quantity'] ?? 0);
        $onHand = (float) ($facts['inventory']['on_hand_quantity'] ?? 0);
        $demand = (float) ($facts['demand']['projected_units'] ?? 0);
        $minimumStock = (float) ($facts['inventory']['minimum_stock_quantity'] ?? 0);
        $safetyStock = isset($inputs['safety_stock_quantity'])
            ? (float) $inputs['safety_stock_quantity']
            : round($minimumStock * (1 + ((float) ($inputs['safety_stock_change_percent'] ?? 0) / 100)), 2);
        $configuredReorderPoint = (float) ($inputs['reorder_point'] ?? 0);
        $reorderPoint = $configuredReorderPoint > 0 ? $configuredReorderPoint : $minimumStock;
        $endingAvailable = round(max($available - $demand, 0), 2);
        $shortage = round(max(($demand + $safetyStock) - $available, 0), 2);
        $reorderQuantity = (float) ($inputs['reorder_quantity'] ?? 0);
        $suggestedReorder = $reorderQuantity > 0
            ? $reorderQuantity
            : round(max($reorderPoint + $safetyStock - $endingAvailable, 0), 2);

        return [
            'on_hand_quantity' => round($onHand, 2),
            'reserved_quantity' => round((float) ($facts['inventory']['reserved_quantity'] ?? 0), 2),
            'available_quantity' => round($available, 2),
            'projected_demand_quantity' => round($demand, 2),
            'projected_ending_available_quantity' => $endingAvailable,
            'projected_shortage_quantity' => $shortage,
            'safety_stock_quantity' => round($safetyStock, 2),
            'reorder_point_quantity' => round($reorderPoint, 2),
            'suggested_reorder_quantity' => round($suggestedReorder, 2),
            'near_expiry_quantity' => round((float) ($facts['batch']['near_expiry_quantity'] ?? 0), 2),
            'expired_quantity' => round((float) ($facts['batch']['expired_quantity'] ?? 0), 2),
            'blocked_quantity' => round((float) ($facts['batch']['blocked_quantity'] ?? 0), 2),
            'inventory_value' => round((float) ($facts['inventory']['inventory_value'] ?? 0), 2),
            'unvalued_quantity' => round((float) ($facts['inventory']['unvalued_quantity'] ?? 0), 2),
            'stock_mutation_performed' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  array<string, float|int>  $inputs
     * @param  array<string, mixed>  $inventory
     * @param  array<string, mixed>  $operationalOverrides
     * @return array<string, mixed>
     */
    private function operationalMetrics(
        array $facts,
        array $inputs,
        array $inventory,
        array $operationalOverrides = []
    ): array {
        $onHand = (float) $inventory['on_hand_quantity'];
        $demand = (float) $inventory['projected_demand_quantity'];
        $reorderQuantity = (float) $inventory['suggested_reorder_quantity'];
        $supplierId = isset($operationalOverrides['supplier_id'])
            ? (int) $operationalOverrides['supplier_id']
            : null;
        $suppliers = collect($facts['supplier_dependency']['suppliers'] ?? []);
        $selectedSupplier = $supplierId === null
            ? null
            : $suppliers->firstWhere('supplier_id', $supplierId);

        return [
            'projection_days' => (int) ($inputs['projection_days'] ?? 30),
            'stock_turnover_ratio' => $onHand > 0 ? round($demand / $onHand, 4) : null,
            'near_expiry_sell_through_percent' => round(
                (float) ($inputs['near_expiry_sell_through_percent'] ?? 0),
                2
            ),
            'near_expiry_reduction_quantity' => round(
                (float) $inventory['near_expiry_quantity']
                    * ((float) ($inputs['near_expiry_sell_through_percent'] ?? 0) / 100),
                2
            ),
            'estimated_reorder_frequency' => $reorderQuantity > 0
                ? round((float) $inventory['projected_shortage_quantity'] / $reorderQuantity, 4)
                : 0.0,
            'warehouse_utilization_percent' => $facts['warehouse']['utilization_percent'] ?? null,
            'warehouse_capacity_source' => $facts['warehouse']['capacity_source'] ?? 'not_configured',
            'highest_supplier_dependency_percent' => round(
                (float) ($facts['supplier_dependency']['highest_share_percent'] ?? 0),
                2
            ),
            'selected_supplier_id' => $supplierId,
            'selected_supplier_dependency_percent' => $selectedSupplier === null
                ? null
                : (float) $selectedSupplier['share_percent'],
            'fefo_candidate_count' => count($facts['batch']['fefo_sequence'] ?? []),
            'movement_profile_counts' => $facts['batch']['movement_profile_counts'] ?? [],
            'transfer_in_units' => round((float) ($facts['batch']['transfer']['in_units'] ?? 0), 2),
            'transfer_out_units' => round((float) ($facts['batch']['transfer']['out_units'] ?? 0), 2),
            'fefo_sequence_source' => 'existing_batch_expiry_and_availability',
            'allocation_performed' => false,
        ];
    }

    /** @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    private function batchMetrics(array $facts): array
    {
        return [
            'health_counts' => $facts['batch']['health_counts'] ?? [],
            'near_expiry_quantity' => round((float) ($facts['batch']['near_expiry_quantity'] ?? 0), 2),
            'expired_quantity' => round((float) ($facts['batch']['expired_quantity'] ?? 0), 2),
            'blocked_quantity' => round((float) ($facts['batch']['blocked_quantity'] ?? 0), 2),
            'fefo_sequence' => $facts['batch']['fefo_sequence'] ?? [],
            'movement_profile_counts' => $facts['batch']['movement_profile_counts'] ?? [],
            'transfer' => $facts['batch']['transfer'] ?? [],
            'fefo_sequence_generated' => (bool) ($facts['batch']['fefo_sequence_generated'] ?? false),
            'health_source' => 'existing_batch_health_policy',
            'mutation_performed' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $simulated
     * @return array<string, float|null>
     */
    private function differences(array $current, array $simulated): array
    {
        $result = [];
        foreach ($simulated as $key => $value) {
            if (($value === null || is_numeric($value))
                && (($current[$key] ?? null) === null || is_numeric($current[$key] ?? null))) {
                $result[$key] = $this->nullableDifference($current[$key] ?? null, $value);
            }
        }

        return $result;
    }

    private function nullableDifference(mixed $current, mixed $simulated): ?float
    {
        if (! is_numeric($current) || ! is_numeric($simulated)) {
            return null;
        }

        return round((float) $simulated - (float) $current, 2);
    }

    /**
     * @param  array<string, mixed>  $financial
     * @param  array<string, mixed>  $inventory
     * @param  array<string, mixed>  $operational
     * @param  array<string, mixed>  $facts
     * @return list<array<string, mixed>>
     */
    private function risks(
        PolicyDecision $decision,
        array $financial,
        array $inventory,
        array $operational,
        array $facts
    ): array {
        $risks = [];
        if ($decision->outcome === PolicyEvaluationResult::Denied) {
            $risks[] = $this->risk('critical', 'POLICY_DENIED', 'Kebijakan simulasi ditolak oleh guardrail resmi.');
        } elseif ($decision->outcome === PolicyEvaluationResult::RequiresApproval) {
            $risks[] = $this->risk('high', 'APPROVAL_REQUIRED', 'Skenario memerlukan persetujuan sesuai matriks yang berlaku.');
        }
        if (! $financial['cost_reference_complete']) {
            $risks[] = $this->risk('high', 'COST_REFERENCE_INCOMPLETE', 'Sebagian produk belum memiliki referensi biaya resmi sehingga laba tidak diproyeksikan.');
        }
        if (is_numeric($financial['projected_profit']) && (float) $financial['projected_profit'] < 0) {
            $risks[] = $this->risk('high', 'NEGATIVE_PROJECTED_PROFIT', 'Skenario menghasilkan proyeksi laba negatif.');
        }
        if ((float) $inventory['projected_shortage_quantity'] > 0) {
            $risks[] = $this->risk('high', 'PROJECTED_STOCK_SHORTAGE', 'Permintaan dan safety stock melampaui stok tersedia.');
        }
        if ((float) $inventory['expired_quantity'] > 0) {
            $risks[] = $this->risk('high', 'EXPIRED_STOCK_PRESENT', 'Stok kedaluwarsa masih teridentifikasi pada lingkup simulasi.');
        }
        if ((float) $inventory['near_expiry_quantity'] > 0
            && (float) $operational['near_expiry_sell_through_percent'] <= 0) {
            $risks[] = $this->risk('medium', 'NEAR_EXPIRY_EXPOSURE', 'Stok mendekati kedaluwarsa belum memiliki target sell-through.');
        }
        if ((float) $operational['highest_supplier_dependency_percent'] > 60) {
            $risks[] = $this->risk('medium', 'SUPPLIER_CONCENTRATION', 'Ketergantungan historis pada satu supplier melebihi 60%.');
        }
        if (($facts['warehouse']['capacity_source'] ?? 'not_configured') === 'not_configured') {
            $risks[] = $this->risk('low', 'WAREHOUSE_CAPACITY_UNAVAILABLE', 'Kapasitas gudang tidak dikonfigurasi; utilisasi tidak dihitung.');
        }

        $priority = ['critical' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
        usort($risks, fn (array $left, array $right): int => $priority[$left['severity']]
            <=> $priority[$right['severity']]);

        return $risks;
    }

    /** @return array<string, string> */
    private function risk(string $severity, string $code, string $message): array
    {
        return ['severity' => $severity, 'code' => $code, 'message' => $message];
    }

    /** @param array<string, float|null> $inventoryDifference */
    private function opportunity(?float $profitDelta, float $expirySaving, array $inventoryDifference): string
    {
        if ($expirySaving > 0) {
            return 'Potensi pengurangan kerugian kedaluwarsa sebesar Rp '.number_format($expirySaving, 0, ',', '.').'.';
        }
        if ($profitDelta !== null && $profitDelta > 0) {
            return 'Potensi peningkatan laba sebesar Rp '.number_format($profitDelta, 0, ',', '.').'.';
        }
        if ((float) ($inventoryDifference['projected_shortage_quantity'] ?? 0) < 0) {
            return 'Potensi penurunan kekurangan stok pada periode proyeksi.';
        }

        return 'Tidak ada peluang finansial material yang terukur pada parameter skenario ini.';
    }
}
