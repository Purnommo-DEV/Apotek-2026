<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use BelongsToAccessibleBranch, HasFactory;

    protected $fillable = [
        'branch_id',
        'warehouse_id',
        'medicine_id',
        'unit_id',
        'medicine_stock_id',
        'created_by',
        'movement_type',
        'reference_number',
        'batch_number',
        'expired_at',
        'quantity_before',
        'quantity_change',
        'unit_quantity',
        'conversion_factor',
        'quantity_after',
        'movement_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'movement_type' => StockMovementType::class,
            'expired_at' => 'date',
            'quantity_before' => 'decimal:2',
            'quantity_change' => 'decimal:2',
            'unit_quantity' => 'decimal:2',
            'conversion_factor' => 'decimal:6',
            'quantity_after' => 'decimal:2',
            'movement_at' => 'datetime',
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
     * @return BelongsTo<MedicineStock, $this>
     */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(MedicineStock::class, 'medicine_stock_id');
    }

    /**
     * @return BelongsTo<MedicineUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class, 'unit_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
