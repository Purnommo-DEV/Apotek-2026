<?php

namespace App\Services\Policy\Pricing;

use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Adapters\TaxPolicyAdapter;
use App\Services\Policy\Pricing\Contracts\PricingCandidate;
use App\Services\Policy\Pricing\Contracts\PricingContext;

final readonly class PricingCalculator
{
    public function __construct(
        private TaxPolicyAdapter $tax,
        private PricingConfiguration $configuration,
        private PricingPriority $priority
    ) {}

    /**
     * @param  list<PricingCandidate>  $candidates
     * @return array<string, mixed>
     */
    public function calculate(
        PricingContext $context,
        array $candidates,
        bool $applyGuardrails
    ): array {
        $unitPrice = round(max($context->referencePrice, 0), 2);
        $discountPercent = 0.0;
        $priceSource = $context->referenceSource;
        $applied = [];
        $rejected = [];
        $exclusiveGroups = [];
        $reasonCodes = [];

        $standard = collect($candidates)->first(
            fn (PricingCandidate $candidate): bool => $candidate->strategy === 'standard'
        );
        $ordered = $this->priority->sort(array_values(array_filter(
            $candidates,
            fn (PricingCandidate $candidate): bool => $candidate->strategy !== 'standard'
        )));
        if ($standard instanceof PricingCandidate) {
            array_unshift($ordered, $standard);
        }

        foreach ($ordered as $candidate) {
            if ($candidate->exclusiveGroup !== null
                && isset($exclusiveGroups[$candidate->exclusiveGroup])) {
                $rejected[] = $candidate->toArray() + [
                    'rejection_reason' => 'exclusive_group_already_selected',
                    'selected_strategy' => $exclusiveGroups[$candidate->exclusiveGroup],
                ];

                continue;
            }

            if ($candidate->exclusiveGroup !== null) {
                $exclusiveGroups[$candidate->exclusiveGroup] = $candidate->strategy;
            }

            $before = $unitPrice;
            if ($candidate->operation === PricingCandidate::OPERATION_REPLACE_PRICE) {
                $unitPrice = round(max($candidate->value, 0), 2);
            } elseif ($candidate->operation === PricingCandidate::OPERATION_PERCENT_DISCOUNT) {
                $unitPrice = round(max($unitPrice * (1 - ($candidate->value / 100)), 0), 2);
            } elseif ($candidate->operation === PricingCandidate::OPERATION_NOMINAL_DISCOUNT) {
                $unitPrice = round(max($unitPrice - $candidate->value, 0), 2);
            } elseif ($candidate->operation === PricingCandidate::OPERATION_LINE_DISCOUNT_PERCENT) {
                $discountPercent = min(max($candidate->value, 0), 100);
            }

            if (isset($candidate->metadata['price_source'])) {
                $priceSource = (string) $candidate->metadata['price_source'];
            } elseif ($before !== $unitPrice && $candidate->strategy !== 'standard') {
                $priceSource = 'dynamic_pricing:'.$candidate->strategy;
            }

            $applied[] = $candidate->toArray() + [
                'price_before' => round($before, 2),
                'price_after' => round($unitPrice, 2),
            ];
            $reasonCodes[] = $candidate->reasonCode;
        }

        $subtotal = round($context->quantity * $unitPrice, 2);
        $discountAmount = round($subtotal * $discountPercent / 100, 2);
        $netLineAmount = max(round($subtotal - $discountAmount, 2), 0);
        $cost = is_numeric($context->costReference['value'] ?? null)
            ? (float) $context->costReference['value']
            : null;
        $netUnitPrice = $context->quantity > 0
            ? round($netLineAmount / $context->quantity, 2)
            : 0.0;
        $marginPercent = $cost !== null && $netUnitPrice > 0
            ? round((($netUnitPrice - $cost) / $netUnitPrice) * 100, 4)
            : null;
        $effectiveDiscountPercent = $context->referencePrice > 0
            ? round((1 - ($netUnitPrice / $context->referencePrice)) * 100, 4)
            : 0.0;
        $guardrail = $this->guardrail(
            $context,
            $applyGuardrails,
            $netUnitPrice,
            $marginPercent,
            $effectiveDiscountPercent
        );
        $tax = $this->tax->line(
            $context->intent,
            $context->medicine,
            $netLineAmount,
            isset($context->operationalContext['supplier_id'])
                ? (int) $context->operationalContext['supplier_id']
                : null
        );
        $dynamicDiscountAmount = max(round(
            ($context->referencePrice - $unitPrice) * $context->quantity,
            2
        ), 0);

        return [
            'result' => $guardrail['result'],
            'line' => [
                'line_id' => $context->lineId,
                'allocation_index' => $context->allocationIndex,
                'medicine_id' => (int) $context->medicine->id,
                'medicine_stock_id' => $context->medicineStockId(),
                'stock_identity' => $context->stockIdentity(),
                'batch_number' => $context->batchNumber(),
                'expired_at' => $context->allocation['expired_at'] ?? null,
                'quantity' => round($context->quantity, 2),
                'base_quantity' => round($context->baseQuantity, 2),
                'conversion_factor' => round($context->conversionFactor, 6),
                'base_price' => round((float) $context->medicine->selling_price, 2),
                'reference_price' => round($context->referencePrice, 2),
                'reference_price_source' => $context->referenceSource,
                'unit_price' => round($unitPrice, 2),
                'price_source' => $priceSource,
                'customer_price_effect' => [
                    'customer_type_id' => $context->customerTypeId,
                    'evaluated' => $context->customerTypeId !== null
                        && $context->requestedUnitPrice === null
                        && ! $context->sourceSnapshot,
                    'final_unit_price' => round($unitPrice, 2),
                ],
                'requested_manual_effect' => [
                    'requested' => $context->requestedUnitPrice !== null,
                    'unit_price' => $context->requestedUnitPrice !== null
                        ? round($context->requestedUnitPrice, 2)
                        : null,
                ],
                'discount_percent' => round($discountPercent, 2),
                'subtotal' => $subtotal,
                'discount_amount' => $discountAmount,
                'dynamic_discount_amount' => $dynamicDiscountAmount,
                'effective_discount_percent' => $effectiveDiscountPercent,
                'net_unit_price' => $netUnitPrice,
                'margin_percent' => $marginPercent,
                'margin_floor_status' => $guardrail['margin_floor_status'],
                'margin_cap_status' => $guardrail['margin_cap_status'],
                'minimum_price_status' => $guardrail['minimum_price_status'],
                'tax_base' => $tax['tax_base'],
                'tax_percent' => $tax['tax_percent'],
                'tax_mode' => $tax['tax_mode'],
                'tax_class' => $tax['tax_class'],
                'tax_amount' => $tax['tax_amount'],
                'line_total' => $tax['line_total'],
                'cost_reference' => [
                    'source' => $context->costReference['source'] ?? 'none',
                    'value' => $context->costReference['value'] ?? null,
                    'reference_type' => $context->costReference['reference_type'] ?? null,
                    'reference_id' => $context->costReference['reference_id'] ?? null,
                ],
                'dynamic_pricing_effect' => [
                    'price_delta' => round($unitPrice - $context->referencePrice, 2),
                    'discount_amount' => $dynamicDiscountAmount,
                    'source_snapshot' => $context->sourceSnapshot,
                ],
            ],
            'applied' => $applied,
            'rejected' => $rejected,
            'reason_codes' => array_values(array_unique([
                ...$reasonCodes,
                ...$guardrail['reason_codes'],
            ])),
            'approval' => $guardrail['approval'],
        ];
    }

    /**
     * @return array{
     *   result: PolicyEvaluationResult,
     *   reason_codes: list<string>,
     *   approval: array<string, mixed>,
     *   margin_floor_status: string,
     *   margin_cap_status: string,
     *   minimum_price_status: string
     * }
     */
    private function guardrail(
        PricingContext $context,
        bool $enabled,
        float $netUnitPrice,
        ?float $marginPercent,
        float $effectiveDiscountPercent
    ): array {
        $minimumMargin = $this->configuration->minimumMarginPercent();
        $minimumPrice = $this->configuration->minimumUnitPrice();
        $maximumDiscount = $this->configuration->maximumDiscountPercent();
        $marginViolated = $enabled && $marginPercent !== null && $marginPercent < $minimumMargin;
        $minimumPriceViolated = $enabled && $netUnitPrice < $minimumPrice;
        $maximumDiscountViolated = $enabled && $effectiveDiscountPercent > $maximumDiscount;
        $threshold = $enabled
            ? collect($this->configuration->approvalThresholds())
                ->first(fn (array $candidate): bool => $effectiveDiscountPercent >= (float) $candidate['min_discount_percent'])
            : null;
        $reasonCodes = [];

        if ($marginViolated) {
            $reasonCodes[] = 'PRICING.MINIMUM_MARGIN_VIOLATED';
        }
        if ($minimumPriceViolated) {
            $reasonCodes[] = 'PRICING.MINIMUM_PRICE_VIOLATED';
        }
        if ($maximumDiscountViolated) {
            $reasonCodes[] = 'PRICING.MAXIMUM_DISCOUNT_VIOLATED';
        }
        if (is_array($threshold)) {
            $reasonCodes[] = 'PRICING.APPROVAL_THRESHOLD_REACHED';
        }

        $requiresDecision = $reasonCodes !== [];
        $action = is_array($threshold)
            ? (string) ($threshold['action_mode'] ?? 'approval')
            : $this->configuration->violationAction();
        $result = ! $requiresDecision
            ? PolicyEvaluationResult::Allowed
            : ($action === 'deny'
                ? PolicyEvaluationResult::Denied
                : PolicyEvaluationResult::RequiresApproval);
        if ($result === PolicyEvaluationResult::RequiresApproval && $context->approvalContext) {
            $result = PolicyEvaluationResult::Allowed;
            $reasonCodes[] = 'PRICING.APPROVED_CONTEXT';
        }

        return [
            'result' => $result,
            'reason_codes' => $reasonCodes,
            'approval' => [
                'required' => $requiresDecision && ! $context->approvalContext && $action !== 'deny',
                'approved_context' => $context->approvalContext,
                'module' => is_array($threshold) ? (string) ($threshold['module'] ?? 'sales') : 'sales',
                'action' => is_array($threshold) ? (string) ($threshold['action'] ?? 'large-discount') : 'large-discount',
                'level' => is_array($threshold) ? ($threshold['level'] ?? null) : null,
                'threshold' => $threshold,
            ],
            'margin_floor_status' => $marginPercent === null
                ? 'not_applicable'
                : ($marginViolated ? 'violation' : 'pass'),
            'margin_cap_status' => $maximumDiscountViolated ? 'violation' : 'pass',
            'minimum_price_status' => $minimumPriceViolated ? 'violation' : 'pass',
        ];
    }
}
