<?php

namespace App\Services\DocumentPlatform\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class DocumentProjection implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $snapshotMeta
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $facility
     * @param  array<string, mixed>  $supplier
     * @param  array<string, mixed>|null  $authority
     * @param  array<string, string>  $labels
     * @param  list<string>  $headers
     * @param  list<list<mixed>>  $rows
     * @param  list<array{label: string, value: mixed}>  $summary
     * @param  list<array{label: string, value: mixed}>  $footer
     */
    public function __construct(
        public string $snapshotHash,
        public string $documentUid,
        public string $documentTypeCode,
        public string $documentTypeName,
        public string $documentNumber,
        public string $title,
        public string $locale,
        public array $snapshotMeta,
        public array $document,
        public array $facility,
        public array $supplier,
        public ?array $authority,
        public array $labels,
        public array $headers,
        public array $rows,
        public array $summary,
        public array $footer
    ) {}

    /**
     * Semantic content used to verify PDF/XLSX/print parity.
     *
     * @return array<string, mixed>
     */
    public function parityPayload(): array
    {
        return [
            'snapshot_hash' => $this->snapshotHash,
            'document_uid' => $this->documentUid,
            'document_type_code' => $this->documentTypeCode,
            'document_number' => $this->documentNumber,
            'labels' => $this->labels,
            'headers' => $this->headers,
            'rows' => $this->rows,
            'summary' => $this->summary,
            'footer' => $this->footer,
        ];
    }

    public function toArray(): array
    {
        return [
            'snapshot_hash' => $this->snapshotHash,
            'document_uid' => $this->documentUid,
            'document_type_code' => $this->documentTypeCode,
            'document_type_name' => $this->documentTypeName,
            'document_number' => $this->documentNumber,
            'title' => $this->title,
            'locale' => $this->locale,
            'snapshot_meta' => $this->snapshotMeta,
            'document' => $this->document,
            'facility' => $this->facility,
            'supplier' => $this->supplier,
            'authority' => $this->authority,
            'labels' => $this->labels,
            'headers' => $this->headers,
            'rows' => $this->rows,
            'summary' => $this->summary,
            'footer' => $this->footer,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function label(string $key, string $fallback): string
    {
        return $this->labels[$key] ?? $fallback;
    }
}
