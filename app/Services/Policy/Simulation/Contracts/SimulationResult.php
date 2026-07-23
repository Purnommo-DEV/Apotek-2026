<?php

namespace App\Services\Policy\Simulation\Contracts;

use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationResult implements Arrayable, JsonSerializable
{
    private string $resultHash;

    /**
     * @param  list<SimulationDecision>  $decisions
     * @param  array<string, mixed>  $readOnlyProof
     */
    public function __construct(
        public string $simulationId,
        public SimulationSnapshot $currentSnapshot,
        public array $decisions,
        public SimulationSummary $summary,
        public array $readOnlyProof,
        public CarbonImmutable $completedAt
    ) {
        $this->resultHash = PolicyPayloadHasher::hash($this->hashPayload());
    }

    public function resultHash(): string
    {
        return $this->resultHash;
    }

    public function verify(): bool
    {
        return hash_equals($this->resultHash, PolicyPayloadHasher::hash($this->hashPayload()));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->hashPayload() + [
            'result_hash' => $this->resultHash,
            'persistence' => 'none',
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

    /**
     * @return array<string, mixed>
     */
    private function hashPayload(): array
    {
        return [
            'schema_version' => '1.0',
            'simulation_id' => $this->simulationId,
            'current_snapshot' => $this->currentSnapshot->toArray(),
            'decisions' => array_map(
                static fn (SimulationDecision $decision): array => $decision->toArray(),
                $this->decisions
            ),
            'summary' => $this->summary->toArray(),
            'read_only_proof' => $this->readOnlyProof,
            'completed_at' => $this->completedAt->toIso8601String(),
        ];
    }
}
