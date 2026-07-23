<?php

namespace App\Services\Policy\Simulation\Contracts;

use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use RuntimeException;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class SimulationSnapshot implements Arrayable, JsonSerializable
{
    private string $integrityHash;

    /**
     * @param  array<string, mixed>  $sourceRequest
     * @param  array<string, mixed>  $currentDecision
     * @param  array<string, mixed>  $operationalFacts
     * @param  array<string, mixed>  $databaseFingerprint
     */
    public function __construct(
        public string $snapshotId,
        public CarbonImmutable $capturedAt,
        public array $sourceRequest,
        public array $currentDecision,
        public array $operationalFacts,
        public array $databaseFingerprint,
        ?string $integrityHash = null
    ) {
        $calculated = PolicyPayloadHasher::hash($this->hashPayload());
        if ($integrityHash !== null && ! hash_equals($integrityHash, $calculated)) {
            throw new RuntimeException('Simulation snapshot integrity verification failed.');
        }

        $this->integrityHash = $calculated;
    }

    /**
     * @param  array<string, mixed>  $sourceRequest
     * @param  array<string, mixed>  $currentDecision
     * @param  array<string, mixed>  $operationalFacts
     * @param  array<string, mixed>  $databaseFingerprint
     */
    public static function capture(
        array $sourceRequest,
        array $currentDecision,
        array $operationalFacts,
        array $databaseFingerprint
    ): self {
        $fingerprint = PolicyPayloadHasher::hash([
            'request_id' => $sourceRequest['request_id'] ?? null,
            'decision_id' => $currentDecision['decision_id'] ?? null,
            'facts_hash' => $operationalFacts['facts_hash'] ?? null,
            'database_hash' => $databaseFingerprint['combined_hash'] ?? null,
        ]);

        return new self(
            snapshotId: 'SIM-SNAP-'.strtoupper(substr($fingerprint, 0, 24)),
            capturedAt: CarbonImmutable::now(),
            sourceRequest: $sourceRequest,
            currentDecision: $currentDecision,
            operationalFacts: $operationalFacts,
            databaseFingerprint: $databaseFingerprint
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            snapshotId: (string) ($payload['snapshot_id'] ?? ''),
            capturedAt: CarbonImmutable::parse($payload['captured_at'] ?? now()),
            sourceRequest: (array) ($payload['source_request'] ?? []),
            currentDecision: (array) ($payload['current_decision'] ?? []),
            operationalFacts: (array) ($payload['operational_facts'] ?? []),
            databaseFingerprint: (array) ($payload['database_fingerprint'] ?? []),
            integrityHash: isset($payload['integrity_hash']) ? (string) $payload['integrity_hash'] : null
        );
    }

    public function integrityHash(): string
    {
        return $this->integrityHash;
    }

    public function verify(): bool
    {
        return hash_equals($this->integrityHash, PolicyPayloadHasher::hash($this->hashPayload()));
    }

    /**
     * @return array<string, mixed>
     */
    public function replay(): array
    {
        if (! $this->verify()) {
            throw new RuntimeException('Simulation snapshot integrity verification failed.');
        }

        return [
            'snapshot_id' => $this->snapshotId,
            'source_request' => $this->sourceRequest,
            'current_decision' => $this->currentDecision,
            'operational_facts' => $this->operationalFacts,
            'replay' => [
                'reevaluated' => false,
                'integrity_verified' => true,
                'persistence' => 'in_memory',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->hashPayload() + [
            'integrity_hash' => $this->integrityHash,
            'persistence' => 'in_memory',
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
            'snapshot_id' => $this->snapshotId,
            'captured_at' => $this->capturedAt->toIso8601String(),
            'source_request' => $this->sourceRequest,
            'current_decision' => $this->currentDecision,
            'operational_facts' => $this->operationalFacts,
            'database_fingerprint' => $this->databaseFingerprint,
        ];
    }
}
