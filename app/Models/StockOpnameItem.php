<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Database\Factories\StockOpnameItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockOpnameItem extends Model
{
    /** @use HasFactory<StockOpnameItemFactory> */
    use BelongsToAccessibleBranchThrough, HasFactory;

    protected const ACCESSIBLE_BRANCH_RELATION = 'opname';

    protected $fillable = [
        'stock_opname_id',
        'medicine_stock_id',
        'medicine_id',
        'batch_number',
        'expired_at',
        'system_quantity',
        'counted_quantity',
        'difference_quantity',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expired_at' => 'date',
            'system_quantity' => 'decimal:2',
            'counted_quantity' => 'decimal:2',
            'difference_quantity' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<StockOpname, $this>
     */
    public function opname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class, 'stock_opname_id');
    }

    /**
     * @return BelongsTo<MedicineStock, $this>
     */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(MedicineStock::class, 'medicine_stock_id');
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }
}
