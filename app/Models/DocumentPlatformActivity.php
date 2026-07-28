<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPlatformActivity extends Model
{
    protected $fillable = [
        'document_platform_document_id',
        'action',
        'status',
        'format',
        'actor_type',
        'actor_identifier',
        'actor_user_id',
        'occurred_at',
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

    public function document(): BelongsTo
    {
        return $this->belongsTo(DocumentPlatformDocument::class, 'document_platform_document_id');
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
