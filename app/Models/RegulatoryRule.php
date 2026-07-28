<?php

namespace App\Models;

use App\Enums\RegulatoryMasterStatus;
use App\Models\Concerns\GuardsRegulatoryImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegulatoryRule extends Model
{
    use GuardsRegulatoryImmutability;

    protected $fillable = [
        'rule_code',
        'version',
        'regulatory_category_id',
        'document_type_id',
        'document_type_code',
        'legal_source_id',
        'source_intent',
        'effective_from',
        'effective_until',
        'status',
        'predicate',
        'separation_key',
        'grouping_fields',
        'max_distinct_products',
        'required_facts',
        'required_authority',
        'supplier_qualification_required',
        'retention_days',
        'priority',
        'exclusivity_group',
        'severity',
        'reason_code',
        'message_key',
        'notes',
        'rule_hash',
        'created_by',
        'approved_by',
        'approved_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_until' => 'date',
            'status' => RegulatoryMasterStatus::class,
            'predicate' => 'array',
            'grouping_fields' => 'array',
            'max_distinct_products' => 'integer',
            'required_facts' => 'array',
            'required_authority' => 'array',
            'supplier_qualification_required' => 'boolean',
            'retention_days' => 'integer',
            'priority' => 'integer',
            'approved_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(RegulatoryCategory::class, 'regulatory_category_id');
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function legalSource(): BelongsTo
    {
        return $this->belongsTo(RegulatoryLegalSource::class, 'legal_source_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
