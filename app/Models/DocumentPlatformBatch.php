<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class DocumentPlatformBatch extends Model
{
    protected $fillable = [
        'batch_uid',
        'operation',
        'status',
        'total_count',
        'success_count',
        'failure_count',
        'storage_disk',
        'zip_path',
        'zip_size',
        'zip_checksum',
        'actor_user_id',
        'actor_type',
        'actor_identifier',
        'correlation_id',
        'started_at',
        'finished_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'total_count' => 'integer',
            'success_count' => 'integer',
            'failure_count' => 'integer',
            'zip_size' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DocumentPlatformBatchItem::class);
    }

    public function storageExists(): bool
    {
        return filled($this->zip_path)
            && Storage::disk($this->storage_disk ?: 'local')->exists($this->zip_path);
    }
}
