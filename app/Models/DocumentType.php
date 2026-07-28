<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DocumentType extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'source_module',
        'print_type',
        'default_template',
        'retention_days',
        'description',
        'is_active',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'retention_days' => 'integer',
            'is_active' => 'boolean',
            'meta' => 'array',
        ];
    }

    /**
     * @return HasMany<DocumentTemplate, $this>
     */
    public function templates(): HasMany
    {
        return $this->hasMany(DocumentTemplate::class);
    }

    /**
     * @return HasMany<DocumentRegistry, $this>
     */
    public function registries(): HasMany
    {
        return $this->hasMany(DocumentRegistry::class);
    }

    /**
     * @return HasMany<RegulatoryRule, $this>
     */
    public function regulatoryRules(): HasMany
    {
        return $this->hasMany(RegulatoryRule::class);
    }

    /**
     * @return HasMany<RegulatoryDocumentInstance, $this>
     */
    public function regulatoryDocumentInstances(): HasMany
    {
        return $this->hasMany(RegulatoryDocumentInstance::class);
    }

    /**
     * @return HasMany<DocumentPlatformTemplate, $this>
     */
    public function platformTemplates(): HasMany
    {
        return $this->hasMany(DocumentPlatformTemplate::class);
    }

    /**
     * @return HasMany<DocumentPlatformDocument, $this>
     */
    public function platformDocuments(): HasMany
    {
        return $this->hasMany(DocumentPlatformDocument::class);
    }
}
