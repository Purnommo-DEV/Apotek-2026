<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Enums\DocumentRegistryStatus;
use App\Models\DocumentPlatformArtifact;
use App\Models\DocumentPlatformDocument;
use App\Models\DocumentRegistry;
use App\Models\DocumentRegistryActivity;
use App\Models\DocumentRegistryArtifact;
use App\Models\DocumentRegistryEvidence;
use App\Services\DocumentPlatform\Ports\DocumentPlatformRegistryPort;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Illuminate\Support\Facades\DB;

final class ExistingDocumentPlatformRegistryAdapter implements DocumentPlatformRegistryPort
{
    public function publish(
        DocumentPlatformDocument $document,
        array $artifacts,
        RegulatoryOperationContext $context,
        array $signatureEvidence
    ): int {
        return DB::transaction(function () use (
            $document,
            $artifacts,
            $context,
            $signatureEvidence
        ): int {
            $document->loadMissing(['documentType', 'branch']);
            $sourceType = filled($document->source_type)
                ? (string) $document->source_type
                : DocumentPlatformDocument::class;
            $sourceId = $document->source_id === null
                ? (int) $document->id
                : (int) $document->source_id;
            $pdf = collect($artifacts)->first(
                fn (mixed $artifact): bool => $artifact instanceof DocumentPlatformArtifact
                    && (string) $artifact->format->value === 'pdf'
            );
            $pdf = $pdf instanceof DocumentPlatformArtifact ? $pdf : null;
            $sourceKey = 'enterprise-document:'.$document->document_uid;
            $typeCode = (string) $document->document_type_code;
            $sandboxMarker = is_array($document->metadata['sandbox'] ?? null)
                ? $document->metadata['sandbox']
                : null;

            $registry = DocumentRegistry::query()->firstOrCreate([
                'document_type' => $typeCode,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'source_key' => $sourceKey,
                'version' => (int) $document->revision,
            ], [
                'document_type_id' => $document->document_type_id,
                'branch_id' => $document->branch_id,
                'document_number' => (string) $document->official_document_number,
                'source_module' => 'document-platform',
                'source_number' => $document->source_number,
                'generated_by' => $context->actorUserId() ?: $document->issued_by,
                'generated_at' => $document->issued_at ?: now(),
                'published_at' => $document->issued_at ?: now(),
                'print_count' => 0,
                'status' => DocumentRegistryStatus::Published,
                'storage_disk' => $pdf?->storage_disk ?: config('document_platform.storage_disk', 'local'),
                'storage_path' => $pdf?->storage_path,
                'content_hash' => (string) $document->canonical_document_hash,
                'metadata' => [
                    'platform_document_id' => $document->id,
                    'document_uid' => $document->document_uid,
                    'source_snapshot_hash' => $document->source_snapshot_hash,
                    'template_pins' => $document->template_pins,
                    'signature_evidence' => $signatureEvidence,
                    'artifact_count' => count($artifacts),
                    'authoritative' => true,
                    'sandbox' => $sandboxMarker,
                ],
            ]);

            foreach ($artifacts as $platformArtifact) {
                if (! $platformArtifact instanceof DocumentPlatformArtifact) {
                    continue;
                }
                $format = $platformArtifact->format->value;
                DocumentRegistryArtifact::query()->firstOrCreate([
                    'document_registry_id' => $registry->id,
                    'format' => $format,
                    'version' => (int) $platformArtifact->version,
                ], [
                    'storage_disk' => $platformArtifact->storage_disk,
                    'storage_path' => $platformArtifact->storage_path,
                    'mime_type' => $platformArtifact->mime_type,
                    'file_size' => $platformArtifact->file_size,
                    'checksum' => $platformArtifact->checksum,
                    'content_hash' => $platformArtifact->content_hash,
                    'template_key' => $platformArtifact->template_code,
                    'template_version' => $platformArtifact->template_version,
                    'template_hash' => $platformArtifact->template_hash,
                    'status' => 'published',
                    'generated_by' => $context->actorUserId() ?: $document->issued_by,
                    'generated_at' => $platformArtifact->generated_at,
                    'metadata' => [
                        'platform_artifact_id' => $platformArtifact->id,
                        'document_uid' => $document->document_uid,
                        'sandbox' => $sandboxMarker,
                    ],
                ]);
            }

            DocumentRegistryActivity::query()->create([
                'document_registry_id' => $registry->id,
                'action' => 'issued',
                'status' => 'success',
                'format' => null,
                'actor_type' => $context->actorType(),
                'actor_identifier' => $context->actorIdentifier(),
                'actor_user_id' => $context->actorUserId(),
                'occurred_at' => $context->requestedAt,
                'artifact_checksum' => $pdf?->checksum,
                'correlation_id' => $context->correlationId,
                'reason' => $document->issue_reason,
                'metadata' => [
                    'platform_document_id' => $document->id,
                    'document_uid' => $document->document_uid,
                    'sandbox' => $sandboxMarker,
                ],
            ]);

            $this->recordEvidence(
                (int) $registry->id,
                'signature',
                $signatureEvidence,
                $context
            );
            if ($sandboxMarker !== null) {
                $this->recordEvidence(
                    (int) $registry->id,
                    'sandbox_dataset_marker',
                    [
                        'platform_document_id' => (int) $document->id,
                        'document_uid' => $document->document_uid,
                        'marker' => $sandboxMarker,
                    ],
                    $context
                );
            }

            return (int) $registry->id;
        });
    }

    public function recordActivity(
        int $registryId,
        string $action,
        string $format,
        RegulatoryOperationContext $context,
        array $metadata = []
    ): void {
        $registry = DocumentRegistry::query()->findOrFail($registryId);

        DocumentRegistryActivity::query()->create([
            'document_registry_id' => $registryId,
            'action' => $action,
            'status' => 'success',
            'format' => $format !== '' ? $format : null,
            'actor_type' => $context->actorType(),
            'actor_identifier' => $context->actorIdentifier(),
            'actor_user_id' => $context->actorUserId(),
            'occurred_at' => $context->requestedAt,
            'artifact_checksum' => $metadata['artifact_checksum'] ?? null,
            'correlation_id' => $context->correlationId,
            'reason' => $metadata['reason'] ?? null,
            'metadata' => $metadata,
        ]);

        if (in_array($action, ['printed', 'reprinted'], true)) {
            $registry->increment('print_count');
            $registry->forceFill(['last_printed_at' => $context->requestedAt])->save();
        }
    }

    public function recordEvidence(
        int $registryId,
        string $evidenceType,
        array $payload,
        RegulatoryOperationContext $context
    ): void {
        DocumentRegistryEvidence::query()->firstOrCreate([
            'document_registry_id' => $registryId,
            'evidence_type' => $evidenceType,
            'checksum' => RegulatoryPayloadHasher::hash($payload),
        ], [
            'reference_type' => DocumentPlatformDocument::class,
            'reference_id' => (string) ($payload['platform_document_id']
                ?? $payload['document_id']
                ?? ''),
            'payload' => $payload,
            'actor_type' => $context->actorType(),
            'actor_identifier' => $context->actorIdentifier(),
            'captured_by' => $context->actorUserId(),
            'captured_at' => $context->requestedAt,
            'metadata' => ['correlation_id' => $context->correlationId],
        ]);
    }

    public function archive(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        ?string $reason = null
    ): void {
        if ($document->document_registry_id === null) {
            return;
        }

        $registry = DocumentRegistry::query()->findOrFail($document->document_registry_id);
        $registry->forceFill(['status' => DocumentRegistryStatus::Archived])->save();
        $this->recordActivity(
            (int) $registry->id,
            'archived',
            '',
            $context,
            ['reason' => $reason]
        );
    }
}
