<?php

namespace App\Services\Policy;

use App\Enums\PolicyEvaluationMode;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Contracts\PolicyDecisionSnapshot;
use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use App\Services\Policy\Contracts\PolicyShadowComparison;
use LogicException;
use Psr\Log\LoggerInterface;

final readonly class PolicyDecisionGateway
{
    public function __construct(
        private EnterprisePolicyOrchestrator $orchestrator,
        private PolicyShadowComparator $shadowComparator,
        private LoggerInterface $logger
    ) {}

    public function evaluate(
        PolicyEvaluationRequest $request,
        ?PolicyDecision $legacyDecision = null
    ): PolicyDecision {
        $decision = $this->orchestrator->evaluate($request);

        if ($request->mode !== PolicyEvaluationMode::Shadow || $legacyDecision === null) {
            return $decision;
        }

        $comparison = $this->compareShadow($legacyDecision, $decision);

        return $decision->withShadowComparison($comparison);
    }

    public function compareShadow(
        PolicyDecision $legacyDecision,
        PolicyDecision $enterpriseDecision
    ): PolicyShadowComparison {
        $comparison = $this->shadowComparator->compare($legacyDecision, $enterpriseDecision);

        if (! $comparison->matches) {
            $this->logger->warning('Enterprise Policy Engine shadow mismatch.', [
                'legacy_decision_id' => $legacyDecision->decisionId,
                'enterprise_decision_id' => $enterpriseDecision->decisionId,
                'differences' => $comparison->differences,
            ]);
        }

        return $comparison;
    }

    public function snapshot(PolicyDecision $decision): PolicyDecisionSnapshot
    {
        return PolicyDecisionSnapshot::capture($decision);
    }

    public function replay(PolicyDecisionSnapshot $snapshot): PolicyDecision
    {
        return $snapshot->replay();
    }

    public function reversal(PolicyDecisionSnapshot $snapshot): never
    {
        throw new LogicException(
            'Policy reversal is a Part 2B contract stub. Existing ERP v2.0 reversal services remain authoritative.'
        );
    }
}
