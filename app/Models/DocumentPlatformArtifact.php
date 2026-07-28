<?php

namespace App\Models;

use App\Enums\DocumentOutputFormat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class DocumentPlatformArtifact extends Model
{
    protected $fillable = [
        'document_platform_document_id',
        'format',
        'version',
        'is_preview',
        'storage_disk',
        'storage_path',
        'mime_type',
        'file_size',
        'checksum',
        'content_hash',
        'template_code',
        'template_version',
        'template_hash',
        'status',
        'generated_by',
        'generated_at',
        'duration_ms',
        'page_count',
        'sheet_count',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'format' => DocumentOutputFormat::class,
            'version' => 'integer',
            'is_preview' => 'boolean',
            'file_size' => 'integer',
            'generated_at' => 'datetime',
            'duration_ms' => 'integer',
            'page_count' => 'integer',
            'sheet_count' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(DocumentPlatformDocument::class, 'document_platform_document_id');
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function storageExists(): bool
    {
        return Storage::disk($this->storage_disk ?: 'local')->exists($this->storage_path);
    }

    public function fileName(): string
    {
        $document = str((string) ($this->document?->official_document_number ?: $this->document?->document_uid ?: 'document'))
            ->replaceMatches('/[^A-Za-z0-9\-_]+/', '-')
            ->trim('-')
            ->toString();

        $extension = $this->format instanceof DocumentOutputFormat
            ? $this->format->extension()
            : (str((string) $this->format)->lower()->toString() ?: 'bin');

        $format = $this->format instanceof DocumentOutputFormat
            ? $this->format->value
            : (string) $this->format;

        return ($document ?: 'document').'-'.$format.'-v'.$this->version.'.'.$extension;
    }
}
