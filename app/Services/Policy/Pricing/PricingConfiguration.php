<?php

namespace App\Services\Policy\Pricing;

use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingVersion;
use App\Services\Policy\Support\PolicyPayloadHasher;
use App\Services\Policy\Support\ReadOnlyPolicyEngine;
use Carbon\CarbonImmutable;

final readonly class PricingConfiguration
{
    public function __construct(private ReadOnlyPolicyEngine $settings) {}

    public function version(CarbonImmutable $effectiveAt): PricingVersion
    {
        $effectiveFrom = $this->date('dynamic_pricing_effective_from')
            ?? CarbonImmutable::create(2026, 7, 17, 0, 0, 0, config('app.timezone'));
        $effectiveTo = $this->date('dynamic_pricing_effective_to');
        $withinPeriod = $effectiveAt->greaterThanOrEqualTo($effectiveFrom)
            && ($effectiveTo === null || $effectiveAt->lessThanOrEqualTo($effectiveTo));

        return new PricingVersion(
            version: $this->settings->string('dynamic_pricing_version', '3.0.0'),
            effectiveFrom: $effectiveFrom,
            effectiveTo: $effectiveTo,
            mode: $this->settings->string('dynamic_pricing_mode', 'authority', ['shadow', 'authority']),
            enabled: $this->settings->bool('dynamic_pricing_enabled', true) && $withinPeriod,
            configurationHash: $this->configurationHash()
        );
    }

    /**
     * @return list<string>
     */
    public function priorities(): array
    {
        $fallback = [
            'standard',
            'supplier_agreement',
            'campaign',
            'clearance',
            'bundle',
            'near_expired',
            'member',
            'manual_discount',
            'promotion',
            'future_extension',
        ];
        $configured = $this->jsonList('dynamic_pricing_priority');
        $values = collect($configured)
            ->filter(fn (mixed $value): bool => is_string($value) && trim($value) !== '')
            ->map(fn (string $value): string => trim($value))
            ->unique()
            ->values()
            ->all();

        return $values === [] ? $fallback : array_values(array_unique([...$values, ...$fallback]));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function nearExpiryTiers(): array
    {
        return collect($this->jsonList('dynamic_pricing_near_expiry_tiers'))
            ->filter(fn (mixed $tier): bool => is_array($tier)
                && is_numeric($tier['max_days'] ?? null)
                && is_numeric($tier['discount_percent'] ?? null))
            ->map(fn (array $tier): array => [
                'max_days' => max((int) $tier['max_days'], 0),
                'discount_percent' => min(max((float) $tier['discount_percent'], 0), 100),
                'label' => isset($tier['label']) ? (string) $tier['label'] : null,
            ])
            ->sortBy('max_days')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function batchRule(PricingContext $context): ?array
    {
        return collect($this->jsonList('dynamic_pricing_batch_rules'))
            ->filter(fn (mixed $rule): bool => is_array($rule))
            ->filter(fn (array $rule): bool => $this->ruleEffective($rule, $context->effectiveAt))
            ->filter(fn (array $rule): bool => ! isset($rule['medicine_id'])
                || (int) $rule['medicine_id'] === (int) $context->medicine->id)
            ->filter(fn (array $rule): bool => ! isset($rule['medicine_stock_id'])
                || (int) $rule['medicine_stock_id'] === $context->medicineStockId())
            ->filter(fn (array $rule): bool => ! isset($rule['stock_identity'])
                || (string) $rule['stock_identity'] === $context->stockIdentity())
            ->filter(fn (array $rule): bool => ! isset($rule['batch_number'])
                || (string) $rule['batch_number'] === $context->batchNumber())
            ->sortByDesc(fn (array $rule): int => $this->specificity($rule))
            ->first();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function approvalThresholds(): array
    {
        return collect($this->jsonList('dynamic_pricing_approval_thresholds'))
            ->filter(fn (mixed $threshold): bool => is_array($threshold)
                && is_numeric($threshold['min_discount_percent'] ?? null))
            ->sortByDesc(fn (array $threshold): float => (float) $threshold['min_discount_percent'])
            ->values()
            ->all();
    }

    public function strategyEnabled(string $strategy): bool
    {
        return $this->settings->bool('dynamic_pricing_'.$strategy.'_enabled', false);
    }

    public function minimumMarginPercent(): float
    {
        return min(max($this->settings->number('dynamic_pricing_min_margin_percent', 0), 0), 100);
    }

    public function minimumUnitPrice(): float
    {
        return max($this->settings->number('dynamic_pricing_minimum_unit_price', 0), 0);
    }

    public function maximumDiscountPercent(): float
    {
        return min(max($this->settings->number('dynamic_pricing_max_discount_percent', 100), 0), 100);
    }

    public function violationAction(): string
    {
        return $this->settings->string(
            'dynamic_pricing_guardrail_action',
            'approval',
            ['approval', 'deny']
        );
    }

    /**
     * @return list<mixed>
     */
    private function jsonList(string $key): array
    {
        $raw = $this->settings->snapshot()[$key] ?? '[]';
        if (is_array($raw)) {
            return array_is_list($raw) ? $raw : [];
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) && array_is_list($decoded) ? $decoded : [];
    }

    private function date(string $key): ?CarbonImmutable
    {
        $value = $this->settings->snapshot()[$key] ?? null;

        return filled($value) ? CarbonImmutable::parse($value) : null;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function ruleEffective(array $rule, CarbonImmutable $effectiveAt): bool
    {
        $from = filled($rule['effective_from'] ?? null)
            ? CarbonImmutable::parse($rule['effective_from'])
            : null;
        $to = filled($rule['effective_to'] ?? null)
            ? CarbonImmutable::parse($rule['effective_to'])
            : null;

        return ($from === null || $effectiveAt->greaterThanOrEqualTo($from))
            && ($to === null || $effectiveAt->lessThanOrEqualTo($to));
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function specificity(array $rule): int
    {
        return collect(['medicine_id', 'medicine_stock_id', 'stock_identity', 'batch_number'])
            ->filter(fn (string $key): bool => filled($rule[$key] ?? null))
            ->count();
    }

    private function configurationHash(): string
    {
        $snapshot = $this->settings->snapshot();
        $keys = [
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
        ];

        return PolicyPayloadHasher::hash([
            'settings' => collect($keys)
                ->mapWithKeys(fn (string $key): array => [$key => $snapshot[$key] ?? null])
                ->all(),
        ]);
    }
}
