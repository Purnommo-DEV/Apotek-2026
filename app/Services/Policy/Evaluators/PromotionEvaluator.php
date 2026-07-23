<?php

namespace App\Services\Policy\Evaluators;

use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Adapters\PromotionPolicyAdapter;
use App\Services\Policy\Contracts\PolicyCandidate;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyEvaluator;
use App\Services\Policy\Contracts\PolicyReason;
use App\Services\Policy\Contracts\PolicyVersion;
use App\Services\Policy\Support\PolicyCandidateLookup;

final readonly class PromotionEvaluator implements PolicyEvaluator
{
    public function __construct(private PromotionPolicyAdapter $promotion) {}

    public function name(): string
    {
        return 'promotion';
    }

    public function evaluate(PolicyContext $context, array $candidates = []): PolicyCandidate
    {
        $pricing = PolicyCandidateLookup::effects($candidates, 'pricing')['pricing_decision'] ?? [];
        $promotionId = $context->request->operationalContext['promotion_id'] ?? null;
        $branchId = (int) ($context->request->scope['branch_id'] ?? 0);
        $result = $this->promotion->discount(
            $promotionId,
            $branchId,
            $pricing['lines'] ?? [],
            (float) ($pricing['pre_promotion_total'] ?? 0)
        );
        $applied = $result['promotion_id'] !== null && (float) $result['discount'] > 0;

        return new PolicyCandidate(
            evaluator: $this->name(),
            domain: 'promotion',
            priority: 50,
            result: PolicyEvaluationResult::Allowed,
            effects: [
                'promotion_decision' => $result + [
                    'applied' => $applied,
                    'quota_mutated' => false,
                ],
            ],
            reasons: [
                new PolicyReason(
                    code: $applied
                        ? 'PROMOTION.V2_PROMOTION_APPLIED'
                        : 'PROMOTION.NO_PROMOTION_APPLIED',
                    severity: 'info',
                    blocking: false,
                    messageKey: $applied
                        ? 'policy.promotion.v2_promotion_applied'
                        : 'policy.promotion.no_promotion_applied',
                    parameters: ['discount' => $result['discount']],
                    policyId: 'ERP-V2-COMPATIBILITY.PROMOTION',
                    policyVersion: '2.0.0'
                ),
            ],
            versions: [PolicyVersion::compatibility('promotion')]
        );
    }
}
