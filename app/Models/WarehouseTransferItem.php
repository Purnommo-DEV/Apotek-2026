<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Database\Factories\WarehouseTransferItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseTransferItem extends Model
{
    /** @use HasFactory<WarehouseTransferItemFactory> */
    use BelongsToAccessibleBranchThrough, HasFactory;

    protected const ACCESSIBLE_BRANCH_RELATION = 'transfer';

    protected $fillable = [
        'warehouse_transfer_id',
        'medicine_id',
        'unit_id',
        'source_stock_id',
        'destination_stock_id',
        'batch_number',
        'expired_at',
        'requested_quantity',
        'shipped_quantity',
        'received_quantity',
        'conversion_factor',
        'base_requested_quantity',
        'base_shipped_quantity',
        'base_received_quantity',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'expired_at' => 'date',
            'requested_quantity' => 'decimal:2',
            'shipped_quantity' => 'decimal:2',
            'received_quantity' => 'decimal:2',
            'conversion_factor' => 'decimal:6',
            'base_requested_quantity' => 'decimal:2',
            'base_shipped_quantity' => 'decimal:2',
            'base_received_quantity' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<WarehouseTransfer, $this>
     */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(WarehouseTransfer::class, 'warehouse_transfer_id');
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
    public function sourceStock(): BelongsTo
    {
        return $this->belongsTo(MedicineStock::class, 'source_stock_id');
    }

    /**
     * @return BelongsTo<MedicineStock, $this>
     */
    public function destinationStock(): BelongsTo
    {
        return $this->belongsTo(MedicineStock::class, 'destination_stock_id');
    }

    /**
     * @return BelongsTo<MedicineUnit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class, 'unit_id');
    }
}
