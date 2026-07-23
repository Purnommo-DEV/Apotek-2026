<?php

namespace App\Services\Policy\Simulation;

use App\Enums\PolicyEvaluationMode;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use App\Services\Policy\PolicyDecisionGateway;
use App\Services\Policy\Simulation\Contracts\SimulationRequest;
use App\Services\Policy\Simulation\Contracts\SimulationScenario;
use App\Services\Policy\Support\PolicyFactCache;
use App\Services\Policy\Support\PolicyPayloadHasher;

final readonly class SimulationPolicyRunner
{
    public function __construct(
        private PolicyDecisionGateway $gateway,
        private PolicyFactCache $factCache,
        private SimulationConfiguration $configuration
    ) {}

    public function current(SimulationRequest $request): PolicyDecision
    {
        return $this->gateway->evaluate($this->currentRequest($request->baseRequest, $request->simulationId));
    }

    /**
     * @return array{request: PolicyEvaluationRequest, decision: PolicyDecision}
     */
    public function scenario(SimulationRequest $request, SimulationScenario $scenario): array
    {
        $candidateRequest = $this->scenarioRequest($request->baseRequest, $request->simulationId, $scenario);
        $overrides = $this->configuration->policyOverrides($scenario);
        $decision = $this->factCache->withSettingOverrides(
            $overrides,
            fn (): PolicyDecision => $this->gateway->evaluate($candidateRequest)
        );

        return ['request' => $candidateRequest, 'decision' => $decision];
    }

    /**
     * Evaluate the active policy on the same scope and effective date used by a
     * scope-changing scenario so comparison never confuses filtering with impact.
     *
     * @return array{request: PolicyEvaluationRequest, decision: PolicyDecision}
     */
    public function scopedBaseline(SimulationRequest $request, SimulationScenario $scenario): array
    {
        $base = $request->baseRequest;
        $fingerprint = PolicyPayloadHasher::hash([
            'simulation_id' => $request->simulationId,
            'source_request_id' => $base->requestId,
            'scenario_id' => $scenario->scenarioId,
            'mode' => 'scoped_baseline',
            'scope' => $scenario->scopeOverrides,
            'effective_at' => $scenario->effectiveAt?->toIso8601String(),
        ]);
        $operational = $base->operationalContext;
        $operational['source_snapshot'] = false;
        $operational['simulation_snapshot'] = true;
        $operational['simulation'] = true;
        $operational['simulation_id'] = $request->simulationId;
        $operational['simulation_scenario_id'] = $scenario->scenarioId;
        $operational['simulation_comparison_baseline'] = true;
        $baselineRequest = new PolicyEvaluationRequest(
            schemaVersion: $base->schemaVersion,
            requestId: 'SIM-BASELINE-'.strtoupper(substr($fingerprint, 0, 20)),
            correlationId: 'SIM-'.strtoupper(substr($fingerprint, 0, 20)),
            idempotencyKey: 'simulation-baseline-'.substr($fingerprint, 0, 24),
            mode: PolicyEvaluationMode::Preview,
            intent: $base->intent,
            requestedAt: $base->requestedAt,
            effectiveAt: $scenario->effectiveAt ?? $base->effectiveAt,
            actor: $base->actor,
            scope: array_replace($base->scope, $scenario->scopeOverrides),
            sourceContext: $base->sourceContext + [
                'simulation_id' => $request->simulationId,
                'simulation_scenario_id' => $scenario->scenarioId,
                'comparison_baseline' => true,
            ],
            parties: $base->parties,
            lines: $base->lines,
            operationalContext: $operational,
            factEvidence: $base->factEvidence + ['simulation_mode' => 'scoped_baseline'],
            clientExpectation: $base->clientExpectation
        );

        return [
            'request' => $baselineRequest,
            'decision' => $this->gateway->evaluate($baselineRequest),
        ];
    }

    private function currentRequest(PolicyEvaluationRequest $base, string $simulationId): PolicyEvaluationRequest
    {
        $fingerprint = PolicyPayloadHasher::hash([
            'simulation_id' => $simulationId,
            'source_request_id' => $base->requestId,
            'mode' => 'current',
        ]);

        return new PolicyEvaluationRequest(
            schemaVersion: $base->schemaVersion,
            requestId: 'SIM-CURRENT-'.strtoupper(substr($fingerprint, 0, 20)),
            correlationId: 'SIM-'.strtoupper(substr($fingerprint, 0, 20)),
            idempotencyKey: 'simulation-current-'.substr($fingerprint, 0, 24),
            mode: PolicyEvaluationMode::Preview,
            intent: $base->intent,
            requestedAt: $base->requestedAt,
            effectiveAt: $base->effectiveAt,
            actor: $base->actor,
            scope: $base->scope,
            sourceContext: $base->sourceContext + ['simulation_id' => $simulationId],
            parties: $base->parties,
            lines: $base->lines,
            operationalContext: $base->operationalContext + ['simulation' => true],
            factEvidence: $base->factEvidence + ['simulation_mode' => 'current_snapshot'],
            clientExpectation: $base->clientExpectation
        );
    }

    private function scenarioRequest(
        PolicyEvaluationRequest $base,
        string $simulationId,
        SimulationScenario $scenario
    ): PolicyEvaluationRequest {
        $fingerprint = PolicyPayloadHasher::hash([
            'simulation_id' => $simulationId,
            'source_request_id' => $base->requestId,
            'scenario' => $scenario->toArray(),
        ]);
        $operational = array_replace_recursive(
            $base->operationalContext,
            $scenario->operationalOverrides
        );
        $operational['source_snapshot'] = false;
        $operational['simulation_snapshot'] = true;
        $operational['simulation'] = true;
        $operational['simulation_id'] = $simulationId;
        $operational['simulation_scenario_id'] = $scenario->scenarioId;

        return new PolicyEvaluationRequest(
            schemaVersion: $base->schemaVersion,
            requestId: 'SIM-SCENARIO-'.strtoupper(substr($fingerprint, 0, 20)),
            correlationId: 'SIM-'.strtoupper(substr($fingerprint, 0, 20)),
            idempotencyKey: 'simulation-scenario-'.substr($fingerprint, 0, 24),
            mode: PolicyEvaluationMode::Preview,
            intent: $base->intent,
            requestedAt: $base->requestedAt,
            effectiveAt: $scenario->effectiveAt ?? $base->effectiveAt,
            actor: $base->actor,
            scope: array_replace($base->scope, $scenario->scopeOverrides),
            sourceContext: $base->sourceContext + [
                'simulation_id' => $simulationId,
                'simulation_scenario_id' => $scenario->scenarioId,
                'parent_request_id' => $base->requestId,
            ],
            parties: array_replace_recursive($base->parties, $scenario->partyOverrides),
            lines: $this->scenarioLines($base->lines, $scenario),
            operationalContext: $operational,
            factEvidence: $base->factEvidence + [
                'simulation_mode' => 'candidate',
                'scenario_fingerprint' => $scenario->fingerprint(),
                'policy_overrides' => $this->configuration->policyOverrides($scenario),
            ],
            clientExpectation: $base->clientExpectation
        );
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function scenarioLines(array $lines, SimulationScenario $scenario): array
    {
        $global = is_array($scenario->lineOverrides['*'] ?? null)
            ? $scenario->lineOverrides['*']
            : [];

        return array_values(array_map(function (array $line) use ($scenario, $global): array {
            $lineId = (string) ($line['line_id'] ?? '');
            $specific = is_array($scenario->lineOverrides[$lineId] ?? null)
                ? $scenario->lineOverrides[$lineId]
                : [];

            return array_replace_recursive($line, $global, $specific);
        }, $lines));
    }
}
