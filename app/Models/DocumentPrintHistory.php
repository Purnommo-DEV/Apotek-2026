<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentPrintHistory extends Model
{
    use BelongsToAccessibleBranchThrough;

    protected const ACCESSIBLE_BRANCH_RELATION = 'documentRegistry';

    protected $fillable = [
        'document_registry_id',
        'printed_by',
        'printed_at',
        'action',
        'status',
        'printer',
        'template',
        'copy_count',
        'message',
        'error',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'printed_at' => 'datetime',
            'copy_count' => 'integer',
            'meta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<DocumentRegistry, $this>
     */
    public function documentRegistry(): BelongsTo
    {
        return $this->belongsTo(DocumentRegistry::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function printedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'printed_by');
    }
}
