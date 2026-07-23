<?php

namespace App\Services\Policy;

use App\Enums\PolicyDecisionState;
use App\Enums\PolicyEvaluationResult;
use App\Services\Policy\Contracts\PolicyCandidate;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;

final class PolicyResolver
{
    /**
     * @param  list<PolicyCandidate>  $candidates
     */
    public function resolve(PolicyContext $context, array $candidates): PolicyDecision
    {
        usort($candidates, fn (PolicyCandidate $left, PolicyCandidate $right): int => [
            $left->priority,
            $left->evaluator,
        ] <=> [
            $right->priority,
            $right->evaluator,
        ]);

        $outcome = PolicyEvaluationResult::Allowed;
        $restrictions = [];
        $warnings = [];
        $reasons = [];
        $versions = [];
        $sections = [
            'eligibility' => [],
            'batch_decision' => [],
            'pricing_decision' => [],
            'inventory_decision' => [],
            'financial_decision' => [],
            'approval_decision' => [],
        ];

        foreach ($candidates as $candidate) {
            if ($candidate->result->priority() > $outcome->priority()) {
                $outcome = $candidate->result;
            }

            $restrictions = [...$restrictions, ...$candidate->restrictions];
            $warnings = [...$warnings, ...$candidate->warnings];
            foreach ($candidate->reasons as $reason) {
                $reasons[] = $reason->toArray();
            }
            foreach ($candidate->versions as $version) {
                $versions[$version->policyId.'@'.$version->version] = $version->toArray();
            }

            foreach (array_keys($sections) as $section) {
                if (isset($candidate->effects[$section]) && is_array($candidate->effects[$section])) {
                    $sections[$section] = array_replace_recursive(
                        $sections[$section],
                        $candidate->effects[$section]
                    );
                }
            }

            if (isset($candidate->effects['promotion_decision'])) {
                $sections['pricing_decision']['promotion'] = $candidate->effects['promotion_decision'];
            }

            if (isset($candidate->effects['pricing_finalization'])) {
                $sections['pricing_decision'] = array_replace_recursive(
                    $sections['pricing_decision'],
                    $candidate->effects['pricing_finalization']
                );
            }
        }

        $versions = array_values($versions);
        $sections['eligibility']['result'] = $outcome->value;
        $policySetHash = PolicyPayloadHasher::hash(['versions' => $versions]);
        $state = $context->request->mode->isCommittable()
            && $outcome === PolicyEvaluationResult::Allowed
                ? PolicyDecisionState::Committable
                : PolicyDecisionState::NonCommittable;
        $clientContextHash = $context->request->clientExpectation['context_hash'] ?? null;

        if (is_string($clientContextHash)
            && $clientContextHash !== ''
            && ! hash_equals($clientContextHash, $context->contextHash)) {
            $state = PolicyDecisionState::Stale;
            $restrictions[] = [
                'code' => 'DECISION.VOLATILE_FACT_STALE',
                'severity' => 'error',
                'blocking' => true,
                'message_key' => 'policy.decision.volatile_fact_stale',
                'subject' => ['request_id' => $context->request->requestId],
                'parameters' => [],
                'policy_id' => 'ERP-V2-COMPATIBILITY.DECISION',
                'policy_version' => '2.0.0',
                'acknowledgement_required' => false,
            ];
        }

        $decisionId = 'PD-'.strtoupper(substr(PolicyPayloadHasher::hash([
            'request_id' => $context->request->requestId,
            'idempotency_key' => $context->request->idempotencyKey,
            'mode' => $context->request->mode->value,
            'context_hash' => $context->contextHash,
            'policy_set_hash' => $policySetHash,
        ]), 0, 24));
        $evaluatedAt = CarbonImmutable::now();
        $decision = new PolicyDecision(
            schemaVersion: $context->request->schemaVersion,
            decisionId: $decisionId,
            requestId: $context->request->requestId,
            correlationId: $context->request->correlationId,
            idempotencyKey: $context->request->idempotencyKey,
            mode: $context->request->mode,
            state: $state,
            outcome: $outcome,
            evaluatedAt: $evaluatedAt,
            validUntil: $evaluatedAt->addMinutes($context->request->mode->isCommittable() ? 1 : 5),
            scope: $context->request->scope,
            contextHash: $context->contextHash,
            factFingerprint: $context->factFingerprint,
            policySetHash: $policySetHash,
            snapshotHash: null,
            policyVersions: $versions,
            eligibility: $sections['eligibility'],
            restrictions: $restrictions,
            warnings: $warnings,
            batchDecision: $sections['batch_decision'],
            pricingDecision: $sections['pricing_decision'],
            inventoryDecision: $sections['inventory_decision'],
            financialDecision: $sections['financial_decision'],
            approvalDecision: $sections['approval_decision'],
            explanation: [
                'intent' => $context->request->intent,
                'candidate_count' => count($candidates),
                'candidates' => array_map(
                    fn (PolicyCandidate $candidate): array => $candidate->toArray(),
                    $candidates
                ),
                'reason_codes' => array_values(array_unique(array_column($reasons, 'code'))),
                'reasons' => $reasons,
                'resolution' => [
                    'strategy' => 'fixed_priority_then_evaluator_identity',
                    'deny_dominates' => true,
                    'requires_approval_precedes_allowed' => true,
                    'dynamic_pricing_enabled' => (bool) ($sections['pricing_decision']['dynamic_pricing_enabled'] ?? false),
                    'dynamic_pricing_mode' => $sections['pricing_decision']['dynamic_pricing_mode'] ?? null,
                ],
            ],
            parentDecisionId: $context->request->sourceContext['parent_decision_id'] ?? null,
            originalDecisionId: $context->request->sourceContext['original_decision_id'] ?? null,
            executionReceiptReference: null
        );

        return $decision->withSnapshotHash(PolicyPayloadHasher::hash([
            'decision' => $decision->toArray(),
        ]));
    }
}
