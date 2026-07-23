<?php

namespace App\Services\Policy\Simulation\Contracts;

use App\Services\Policy\Contracts\PolicyDecision;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationContext implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $operationalFacts
     * @param  array<string, mixed>  $baselineProjectionInputs
     */
    public function __construct(
        public SimulationRequest $request,
        public PolicyDecision $currentDecision,
        public SimulationSnapshot $currentSnapshot,
        public array $operationalFacts,
        public array $baselineProjectionInputs
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'request' => $this->request->toArray(),
            'current_decision' => $this->currentDecision->toArray(),
            'current_snapshot' => $this->currentSnapshot->toArray(),
            'operational_facts' => $this->operationalFacts,
            'baseline_projection_inputs' => $this->baselineProjectionInputs,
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
