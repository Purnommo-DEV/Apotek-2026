<?php

namespace App\Services\Regulatory\Contracts;

use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class CanonicalSourceSnapshot implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $scope
     * @param  array<string, mixed>  $parties
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $approvals
     * @param  list<array<string, mixed>>  $policyReferences
     * @param  list<array<string, mixed>>  $evidence
     */
    public function __construct(
        public string $schemaVersion,
        public string $snapshotId,
        public string $snapshotType,
        public string $sourceType,
        public int|string $sourceId,
        public string $sourceNumber,
        public string $sourceVersion,
        public CarbonImmutable $capturedAt,
        public CarbonImmutable $effectiveAt,
        public ?CarbonImmutable $approvedAt,
        public string $sourceStatus,
        public bool $sourceEligibility,
        public string $requestId,
        public string $correlationId,
        public string $idempotencyKey,
        public string $intent,
        public array $actor,
        public array $scope,
        public array $parties,
        public array $lines,
        public array $approvals,
        public array $policyReferences,
        public array $evidence,
        public string $canonicalizationVersion,
        public string $sourceHash
    ) {
        foreach ([
            'schemaVersion' => $schemaVersion,
            'snapshotId' => $snapshotId,
            'snapshotType' => $snapshotType,
            'sourceType' => $sourceType,
            'sourceNumber' => $sourceNumber,
            'sourceVersion' => $sourceVersion,
            'requestId' => $requestId,
            'correlationId' => $correlationId,
            'idempotencyKey' => $idempotencyKey,
            'intent' => $intent,
            'canonicalizationVersion' => $canonicalizationVersion,
            'sourceHash' => $sourceHash,
        ] as $field => $value) {
            if (trim((string) $value) === '') {
                throw new InvalidArgumentException("Canonical source snapshot {$field} is required.");
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        $payload += [
            'approved_at' => null,
            'approvals' => [],
            'policy_references' => [],
            'evidence' => [],
        ];

        $required = [
            'schema_version',
            'snapshot_id',
            'snapshot_type',
            'source_type',
            'source_id',
            'source_number',
            'source_version',
            'captured_at',
            'effective_at',
            'source_status',
            'source_eligibility',
            'request_id',
            'correlation_id',
            'idempotency_key',
            'intent',
            'actor',
            'scope',
            'parties',
            'lines',
            'canonicalization_version',
        ];

        foreach ($required as $field) {
            if (! array_key_exists($field, $payload)) {
                throw new InvalidArgumentException("Canonical source snapshot {$field} is required.");
            }
        }

        $providedHash = isset($payload['source_hash']) ? (string) $payload['source_hash'] : null;
        unset($payload['source_hash']);
        $computedHash = RegulatoryPayloadHasher::hash($payload);

        if ($providedHash !== null && ! hash_equals($providedHash, $computedHash)) {
            throw new RegulatoryException(
                'REG.SNAPSHOT.INTEGRITY_FAILED',
                'Canonical source snapshot hash does not match its payload.',
                ['snapshot_id' => $payload['snapshot_id']]
            );
        }

        return new self(
            schemaVersion: (string) $payload['schema_version'],
            snapshotId: (string) $payload['snapshot_id'],
            snapshotType: (string) $payload['snapshot_type'],
            sourceType: (string) $payload['source_type'],
            sourceId: is_int($payload['source_id']) ? $payload['source_id'] : (string) $payload['source_id'],
            sourceNumber: (string) $payload['source_number'],
            sourceVersion: (string) $payload['source_version'],
            capturedAt: CarbonImmutable::parse($payload['captured_at']),
            effectiveAt: CarbonImmutable::parse($payload['effective_at']),
            approvedAt: filled($payload['approved_at'] ?? null)
                ? CarbonImmutable::parse($payload['approved_at'])
                : null,
            sourceStatus: (string) $payload['source_status'],
            sourceEligibility: (bool) $payload['source_eligibility'],
            requestId: (string) $payload['request_id'],
            correlationId: (string) $payload['correlation_id'],
            idempotencyKey: (string) $payload['idempotency_key'],
            intent: (string) $payload['intent'],
            actor: is_array($payload['actor']) ? $payload['actor'] : [],
            scope: is_array($payload['scope']) ? $payload['scope'] : [],
            parties: is_array($payload['parties']) ? $payload['parties'] : [],
            lines: is_array($payload['lines']) ? array_values($payload['lines']) : [],
            approvals: is_array($payload['approvals']) ? array_values($payload['approvals']) : [],
            policyReferences: is_array($payload['policy_references'])
                ? array_values($payload['policy_references'])
                : [],
            evidence: is_array($payload['evidence']) ? array_values($payload['evidence']) : [],
            canonicalizationVersion: (string) $payload['canonicalization_version'],
            sourceHash: $providedHash ?? $computedHash
        );
    }

    public function verifyIntegrity(): bool
    {
        $payload = $this->toArray();
        unset($payload['source_hash']);

        return hash_equals($this->sourceHash, RegulatoryPayloadHasher::hash($payload));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'snapshot_id' => $this->snapshotId,
            'snapshot_type' => $this->snapshotType,
            'source_type' => $this->sourceType,
            'source_id' => $this->sourceId,
            'source_number' => $this->sourceNumber,
            'source_version' => $this->sourceVersion,
            'captured_at' => $this->capturedAt->toIso8601String(),
            'effective_at' => $this->effectiveAt->toIso8601String(),
            'approved_at' => $this->approvedAt?->toIso8601String(),
            'source_status' => $this->sourceStatus,
            'source_eligibility' => $this->sourceEligibility,
            'request_id' => $this->requestId,
            'correlation_id' => $this->correlationId,
            'idempotency_key' => $this->idempotencyKey,
            'intent' => $this->intent,
            'actor' => $this->actor,
            'scope' => $this->scope,
            'parties' => $this->parties,
            'lines' => $this->lines,
            'approvals' => $this->approvals,
            'policy_references' => $this->policyReferences,
            'evidence' => $this->evidence,
            'canonicalization_version' => $this->canonicalizationVersion,
            'source_hash' => $this->sourceHash,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
