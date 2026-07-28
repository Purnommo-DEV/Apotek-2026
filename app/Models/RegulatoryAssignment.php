<?php

namespace App\Models;

use App\Enums\RegulatoryMasterStatus;
use App\Models\Concerns\GuardsRegulatoryImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegulatoryAssignment extends Model
{
    use GuardsRegulatoryImmutability;

    protected $fillable = [
        'medicine_id',
        'regulatory_category_id',
        'expected_document_type_id',
        'legal_source_id',
        'version',
        'effective_from',
        'effective_until',
        'status',
        'evidence_reference',
        'regulatory_identity',
        'priority',
        'exclusivity_group',
        'facts',
        'notes',
        'verified_by',
        'verified_at',
        'assignment_hash',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_until' => 'date',
            'status' => RegulatoryMasterStatus::class,
            'priority' => 'integer',
            'facts' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(RegulatoryCategory::class, 'regulatory_category_id');
    }

    public function expectedDocumentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class, 'expected_document_type_id');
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
