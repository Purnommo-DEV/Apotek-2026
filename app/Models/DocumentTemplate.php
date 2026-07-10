<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class DocumentTemplate extends Model
{
    protected $fillable = [
        'document_type_id',
        'key',
        'name',
        'template_key',
        'paper_size',
        'category',
        'version',
        'is_default',
        'is_active',
        'storage_disk',
        'storage_path',
        'original_filename',
        'mime_type',
        'file_size',
        'uploaded_by',
        'uploaded_at',
        'notes',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'file_size' => 'integer',
            'uploaded_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<DocumentType, $this>
     */
    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function storageExists(): bool
    {
        return filled($this->storage_path)
            && Storage::disk($this->storage_disk ?: 'local')->exists($this->storage_path);
    }

    public function fileName(): string
    {
        $extension = pathinfo((string) $this->original_filename, PATHINFO_EXTENSION) ?: 'xlsx';
        $name = str($this->name ?: $this->template_key ?: 'document-template')
            ->replaceMatches('/[^A-Za-z0-9\-_]+/', '-')
            ->trim('-')
            ->lower()
            ->toString();

        return ($name ?: 'document-template').'-v'.$this->version.'.'.$extension;
    }
}
