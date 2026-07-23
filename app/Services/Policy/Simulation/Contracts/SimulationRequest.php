<?php

namespace App\Services\Policy\Simulation\Contracts;

use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationRequest implements Arrayable, JsonSerializable
{
    /**
     * @param  list<SimulationScenario>  $scenarios
     * @param  array<string, mixed>  $baselineProjectionInputs
     */
    public function __construct(
        public string $schemaVersion,
        public string $simulationId,
        public CarbonImmutable $requestedAt,
        public PolicyEvaluationRequest $baseRequest,
        public array $scenarios,
        public array $baselineProjectionInputs = []
    ) {
        if (trim($schemaVersion) === '' || trim($simulationId) === '') {
            throw new InvalidArgumentException('Simulation schema version and ID are required.');
        }
        if ($scenarios === [] || count($scenarios) > 100) {
            throw new InvalidArgumentException('Simulation requires between 1 and 100 scenarios.');
        }

        $ids = [];
        foreach ($scenarios as $scenario) {
            if (! $scenario instanceof SimulationScenario) {
                throw new InvalidArgumentException('Simulation scenarios must use the approved contract.');
            }
            if (isset($ids[$scenario->scenarioId])) {
                throw new InvalidArgumentException("Duplicate simulation scenario ID: {$scenario->scenarioId}.");
            }
            $ids[$scenario->scenarioId] = true;
        }
    }

    public function fingerprint(): string
    {
        return PolicyPayloadHasher::hash([
            'simulation_id' => $this->simulationId,
            'base_request' => $this->baseRequest->toArray(),
            'scenarios' => array_map(
                static fn (SimulationScenario $scenario): array => $scenario->toArray(),
                $this->scenarios
            ),
            'baseline_projection_inputs' => $this->baselineProjectionInputs,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'simulation_id' => $this->simulationId,
            'requested_at' => $this->requestedAt->toIso8601String(),
            'base_request' => $this->baseRequest->toArray(),
            'scenarios' => array_map(
                static fn (SimulationScenario $scenario): array => $scenario->toArray(),
                $this->scenarios
            ),
            'baseline_projection_inputs' => $this->baselineProjectionInputs,
            'fingerprint' => $this->fingerprint(),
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
