<?php

namespace App\Models;

use App\Enums\DocumentRegistryStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

class DocumentRegistry extends Model
{
    use BelongsToAccessibleBranch;

    protected $fillable = [
        'document_type_id',
        'branch_id',
        'document_number',
        'document_type',
        'source_module',
        'source_type',
        'source_id',
        'source_key',
        'source_number',
        'version',
        'generated_by',
        'generated_at',
        'published_at',
        'print_count',
        'last_printed_at',
        'status',
        'storage_disk',
        'storage_path',
        'content_hash',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'generated_at' => 'datetime',
            'published_at' => 'datetime',
            'print_count' => 'integer',
            'last_printed_at' => 'datetime',
            'status' => DocumentRegistryStatus::class,
            'metadata' => 'array',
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
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function generatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generated_by');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function source(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'source_type', 'source_id');
    }

    /**
     * @return HasMany<DocumentPrintHistory, $this>
     */
    public function printHistories(): HasMany
    {
        return $this->hasMany(DocumentPrintHistory::class);
    }

    public function storageExists(): bool
    {
        return filled($this->storage_path)
            && Storage::disk($this->storage_disk ?: 'local')->exists($this->storage_path);
    }

    public function fileName(): string
    {
        $number = str($this->document_number ?: 'document')
            ->replaceMatches('/[^A-Za-z0-9\-_]+/', '-')
            ->trim('-')
            ->toString();

        return $number.'-v'.$this->version.'.pdf';
    }
}
