<?php

namespace App\Services\Policy\Evaluators;

use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Adapters\SystemSettingPolicyAdapter;
use App\Services\Policy\Contracts\PolicyCandidate;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyEvaluator;
use App\Services\Policy\Contracts\PolicyReason;
use App\Services\Policy\Contracts\PolicyVersion;
use App\Services\Policy\Support\PolicyCandidateLookup;
use App\Services\Policy\Support\PolicyPayloadHasher;

final readonly class FinancialEvaluator implements PolicyEvaluator
{
    public function __construct(private SystemSettingPolicyAdapter $settings) {}

    public function name(): string
    {
        return 'financial';
    }

    public function evaluate(PolicyContext $context, array $candidates = []): PolicyCandidate
    {
        $pricing = PolicyCandidateLookup::effects($candidates, 'pricing')['pricing_decision'] ?? [];
        $promotion = PolicyCandidateLookup::effects($candidates, 'promotion')['promotion_decision'] ?? [];
        $subtotal = round((float) ($pricing['subtotal'] ?? 0), 2);
        $itemDiscount = round((float) ($pricing['item_discount_total'] ?? 0), 2);
        $promotionDiscount = round((float) ($promotion['discount'] ?? 0), 2);
        $taxBase = round(array_sum(array_column($pricing['lines'] ?? [], 'tax_base')), 2);
        $taxTotal = round((float) ($pricing['tax_total'] ?? 0), 2);
        $prePromotionTotal = round((float) ($pricing['pre_promotion_total'] ?? 0), 2);
        $rawGrandTotal = max(round($prePromotionTotal - $promotionDiscount, 2), 0);
        $grandTotal = $this->settings->roundTransactionTotal($rawGrandTotal);
        $roundingDelta = round($grandTotal - $rawGrandTotal, 2);
        $currency = (string) ($context->request->scope['currency'] ?? 'IDR');
        $basis = [
            'source_request_id' => $context->request->requestId,
            'source_decision_reference' => $context->request->sourceContext['parent_decision_id']
                ?? $context->request->sourceContext['original_decision_id']
                ?? null,
            'source_document_reference' => [
                'type' => $context->request->sourceContext['source_type'] ?? null,
                'id' => $context->request->sourceContext['source_id'] ?? null,
                'number' => $context->request->sourceContext['source_number'] ?? null,
            ],
            'currency' => $currency,
            'precision' => 2,
            'subtotal' => $subtotal,
            'item_discount' => $itemDiscount,
            'promotion_discount' => $promotionDiscount,
            'discount_total' => round($itemDiscount + $promotionDiscount, 2),
            'tax_base' => $taxBase,
            'tax_total' => $taxTotal,
            'raw_grand_total' => $rawGrandTotal,
            'rounding_delta' => $roundingDelta,
            'grand_total' => $grandTotal,
            'payment_basis' => [
                'method' => $context->request->operationalContext['payment_method'] ?? null,
                'settlement_reference' => $context->request->sourceContext['settlement_reference'] ?? null,
            ],
            'outstanding_basis' => $context->request->operationalContext['outstanding_basis'] ?? null,
            'reversal_basis' => [
                'original_decision_id' => $context->request->sourceContext['original_decision_id'] ?? null,
                'reference' => $context->request->sourceContext['reversal_reference'] ?? null,
            ],
            'posting_performed' => false,
        ];
        $basis['reconciliation_hash'] = PolicyPayloadHasher::hash($basis);

        return new PolicyCandidate(
            evaluator: $this->name(),
            domain: 'financial',
            priority: 80,
            result: PolicyEvaluationResult::Allowed,
            effects: [
                'financial_decision' => $basis,
                'pricing_finalization' => [
                    'promotion' => $promotion,
                    'raw_grand_total' => $rawGrandTotal,
                    'rounding_delta' => $roundingDelta,
                    'grand_total' => $grandTotal,
                ],
            ],
            reasons: [
                new PolicyReason(
                    code: 'FINANCIAL.V2_BASIS_CALCULATED',
                    severity: 'info',
                    blocking: false,
                    messageKey: 'policy.financial.v2_basis_calculated',
                    parameters: ['grand_total' => $grandTotal, 'currency' => $currency],
                    policyId: 'ERP-V2-COMPATIBILITY.FINANCIAL',
                    policyVersion: '2.0.0'
                ),
            ],
            versions: [PolicyVersion::compatibility('financial')]
        );
    }
}
