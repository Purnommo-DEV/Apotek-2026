<?php

namespace App\Models;

use App\Enums\RegulatoryMasterStatus;
use App\Models\Concerns\GuardsRegulatoryImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegulatoryProductProfile extends Model
{
    use GuardsRegulatoryImmutability;

    protected $fillable = [
        'medicine_id',
        'legal_source_id',
        'version',
        'legal_product_family',
        'registration_number',
        'registration_holder',
        'active_ingredients',
        'dosage_form',
        'strength',
        'strength_unit',
        'package_content',
        'effective_from',
        'effective_until',
        'status',
        'evidence_reference',
        'verified_by',
        'verified_at',
        'profile_hash',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'active_ingredients' => 'array',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'status' => RegulatoryMasterStatus::class,
            'verified_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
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
