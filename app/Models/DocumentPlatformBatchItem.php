<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPlatformBatchItem extends Model
{
    protected $fillable = [
        'document_platform_batch_id',
        'document_platform_document_id',
        'document_uid',
        'status',
        'duration_ms',
        'error',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(DocumentPlatformBatch::class, 'document_platform_batch_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(DocumentPlatformDocument::class, 'document_platform_document_id');
    }
}
