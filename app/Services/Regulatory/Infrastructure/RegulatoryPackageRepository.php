<?php

namespace App\Services\Regulatory\Infrastructure;

use App\Models\RegulatoryDocumentInstance;
use App\Models\RegulatoryDocumentPackage as RegulatoryDocumentPackageModel;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use App\Services\Regulatory\Contracts\CanonicalSourceSnapshot;
use App\Services\Regulatory\Contracts\RegulatoryDocumentPackage;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Contracts\RegulatoryResolutionPlan;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use App\Services\Regulatory\Support\RegulatorySandboxMarker;
use Illuminate\Support\Facades\DB;

final class RegulatoryPackageRepository
{
    public function persist(
        CanonicalSourceSnapshot $source,
        RegulatoryResolutionPlan $resolution,
        RegulatoryDocumentPackage $package,
        CanonicalRegulatorySnapshot $snapshot,
        RegulatoryOperationContext $context
    ): RegulatoryDocumentPackageModel {
        return DB::transaction(function () use (
            $source,
            $resolution,
            $package,
            $snapshot,
            $context
        ): RegulatoryDocumentPackageModel {
            $sandboxMarker = RegulatorySandboxMarker::fromEvidence($source->evidence);
            $idempotencyHash = RegulatoryPayloadHasher::hash($context->idempotencyKey);
            $stored = RegulatoryDocumentPackageModel::query()->firstOrCreate([
                'idempotency_key_hash' => $idempotencyHash,
                'intent' => $context->intent,
                'mode' => $context->mode,
            ], [
                'package_uid' => $package->packageUid,
                'schema_version' => $package->schemaVersion,
                'canonicalization_version' => $source->canonicalizationVersion,
                'source_type' => $package->sourceType,
                'source_id' => $package->sourceId,
                'source_number' => $package->sourceNumber,
                'source_version' => $package->sourceVersion,
                'branch_id' => $source->scope['branch_id'] ?? null,
                'source_snapshot_hash' => $package->sourceSnapshotHash,
                'rule_set_hash' => $package->ruleSetHash,
                'resolution_hash' => $package->resolutionHash,
                'package_hash' => $package->packageHash,
                'version' => $package->version,
                'revision' => $package->revision,
                'status' => $package->status,
                'source_snapshot' => $source->toArray(),
                'resolution_plan' => $resolution->toArray(),
                'canonical_snapshot' => $snapshot->toArray(),
                'actor_type' => $context->actorType(),
                'actor_identifier' => $context->actorIdentifier(),
                'actor_user_id' => $context->actorUserId(),
                'resolved_at' => $resolution->resolvedAt,
                'metadata' => [
                    'request_id' => $context->requestId,
                    'correlation_id' => $context->correlationId,
                    'authoritative' => false,
                    'sandbox' => $sandboxMarker,
                ],
            ]);

            if (! hash_equals($stored->source_snapshot_hash, $source->sourceHash)
                || ! hash_equals($stored->package_hash, $package->packageHash)) {
                throw new RegulatoryException(
                    'REG.IDEMPOTENCY.KEY_REUSED',
                    'The regulatory idempotency key was reused for different content.',
                    ['package_uid' => $stored->package_uid]
                );
            }

            $documents = collect($snapshot->documents)
                ->keyBy(fn (array $document): string => (string) $document['document_uid']);
            foreach ($package->documents as $plan) {
                $document = $documents->get($plan->documentUid, []);
                $ruleId = $plan->ruleReferences[0]['rule_id'] ?? null;
                RegulatoryDocumentInstance::query()->firstOrCreate([
                    'document_uid' => $plan->documentUid,
                ], [
                    'regulatory_document_package_id' => $stored->id,
                    'document_type_id' => $plan->documentTypeId,
                    'document_type_code' => $plan->documentTypeCode,
                    'regulatory_rule_id' => $ruleId,
                    'document_number' => null,
                    'grouping_key' => $plan->groupingKey,
                    'status' => 'planned',
                    'revision' => $package->revision,
                    'source_line_ids' => $plan->sourceLineIds,
                    'rule_references' => $plan->ruleReferences,
                    'canonical_payload' => $document,
                    'content_hash' => (string) ($document['content_hash']
                        ?? RegulatoryPayloadHasher::hash($document)),
                    'metadata' => [
                        'shadow' => $context->mode === 'shadow',
                        'authoritative' => false,
                        'sandbox' => $sandboxMarker,
                    ],
                ]);
            }

            return $stored->load('documents');
        });
    }
}
