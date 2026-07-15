<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Database\Factories\PrescriptionItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PrescriptionItem extends Model
{
    /** @use HasFactory<PrescriptionItemFactory> */
    use BelongsToAccessibleBranchThrough, HasFactory;

    protected const ACCESSIBLE_BRANCH_RELATION = 'prescription';

    protected $fillable = [
        'prescription_id',
        'medicine_id',
        'quantity',
        'dose',
        'usage_rule',
        'duration',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}
