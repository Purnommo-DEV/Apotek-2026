<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSupplier extends Model
{
    protected $fillable = [
        'medicine_id',
        'supplier_id',
        'last_purchase_price',
        'average_purchase_price',
        'lowest_purchase_price',
        'last_purchase_date',
        'lead_time_days',
        'is_favorite',
        'priority_score',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'last_purchase_price' => 'decimal:2',
            'average_purchase_price' => 'decimal:2',
            'lowest_purchase_price' => 'decimal:2',
            'last_purchase_date' => 'date',
            'lead_time_days' => 'integer',
            'is_favorite' => 'boolean',
            'priority_score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
