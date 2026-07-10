<?php

namespace App\Models;

use Database\Factories\MedicineStockFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MedicineStock extends Model
{
    /** @use HasFactory<MedicineStockFactory> */
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'warehouse_id',
        'medicine_id',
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
