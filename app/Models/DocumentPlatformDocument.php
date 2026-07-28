<?php

namespace App\Models;

use App\Enums\DocumentPlatformStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use App\Models\Concerns\GuardsDocumentPlatformImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentPlatformDocument extends Model
{
    use BelongsToAccessibleBranch;
    use GuardsDocumentPlatformImmutability;

    protected $fillable = [
        'document_uid',
        'regulatory_document_instance_id',
        'regulatory_document_package_id',
        'document_type_id',
        'document_type_code',
        'source_type',
        'source_id',
        'source_number',
        'branch_id',
        'supplier_id',
        'status',
        'revision',
        'official_document_number',
        'source_snapshot_hash',
        'canonical_document_hash',
        'snapshot_payload',
        'document_payload',
        'template_pins',
        'document_registry_id',
        'created_by',
        'reviewed_by',
        'approved_by',
        'issued_by',
        'previewed_at',
        'generated_at',
        'reviewed_at',
        'approved_at',
        'issued_at',
        'archived_at',
        'review_reason',
        'approval_reason',
        'issue_reason',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => DocumentPlatformStatus::class,
            'revision' => 'integer',
            'snapshot_payload' => 'array',
            'document_payload' => 'array',
            'template_pins' => 'array',
            'previewed_at' => 'datetime',
            'generated_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'issued_at' => 'datetime',
            'archived_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function regulatoryInstance(): BelongsTo
    {
        return $this->belongsTo(RegulatoryDocumentInstance::class, 'regulatory_document_instance_id');
    }

    public function regulatoryPackage(): BelongsTo
    {
        return $this->belongsTo(RegulatoryDocumentPackage::class, 'regulatory_document_package_id');
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function registry(): BelongsTo
    {
        return $this->belongsTo(DocumentRegistry::class, 'document_registry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function artifacts(): HasMany
    {
        return $this->hasMany(DocumentPlatformArtifact::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(DocumentPlatformActivity::class);
    }

    public function batchItems(): HasMany
    {
        return $this->hasMany(DocumentPlatformBatchItem::class);
    }

    protected function mutablePlatformFieldsAfterLock(): array
    {
        return [
            'status',
            'official_document_number',
            'document_registry_id',
            'reviewed_by',
            'approved_by',
            'issued_by',
            'previewed_at',
            'generated_at',
            'reviewed_at',
            'approved_at',
            'issued_at',
            'archived_at',
            'review_reason',
            'approval_reason',
            'issue_reason',
            'metadata',
        ];
    }
}
