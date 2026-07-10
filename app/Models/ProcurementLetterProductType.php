<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementLetterProductType extends Model
{
    protected $fillable = [
        'procurement_letter_id',
        'product_type',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<ProcurementLetter, $this>
     */
    public function procurementLetter(): BelongsTo
    {
        return $this->belongsTo(ProcurementLetter::class);
    }
}
