<?php

namespace App\Models;

use App\Enums\OpeningStockSource;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpeningStock extends Model
{
    use BelongsToAccessibleBranch;

    protected $fillable = [
        'branch_id',
        'warehouse_id',
        'medicine_id',
        'unit_id',
        'medicine_stock_id',
        'created_by',
        'opening_number',
        'opening_date',
        'source',
        'batch_number',
        'expired_at',
        'quantity',
        'conversion_factor',
        'base_quantity',
        'acquisition_cost',
        'inventory_value',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'opening_date' => 'date',
            'expired_at' => 'date',
            'source' => OpeningStockSource::class,
            'quantity' => 'decimal:2',
            'conversion_factor' => 'decimal:6',
            'base_quantity' => 'decimal:2',
            'acquisition_cost' => 'decimal:2',
            'inventory_value' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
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
        return $this->belongsTo(MedicineUnit::class, 'unit_id');
    }

    /**
     * @return BelongsTo<MedicineStock, $this>
     */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(MedicineStock::class, 'medicine_stock_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
