<?php

namespace App\Services\Policy\Simulation;

use App\Enums\SimulationScenarioType;
use App\Services\Policy\Simulation\Contracts\SimulationScenario;

final class SimulationScenarioLibrary
{
    public function nearExpired(
        string $id,
        string $name,
        int $maxDays,
        float $discountPercent,
        float $sellThroughPercent
    ): SimulationScenario {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::NearExpiredDiscount,
            policyOverrides: [
                'dynamic_pricing_enabled' => true,
                'dynamic_pricing_mode' => 'authority',
                'expired_warning_days' => max($maxDays, 0),
                'dynamic_pricing_near_expiry_tiers' => [[
                    'max_days' => max($maxDays, 0),
                    'discount_percent' => min(max($discountPercent, 0), 100),
                    'label' => $name,
                ]],
            ],
            projectionInputs: [
                'near_expiry_sell_through_percent' => $sellThroughPercent,
            ]
        );
    }

    /**
     * @param  array<string, mixed>  $policyOverrides
     */
    public function pricingPolicy(string $id, string $name, array $policyOverrides): SimulationScenario
    {
        return new SimulationScenario($id, $name, SimulationScenarioType::PricingPolicy, $policyOverrides);
    }

    public function margin(
        string $id,
        string $name,
        float $minimumMarginPercent,
        float $maximumDiscountPercent,
        string $action = 'approval'
    ): SimulationScenario {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::MarginPolicy,
            policyOverrides: [
                'dynamic_pricing_enabled' => true,
                'dynamic_pricing_mode' => 'authority',
                'dynamic_pricing_min_margin_percent' => $minimumMarginPercent,
                'dynamic_pricing_max_discount_percent' => $maximumDiscountPercent,
                'dynamic_pricing_guardrail_action' => $action,
            ]
        );
    }

    public function approvalThreshold(
        string $id,
        string $name,
        float $minimumDiscountPercent,
        string $level = 'owner'
    ): SimulationScenario {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::ApprovalThreshold,
            policyOverrides: [
                'dynamic_pricing_enabled' => true,
                'dynamic_pricing_mode' => 'authority',
                'dynamic_pricing_campaign_enabled' => true,
                'dynamic_pricing_approval_thresholds' => [[
                    'min_discount_percent' => $minimumDiscountPercent,
                    'action_mode' => 'approval',
                    'module' => 'sales',
                    'action' => 'large-discount',
                    'level' => $level,
                ]],
            ],
            operationalOverrides: [
                'pricing_strategy_adjustments' => [
                    'campaign' => [
                        'eligible' => true,
                        'discount_percent' => $minimumDiscountPercent,
                        'reference' => 'simulation-approval-threshold',
                    ],
                ],
            ]
        );
    }

    public function promotion(string $id, string $name, int $promotionId): SimulationScenario
    {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::PromotionPolicy,
            operationalOverrides: ['promotion_id' => $promotionId]
        );
    }

    /**
     * @param  array<string, mixed>  $membership
     */
    public function member(string $id, string $name, array $membership): SimulationScenario
    {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::MemberPolicy,
            policyOverrides: ['dynamic_pricing_member_enabled' => true],
            partyOverrides: ['membership' => $membership + ['active' => true]]
        );
    }

    public function supplierAgreement(
        string $id,
        string $name,
        int $supplierId,
        float $discountPercent
    ): SimulationScenario {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::SupplierAgreement,
            policyOverrides: ['dynamic_pricing_supplier_agreement_enabled' => true],
            operationalOverrides: [
                'supplier_id' => $supplierId,
                'pricing_strategy_adjustments' => [
                    'supplier_agreement' => [
                        'eligible' => true,
                        'discount_percent' => $discountPercent,
                        'reference' => 'simulation-supplier-'.$supplierId,
                    ],
                ],
            ]
        );
    }

    public function safetyStock(string $id, string $name, float $changePercent): SimulationScenario
    {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::SafetyStock,
            projectionInputs: ['safety_stock_change_percent' => $changePercent]
        );
    }

    public function reorderPoint(
        string $id,
        string $name,
        float $reorderPoint,
        float $reorderQuantity
    ): SimulationScenario {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::ReorderPoint,
            projectionInputs: [
                'reorder_point' => $reorderPoint,
                'reorder_quantity' => $reorderQuantity,
            ]
        );
    }

    public function fefo(string $id, string $name, ?int $warehouseId = null): SimulationScenario
    {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::FefoPolicy,
            scopeOverrides: $warehouseId === null ? [] : ['warehouse_id' => $warehouseId]
        );
    }

    public function warehouse(string $id, string $name, int $warehouseId): SimulationScenario
    {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::WarehousePolicy,
            scopeOverrides: ['warehouse_id' => $warehouseId]
        );
    }

    public function batchHealth(string $id, string $name, int $warningDays): SimulationScenario
    {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::BatchHealth,
            policyOverrides: ['expired_warning_days' => $warningDays]
        );
    }

    /**
     * @param  array<string, mixed>  $policyOverrides
     * @param  array<string, mixed>  $operationalOverrides
     * @param  array<string, mixed>  $projectionInputs
     */
    public function composite(
        string $id,
        string $name,
        array $policyOverrides,
        array $operationalOverrides = [],
        array $projectionInputs = []
    ): SimulationScenario {
        return new SimulationScenario(
            scenarioId: $id,
            name: $name,
            type: SimulationScenarioType::Composite,
            policyOverrides: $policyOverrides,
            operationalOverrides: $operationalOverrides,
            projectionInputs: $projectionInputs
        );
    }
}
