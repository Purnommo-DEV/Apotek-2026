<?php

namespace App\Models;

use App\Enums\RegulatoryMasterStatus;
use App\Models\Concerns\GuardsRegulatoryImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegulatoryAuthorityAssignment extends Model
{
    use GuardsRegulatoryImmutability;

    protected $fillable = [
        'pharmacist_id',
        'branch_id',
        'legal_source_id',
        'version',
        'authority_role',
        'license_number',
        'effective_from',
        'effective_until',
        'status',
        'evidence_reference',
        'verified_by',
        'verified_at',
        'authority_hash',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_until' => 'date',
            'status' => RegulatoryMasterStatus::class,
            'verified_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function pharmacist(): BelongsTo
    {
        return $this->belongsTo(Pharmacist::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function legalSource(): BelongsTo
    {
        return $this->belongsTo(RegulatoryLegalSource::class, 'legal_source_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
