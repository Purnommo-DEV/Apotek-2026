<?php

namespace App\Services\Regulatory\Contracts;

use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class CanonicalRegulatorySnapshot implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $sourceLineage
     * @param  array<string, mixed>  $resolutionLineage
     * @param  array<string, mixed>  $package
     * @param  array<string, mixed>  $facility
     * @param  array<string, mixed>  $parties
     * @param  array<string, mixed>|null  $authority
     * @param  list<array<string, mixed>>  $documents
     * @param  list<array<string, mixed>>  $evidence
     * @param  array<string, mixed>  $integrity
     */
    public function __construct(
        public string $schemaVersion,
        public string $canonicalizationVersion,
        public string $snapshotUid,
        public string $state,
        public CarbonImmutable $capturedAt,
        public CarbonImmutable $effectiveAt,
        public string $locale,
        public array $sourceLineage,
        public array $resolutionLineage,
        public array $package,
        public array $facility,
        public array $parties,
        public ?array $authority,
        public array $documents,
        public array $evidence,
        public array $integrity,
        public string $snapshotHash
    ) {}

    public function verifyIntegrity(): bool
    {
        $payload = $this->toArray();
        unset($payload['snapshot_hash']);

        return hash_equals($this->snapshotHash, RegulatoryPayloadHasher::hash($payload));
    }

    /**
     * Rehydrate a persisted snapshot without consulting current master data.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = [
            'schema_version',
            'canonicalization_version',
            'snapshot_uid',
            'state',
            'captured_at',
            'effective_at',
            'locale',
            'source_lineage',
            'resolution_lineage',
            'package',
            'facility',
            'parties',
            'documents',
            'evidence',
            'integrity',
            'snapshot_hash',
        ];

        foreach ($required as $field) {
            if (! array_key_exists($field, $payload)) {
                throw new InvalidArgumentException("Canonical regulatory snapshot {$field} is required.");
            }
        }

        $providedHash = (string) $payload['snapshot_hash'];
        unset($payload['snapshot_hash']);
        $computedHash = RegulatoryPayloadHasher::hash($payload);

        if (! hash_equals($providedHash, $computedHash)) {
            throw new \App\Services\Regulatory\Exceptions\RegulatoryException(
                'REG.SNAPSHOT.INTEGRITY_FAILED',
                'Persisted canonical regulatory snapshot hash does not match its payload.',
                ['snapshot_uid' => $payload['snapshot_uid']]
            );
        }

        return new self(
            schemaVersion: (string) $payload['schema_version'],
            canonicalizationVersion: (string) $payload['canonicalization_version'],
            snapshotUid: (string) $payload['snapshot_uid'],
            state: (string) $payload['state'],
            capturedAt: CarbonImmutable::parse($payload['captured_at']),
            effectiveAt: CarbonImmutable::parse($payload['effective_at']),
            locale: (string) $payload['locale'],
            sourceLineage: is_array($payload['source_lineage']) ? $payload['source_lineage'] : [],
            resolutionLineage: is_array($payload['resolution_lineage']) ? $payload['resolution_lineage'] : [],
            package: is_array($payload['package']) ? $payload['package'] : [],
            facility: is_array($payload['facility']) ? $payload['facility'] : [],
            parties: is_array($payload['parties']) ? $payload['parties'] : [],
            authority: is_array($payload['authority'] ?? null) ? $payload['authority'] : null,
            documents: is_array($payload['documents']) ? array_values($payload['documents']) : [],
            evidence: is_array($payload['evidence']) ? array_values($payload['evidence']) : [],
            integrity: is_array($payload['integrity']) ? $payload['integrity'] : [],
            snapshotHash: $providedHash
        );
    }

    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'canonicalization_version' => $this->canonicalizationVersion,
            'snapshot_uid' => $this->snapshotUid,
            'state' => $this->state,
            'captured_at' => $this->capturedAt->toIso8601String(),
            'effective_at' => $this->effectiveAt->toIso8601String(),
            'locale' => $this->locale,
            'source_lineage' => $this->sourceLineage,
            'resolution_lineage' => $this->resolutionLineage,
            'package' => $this->package,
            'facility' => $this->facility,
            'parties' => $this->parties,
            'authority' => $this->authority,
            'documents' => $this->documents,
            'evidence' => $this->evidence,
            'integrity' => $this->integrity,
            'snapshot_hash' => $this->snapshotHash,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
