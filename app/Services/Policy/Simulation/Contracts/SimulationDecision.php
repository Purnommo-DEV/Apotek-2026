<?php

namespace App\Services\Policy\Simulation\Contracts;

use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationDecision implements Arrayable, JsonSerializable
{
    public function __construct(
        public SimulationScenario $scenario,
        public PolicyEvaluationRequest $candidateRequest,
        public PolicyDecision $policyDecision,
        public SimulationImpact $impact,
        public SimulationComparison $comparison,
        public SimulationRecommendation $recommendation
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'scenario' => $this->scenario->toArray(),
            'candidate_request' => $this->candidateRequest->toArray(),
            'policy_decision' => $this->policyDecision->toArray(),
            'impact' => $this->impact->toArray(),
            'comparison' => $this->comparison->toArray(),
            'recommendation' => $this->recommendation->toArray(),
            'committable' => false,
            'mutation_performed' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
