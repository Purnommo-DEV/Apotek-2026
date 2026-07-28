<?php

namespace App\Models;

use App\Enums\RegulatoryMasterStatus;
use App\Models\Concerns\GuardsRegulatoryImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegulatorySupplierQualification extends Model
{
    use GuardsRegulatoryImmutability;

    protected $fillable = [
        'supplier_id',
        'regulatory_category_id',
        'legal_source_id',
        'version',
        'effective_from',
        'effective_until',
        'status',
        'license_number',
        'evidence_reference',
        'qualification_scope',
        'document_profile',
        'mixed_po_policy',
        'verified_by',
        'verified_at',
        'qualification_hash',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_until' => 'date',
            'status' => RegulatoryMasterStatus::class,
            'qualification_scope' => 'array',
            'document_profile' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(RegulatoryCategory::class, 'regulatory_category_id');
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
