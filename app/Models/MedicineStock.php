<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranch;
use Carbon\Carbon;
use Database\Factories\MedicineStockFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MedicineStock extends Model
{
    /** @use HasFactory<MedicineStockFactory> */
    use BelongsToAccessibleBranch, HasFactory;

    protected $fillable = [
        'branch_id',
        'warehouse_id',
        'medicine_id',
        'stock_identity',
        'batch_number',
        'expired_at',
        'received_at',
        'quantity',
    ];

    protected function casts(): array
    {
        return [
            'expired_at' => 'date',
            'received_at' => 'date',
            'quantity' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (MedicineStock $stock): void {
            if ($stock->branch_id !== null
                && $stock->medicine_id !== null
                && filled($stock->batch_number)
                && $stock->expired_at !== null) {
                $stock->stock_identity = self::identityFor(
                    (int) $stock->branch_id,
                    $stock->warehouse_id !== null ? (int) $stock->warehouse_id : null,
                    (int) $stock->medicine_id,
                    (string) $stock->batch_number,
                    $stock->expired_at
                );
            }
        });
    }

    public static function identityFor(int $branchId, ?int $warehouseId, int $medicineId, string $batchNumber, mixed $expiredAt): string
    {
        return hash('sha256', implode('|', [
            $branchId,
            $warehouseId ?? 0,
            $medicineId,
            mb_strtoupper(trim($batchNumber)),
            Carbon::parse($expiredAt)->toDateString(),
        ]));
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
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * @return HasMany<BatchLifecycleSnapshot, $this>
     */
    public function lifecycleSnapshots(): HasMany
    {
        return $this->hasMany(BatchLifecycleSnapshot::class);
    }

    /**
     * @return HasMany<StockReservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    /**
     * @return HasMany<StockOpnameItem, $this>
     */
    public function opnameItems(): HasMany
    {
        return $this->hasMany(StockOpnameItem::class);
    }

    /**
     * @return HasMany<GoodsReceiptItem, $this>
     */
    public function goodsReceiptItems(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    /**
     * @return HasOne<GoodsReceiptItem, $this>
     */
    public function latestGoodsReceiptItem(): HasOne
    {
        return $this->hasOne(GoodsReceiptItem::class)->latestOfMany();
    }

    public function isExpired(): bool
    {
        return $this->expired_at !== null && $this->expired_at->lt(now()->startOfDay());
    }

    public function isLowStock(): bool
    {
        return (float) $this->quantity <= (float) ($this->medicine?->minimum_stock ?? 0);
    }
}
