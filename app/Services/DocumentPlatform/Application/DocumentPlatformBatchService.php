<?php

namespace App\Services\DocumentPlatform\Application;

use App\Enums\DocumentOutputFormat;
use App\Models\DocumentPlatformBatch;
use App\Models\DocumentPlatformBatchItem;
use App\Models\DocumentPlatformDocument;
use App\Services\DocumentPlatform\Contracts\DocumentPlatformBatchResult;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\DocumentPlatform\Ports\DocumentArtifactStoragePort;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

final readonly class DocumentPlatformBatchService
{
    public function __construct(
        private DocumentPlatformService $documents,
        private DocumentArtifactStoragePort $artifactStorage
    ) {}

    /**
     * Generate a collection of already-prepared platform documents and package
     * the resulting artifacts into one auditable ZIP file.
     *
     * @param  iterable<DocumentPlatformDocument>  $documents
     * @param  list<string>|null  $formats
     */
    public function generate(
        iterable $documents,
        RegulatoryOperationContext $context,
        ?array $formats = null,
        bool $preview = false
    ): DocumentPlatformBatchResult {
        $documents = array_values(array_filter(
            is_array($documents) ? $documents : iterator_to_array($documents, false),
            static fn (mixed $document): bool => $document instanceof DocumentPlatformDocument
        ));
        $formats = $this->formats($formats);
        $branchIds = array_values(array_unique(array_map(
            static fn (DocumentPlatformDocument $document): int => (int) $document->branch_id,
            array_filter(
                $documents,
                static fn (DocumentPlatformDocument $document): bool => $document->branch_id !== null
            )
        )));
        $batchUid = 'DPB-'.strtoupper(Str::orderedUuid()->toString());
        $diskName = (string) config('document_platform.storage_disk', 'local');
        $batch = DocumentPlatformBatch::query()->create([
            'batch_uid' => $batchUid,
            'operation' => $preview ? 'preview' : 'generate',
            'status' => 'running',
            'total_count' => count($documents),
            'success_count' => 0,
            'failure_count' => 0,
            'storage_disk' => $diskName,
            'actor_user_id' => $context->actorUserId(),
            'actor_type' => $context->actorType(),
            'actor_identifier' => $context->actorIdentifier(),
            'correlation_id' => $context->correlationId,
            'started_at' => $context->requestedAt,
            'metadata' => [
                'formats' => $formats,
                'preview' => $preview,
                'branch_ids' => $branchIds,
            ],
        ]);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'document-platform-batch-');
        if ($temporaryPath === false) {
            $batch->forceFill([
                'status' => 'failed',
                'finished_at' => now(),
                'metadata' => ['error' => 'Temporary ZIP file could not be created.'],
            ])->save();
            throw new DocumentPlatformException(
                'DOC.BATCH.TEMPORARY_STORAGE_FAILED',
                'File sementara bulk document tidak dapat dibuat.'
            );
        }

        $items = [];
        $success = 0;
        $failure = 0;
        $zip = new ZipArchive;
        $stagingDirectory = $temporaryPath.'-files';

        try {
            if (! mkdir($stagingDirectory, 0700, true)
                && ! is_dir($stagingDirectory)) {
                throw new DocumentPlatformException(
                    'DOC.BATCH.TEMPORARY_STORAGE_FAILED',
                    'Direktori sementara bulk document tidak dapat dibuat.'
                );
            }
            if ($zip->open($temporaryPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new DocumentPlatformException(
                    'DOC.BATCH.ZIP_OPEN_FAILED',
                    'Arsip ZIP bulk document tidak dapat dibuka.'
                );
            }

            foreach ($documents as $document) {
                $startedAt = hrtime(true);
                $item = DocumentPlatformBatchItem::query()->create([
                    'document_platform_batch_id' => $batch->id,
                    'document_platform_document_id' => $document->id,
                    'document_uid' => $document->document_uid,
                    'status' => 'running',
                ]);

                try {
                    $result = $preview
                        ? $this->documents->preview($document, $context, $formats)
                        : $this->documents->generate($document, $context, $formats);
                    $artifactIds = [];

                    foreach ($result['artifacts'] as $artifact) {
                        $format = $artifact->format instanceof DocumentOutputFormat
                            ? $artifact->format->value
                            : (string) $artifact->format;
                        $zipName = $this->zipEntryName($document, $format, (string) $artifact->version);
                        $stagedPath = $stagingDirectory.DIRECTORY_SEPARATOR
                            .$artifact->id.'-'.$format;
                        $this->artifactStorage->copyToLocalPath($artifact, $stagedPath);
                        if (! $zip->addFile($stagedPath, $zipName)) {
                            throw new DocumentPlatformException(
                                'DOC.BATCH.ZIP_ENTRY_FAILED',
                                'Artifact tidak dapat ditambahkan ke arsip ZIP.',
                                ['artifact_id' => $artifact->id]
                            );
                        }
                        $artifactIds[] = (int) $artifact->id;
                    }

                    $durationMs = $this->durationMs($startedAt);
                    $item->forceFill([
                        'status' => 'success',
                        'duration_ms' => $durationMs,
                        'metadata' => [
                            'artifact_ids' => $artifactIds,
                            'formats' => $formats,
                        ],
                    ])->save();
                    $success++;
                    $items[] = [
                        'document_uid' => $document->document_uid,
                        'status' => 'success',
                        'duration_ms' => $durationMs,
                        'artifact_ids' => $artifactIds,
                    ];
                } catch (\Throwable $exception) {
                    $durationMs = $this->durationMs($startedAt);
                    $message = mb_substr($exception->getMessage(), 0, 1000);
                    $item->forceFill([
                        'status' => 'failed',
                        'duration_ms' => $durationMs,
                        'error' => $message,
                        'metadata' => ['exception' => $exception::class],
                    ])->save();
                    $failure++;
                    $items[] = [
                        'document_uid' => $document->document_uid,
                        'status' => 'failed',
                        'duration_ms' => $durationMs,
                        'error' => $message,
                    ];
                } finally {
                    unset($result, $artifact, $artifactIds);
                    gc_collect_cycles();
                }
            }

            $zip->close();
            $zipPath = 'document-platform/batches/'.$batchUid.'.zip';
            $zipSize = filesize($temporaryPath);
            $zipChecksum = hash_file('sha256', $temporaryPath);
            $zipStream = fopen($temporaryPath, 'rb');
            if ($zipSize === false || $zipSize < 1 || $zipChecksum === false || $zipStream === false) {
                throw new DocumentPlatformException(
                    'DOC.BATCH.ZIP_READ_FAILED',
                    'Arsip ZIP bulk document tidak dapat dibaca untuk publikasi.'
                );
            }
            try {
                $stored = Storage::disk($diskName)->writeStream($zipPath, $zipStream);
            } finally {
                fclose($zipStream);
            }
            if (! $stored) {
                throw new DocumentPlatformException(
                    'DOC.BATCH.ZIP_STORAGE_FAILED',
                    'Arsip ZIP bulk document tidak dapat disimpan.'
                );
            }
            $status = $failure === 0
                ? 'completed'
                : ($success === 0 ? 'failed' : 'completed_with_errors');
            $batch->forceFill([
                'status' => $status,
                'success_count' => $success,
                'failure_count' => $failure,
                'zip_path' => $zipPath,
                'zip_size' => $zipSize,
                'zip_checksum' => $zipChecksum,
                'finished_at' => now(),
                'metadata' => [
                    ...($batch->metadata ?? []),
                    'formats' => $formats,
                    'preview' => $preview,
                    'branch_ids' => $branchIds,
                ],
            ])->save();

            return new DocumentPlatformBatchResult(
                batchUid: $batchUid,
                status: $status,
                total: count($documents),
                success: $success,
                failure: $failure,
                zipPath: $zipPath,
                zipChecksum: $zipChecksum,
                items: $items
            );
        } catch (\Throwable $exception) {
            if ($zip->status === ZipArchive::ER_OK) {
                $zip->close();
            }
            $batch->forceFill([
                'status' => $success > 0 ? 'completed_with_errors' : 'failed',
                'success_count' => $success,
                'failure_count' => max($failure, count($documents) - $success),
                'finished_at' => now(),
                'metadata' => [
                    ...($batch->metadata ?? []),
                    'error' => mb_substr($exception->getMessage(), 0, 1000),
                ],
            ])->save();
            throw $exception;
        } finally {
            @unlink($temporaryPath);
            foreach (glob($stagingDirectory.DIRECTORY_SEPARATOR.'*') ?: [] as $stagedPath) {
                @unlink($stagedPath);
            }
            @rmdir($stagingDirectory);
        }
    }

    /** @return list<string> */
    private function formats(?array $formats): array
    {
        $formats ??= DocumentOutputFormat::values();
        $formats = array_values(array_unique(array_map('strval', $formats)));
        foreach ($formats as $format) {
            if (! in_array($format, DocumentOutputFormat::values(), true)) {
                throw new DocumentPlatformException(
                    'DOC.FORMAT.UNSUPPORTED',
                    'Format output tidak didukung oleh bulk document.',
                    ['format' => $format]
                );
            }
        }

        return $formats;
    }

    private function zipEntryName(
        DocumentPlatformDocument $document,
        string $format,
        string $version
    ): string {
        $uid = preg_replace('/[^A-Za-z0-9\-_]+/', '-', $document->document_uid) ?: 'document';
        $extension = match ($format) {
            'pdf' => 'pdf',
            'xlsx' => 'xlsx',
            'print_html' => 'html',
            default => 'bin',
        };

        return $uid.'/'.$uid.'-'.$format.'-v'.$version.'.'.$extension;
    }

    private function durationMs(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }
}
