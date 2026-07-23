<?php

namespace App\Services\Policy\Simulation;

use App\Services\Policy\Simulation\Contracts\SimulationScenario;
use App\Services\Policy\Support\PolicyPayloadHasher;
use InvalidArgumentException;

final class SimulationConfiguration
{
    /**
     * Only existing read-only Policy/Pricing settings may be overlaid.
     *
     * @var list<string>
     */
    private const ALLOWED_POLICY_OVERRIDES = [
        'dynamic_pricing_enabled',
        'dynamic_pricing_mode',
        'dynamic_pricing_version',
        'dynamic_pricing_effective_from',
        'dynamic_pricing_effective_to',
        'dynamic_pricing_priority',
        'dynamic_pricing_near_expiry_tiers',
        'dynamic_pricing_batch_rules',
        'dynamic_pricing_min_margin_percent',
        'dynamic_pricing_minimum_unit_price',
        'dynamic_pricing_max_discount_percent',
        'dynamic_pricing_guardrail_action',
        'dynamic_pricing_approval_thresholds',
        'dynamic_pricing_member_enabled',
        'dynamic_pricing_supplier_agreement_enabled',
        'dynamic_pricing_campaign_enabled',
        'dynamic_pricing_clearance_enabled',
        'dynamic_pricing_bundle_enabled',
        'expired_warning_days',
        'stock_minus_policy',
        'enable_reserved_stock',
        'enable_sales_discount',
        'pricing_policy',
        'rounding_policy',
        'rounding_method',
        'transaction_rounding_policy',
        'sales_tax_enabled',
        'sales_tax_policy',
        'tax_rate',
        'tax_rounding_method',
        'tax_decimal_precision',
    ];

    /**
     * @return array<string, mixed>
     */
    public function policyOverrides(SimulationScenario $scenario): array
    {
        $unknown = array_values(array_diff(
            array_keys($scenario->policyOverrides),
            self::ALLOWED_POLICY_OVERRIDES
        ));
        if ($unknown !== []) {
            throw new InvalidArgumentException(
                'Unsupported simulation policy override: '.implode(', ', $unknown).'.'
            );
        }

        $overrides = $scenario->policyOverrides;
        $hasDynamicPricing = collect(array_keys($overrides))
            ->contains(fn (string $key): bool => str_starts_with($key, 'dynamic_pricing_'));
        if ($hasDynamicPricing) {
            $overrides['dynamic_pricing_enabled'] ??= true;
            $overrides['dynamic_pricing_mode'] ??= 'authority';
        }

        if (isset($overrides['expired_warning_days'])) {
            $overrides['expired_warning_days'] = max((int) $overrides['expired_warning_days'], 0);
        }
        if (isset($overrides['stock_minus_policy'])
            && ! in_array($overrides['stock_minus_policy'], ['deny', 'approval', 'allow'], true)) {
            throw new InvalidArgumentException('Simulation stock minus policy is invalid.');
        }

        return $overrides;
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @return array<string, float|int>
     */
    public function projectionInputs(array $inputs): array
    {
        $defaults = [
            'projection_days' => 30,
            'volume_multiplier' => 1.0,
            'cash_realization_percent' => 100.0,
            'near_expiry_sell_through_percent' => 0.0,
            'safety_stock_change_percent' => 0.0,
            'reorder_point' => 0.0,
            'reorder_quantity' => 0.0,
        ];
        $normalized = array_replace($defaults, array_intersect_key($inputs, $defaults));

        return [
            'projection_days' => min(max((int) $normalized['projection_days'], 1), 3650),
            'volume_multiplier' => min(max((float) $normalized['volume_multiplier'], 0), 1000),
            'cash_realization_percent' => $this->percent($normalized['cash_realization_percent']),
            'near_expiry_sell_through_percent' => $this->percent($normalized['near_expiry_sell_through_percent']),
            'safety_stock_change_percent' => min(max((float) $normalized['safety_stock_change_percent'], -100), 1000),
            'reorder_point' => max((float) $normalized['reorder_point'], 0),
            'reorder_quantity' => max((float) $normalized['reorder_quantity'], 0),
            ...$this->optionalInputs($inputs),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function proposedPolicyVersion(SimulationScenario $scenario, string $parentPolicySetHash): array
    {
        $overrides = $this->policyOverrides($scenario);
        $hash = PolicyPayloadHasher::hash([
            'parent_policy_set_hash' => $parentPolicySetHash,
            'scenario' => $scenario->toArray(),
            'overrides' => $overrides,
        ]);

        return [
            'proposal_id' => 'SIM-POL-'.strtoupper(substr($hash, 0, 20)),
            'status' => 'proposed',
            'parent_policy_set_hash' => $parentPolicySetHash,
            'configuration_hash' => PolicyPayloadHasher::hash(['overrides' => $overrides]),
            'policy_overrides' => $overrides,
            'effective_at' => $scenario->effectiveAt?->toIso8601String(),
            'created_by_simulation' => true,
            'persisted' => false,
            'approved' => false,
            'activated' => false,
        ];
    }

    private function percent(mixed $value): float
    {
        return min(max((float) $value, 0), 100);
    }

    /**
     * @param  array<string, mixed>  $inputs
     * @return array<string, float>
     */
    private function optionalInputs(array $inputs): array
    {
        $result = [];
        foreach (['demand_units', 'safety_stock_quantity', 'warehouse_capacity_quantity'] as $key) {
            if (is_numeric($inputs[$key] ?? null)) {
                $result[$key] = max((float) $inputs[$key], 0);
            }
        }

        return $result;
    }
}
