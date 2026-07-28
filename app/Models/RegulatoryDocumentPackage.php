<?php

namespace App\Models;

use App\Enums\RegulatoryPackageStatus;
use App\Models\Concerns\GuardsRegulatoryImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegulatoryDocumentPackage extends Model
{
    use GuardsRegulatoryImmutability;

    protected $fillable = [
        'package_uid',
        'schema_version',
        'canonicalization_version',
        'mode',
        'intent',
        'source_type',
        'source_id',
        'source_number',
        'source_version',
        'branch_id',
        'source_snapshot_hash',
        'rule_set_hash',
        'resolution_hash',
        'package_hash',
        'idempotency_key_hash',
        'version',
        'revision',
        'status',
        'source_snapshot',
        'resolution_plan',
        'canonical_snapshot',
        'actor_type',
        'actor_identifier',
        'actor_user_id',
        'resolved_at',
        'issued_at',
        'previous_package_id',
        'superseded_by_id',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'revision' => 'integer',
            'status' => RegulatoryPackageStatus::class,
            'source_snapshot' => 'array',
            'resolution_plan' => 'array',
            'canonical_snapshot' => 'array',
            'resolved_at' => 'datetime',
            'issued_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function actorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(RegulatoryDocumentInstance::class);
    }

    public function previousPackage(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_package_id');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    protected function mutableFieldsAfterLock(): array
    {
        return ['status', 'issued_at', 'superseded_by_id', 'metadata'];
    }
}
