<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsReceipt extends Model
{
    use BelongsToAccessibleBranch;

    protected $fillable = [
        'purchase_order_id',
        'branch_id',
        'supplier_id',
        'received_by',
        'receipt_number',
        'receipt_date',
        'supplier_invoice_number',
        'delivery_note_number',
        'verification_checklist',
        'attachments',
        'total_ordered_qty',
        'total_previous_received_qty',
        'total_received_qty',
        'total_remaining_qty',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'receipt_date' => 'date',
            'verification_checklist' => 'array',
            'attachments' => 'array',
            'total_ordered_qty' => 'decimal:2',
            'total_previous_received_qty' => 'decimal:2',
            'total_received_qty' => 'decimal:2',
            'total_remaining_qty' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<GoodsReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    /**
     * @return HasMany<ReturnOrder, $this>
     */
    public function returnOrders(): HasMany
    {
        return $this->hasMany(ReturnOrder::class)->latest('return_date')->latest('id');
    }

    /**
     * @return HasOne<SupplierInvoice, $this>
     */
    public function supplierInvoice(): HasOne
    {
        return $this->hasOne(SupplierInvoice::class);
    }
}
