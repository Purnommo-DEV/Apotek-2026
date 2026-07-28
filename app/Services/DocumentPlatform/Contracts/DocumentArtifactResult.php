<?php

namespace App\Services\DocumentPlatform\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class DocumentArtifactResult implements Arrayable, JsonSerializable
{
    /**
     * @param  list<string>  $warnings
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $artifactUid,
        public string $documentUid,
        public string $format,
        public string $mimeType,
        public string $extension,
        public string $contents,
        public string $checksum,
        public string $contentHash,
        public DocumentTemplateProfile $template,
        public CarbonImmutable $generatedAt,
        public int $durationMs,
        public int $fileSize,
        public ?int $pageCount,
        public ?int $sheetCount,
        public string $rendererVersion,
        public array $warnings = [],
        public array $metadata = []
    ) {}

    public function toArray(): array
    {
        return [
            'artifact_uid' => $this->artifactUid,
            'document_uid' => $this->documentUid,
            'format' => $this->format,
            'mime_type' => $this->mimeType,
            'extension' => $this->extension,
            'checksum' => $this->checksum,
            'content_hash' => $this->contentHash,
            'template' => $this->template->toArray(),
            'generated_at' => $this->generatedAt->toIso8601String(),
            'duration_ms' => $this->durationMs,
            'file_size' => $this->fileSize,
            'page_count' => $this->pageCount,
            'sheet_count' => $this->sheetCount,
            'renderer_version' => $this->rendererVersion,
            'warnings' => $this->warnings,
            'metadata' => $this->metadata,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
