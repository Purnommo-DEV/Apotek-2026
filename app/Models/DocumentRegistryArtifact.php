<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class DocumentRegistryArtifact extends Model
{
    protected $fillable = [
        'document_registry_id',
        'format',
        'version',
        'storage_disk',
        'storage_path',
        'mime_type',
        'file_size',
        'checksum',
        'content_hash',
        'template_key',
        'template_version',
        'template_hash',
        'status',
        'generated_by',
        'generated_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'file_size' => 'integer',
            'generated_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function registry(): BelongsTo
    {
        return $this->belongsTo(DocumentRegistry::class, 'document_registry_id');
    }

    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    public function storageExists(): bool
    {
        return filled($this->storage_path)
            && Storage::disk($this->storage_disk ?: 'local')->exists($this->storage_path);
    }
}
