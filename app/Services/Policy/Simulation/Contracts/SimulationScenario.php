<?php

namespace App\Services\Policy\Simulation\Contracts;

use App\Enums\SimulationScenarioType;
use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationScenario implements Arrayable, JsonSerializable
{
    public ?CarbonImmutable $effectiveAt;

    /**
     * @param  array<string, mixed>  $policyOverrides
     * @param  array<string, mixed>  $scopeOverrides
     * @param  array<string, mixed>  $partyOverrides
     * @param  array<string, array<string, mixed>>  $lineOverrides
     * @param  array<string, mixed>  $operationalOverrides
     * @param  array<string, mixed>  $projectionInputs
     */
    public function __construct(
        public string $scenarioId,
        public string $name,
        public SimulationScenarioType $type,
        public array $policyOverrides = [],
        public array $scopeOverrides = [],
        public array $partyOverrides = [],
        public array $lineOverrides = [],
        public array $operationalOverrides = [],
        public array $projectionInputs = [],
        CarbonImmutable|string|null $effectiveAt = null
    ) {
        if (trim($scenarioId) === '' || trim($name) === '') {
            throw new InvalidArgumentException('Simulation scenario ID and name are required.');
        }

        $this->effectiveAt = $effectiveAt === null
            ? null
            : ($effectiveAt instanceof CarbonImmutable ? $effectiveAt : CarbonImmutable::parse($effectiveAt));
    }

    public function fingerprint(): string
    {
        return PolicyPayloadHasher::hash($this->toArray());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'scenario_id' => $this->scenarioId,
            'name' => $this->name,
            'type' => $this->type->value,
            'effective_at' => $this->effectiveAt?->toIso8601String(),
            'policy_overrides' => $this->policyOverrides,
            'scope_overrides' => $this->scopeOverrides,
            'party_overrides' => $this->partyOverrides,
            'line_overrides' => $this->lineOverrides,
            'operational_overrides' => $this->operationalOverrides,
            'projection_inputs' => $this->projectionInputs,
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
