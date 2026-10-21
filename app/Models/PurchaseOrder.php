<?php

namespace App\Models;

use App\Enums\ProcurementLetterType;
use App\Enums\PurchaseStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'supplier_id',
        'procurement_letter_id',
        'procurement_letter_type',
        'created_by',
        'received_by',
        'purchase_number',
        'supplier_invoice_number',
        'delivery_note_number',
        'purchase_date',
        'invoice_date',
        'received_date',
        'due_date',
        'salesman_name',
        'order_method',
        'received_at',
        'subtotal',
        'discount_total',
        'tax_total',
        'grand_total',
        'payment_method',
        'payment_status',
        'paid_amount',
        'cash_amount',
        'bank_amount',
        'credit_note_amount',
        'credit_note_usage',
        'payment_reference_number',
        'admin_fee',
        'shipping_cost',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'invoice_date' => 'date',
            'received_date' => 'date',
            'due_date' => 'date',
            'received_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'cash_amount' => 'decimal:2',
            'bank_amount' => 'decimal:2',
            'credit_note_amount' => 'decimal:2',
            'credit_note_usage' => 'array',
            'admin_fee' => 'decimal:2',
            'shipping_cost' => 'decimal:2',
            'procurement_letter_type' => ProcurementLetterType::class,
            'status' => PurchaseStatus::class,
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
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<ProcurementLetter, $this>
     */
    public function procurementLetter(): BelongsTo
    {
        return $this->belongsTo(ProcurementLetter::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /**
     * @return HasMany<SupplierDebt, $this>
     */
    public function supplierDebts(): HasMany
    {
        return $this->hasMany(SupplierDebt::class);
    }

    /**
     * @return HasMany<PurchaseOrderStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(PurchaseOrderStatusHistory::class)->latest('changed_at')->latest('id');
    }

    /**
     * @return HasMany<GoodsReceipt, $this>
     */
    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class)->latest('receipt_date')->latest('id');
    }

    /**
     * @return HasMany<ReturnOrder, $this>
     */
    public function returnOrders(): HasMany
    {
        return $this->hasMany(ReturnOrder::class)->latest('return_date')->latest('id');
    }

    /**
     * @return HasOne<PurchaseRequest, $this>
     */
    public function purchaseRequest(): HasOne
    {
        return $this->hasOne(PurchaseRequest::class, 'converted_purchase_order_id');
    }

    /**
     * @return HasMany<CreditNote, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /**
     * @return HasMany<SupplierInvoice, $this>
     */
    public function supplierInvoices(): HasMany
    {
        return $this->hasMany(SupplierInvoice::class)->latest('invoice_date')->latest('id');
    }

    /**
     * @return HasMany<RegulatoryDocumentPackage, $this>
     */
    public function regulatoryPackages(): HasMany
    {
        return $this->hasMany(RegulatoryDocumentPackage::class, 'source_id')
            ->where('source_type', self::class);
    }

    public function isDraft(): bool
    {
        return $this->status === PurchaseStatus::Draft;
    }

    public function canBeSubmitted(): bool
    {
        return $this->status === PurchaseStatus::Draft;
    }

    public function canBeApproved(): bool
    {
        return $this->status === PurchaseStatus::Submitted;
    }

    public function canBeOrdered(): bool
    {
        return $this->status === PurchaseStatus::Approved;
    }

    public function canBeReceived(): bool
    {
        return in_array($this->status, [
            PurchaseStatus::Ordered,
            PurchaseStatus::PartiallyReceived,
        ], true);
    }

    public function canBeClosed(): bool
    {
        return $this->status?->isReceivedEquivalent() ?? false;
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, [
            PurchaseStatus::Draft,
            PurchaseStatus::Submitted,
            PurchaseStatus::Approved,
            PurchaseStatus::Ordered,
        ], true);
    }
}
