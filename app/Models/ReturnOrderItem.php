<?php

namespace App\Models;

use Database\Factories\ReturnOrderItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturnOrderItem extends Model
{
    /** @use HasFactory<ReturnOrderItemFactory> */
    use HasFactory;

    protected $fillable = [
        'return_order_id',
        'sale_item_id',
        'purchase_order_item_id',
        'goods_receipt_item_id',
        'medicine_id',
        'unit_id',
        'medicine_stock_id',
        'quantity',
        'sent_quantity',
        'completed_quantity',
        'conversion_factor',
        'base_quantity',
        'unit_price',
        'discount_amount',
        'tax_base',
        'tax_percent',
        'tax_mode',
        'tax_amount',
        'line_total',
        'reason_code',
        'reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'sent_quantity' => 'decimal:2',
            'completed_quantity' => 'decimal:2',
            'conversion_factor' => 'decimal:6',
            'base_quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_base' => 'decimal:2',
            'tax_percent' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function returnOrder(): BelongsTo
    {
        return $this->belongsTo(ReturnOrder::class);
    }

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function goodsReceiptItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptItem::class);
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(MedicineStock::class, 'medicine_stock_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(MedicineUnit::class, 'unit_id');
    }
}
