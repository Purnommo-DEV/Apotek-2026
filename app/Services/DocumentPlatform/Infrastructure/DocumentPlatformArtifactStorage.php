<?php

namespace App\Services\DocumentPlatform\Infrastructure;

use App\Models\DocumentPlatformArtifact;
use App\Models\DocumentPlatformDocument;
use App\Services\DocumentPlatform\Contracts\DocumentArtifactResult;
use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\DocumentPlatform\Ports\DocumentArtifactStoragePort;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class DocumentPlatformArtifactStorage implements DocumentArtifactStoragePort
{
    public function store(
        DocumentPlatformDocument $document,
        DocumentArtifactResult $artifact,
        bool $preview
    ): DocumentPlatformArtifact {
        $diskName = (string) config('document_platform.storage_disk', 'local');

        return DB::transaction(function () use (
            $document,
            $artifact,
            $preview,
            $diskName
        ): DocumentPlatformArtifact {
            DocumentPlatformDocument::query()->lockForUpdate()->findOrFail($document->id);
            $disk = Storage::disk($diskName);
            $root = $preview ? 'previews' : 'issued';
            $extension = $artifact->extension;

            $existing = DocumentPlatformArtifact::query()
                ->where('document_platform_document_id', $document->id)
                ->where('format', $artifact->format)
                ->where('is_preview', $preview)
                ->where('content_hash', $artifact->contentHash)
                ->where('template_hash', $artifact->template->templateHash)
                ->latest('version')
                ->first();
            if ($existing instanceof DocumentPlatformArtifact && $existing->storageExists()) {
                return $existing;
            }

            $version = ((int) DocumentPlatformArtifact::query()
                ->where('document_platform_document_id', $document->id)
                ->where('format', $artifact->format)
                ->where('is_preview', $preview)
                ->max('version')) + 1;
            $path = 'document-platform/'.$root.'/'.$document->document_uid
                .'/r'.$document->revision.'/'.$artifact->format.'-v'.$version.'.'.$extension;

            if (! $disk->put($path, $artifact->contents)) {
                throw new DocumentPlatformException(
                    'DOC.ARTIFACT.STORAGE_FAILED',
                    'Artifact tidak dapat disimpan ke storage.',
                    ['format' => $artifact->format, 'document_uid' => $document->document_uid]
                );
            }

            try {
                return DocumentPlatformArtifact::query()->create([
                    'document_platform_document_id' => $document->id,
                    'format' => $artifact->format,
                    'version' => $version,
                    'is_preview' => $preview,
                    'storage_disk' => $diskName,
                    'storage_path' => $path,
                    'mime_type' => $artifact->mimeType,
                    'file_size' => $artifact->fileSize,
                    'checksum' => $artifact->checksum,
                    'content_hash' => $artifact->contentHash,
                    'template_code' => $artifact->template->templateCode,
                    'template_version' => $artifact->template->templateVersion,
                    'template_hash' => $artifact->template->templateHash,
                    'status' => 'published',
                    'generated_by' => $document->issued_by ?: $document->created_by,
                    'generated_at' => $artifact->generatedAt,
                    'duration_ms' => $artifact->durationMs,
                    'page_count' => $artifact->pageCount,
                    'sheet_count' => $artifact->sheetCount,
                    'metadata' => [
                        ...$artifact->metadata,
                        'artifact_uid' => $artifact->artifactUid,
                        'renderer_version' => $artifact->rendererVersion,
                        'warnings' => $artifact->warnings,
                        'preview' => $preview,
                    ],
                ]);
            } catch (\Throwable $exception) {
                $disk->delete($path);
                throw $exception;
            }
        });
    }

    public function read(DocumentPlatformArtifact $artifact): string
    {
        $disk = Storage::disk($artifact->storage_disk ?: 'local');
        if (! $disk->exists($artifact->storage_path)) {
            throw new DocumentPlatformException(
                'DOC.ARTIFACT.NOT_FOUND',
                'Artifact tidak ditemukan pada storage.',
                ['artifact_id' => $artifact->id]
            );
        }

        $contents = $disk->get($artifact->storage_path);
        if (! hash_equals((string) $artifact->checksum, hash('sha256', $contents))) {
            throw new DocumentPlatformException(
                'DOC.ARTIFACT.CHECKSUM_FAILED',
                'Checksum artifact tidak cocok.',
                ['artifact_id' => $artifact->id]
            );
        }

        return $contents;
    }

    public function copyToLocalPath(
        DocumentPlatformArtifact $artifact,
        string $targetPath
    ): void {
        $disk = Storage::disk($artifact->storage_disk ?: 'local');
        if (! $disk->exists($artifact->storage_path)) {
            throw new DocumentPlatformException(
                'DOC.ARTIFACT.NOT_FOUND',
                'Artifact tidak ditemukan pada storage.',
                ['artifact_id' => $artifact->id]
            );
        }

        $source = $disk->readStream($artifact->storage_path);
        $target = fopen($targetPath, 'wb');
        if ($source === false || $target === false) {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($target)) {
                fclose($target);
            }
            @unlink($targetPath);

            throw new DocumentPlatformException(
                'DOC.ARTIFACT.STREAM_FAILED',
                'Artifact tidak dapat disiapkan untuk bulk document.',
                ['artifact_id' => $artifact->id]
            );
        }

        try {
            if (stream_copy_to_stream($source, $target) === false) {
                throw new DocumentPlatformException(
                    'DOC.ARTIFACT.STREAM_FAILED',
                    'Artifact tidak dapat disiapkan untuk bulk document.',
                    ['artifact_id' => $artifact->id]
                );
            }
        } finally {
            fclose($source);
            fclose($target);
        }

        $checksum = hash_file('sha256', $targetPath);
        if ($checksum === false
            || ! hash_equals((string) $artifact->checksum, $checksum)) {
            @unlink($targetPath);

            throw new DocumentPlatformException(
                'DOC.ARTIFACT.CHECKSUM_FAILED',
                'Checksum artifact tidak cocok.',
                ['artifact_id' => $artifact->id]
            );
        }
    }
}
