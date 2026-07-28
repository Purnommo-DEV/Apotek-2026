<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentRegistryEvidence extends Model
{
    protected $table = 'document_registry_evidence';

    protected $fillable = [
        'document_registry_id',
        'evidence_type',
        'reference_type',
        'reference_id',
        'checksum',
        'payload',
        'actor_type',
        'actor_identifier',
        'captured_by',
        'captured_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'captured_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function registry(): BelongsTo
    {
        return $this->belongsTo(DocumentRegistry::class, 'document_registry_id');
    }

    public function capturedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by');
    }
}
