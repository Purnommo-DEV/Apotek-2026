<?php

namespace App\Models;

use App\Enums\RegulatoryPackageStatus;
use App\Models\Concerns\GuardsRegulatoryImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegulatoryDocumentInstance extends Model
{
    use GuardsRegulatoryImmutability;

    protected $fillable = [
        'regulatory_document_package_id',
        'document_uid',
        'document_type_id',
        'document_type_code',
        'regulatory_rule_id',
        'document_number',
        'grouping_key',
        'status',
        'revision',
        'source_line_ids',
        'rule_references',
        'canonical_payload',
        'content_hash',
        'document_registry_id',
        'issued_at',
        'previous_document_id',
        'superseded_by_id',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => RegulatoryPackageStatus::class,
            'revision' => 'integer',
            'source_line_ids' => 'array',
            'rule_references' => 'array',
            'canonical_payload' => 'array',
            'issued_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(RegulatoryDocumentPackage::class, 'regulatory_document_package_id');
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(RegulatoryRule::class, 'regulatory_rule_id');
    }

    public function registry(): BelongsTo
    {
        return $this->belongsTo(DocumentRegistry::class, 'document_registry_id');
    }

    public function previousDocument(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_document_id');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<DocumentPlatformDocument, $this>
     */
    public function platformDocuments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(DocumentPlatformDocument::class, 'regulatory_document_instance_id');
    }

    protected function mutableFieldsAfterLock(): array
    {
        return [
            'status',
            'document_registry_id',
            'issued_at',
            'superseded_by_id',
            'metadata',
        ];
    }
}
