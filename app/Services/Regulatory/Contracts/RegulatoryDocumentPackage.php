<?php

namespace App\Services\Regulatory\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RegulatoryDocumentPackage implements Arrayable, JsonSerializable
{
    /**
     * @param  list<RegulatoryDocumentPlan>  $documents
     * @param  array<string, mixed>  $coverage
     * @param  array<string, mixed>  $actor
     * @param  list<array<string, mixed>>  $evidence
     */
    public function __construct(
        public string $schemaVersion,
        public string $packageUid,
        public int $version,
        public int $revision,
        public string $status,
        public string $mode,
        public string $intent,
        public string $sourceType,
        public int|string $sourceId,
        public string $sourceNumber,
        public string $sourceVersion,
        public string $sourceSnapshotId,
        public string $sourceSnapshotHash,
        public string $ruleSetHash,
        public string $resolutionId,
        public string $resolutionHash,
        public array $documents,
        public array $coverage,
        public array $actor,
        public array $evidence,
        public string $packageHash,
        public CarbonImmutable $createdAt
    ) {}

    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'package_uid' => $this->packageUid,
            'version' => $this->version,
            'revision' => $this->revision,
            'status' => $this->status,
            'mode' => $this->mode,
            'intent' => $this->intent,
            'source_type' => $this->sourceType,
            'source_id' => $this->sourceId,
            'source_number' => $this->sourceNumber,
            'source_version' => $this->sourceVersion,
            'source_snapshot_id' => $this->sourceSnapshotId,
            'source_snapshot_hash' => $this->sourceSnapshotHash,
            'rule_set_hash' => $this->ruleSetHash,
            'resolution_id' => $this->resolutionId,
            'resolution_hash' => $this->resolutionHash,
            'documents' => array_map(
                fn (RegulatoryDocumentPlan $document): array => $document->toArray(),
                $this->documents
            ),
            'coverage' => $this->coverage,
            'actor' => $this->actor,
            'evidence' => $this->evidence,
            'package_hash' => $this->packageHash,
            'created_at' => $this->createdAt->toIso8601String(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
