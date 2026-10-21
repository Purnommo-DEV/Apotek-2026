<?php

namespace App\Services\DocumentPlatform\Application;

use App\Enums\DocumentOutputFormat;
use App\Enums\DocumentPlatformStatus;
use App\Models\DocumentPlatformActivity;
use App\Models\DocumentPlatformArtifact;
use App\Models\DocumentPlatformDocument;
use App\Models\RegulatoryDocumentInstance;
use App\Services\DocumentPlatform\Contracts\DocumentProjection;
use App\Services\DocumentPlatform\Contracts\DocumentRenderContext;
use App\Services\DocumentPlatform\Contracts\DocumentTemplateProfile;
use App\Services\DocumentPlatform\Core\CanonicalDocumentProjectionBuilder;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\DocumentPlatform\Infrastructure\DocumentPlatformSignatureService;
use App\Services\DocumentPlatform\Ports\DocumentArtifactStoragePort;
use App\Services\DocumentPlatform\Ports\DocumentPlatformRegistryPort;
use App\Services\DocumentPlatform\Ports\DocumentPlatformTelemetryPort;
use App\Services\DocumentPlatform\Ports\DocumentTemplateResolverPort;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Ports\RegulatoryAuditPort;
use App\Services\Regulatory\Ports\RegulatoryDocumentNumberPort;
use App\Services\Regulatory\Support\RegulatorySandboxMarker;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class DocumentPlatformService
{
    public function __construct(
        private readonly DocumentPlatformAuthorizationService $authorization,
        private readonly DocumentTemplateResolverPort $templateResolver,
        private readonly CanonicalDocumentProjectionBuilder $projectionBuilder,
        private readonly DocumentRendererRegistry $rendererRegistry,
        private readonly DocumentArtifactStoragePort $artifactStorage,
        private readonly DocumentPlatformRegistryPort $registry,
        private readonly RegulatoryDocumentNumberPort $numbering,
        private readonly DocumentPlatformSignatureService $signature,
        private readonly DocumentPlatformTelemetryPort $telemetry,
        private readonly RegulatoryAuditPort $audit
    ) {}

    public function prepare(
        CanonicalRegulatorySnapshot $snapshot,
        string $documentUid,
        RegulatoryOperationContext $context,
        ?RegulatoryDocumentInstance $instance = null
    ): DocumentPlatformDocument {
        $document = $this->snapshotDocument($snapshot, $documentUid);
        $branchId = $this->branchId($snapshot);
        $this->authorization->authorize(
            $context,
            (string) config('document_platform.permissions.resolve'),
            $branchId
        );
        $projection = $this->projectionBuilder->build($snapshot, $documentUid);
        $source = $snapshot->sourceLineage;
        $sourceId = is_numeric($source['source_id'] ?? null) ? (int) $source['source_id'] : null;
        $sourceHash = (string) ($source['source_hash'] ?? $snapshot->snapshotHash);
        $package = $snapshot->package;
        $sandboxMarker = RegulatorySandboxMarker::fromEvidence($snapshot->evidence);

        $existing = DocumentPlatformDocument::query()
            ->where('document_uid', $documentUid)
            ->first();
        if ($existing instanceof DocumentPlatformDocument) {
            return $this->reusePreparedDocument(
                $existing,
                $document,
                $sourceHash,
                $documentUid,
                $instance
            );
        }

        try {
            $platformDocument = DB::transaction(function () use (
                $snapshot,
                $document,
                $documentUid,
                $context,
                $instance,
                $projection,
                $branchId,
                $source,
                $sourceId,
                $sourceHash,
                $package,
                $sandboxMarker
            ): DocumentPlatformDocument {
                $model = DocumentPlatformDocument::query()->create([
                    'document_uid' => $documentUid,
                    'regulatory_document_instance_id' => $instance?->id,
                    'regulatory_document_package_id' => $instance?->regulatory_document_package_id,
                    'document_type_id' => $document['document_type_id'] ?? null,
                    'document_type_code' => (string) ($document['document_type_code'] ?? 'DOCUMENT'),
                    'source_type' => $source['source_type'] ?? null,
                    'source_id' => $sourceId,
                    'source_number' => $source['source_number'] ?? null,
                    'branch_id' => $branchId,
                    'supplier_id' => $this->supplierId($snapshot),
                    'status' => DocumentPlatformStatus::Draft,
                    'revision' => 1,
                    'official_document_number' => null,
                    'source_snapshot_hash' => $sourceHash,
                    'canonical_document_hash' => (string) ($document['content_hash'] ?? ''),
                    'snapshot_payload' => $snapshot->toArray(),
                    'document_payload' => $document,
                    'template_pins' => [],
                    'created_by' => $context->actorUserId(),
                    'metadata' => [
                        'document_type_name' => $projection->documentTypeName,
                        'package_uid' => $package['package_uid'] ?? null,
                        'request_id' => $context->requestId,
                        'correlation_id' => $context->correlationId,
                        'authoritative' => false,
                        'sandbox' => $sandboxMarker,
                    ],
                ]);

                $this->activity($model, 'draft_created', 'success', null, $context, [
                    'snapshot_hash' => $snapshot->snapshotHash,
                    'source_snapshot_hash' => $sourceHash,
                ]);
                $this->audit->record('document_platform.draft_created', 'created', $context, [
                    'platform_document_id' => $model->id,
                    'document_uid' => $documentUid,
                    'source_type' => $source['source_type'] ?? null,
                    'source_id' => $sourceId,
                ]);

                return $model;
            });
        } catch (QueryException $exception) {
            $raceWinner = DocumentPlatformDocument::query()
                ->where('document_uid', $documentUid)
                ->first();
            if (! $raceWinner instanceof DocumentPlatformDocument) {
                throw $exception;
            }

            return $this->reusePreparedDocument(
                $raceWinner,
                $document,
                $sourceHash,
                $documentUid,
                $instance
            );
        }

        return $platformDocument->refresh();
    }

    public function ensureOperationalDocumentNumber(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context
    ): DocumentPlatformDocument {
        $this->authorization->authorize(
            $context,
            (string) config('document_platform.permissions.resolve'),
            $document->branch_id
        );

        return DB::transaction(function () use ($document, $context): DocumentPlatformDocument {
            $locked = DocumentPlatformDocument::query()
                ->lockForUpdate()
                ->findOrFail($document->getKey());
            $classification = (string) (
                data_get($locked->document_payload, 'document_classification')
                ?? data_get($locked->snapshot_payload, 'source_lineage.document_classification', '')
            );
            if ($classification !== 'operational') {
                throw new DocumentPlatformException(
                    'DOC.OPERATIONAL.NUMBERING_FORBIDDEN',
                    'Nomor saat persiapan cetak hanya dapat dialokasikan untuk dokumen operasional.'
                );
            }
            if ($locked->official_document_number !== null) {
                return $locked;
            }

            $number = $this->numbering->allocate(
                (string) $locked->document_type_code,
                $context->effectiveAt,
                $locked->branch_id
            );
            $locked->forceFill([
                'official_document_number' => $number,
                'metadata' => [
                    ...($locked->metadata ?? []),
                    'operational_numbered_at' => $context->requestedAt->toIso8601String(),
                    'operational_numbered_by' => $context->actorIdentifier(),
                ],
            ])->save();
            $this->activity($locked, 'operational_number_allocated', 'success', null, $context, [
                'document_number' => $number,
            ]);
            $this->audit->record('document_platform.operational_number_allocated', 'numbered', $context, [
                'platform_document_id' => $locked->id,
                'document_uid' => $locked->document_uid,
                'document_number' => $number,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * @param  list<string>|null  $formats
     * @return array{document: DocumentPlatformDocument, projection: DocumentProjection, artifacts: array<string, DocumentPlatformArtifact>}
     */
    public function preview(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        ?array $formats = null
    ): array {
        $startedAt = hrtime(true);
        try {
            if (! config('document_platform.preview_enabled', true)) {
                throw new DocumentPlatformException(
                    'DOC.PREVIEW.DISABLED',
                    'Preview Document Platform sedang dinonaktifkan.'
                );
            }
            $this->authorization->authorize(
                $context,
                (string) config('document_platform.permissions.resolve'),
                $document->branch_id
            );
            $formats = $this->formats($formats);
            $result = $this->renderAndStore(
                $document->refresh(),
                $context,
                $formats,
                false,
                DocumentPlatformStatus::Previewed,
                'previewed'
            );
            $this->telemetry->record(
                'preview',
                'success',
                $this->durationMs($startedAt),
                $context,
                [
                    'source_type' => $document->source_type,
                    'source_id' => $document->source_id,
                    'document_type_code' => $document->document_type_code,
                    'document_count' => 1,
                    'metadata' => ['formats' => $formats],
                ]
            );

            return $result;
        } catch (\Throwable $exception) {
            $this->telemetry->record(
                'preview',
                'error',
                $this->durationMs($startedAt),
                $context,
                [
                    'source_type' => $document->source_type,
                    'source_id' => $document->source_id,
                    'document_type_code' => $document->document_type_code,
                    'error_code' => $exception instanceof DocumentPlatformException
                        ? $exception->reasonCode
                        : 'DOC.RUNTIME.ERROR',
                ]
            );
            throw $exception;
        }
    }

    /**
     * @param  list<string>|null  $formats
     * @return array{document: DocumentPlatformDocument, projection: DocumentProjection, artifacts: array<string, DocumentPlatformArtifact>}
     */
    public function generate(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        ?array $formats = null
    ): array {
        $startedAt = hrtime(true);
        try {
            $this->authorization->authorize(
                $context,
                (string) config('document_platform.permissions.generate'),
                $document->branch_id
            );
            $document = $document->refresh();
            if ($document->status === DocumentPlatformStatus::Issued) {
                throw new DocumentPlatformException(
                    'DOC.LIFECYCLE.ALREADY_ISSUED',
                    'Dokumen yang sudah diterbitkan tidak dapat digenerate ulang sebagai draft.'
                );
            }
            if ($document->status->isTerminal()) {
                throw new DocumentPlatformException(
                    'DOC.LIFECYCLE.TERMINAL',
                    'Lifecycle dokumen sudah terminal dan tidak dapat digenerate.'
                );
            }
            $formats = $this->formats($formats);
            $result = $this->renderAndStore(
                $document,
                $context,
                $formats,
                false,
                DocumentPlatformStatus::Generated,
                'generated'
            );
            $this->telemetry->record(
                'generate',
                'success',
                $this->durationMs($startedAt),
                $context,
                [
                    'source_type' => $document->source_type,
                    'source_id' => $document->source_id,
                    'document_type_code' => $document->document_type_code,
                    'document_count' => 1,
                    'metadata' => ['formats' => $formats],
                ]
            );

            return $result;
        } catch (\Throwable $exception) {
            $this->telemetry->record(
                'generate',
                'error',
                $this->durationMs($startedAt),
                $context,
                [
                    'source_type' => $document->source_type,
                    'source_id' => $document->source_id,
                    'document_type_code' => $document->document_type_code,
                    'error_code' => $exception instanceof DocumentPlatformException
                        ? $exception->reasonCode
                        : 'DOC.RUNTIME.ERROR',
                ]
            );
            throw $exception;
        }
    }

    public function submitForReview(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        ?string $reason = null
    ): DocumentPlatformDocument {
        $this->authorization->authorize(
            $context,
            (string) config('document_platform.permissions.generate'),
            $document->branch_id
        );
        $document = $document->refresh();
        if ($document->status !== DocumentPlatformStatus::Generated) {
            throw new DocumentPlatformException(
                'DOC.LIFECYCLE.REVIEW_INVALID',
                'Hanya dokumen berstatus Dibuat yang dapat diajukan untuk review.'
            );
        }

        $document->forceFill([
            'status' => DocumentPlatformStatus::InReview,
            'reviewed_by' => $context->actorUserId(),
            'reviewed_at' => $context->requestedAt,
            'review_reason' => $reason,
        ])->save();
        $this->activity($document, 'review_requested', 'success', null, $context, ['reason' => $reason]);
        $this->audit->record('document_platform.review_requested', 'submitted', $context, [
            'platform_document_id' => $document->id,
            'document_uid' => $document->document_uid,
        ]);

        return $document->refresh();
    }

    public function approve(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        ?string $reason = null
    ): DocumentPlatformDocument {
        $this->authorization->authorize(
            $context,
            (string) config('document_platform.permissions.issue'),
            $document->branch_id
        );
        if ($context->actorUserId() === null) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.HUMAN_ACTOR_REQUIRED',
                'Approval dokumen membutuhkan actor manusia.'
            );
        }
        $document = $document->refresh();
        if ($document->status !== DocumentPlatformStatus::InReview) {
            throw new DocumentPlatformException(
                'DOC.LIFECYCLE.APPROVAL_INVALID',
                'Hanya dokumen yang sedang direview yang dapat disetujui.'
            );
        }
        if ($document->created_by !== null && (int) $document->created_by === $context->actorUserId()) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.SELF_APPROVAL_DENIED',
                'Pembuat dokumen tidak boleh menyetujui dokumen yang sama.'
            );
        }
        if ($document->reviewed_by !== null && (int) $document->reviewed_by === $context->actorUserId()) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.SEPARATION_REQUIRED',
                'Reviewer dan approver harus merupakan actor yang berbeda.'
            );
        }

        $document->forceFill([
            'status' => DocumentPlatformStatus::Approved,
            'approved_by' => $context->actorUserId(),
            'approved_at' => $context->requestedAt,
            'approval_reason' => $reason,
        ])->save();
        $this->activity($document, 'approved', 'success', null, $context, ['reason' => $reason]);
        $this->audit->record('document_platform.approved', 'approved', $context, [
            'platform_document_id' => $document->id,
            'document_uid' => $document->document_uid,
        ]);

        return $document->refresh();
    }

    /**
     * @param  list<string>|null  $formats
     * @return array{document: DocumentPlatformDocument, projection: DocumentProjection, artifacts: array<string, DocumentPlatformArtifact>, signature: array<string, mixed>}
     */
    public function issue(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        ?array $formats = null,
        ?string $reason = null
    ): array {
        $lock = Cache::store((string) config('document_platform.lock_store'))
            ->lock(
                'document-platform:issue:'.$document->getKey(),
                max(30, (int) config('document_platform.issue_lock_seconds', 180))
            );

        try {
            return $lock->block(
                max(1, (int) config('document_platform.issue_lock_wait_seconds', 10)),
                fn (): array => $this->issueLocked($document, $context, $formats, $reason)
            );
        } catch (LockTimeoutException $exception) {
            throw new DocumentPlatformException(
                'DOC.LIFECYCLE.ISSUE_LOCKED',
                'Dokumen sedang diterbitkan oleh proses lain. Gunakan retry dengan idempotency key yang sama.',
                ['document_uid' => $document->document_uid]
            );
        }
    }

    /**
     * @param  list<string>|null  $formats
     * @return array{document: DocumentPlatformDocument, projection: DocumentProjection, artifacts: array<string, DocumentPlatformArtifact>, signature: array<string, mixed>}
     */
    private function issueLocked(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        ?array $formats,
        ?string $reason
    ): array {
        $startedAt = hrtime(true);
        try {
            $document = $document->refresh();
            $this->authorization->authorize(
                $context,
                (string) config('document_platform.permissions.issue'),
                $document->branch_id,
                true
            );
            $this->assertSignerAuthority($document, $context);
            if ($document->status === DocumentPlatformStatus::Issued) {
                return [
                    'document' => $document,
                    'projection' => $this->projectionFor($document),
                    'artifacts' => $this->latestArtifacts($document, false),
                    'signature' => (array) (($document->metadata ?? [])['signature_evidence'] ?? []),
                ];
            }
            if ($document->status !== DocumentPlatformStatus::Approved) {
                throw new DocumentPlatformException(
                    'DOC.LIFECYCLE.ISSUE_INVALID',
                    'Hanya dokumen yang telah disetujui yang dapat diterbitkan.'
                );
            }
            if ($document->approved_by === null || $context->actorUserId() === null) {
                throw new DocumentPlatformException(
                    'DOC.SECURITY.SIGNER_REQUIRED',
                    'Dokumen resmi membutuhkan approver dan issuer manusia.'
                );
            }

            $document = DB::transaction(function () use ($document, $context, $reason): DocumentPlatformDocument {
                $locked = DocumentPlatformDocument::query()->lockForUpdate()->findOrFail($document->id);
                if ($locked->official_document_number === null) {
                    $number = $this->numbering->allocate(
                        (string) $locked->document_type_code,
                        $context->effectiveAt,
                        $locked->branch_id
                    );
                    $locked->forceFill([
                        'official_document_number' => $number,
                        'issued_by' => $context->actorUserId(),
                        'issue_reason' => $reason,
                    ])->save();
                } elseif ($locked->issued_by === null) {
                    $locked->forceFill([
                        'issued_by' => $context->actorUserId(),
                        'issue_reason' => $reason,
                    ])->save();
                }

                return $locked->refresh();
            });

            $signatureEvidence = $this->signature->evidence($document, $context);
            $formats = $this->formats($formats);
            $rendered = $this->renderAndStore(
                $document,
                $context,
                $formats,
                true,
                DocumentPlatformStatus::Issued,
                'rendered',
                $signatureEvidence
            );
            $registryId = $this->registry->publish(
                $document,
                array_values($rendered['artifacts']),
                $context,
                $signatureEvidence
            );

            $document->forceFill([
                'status' => DocumentPlatformStatus::Issued,
                'document_registry_id' => $registryId,
                'issued_by' => $context->actorUserId(),
                'issued_at' => $context->requestedAt,
                'metadata' => [
                    ...($document->metadata ?? []),
                    'signature_evidence' => $signatureEvidence,
                    'registry_id' => $registryId,
                    'artifact_hashes' => collect($rendered['artifacts'])
                        ->mapWithKeys(fn (DocumentPlatformArtifact $artifact): array => [
                            $artifact->format->value => $artifact->checksum,
                        ])
                        ->all(),
                    'authoritative' => true,
                ],
            ])->save();

            if ($document->regulatoryInstance instanceof RegulatoryDocumentInstance) {
                $document->regulatoryInstance->forceFill([
                    'status' => 'issued',
                    'document_number' => $document->official_document_number,
                    'document_registry_id' => $registryId,
                    'issued_at' => $context->requestedAt,
                ])->save();
            }
            $this->activity($document, 'issued', 'success', null, $context, [
                'registry_id' => $registryId,
                'document_number' => $document->official_document_number,
            ]);
            $this->audit->record('document_platform.issued', 'issued', $context, [
                'platform_document_id' => $document->id,
                'document_uid' => $document->document_uid,
                'registry_id' => $registryId,
                'document_number' => $document->official_document_number,
            ]);
            $this->telemetry->record(
                'issue',
                'success',
                $this->durationMs($startedAt),
                $context,
                [
                    'source_type' => $document->source_type,
                    'source_id' => $document->source_id,
                    'document_type_code' => $document->document_type_code,
                    'document_count' => 1,
                    'metadata' => ['formats' => $formats, 'registry_id' => $registryId],
                ]
            );

            return [
                'document' => $document->refresh(),
                'projection' => $rendered['projection'],
                'artifacts' => $rendered['artifacts'],
                'signature' => $signatureEvidence,
            ];
        } catch (\Throwable $exception) {
            $this->telemetry->record(
                'issue',
                'error',
                $this->durationMs($startedAt),
                $context,
                [
                    'source_type' => $document->source_type,
                    'source_id' => $document->source_id,
                    'document_type_code' => $document->document_type_code,
                    'error_code' => $exception instanceof DocumentPlatformException
                        ? $exception->reasonCode
                        : 'DOC.RUNTIME.ERROR',
                ]
            );
            throw $exception;
        }
    }

    public function archive(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        ?string $reason = null
    ): DocumentPlatformDocument {
        $document = $document->refresh();
        $this->authorization->authorize(
            $context,
            (string) config('document_platform.permissions.archive'),
            $document->branch_id
        );
        if ($document->status !== DocumentPlatformStatus::Issued) {
            throw new DocumentPlatformException(
                'DOC.LIFECYCLE.ARCHIVE_INVALID',
                'Hanya dokumen yang telah diterbitkan yang dapat diarsipkan.'
            );
        }

        $document->forceFill([
            'status' => DocumentPlatformStatus::Archived,
            'archived_at' => $context->requestedAt,
            'metadata' => [
                ...($document->metadata ?? []),
                'archive_reason' => $reason,
            ],
        ])->save();
        $this->registry->archive($document, $context, $reason);
        $this->activity($document, 'archived', 'success', null, $context, ['reason' => $reason]);
        $this->audit->record('document_platform.archived', 'archived', $context, [
            'platform_document_id' => $document->id,
            'document_uid' => $document->document_uid,
            'reason' => $reason,
        ]);

        return $document->refresh();
    }

    /**
     * @return array{contents: string, mime_type: string, filename: string, artifact: DocumentPlatformArtifact}
     */
    public function download(
        DocumentPlatformDocument $document,
        string $format,
        RegulatoryOperationContext $context
    ): array {
        $document = $document->refresh();
        $permission = $this->hasOfficialArtifact($document)
            ? config('document_platform.permissions.download')
            : config('document_platform.permissions.resolve');
        $this->authorization->authorize($context, (string) $permission, $document->branch_id);
        $artifact = $this->latestArtifact($document, $format, ! $this->hasOfficialArtifact($document));
        $contents = $this->artifactStorage->read($artifact);
        $this->activity(
            $document,
            'downloaded',
            'success',
            $format,
            $context,
            ['artifact_id' => $artifact->id, 'artifact_checksum' => $artifact->checksum]
        );
        if ($document->document_registry_id !== null && $this->hasOfficialArtifact($document)) {
            $this->registry->recordActivity(
                (int) $document->document_registry_id,
                'downloaded',
                $format,
                $context,
                ['artifact_checksum' => $artifact->checksum, 'platform_document_id' => $document->id]
            );
        }

        return [
            'contents' => $contents,
            'mime_type' => $artifact->mime_type,
            'filename' => $artifact->fileName(),
            'artifact' => $artifact,
        ];
    }

    public function recordPrintRequest(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        int $copyCount = 1,
        bool $reprint = false
    ): DocumentPlatformActivity {
        $document = $document->refresh();
        $permission = $reprint
            ? config('document_platform.permissions.reprint')
            : config('document_platform.permissions.print');
        $this->authorization->authorize($context, (string) $permission, $document->branch_id);
        $artifact = $this->latestArtifact(
            $document,
            DocumentOutputFormat::PrintHtml->value,
            ! $this->hasOfficialArtifact($document)
        );
        $activity = $this->activity(
            $document,
            $reprint ? 'reprint_requested' : 'print_requested',
            'success',
            DocumentOutputFormat::PrintHtml->value,
            $context,
            [
                'copy_count' => max(1, $copyCount),
                'artifact_id' => $artifact->id,
                'artifact_checksum' => $artifact->checksum,
            ]
        );
        if ($document->document_registry_id !== null && $this->hasOfficialArtifact($document)) {
            $this->registry->recordActivity(
                (int) $document->document_registry_id,
                $reprint ? 'reprint_requested' : 'print_requested',
                DocumentOutputFormat::PrintHtml->value,
                $context,
                [
                    'copy_count' => max(1, $copyCount),
                    'artifact_checksum' => $artifact->checksum,
                ]
            );
        }

        return $activity;
    }

    /**
     * Backward-compatible entry point. This records a browser print request,
     * not confirmation that a physical printer produced output.
     */
    public function recordPrint(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        int $copyCount = 1,
        bool $reprint = false
    ): DocumentPlatformActivity {
        return $this->recordPrintRequest($document, $context, $copyCount, $reprint);
    }

    /** @return array<string, mixed> */
    public function payload(DocumentPlatformDocument $document): array
    {
        $document->load([
            'documentType',
            'branch',
            'supplier',
            'registry',
            'artifacts',
            'activities' => fn ($query) => $query->latest('occurred_at')->limit(50),
        ]);

        return [
            'id' => $document->id,
            'document_uid' => $document->document_uid,
            'document_type_code' => $document->document_type_code,
            'document_type_name' => $document->documentType?->name
                ?? ($document->metadata['document_type_name'] ?? $document->document_type_code),
            'source_number' => $document->source_number,
            'status' => $document->status?->value,
            'status_label' => $document->status?->label(),
            'revision' => $document->revision,
            'official_document_number' => $document->official_document_number,
            'source_snapshot_hash' => $document->source_snapshot_hash,
            'canonical_document_hash' => $document->canonical_document_hash,
            'template_pins' => $document->template_pins,
            'registry_id' => $document->document_registry_id,
            'branch' => $document->branch?->only(['id', 'code', 'name']),
            'supplier' => $document->supplier?->only(['id', 'code', 'name']),
            'artifacts' => $document->artifacts->map(fn (DocumentPlatformArtifact $artifact): array => [
                'id' => $artifact->id,
                'format' => $artifact->format->value,
                'version' => $artifact->version,
                'is_preview' => $artifact->is_preview,
                'mime_type' => $artifact->mime_type,
                'file_size' => $artifact->file_size,
                'checksum' => $artifact->checksum,
                'content_hash' => $artifact->content_hash,
                'template_code' => $artifact->template_code,
                'template_version' => $artifact->template_version,
                'generated_at' => $artifact->generated_at?->toIso8601String(),
            ])->values()->all(),
            'activities' => $document->activities->map(fn (DocumentPlatformActivity $activity): array => [
                'action' => $activity->action,
                'status' => $activity->status,
                'format' => $activity->format,
                'actor' => $activity->actor_identifier,
                'occurred_at' => $activity->occurred_at?->toIso8601String(),
                'reason' => $activity->reason,
                'metadata' => $activity->metadata,
            ])->values()->all(),
        ];
    }

    /**
     * @param  list<string>  $formats
     * @return array{document: DocumentPlatformDocument, projection: DocumentProjection, artifacts: array<string, DocumentPlatformArtifact>}
     */
    private function renderAndStore(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context,
        array $formats,
        bool $official,
        DocumentPlatformStatus $targetStatus,
        string $activityAction,
        array $renderMetadata = []
    ): array {
        $snapshot = CanonicalRegulatorySnapshot::fromArray((array) $document->snapshot_payload);
        $metadata = is_array($context->options['render_metadata'] ?? null)
            ? $context->options['render_metadata']
            : [];
        $metadata = [...$metadata, ...$renderMetadata];
        $renderContextBase = $this->renderContext($context, $targetStatus, $metadata);
        $artifacts = [];
        $pins = is_array($document->template_pins) ? $document->template_pins : [];
        $projection = null;

        foreach ($formats as $format) {
            $rawDocument = $this->snapshotDocument($snapshot, $document->document_uid);
            $template = $this->templateFor($snapshot, $rawDocument, $format, $document);
            $projection = $this->projectionBuilder->build(
                $snapshot,
                $document->document_uid,
                $document->official_document_number,
                [
                    'document_type_name' => $document->metadata['document_type_name'] ?? $template->templateName,
                    'title' => $document->metadata['document_type_name'] ?? $template->templateName,
                ]
            );
            $renderContext = new DocumentRenderContext(
                format: $format,
                documentNumber: $document->official_document_number,
                state: $renderContextBase->state,
                generatedAt: $renderContextBase->generatedAt,
                actor: $renderContextBase->actor,
                metadata: $renderContextBase->metadata
            );
            $renderer = $this->rendererRegistry->rendererFor($format);
            $artifact = $renderer->render($projection, $template, $renderContext);
            $stored = $this->artifactStorage->store($document, $artifact, ! $official);
            $artifacts[$format] = $stored;
            $pins[$format] = [
                'template_id' => $template->id,
                'template_code' => $template->templateCode,
                'template_version' => $template->templateVersion,
                'template_hash' => $template->templateHash,
                'layout_version' => $template->layoutVersion,
                'format' => $format,
            ];
            $this->activity(
                $document,
                $activityAction,
                'success',
                $format,
                $context,
                [
                    'artifact_id' => $stored->id,
                    'artifact_checksum' => $stored->checksum,
                    'template_code' => $template->templateCode,
                    'template_version' => $template->templateVersion,
                    'duration_ms' => $artifact->durationMs,
                ]
            );
        }

        if ($document->status === DocumentPlatformStatus::Draft
            || $document->status === DocumentPlatformStatus::Previewed) {
            $document->forceFill([
                'status' => $targetStatus,
                'template_pins' => $pins,
                $targetStatus === DocumentPlatformStatus::Previewed
                    ? 'previewed_at'
                    : 'generated_at' => $context->requestedAt,
            ])->save();
        } elseif ($document->template_pins === [] || $document->template_pins === null) {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.PIN_MISSING',
                'Dokumen lifecycle terkunci tetapi template pin belum tersedia.'
            );
        }

        if (! $projection instanceof DocumentProjection) {
            throw new DocumentPlatformException(
                'DOC.RENDER.EMPTY',
                'Tidak ada projection yang dapat dirender.'
            );
        }

        return [
            'document' => $document->refresh(),
            'projection' => $projection,
            'artifacts' => $artifacts,
        ];
    }

    private function templateFor(
        CanonicalRegulatorySnapshot $snapshot,
        array $rawDocument,
        string $format,
        DocumentPlatformDocument $document
    ): DocumentTemplateProfile {
        $pin = is_array($document->template_pins)
            ? ($document->template_pins[$format] ?? null)
            : null;
        if (is_array($pin)) {
            return $this->templateResolver->resolvePinned($pin);
        }
        if ($document->status->locksContent()) {
            throw new DocumentPlatformException(
                'DOC.TEMPLATE.PIN_MISSING',
                'Dokumen lifecycle terkunci tetapi template pin format tidak tersedia.',
                ['format' => $format, 'document_uid' => $document->document_uid]
            );
        }

        return $this->templateResolver->resolve($snapshot, $rawDocument, $format);
    }

    private function renderContext(
        RegulatoryOperationContext $context,
        DocumentPlatformStatus $state,
        array $metadata = []
    ): DocumentRenderContext {
        return new DocumentRenderContext(
            format: 'canonical',
            documentNumber: null,
            state: $state->value,
            generatedAt: $context->requestedAt,
            actor: $context->actor,
            metadata: $metadata
        );
    }

    /** @return list<string> */
    private function formats(?array $formats): array
    {
        $formats ??= DocumentOutputFormat::values();
        $formats = array_values(array_unique(array_map('strval', $formats)));
        $supported = DocumentOutputFormat::values();
        foreach ($formats as $format) {
            if (! in_array($format, $supported, true)) {
                throw new DocumentPlatformException(
                    'DOC.FORMAT.UNSUPPORTED',
                    'Format output tidak didukung.',
                    ['format' => $format]
                );
            }
        }

        return $formats;
    }

    /** @return array<string, mixed> */
    private function snapshotDocument(CanonicalRegulatorySnapshot $snapshot, string $documentUid): array
    {
        $document = collect($snapshot->documents)
            ->first(fn (mixed $candidate): bool => is_array($candidate)
                && (string) ($candidate['document_uid'] ?? '') === $documentUid);

        if (! is_array($document)) {
            throw new DocumentPlatformException(
                'DOC.SNAPSHOT.DOCUMENT_NOT_FOUND',
                'Document UID tidak ditemukan di canonical snapshot.',
                ['document_uid' => $documentUid]
            );
        }

        return $document;
    }

    private function branchId(CanonicalRegulatorySnapshot $snapshot): ?int
    {
        return is_numeric($snapshot->facility['branch_id'] ?? null)
            ? (int) $snapshot->facility['branch_id']
            : null;
    }

    private function supplierId(CanonicalRegulatorySnapshot $snapshot): ?int
    {
        $supplier = $snapshot->parties['supplier'] ?? [];

        return is_array($supplier) && is_numeric($supplier['id'] ?? null)
            ? (int) $supplier['id']
            : null;
    }

    private function latestArtifact(
        DocumentPlatformDocument $document,
        string $format,
        bool $preview
    ): DocumentPlatformArtifact {
        $artifact = DocumentPlatformArtifact::query()
            ->where('document_platform_document_id', $document->id)
            ->where('format', $format)
            ->where('is_preview', $preview)
            ->latest('version')
            ->first();
        if (! $artifact instanceof DocumentPlatformArtifact) {
            throw new DocumentPlatformException(
                'DOC.ARTIFACT.NOT_GENERATED',
                'Artifact untuk format tersebut belum tersedia.',
                ['format' => $format, 'document_uid' => $document->document_uid]
            );
        }

        return $artifact;
    }

    /** @return array<string, DocumentPlatformArtifact> */
    private function latestArtifacts(DocumentPlatformDocument $document, bool $preview): array
    {
        $result = [];
        foreach (DocumentOutputFormat::values() as $format) {
            $artifact = DocumentPlatformArtifact::query()
                ->where('document_platform_document_id', $document->id)
                ->where('format', $format)
                ->where('is_preview', $preview)
                ->latest('version')
                ->first();
            if ($artifact instanceof DocumentPlatformArtifact) {
                $result[$format] = $artifact;
            }
        }

        return $result;
    }

    private function hasOfficialArtifact(DocumentPlatformDocument $document): bool
    {
        return in_array($document->status, [
            DocumentPlatformStatus::Issued,
            DocumentPlatformStatus::Archived,
            DocumentPlatformStatus::Superseded,
        ], true);
    }

    private function projectionFor(DocumentPlatformDocument $document): DocumentProjection
    {
        $snapshot = CanonicalRegulatorySnapshot::fromArray((array) $document->snapshot_payload);

        return $this->projectionBuilder->build(
            $snapshot,
            $document->document_uid,
            $document->official_document_number,
            ['document_type_name' => $document->metadata['document_type_name'] ?? $document->document_type_code]
        );
    }

    private function activity(
        DocumentPlatformDocument $document,
        string $action,
        string $status,
        ?string $format,
        RegulatoryOperationContext $context,
        array $metadata = []
    ): DocumentPlatformActivity {
        return DocumentPlatformActivity::query()->create([
            'document_platform_document_id' => $document->id,
            'action' => $action,
            'status' => $status,
            'format' => $format,
            'actor_type' => $context->actorType(),
            'actor_identifier' => $context->actorIdentifier(),
            'actor_user_id' => $context->actorUserId(),
            'occurred_at' => $context->requestedAt,
            'correlation_id' => $context->correlationId,
            'reason' => $metadata['reason'] ?? null,
            'metadata' => $metadata,
        ]);
    }

    private function durationMs(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }

    private function assertSignerAuthority(
        DocumentPlatformDocument $document,
        RegulatoryOperationContext $context
    ): void {
        $documentPayload = is_array($document->document_payload)
            ? $document->document_payload
            : [];
        $snapshotPayload = is_array($document->snapshot_payload)
            ? $document->snapshot_payload
            : [];
        $classification = (string) (
            $documentPayload['document_classification']
            ?? data_get($snapshotPayload, 'source_lineage.document_classification', '')
        );
        if ($classification === 'operational') {
            return;
        }
        $authority = is_array($documentPayload['authority'] ?? null)
            ? $documentPayload['authority']
            : ($snapshotPayload['authority'] ?? null);
        if (! is_array($authority) || $authority === []) {
            return;
        }

        $this->authorization->authorize(
            $context,
            (string) config('document_platform.permissions.sign'),
            $document->branch_id
        );
        $effectiveDate = $context->effectiveAt->toDateString();
        $effectiveFrom = trim((string) ($authority['effective_from'] ?? ''));
        $effectiveUntil = trim((string) ($authority['effective_until'] ?? ''));
        $valid = ($authority['verified'] ?? false) === true
            && filled($authority['assignment_id'] ?? null)
            && filled($authority['authority_role'] ?? null)
            && filled($authority['license_number'] ?? null)
            && filled($authority['authority_hash'] ?? null)
            && filled($authority['evidence_reference'] ?? null)
            && $effectiveFrom !== ''
            && $effectiveFrom <= $effectiveDate
            && ($effectiveUntil === '' || $effectiveUntil >= $effectiveDate);
        if (! $valid) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.SIGNER_AUTHORITY_INVALID',
                'Kewenangan penanda tangan dokumen tidak valid pada waktu penerbitan.',
                [
                    'document_uid' => $document->document_uid,
                    'authority_assignment_id' => $authority['assignment_id'] ?? null,
                ]
            );
        }

        $authorityUserId = is_numeric($authority['user_id'] ?? null)
            ? (int) $authority['user_id']
            : null;
        if ($authorityUserId === null) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.SIGNER_AUTHORITY_UNBOUND',
                'Kewenangan penanda tangan belum terhubung dengan akun pengguna APJ.',
                ['document_uid' => $document->document_uid]
            );
        }
        if ($context->actorUserId() !== $authorityUserId) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.SIGNER_AUTHORITY_MISMATCH',
                'Actor penerbit bukan APJ yang ditetapkan pada snapshot dokumen.',
                [
                    'document_uid' => $document->document_uid,
                    'authority_user_id' => $authorityUserId,
                    'actor_user_id' => $context->actorUserId(),
                ]
            );
        }
    }

    /**
     * @param  array<string, mixed>  $snapshotDocument
     */
    private function reusePreparedDocument(
        DocumentPlatformDocument $existing,
        array $snapshotDocument,
        string $sourceHash,
        string $documentUid,
        ?RegulatoryDocumentInstance $instance
    ): DocumentPlatformDocument {
        if (! hash_equals((string) $existing->source_snapshot_hash, $sourceHash)
            || ! hash_equals(
                (string) $existing->canonical_document_hash,
                (string) ($snapshotDocument['content_hash'] ?? '')
            )) {
            throw new DocumentPlatformException(
                'DOC.SNAPSHOT.REUSED_WITH_DIFFERENT_CONTENT',
                'Document UID telah digunakan untuk content snapshot yang berbeda.',
                ['document_uid' => $documentUid]
            );
        }

        if ($instance instanceof RegulatoryDocumentInstance
            && $existing->regulatory_document_instance_id === null
            && ! $existing->status->locksContent()) {
            $existing->forceFill([
                'regulatory_document_instance_id' => $instance->id,
                'regulatory_document_package_id' => $instance->regulatory_document_package_id,
            ])->save();
        }

        return $existing->refresh();
    }
}
