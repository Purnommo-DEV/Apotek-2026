<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentRegistryActivity extends Model
{
    protected $fillable = [
        'document_registry_id',
        'action',
        'status',
        'format',
        'actor_type',
        'actor_identifier',
        'actor_user_id',
        'occurred_at',
        'artifact_checksum',
        'correlation_id',
        'reason',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function registry(): BelongsTo
    {
        return $this->belongsTo(DocumentRegistry::class, 'document_registry_id');
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
