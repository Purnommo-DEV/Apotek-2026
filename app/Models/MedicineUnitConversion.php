<?php

namespace App\Models;

use App\Enums\MedicineStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MedicineUnitConversion extends Model
{
    protected $fillable = [
        'medicine_id',
        'unit_id',
        'base_unit_id',
        'conversion_factor',
        'is_base',
        'is_purchase_unit',
        'is_selling_unit',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:6',
            'is_base' => 'boolean',
            'is_purchase_unit' => 'boolean',
            'is_selling_unit' => 'boolean',
            'status' => MedicineStatus::class,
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
     * @return BelongsTo<MedicineUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class);
    }

    /**
     * @return BelongsTo<MedicineUnit, $this>
     */
    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class, 'base_unit_id');
    }
}
