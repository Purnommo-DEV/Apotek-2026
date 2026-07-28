<?php

namespace App\Services\Regulatory\Core;

use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryDocumentPackage;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Contracts\RegulatoryResolutionPlan;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;

final class RegulatoryPackageBuilder
{
    public function build(
        CanonicalSourceSnapshot $source,
        RegulatoryResolutionPlan $resolution,
        RegulatoryOperationContext $context
    ): RegulatoryDocumentPackage {
        if ($resolution->isBlocked()) {
            throw new RegulatoryException(
                'REG.PACKAGE.RESOLUTION_BLOCKED',
                'A regulatory package cannot be built from a blocked resolution.',
                ['resolution_id' => $resolution->resolutionId]
            );
        }

        $identity = RegulatoryPayloadHasher::hash([
            'source_snapshot_hash' => $source->sourceHash,
            'resolution_hash' => $resolution->resolutionHash,
            'intent' => $context->intent,
            'mode' => $context->mode,
            'idempotency_key' => $context->idempotencyKey,
        ]);
        $packageUid = 'RPK-'.strtoupper(substr($identity, 0, 24));
        $payload = [
            'schema_version' => $source->schemaVersion,
            'package_uid' => $packageUid,
            'version' => 1,
            'revision' => 1,
            'status' => 'planned',
            'mode' => $context->mode,
            'intent' => $context->intent,
            'source_type' => $source->sourceType,
            'source_id' => $source->sourceId,
            'source_number' => $source->sourceNumber,
            'source_version' => $source->sourceVersion,
            'source_snapshot_id' => $source->snapshotId,
            'source_snapshot_hash' => $source->sourceHash,
            'rule_set_hash' => $resolution->ruleSetHash,
            'resolution_id' => $resolution->resolutionId,
            'resolution_hash' => $resolution->resolutionHash,
            'documents' => array_map(fn ($document): array => $document->toArray(), $resolution->documentPlans),
            'coverage' => $resolution->coverage,
            'actor' => $context->actor,
            'evidence' => $source->evidence,
            'created_at' => $source->capturedAt->toIso8601String(),
        ];

        return new RegulatoryDocumentPackage(
            schemaVersion: $source->schemaVersion,
            packageUid: $packageUid,
            version: 1,
            revision: 1,
            status: 'planned',
            mode: $context->mode,
            intent: $context->intent,
            sourceType: $source->sourceType,
            sourceId: $source->sourceId,
            sourceNumber: $source->sourceNumber,
            sourceVersion: $source->sourceVersion,
            sourceSnapshotId: $source->snapshotId,
            sourceSnapshotHash: $source->sourceHash,
            ruleSetHash: $resolution->ruleSetHash,
            resolutionId: $resolution->resolutionId,
            resolutionHash: $resolution->resolutionHash,
            documents: $resolution->documentPlans,
            coverage: $resolution->coverage,
            actor: $context->actor,
            evidence: $source->evidence,
            packageHash: RegulatoryPayloadHasher::hash($payload),
            createdAt: $source->capturedAt
        );
    }
}
