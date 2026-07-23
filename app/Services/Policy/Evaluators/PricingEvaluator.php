<?php

namespace App\Services\Policy\Evaluators;

use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Adapters\SystemSettingPolicyAdapter;
use App\Services\Policy\Contracts\PolicyCandidate;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyEvaluator;
use App\Services\Policy\Contracts\PolicyReason;
use App\Services\Policy\Pricing\Contracts\PricingDecision;
use App\Services\Policy\Pricing\EnterpriseDynamicPricingService;
use App\Services\Policy\Pricing\PricingConfiguration;
use App\Services\Policy\Support\PolicyCandidateLookup;

final readonly class PricingEvaluator implements PolicyEvaluator
{
    public function __construct(
        private EnterpriseDynamicPricingService $dynamicPricing,
        private PricingConfiguration $configuration,
        private SystemSettingPolicyAdapter $settings
    ) {}

    public function name(): string
    {
        return 'pricing';
    }

    public function evaluate(PolicyContext $context, array $candidates = []): PolicyCandidate
    {
        $batchDecision = PolicyCandidateLookup::effects($candidates, 'batch')['batch_decision'] ?? [];
        $decisions = $this->dynamicPricing->evaluate($context, $batchDecision);
        $pricedLines = array_map(
            fn (PricingDecision $decision): array => $decision->toArray(),
            $decisions
        );
        $version = $this->configuration->version($context->request->effectiveAt);
        $policy = $this->settings->compatibilityPolicy();
        $result = collect($decisions)->reduce(
            fn (PolicyEvaluationResult $current, PricingDecision $decision): PolicyEvaluationResult => $decision->result->priority() > $current->priority()
                ? $decision->result
                : $current,
            PolicyEvaluationResult::Allowed
        );
        $reasons = [];
        $restrictions = [];

        foreach ($decisions as $decision) {
            foreach ($decision->reasonCodes as $reasonCode) {
                $reasons[] = new PolicyReason(
                    code: $reasonCode,
                    severity: $decision->result === PolicyEvaluationResult::Allowed ? 'info' : 'warning',
                    blocking: $decision->result !== PolicyEvaluationResult::Allowed,
                    messageKey: 'policy.'.strtolower(str_replace('.', '_', $reasonCode)),
                    subject: [
                        'line_id' => $decision->line['line_id'] ?? null,
                        'medicine_id' => $decision->line['medicine_id'] ?? null,
                        'medicine_stock_id' => $decision->line['medicine_stock_id'] ?? null,
                    ],
                    policyId: 'ERP-V21-004.DYNAMIC-PRICING',
                    policyVersion: $version->version
                );
            }

            if ($decision->result === PolicyEvaluationResult::Allowed) {
                continue;
            }

            $code = $decision->result === PolicyEvaluationResult::RequiresApproval
                ? 'APPROVAL.PRICING_REQUIRED'
                : 'PRICING.GUARDRAIL_DENIED';
            $restrictions[] = [
                'code' => $code,
                'severity' => 'error',
                'blocking' => true,
                'message_key' => 'policy.'.strtolower(str_replace('.', '_', $code)),
                'subject' => [
                    'line_id' => $decision->line['line_id'] ?? null,
                    'medicine_id' => $decision->line['medicine_id'] ?? null,
                    'medicine_stock_id' => $decision->line['medicine_stock_id'] ?? null,
                ],
                'parameters' => [
                    'approval' => $decision->approval,
                    'reason_codes' => $decision->reasonCodes,
                ],
                'policy_id' => 'ERP-V21-004.DYNAMIC-PRICING',
                'policy_version' => $version->version,
                'acknowledgement_required' => false,
            ];
            $reasons[] = new PolicyReason(
                code: $code,
                severity: 'error',
                blocking: true,
                messageKey: 'policy.'.strtolower(str_replace('.', '_', $code)),
                subject: [
                    'line_id' => $decision->line['line_id'] ?? null,
                    'medicine_id' => $decision->line['medicine_id'] ?? null,
                ],
                parameters: ['approval' => $decision->approval],
                policyId: 'ERP-V21-004.DYNAMIC-PRICING',
                policyVersion: $version->version
            );
        }

        if ($reasons === []) {
            $reasons[] = new PolicyReason(
                code: $version->enabled
                    ? 'PRICING.DYNAMIC_POLICY_EVALUATED'
                    : 'PRICING.V2_COMPATIBILITY_EVALUATED',
                severity: 'info',
                blocking: false,
                messageKey: $version->enabled
                    ? 'policy.pricing.dynamic_policy_evaluated'
                    : 'policy.pricing.v2_compatibility_evaluated',
                policyId: 'ERP-V21-004.DYNAMIC-PRICING',
                policyVersion: $version->version
            );
        }

        $appliedModifiers = collect($pricedLines)
            ->flatMap(fn (array $line): array => $line['applied_modifiers'] ?? [])
            ->values()
            ->all();
        $rejectedModifiers = collect($pricedLines)
            ->flatMap(fn (array $line): array => $line['rejected_modifiers'] ?? [])
            ->values()
            ->all();
        $nearExpiryApplied = collect($appliedModifiers)
            ->contains(fn (array $modifier): bool => ($modifier['strategy'] ?? null) === 'near_expired');

        return new PolicyCandidate(
            evaluator: $this->name(),
            domain: 'pricing',
            priority: 40,
            result: $result,
            effects: [
                'pricing_decision' => [
                    'lines' => $pricedLines,
                    'subtotal' => round(array_sum(array_column($pricedLines, 'subtotal')), 2),
                    'item_discount_total' => round(array_sum(array_column($pricedLines, 'discount_amount')), 2),
                    'dynamic_discount_total' => round(array_sum(array_column($pricedLines, 'dynamic_discount_amount')), 2),
                    'tax_total' => round(array_sum(array_column($pricedLines, 'tax_amount')), 2),
                    'pre_promotion_total' => round(array_sum(array_column($pricedLines, 'line_total')), 2),
                    'pricing_policy' => $policy['pricing_policy'],
                    'rounding_policy' => $policy['rounding_policy'],
                    'rounding_method' => $policy['rounding_method'],
                    'transaction_rounding_policy' => $policy['transaction_rounding_policy'],
                    'applied_modifiers' => $appliedModifiers,
                    'rejected_modifiers' => $rejectedModifiers,
                    'margin_floor_status' => $this->aggregateStatus($pricedLines, 'margin_floor_status'),
                    'margin_cap_status' => $this->aggregateStatus($pricedLines, 'margin_cap_status'),
                    'minimum_price_status' => $this->aggregateStatus($pricedLines, 'minimum_price_status'),
                    'dynamic_pricing_enabled' => $version->enabled,
                    'dynamic_pricing_mode' => $version->mode,
                    'automatic_near_expiry_discount' => $nearExpiryApplied,
                    'pricing_version' => $version->toArray(),
                    'pricing_comparison' => [
                        'matches' => collect($pricedLines)->every(
                            fn (array $line): bool => (bool) ($line['pricing_comparison']['matches'] ?? false)
                        ),
                        'difference_count' => collect($pricedLines)
                            ->sum(fn (array $line): int => (int) ($line['pricing_comparison']['difference_count'] ?? 0)),
                    ],
                    'snapshot_required' => true,
                ],
            ],
            reasons: $reasons,
            versions: [$version->toPolicyVersion()],
            restrictions: $restrictions
        );
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function aggregateStatus(array $lines, string $field): string
    {
        $statuses = array_column($lines, $field);
        if (in_array('violation', $statuses, true)) {
            return 'violation';
        }

        return in_array('pass', $statuses, true) ? 'pass' : 'not_applicable';
    }
}
