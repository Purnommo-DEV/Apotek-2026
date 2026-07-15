<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Database\Factories\PharmacistDocumentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacistDocument extends Model
{
    protected const ACCESSIBLE_BRANCH_RELATION = 'pharmacist';

    /** @use HasFactory<PharmacistDocumentFactory> */
    use BelongsToAccessibleBranchThrough, HasFactory;

    protected $fillable = [
        'pharmacist_id',
        'uploaded_by',
        'document_type',
        'file_name',
        'original_name',
        'path',
        'mime_type',
        'size',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Pharmacist, $this>
     */
    public function pharmacist(): BelongsTo
    {
        return $this->belongsTo(Pharmacist::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
