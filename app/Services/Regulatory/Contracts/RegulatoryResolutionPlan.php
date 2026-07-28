<?php

namespace App\Services\Regulatory\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RegulatoryResolutionPlan implements Arrayable, JsonSerializable
{
    /**
     * @param  list<RegulatoryLineDecision>  $lineDecisions
     * @param  list<RegulatoryDocumentPlan>  $documentPlans
     * @param  list<array<string, mixed>>  $blockers
     * @param  list<array<string, mixed>>  $warnings
     * @param  array<string, mixed>  $coverage
     * @param  list<array<string, mixed>>  $ruleVersions
     */
    public function __construct(
        public string $schemaVersion,
        public string $resolutionId,
        public string $status,
        public string $sourceSnapshotId,
        public string $sourceSnapshotHash,
        public string $ruleSetHash,
        public array $ruleVersions,
        public array $lineDecisions,
        public array $documentPlans,
        public array $blockers,
        public array $warnings,
        public array $coverage,
        public string $resolutionHash,
        public CarbonImmutable $resolvedAt
    ) {}

    public function isBlocked(): bool
    {
        return $this->status === 'blocked' || $this->blockers !== [];
    }

    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'resolution_id' => $this->resolutionId,
            'status' => $this->status,
            'source_snapshot_id' => $this->sourceSnapshotId,
            'source_snapshot_hash' => $this->sourceSnapshotHash,
            'rule_set_hash' => $this->ruleSetHash,
            'rule_versions' => $this->ruleVersions,
            'line_decisions' => array_map(
                fn (RegulatoryLineDecision $decision): array => $decision->toArray(),
                $this->lineDecisions
            ),
            'document_plans' => array_map(
                fn (RegulatoryDocumentPlan $plan): array => $plan->toArray(),
                $this->documentPlans
            ),
            'blockers' => $this->blockers,
            'warnings' => $this->warnings,
            'coverage' => $this->coverage,
            'resolution_hash' => $this->resolutionHash,
            'resolved_at' => $this->resolvedAt->toIso8601String(),
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
