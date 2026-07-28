<?php

namespace App\Models;

use App\Enums\RegulatoryMasterStatus;
use App\Models\Concerns\GuardsRegulatoryImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RegulatoryCategory extends Model
{
    use GuardsRegulatoryImmutability;

    protected $fillable = [
        'legal_source_id',
        'code',
        'version',
        'name',
        'description',
        'exclusivity_group',
        'is_controlled',
        'effective_from',
        'effective_until',
        'status',
        'legal_reference',
        'notes',
        'metadata',
        'definition_hash',
    ];

    protected function casts(): array
    {
        return [
            'is_controlled' => 'boolean',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'status' => RegulatoryMasterStatus::class,
            'metadata' => 'array',
        ];
    }

    public function legalSource(): BelongsTo
    {
        return $this->belongsTo(RegulatoryLegalSource::class, 'legal_source_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(RegulatoryAssignment::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(RegulatoryRule::class);
    }

    public function supplierQualifications(): HasMany
    {
        return $this->hasMany(RegulatorySupplierQualification::class);
    }
}
