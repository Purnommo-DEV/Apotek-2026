<?php

namespace App\Models;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use Database\Factories\ReturnOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ReturnOrder extends Model
{
    /** @use HasFactory<ReturnOrderFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'sale_id',
        'exchange_sale_id',
        'purchase_order_id',
        'goods_receipt_id',
        'patient_id',
        'supplier_id',
        'created_by',
        'approved_by',
        'submitted_by',
        'sent_by',
        'completed_by',
        'pickup_by',
        'supplier_received_by',
        'credit_note_created_by',
        'return_number',
        'supplier_invoice_number',
        'return_note_number',
        'type',
        'return_date',
        'subtotal',
        'status',
        'approved_at',
        'submitted_at',
        'sent_at',
        'completed_at',
        'supplier_received_at',
        'waiting_credit_note_at',
        'credit_note_created_at',
        'pickup_method',
        'courier_name',
        'tracking_number',
        'pickup_date',
        'shipping_date',
        'delivered_date',
        'credit_note_number',
        'credit_note_date',
        'credit_note_reference',
        'credit_note_amount',
        'outstanding_credit_amount',
        'credit_balance_amount',
        'credit_settlement_status',
        'notes',
        'approval_notes',
        'attachments',
        'policy_warnings',
        'supporting_documents',
        'shipping_history',
        'document_notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => ReturnOrderType::class,
            'return_date' => 'date',
            'subtotal' => 'decimal:2',
            'status' => ReturnOrderStatus::class,
            'approved_at' => 'datetime',
            'submitted_at' => 'datetime',
            'sent_at' => 'datetime',
            'completed_at' => 'datetime',
            'supplier_received_at' => 'datetime',
            'waiting_credit_note_at' => 'datetime',
            'credit_note_created_at' => 'datetime',
            'pickup_date' => 'date',
            'shipping_date' => 'date',
            'delivered_date' => 'date',
            'credit_note_date' => 'date',
            'credit_note_amount' => 'decimal:2',
            'outstanding_credit_amount' => 'decimal:2',
            'credit_balance_amount' => 'decimal:2',
            'attachments' => 'array',
            'policy_warnings' => 'array',
            'supporting_documents' => 'array',
            'shipping_history' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function exchangeSale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'exchange_sale_id');
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function picker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pickup_by');
    }

    public function supplierReceiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supplier_received_by');
    }

    public function creditNoteCreator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'credit_note_created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnOrderItem::class);
    }

    public function creditNote(): HasOne
    {
        return $this->hasOne(CreditNote::class);
    }

    public function isPending(): bool
    {
        return $this->status === ReturnOrderStatus::Pending;
    }

    public function isDraft(): bool
    {
        return $this->status === ReturnOrderStatus::Draft;
    }

    public function canBeSubmitted(): bool
    {
        return $this->type === ReturnOrderType::Purchase
            && $this->status === ReturnOrderStatus::Draft;
    }

    public function canBeApproved(): bool
    {
        return in_array($this->status, [
            ReturnOrderStatus::WaitingApproval,
            ReturnOrderStatus::Submitted,
            ReturnOrderStatus::Pending,
        ], true);
    }

    public function canBeSentToSupplier(): bool
    {
        return $this->type === ReturnOrderType::Purchase
            && in_array($this->status, [
                ReturnOrderStatus::Approved,
                ReturnOrderStatus::WaitingPickup,
            ], true);
    }

    public function canBeReceivedBySupplier(): bool
    {
        return $this->type === ReturnOrderType::Purchase
            && in_array($this->status, [
                ReturnOrderStatus::Shipping,
                ReturnOrderStatus::SentToSupplier,
                ReturnOrderStatus::ReceivedBySupplier,
            ], true);
    }

    public function canBeCompleted(): bool
    {
        return $this->type === ReturnOrderType::Purchase
            && in_array($this->status, [
                ReturnOrderStatus::WaitingCreditNote,
                ReturnOrderStatus::ReceivedBySupplier,
                ReturnOrderStatus::Shipping,
                ReturnOrderStatus::SentToSupplier,
            ], true);
    }

    public function canBeRejected(): bool
    {
        return in_array($this->status, [
            ReturnOrderStatus::WaitingApproval,
            ReturnOrderStatus::Submitted,
            ReturnOrderStatus::Pending,
            ReturnOrderStatus::WaitingPickup,
            ReturnOrderStatus::Shipping,
            ReturnOrderStatus::ReceivedBySupplier,
            ReturnOrderStatus::WaitingCreditNote,
        ], true);
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, [
            ReturnOrderStatus::Draft,
            ReturnOrderStatus::WaitingApproval,
            ReturnOrderStatus::Submitted,
            ReturnOrderStatus::Pending,
        ], true);
    }
}
