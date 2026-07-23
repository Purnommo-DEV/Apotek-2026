<?php

namespace App\Services\Policy\Simulation;

use App\Services\Policy\Simulation\Contracts\SimulationContext;
use App\Services\Policy\Simulation\Contracts\SimulationDecision;
use App\Services\Policy\Simulation\Contracts\SimulationRequest;
use App\Services\Policy\Simulation\Contracts\SimulationResult;
use App\Services\Policy\Simulation\Contracts\SimulationSnapshot;
use App\Services\Policy\Support\PolicyFactCache;
use Carbon\CarbonImmutable;
use Throwable;

final readonly class EnterprisePolicySimulationService
{
    public function __construct(
        private SimulationPolicyRunner $policyRunner,
        private SimulationConfiguration $configuration,
        private SimulationFactProjector $factProjector,
        private SimulationProjectionService $projection,
        private SimulationComparisonService $comparison,
        private SimulationRecommendationService $recommendation,
        private SimulationSummaryService $summary,
        private SimulationReadOnlyGuard $readOnlyGuard,
        private PolicyFactCache $factCache
    ) {}

    public function simulate(SimulationRequest $request): SimulationResult
    {
        $before = $this->readOnlyGuard->capture();

        try {
            $baselineInputs = $this->configuration->projectionInputs(
                $request->baselineProjectionInputs
            );
            $currentDecision = $this->policyRunner->current($request);
            $currentFacts = $this->factProjector->project($request->baseRequest, $baselineInputs);
            $snapshot = SimulationSnapshot::capture(
                sourceRequest: $request->baseRequest->toArray(),
                currentDecision: $currentDecision->toArray(),
                operationalFacts: $currentFacts,
                databaseFingerprint: $before
            );
            $context = new SimulationContext(
                request: $request,
                currentDecision: $currentDecision,
                currentSnapshot: $snapshot,
                operationalFacts: $currentFacts,
                baselineProjectionInputs: $baselineInputs
            );
            $decisions = [];

            foreach ($request->scenarios as $scenario) {
                $scenarioContext = $context;
                if ($scenario->scopeOverrides !== [] || $scenario->effectiveAt !== null) {
                    $scopedBaseline = $this->policyRunner->scopedBaseline($request, $scenario);
                    $scopedFacts = $this->factProjector->project(
                        $scopedBaseline['request'],
                        $baselineInputs
                    );
                    $scenarioContext = new SimulationContext(
                        request: $request,
                        currentDecision: $scopedBaseline['decision'],
                        currentSnapshot: $snapshot,
                        operationalFacts: $scopedFacts,
                        baselineProjectionInputs: $baselineInputs
                    );
                }
                $run = $this->policyRunner->scenario($request, $scenario);
                $candidateInputs = $this->configuration->projectionInputs(array_replace(
                    $baselineInputs,
                    $scenario->projectionInputs
                ));
                $candidateFacts = $this->factCache->withSettingOverrides(
                    $this->configuration->policyOverrides($scenario),
                    fn (): array => $this->factProjector->project($run['request'], $candidateInputs)
                );
                $impact = $this->projection->project(
                    $scenarioContext,
                    $scenario,
                    $run['decision'],
                    $candidateFacts,
                    $candidateInputs
                );
                $comparison = $this->comparison->compare($impact);
                $recommendation = $this->recommendation->recommend(
                    $scenario,
                    $run['decision'],
                    $impact,
                    $comparison,
                    $scenarioContext->currentDecision->policySetHash
                );
                $decisions[] = new SimulationDecision(
                    scenario: $scenario,
                    candidateRequest: $run['request'],
                    policyDecision: $run['decision'],
                    impact: $impact,
                    comparison: $comparison,
                    recommendation: $recommendation
                );
            }

            $summary = $this->summary->summarize($decisions);
            $after = $this->readOnlyGuard->capture();
            $readOnlyProof = $this->readOnlyGuard->verify($before, $after);

            return new SimulationResult(
                simulationId: $request->simulationId,
                currentSnapshot: $snapshot,
                decisions: $decisions,
                summary: $summary,
                readOnlyProof: $readOnlyProof,
                completedAt: CarbonImmutable::now()
            );
        } catch (Throwable $exception) {
            $this->readOnlyGuard->verify($before, $this->readOnlyGuard->capture());

            throw $exception;
        }
    }
}
