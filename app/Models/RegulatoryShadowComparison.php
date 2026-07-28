<?php

namespace App\Models;

use App\Enums\RegulatoryShadowStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegulatoryShadowComparison extends Model
{
    protected $fillable = [
        'comparison_uid',
        'source_type',
        'source_id',
        'source_number',
        'source_snapshot_hash',
        'legacy_fingerprint',
        'target_fingerprint',
        'rule_set_hash',
        'status',
        'legacy_result',
        'target_result',
        'differences',
        'correlation_id',
        'actor_type',
        'actor_identifier',
        'actor_user_id',
        'duration_ms',
        'compared_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => RegulatoryShadowStatus::class,
            'legacy_result' => 'array',
            'target_result' => 'array',
            'differences' => 'array',
            'duration_ms' => 'integer',
            'compared_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
