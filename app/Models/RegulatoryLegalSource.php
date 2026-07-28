<?php

namespace App\Models;

use App\Enums\RegulatoryMasterStatus;
use App\Models\Concerns\GuardsRegulatoryImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegulatoryLegalSource extends Model
{
    use GuardsRegulatoryImmutability;

    protected $fillable = [
        'code',
        'version',
        'title',
        'authority',
        'reference_number',
        'effective_from',
        'effective_until',
        'status',
        'source_url',
        'notes',
        'metadata',
        'content_hash',
        'created_by',
        'approved_by',
        'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_until' => 'date',
            'status' => RegulatoryMasterStatus::class,
            'metadata' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function categories(): HasMany
    {
        return $this->hasMany(RegulatoryCategory::class, 'legal_source_id');
    }

    public function rules(): HasMany
    {
        return $this->hasMany(RegulatoryRule::class, 'legal_source_id');
    }
}
