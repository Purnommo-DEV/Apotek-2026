<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsReceiptItem extends Model
{
    use BelongsToAccessibleBranchThrough;

    protected const ACCESSIBLE_BRANCH_RELATION = 'receipt';

    protected $fillable = [
        'goods_receipt_id',
        'purchase_order_id',
        'purchase_order_item_id',
        'medicine_id',
        'medicine_stock_id',
        'unit_id',
        'ordered_quantity',
        'previous_received_quantity',
        'received_quantity',
        'remaining_quantity',
        'base_received_quantity',
        'conversion_factor',
        'batch_number',
        'expired_at',
        'item_condition',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'ordered_quantity' => 'decimal:2',
            'previous_received_quantity' => 'decimal:2',
            'received_quantity' => 'decimal:2',
            'remaining_quantity' => 'decimal:2',
            'base_received_quantity' => 'decimal:2',
            'conversion_factor' => 'decimal:6',
            'expired_at' => 'date',
        ];
    }

    /**
     * @return BelongsTo<GoodsReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id');
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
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
     * @return HasMany<ReturnOrderItem, $this>
     */
    public function returnItems(): HasMany
    {
        return $this->hasMany(ReturnOrderItem::class);
    }

    /**
     * @return HasOne<SupplierInvoiceItem, $this>
     */
    public function supplierInvoiceItem(): HasOne
    {
        return $this->hasOne(SupplierInvoiceItem::class);
    }
}
