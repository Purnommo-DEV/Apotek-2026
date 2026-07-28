<?php

namespace App\Models;

use App\Enums\DocumentPlatformTemplateStatus;
use App\Models\Concerns\GuardsDocumentPlatformImmutability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPlatformTemplate extends Model
{
    use GuardsDocumentPlatformImmutability;

    protected $fillable = [
        'document_type_id',
        'template_code',
        'template_name',
        'template_version',
        'template_type',
        'status',
        'active',
        'effective_from',
        'effective_until',
        'branch_scope',
        'distributor_scope',
        'regulatory_scope',
        'layout_version',
        'supported_formats',
        'paper_size',
        'orientation',
        'layout_profile',
        'existing_template_key',
        'existing_template_id',
        'mapping',
        'template_hash',
        'provenance',
        'notes',
        'created_by',
        'approved_by',
        'approved_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => DocumentPlatformTemplateStatus::class,
            'active' => 'boolean',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'branch_scope' => 'array',
            'distributor_scope' => 'array',
            'regulatory_scope' => 'array',
            'supported_formats' => 'array',
            'layout_profile' => 'array',
            'mapping' => 'array',
            'approved_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function existingTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'existing_template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    protected function immutablePlatformStatuses(): array
    {
        return [DocumentPlatformTemplateStatus::Active->value, DocumentPlatformTemplateStatus::Retired->value];
    }

    protected function mutablePlatformFieldsAfterLock(): array
    {
        return ['status', 'active'];
    }
}
