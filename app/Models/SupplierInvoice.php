<?php

namespace App\Models;

use App\Enums\SupplierInvoiceStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SupplierInvoice extends Model
{
    use BelongsToAccessibleBranch, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'supplier_id',
        'purchase_order_id',
        'goods_receipt_id',
        'created_by',
        'registered_by',
        'verified_by',
        'cancelled_by',
        'invoice_number',
        'invoice_date',
        'due_date',
        'status',
        'payment_status',
        'matching_status',
        'matching_warnings',
        'subtotal',
        'discount_total',
        'tax_total',
        'other_cost',
        'grand_total',
        'credit_note_amount',
        'paid_amount',
        'outstanding_amount',
        'notes',
        'cancellation_reason',
        'registered_at',
        'verified_at',
        'awaiting_payment_at',
        'partially_paid_at',
        'paid_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date',
            'due_date' => 'date',
            'status' => SupplierInvoiceStatus::class,
            'matching_warnings' => 'array',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'other_cost' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'credit_note_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'registered_at' => 'datetime',
            'verified_at' => 'datetime',
            'awaiting_payment_at' => 'datetime',
            'partially_paid_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierInvoiceItem::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupplierInvoiceAttachment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(SupplierInvoiceStatusHistory::class)->latest('changed_at')->latest('id');
    }

    public function isEditable(): bool
    {
        return $this->status === SupplierInvoiceStatus::Draft;
    }

    public function canRegister(): bool
    {
        return $this->status === SupplierInvoiceStatus::Draft;
    }

    public function canVerify(): bool
    {
        return $this->status === SupplierInvoiceStatus::Registered;
    }

    public function canAwaitPayment(): bool
    {
        return $this->status === SupplierInvoiceStatus::Verified;
    }

    public function canCancel(): bool
    {
        return in_array($this->status, [
            SupplierInvoiceStatus::Draft,
            SupplierInvoiceStatus::Registered,
            SupplierInvoiceStatus::Verified,
            SupplierInvoiceStatus::AwaitingPayment,
        ], true);
    }
}
