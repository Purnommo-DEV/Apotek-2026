<?php

namespace App\Models;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Models\Concerns\BelongsToAccessibleBranch;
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
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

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
        'pharmacist_approved_by',
        'owner_approved_by',
        'inspected_by',
        'inventory_posted_by',
        'submitted_by',
        'sent_by',
        'completed_by',
        'pickup_by',
        'supplier_received_by',
        'credit_note_created_by',
        'return_number',
        'supplier_invoice_number',
        'return_note_number',
        'customer_return_note_number',
        'exchange_settlement_note_number',
        'type',
        'return_date',
        'subtotal',
        'return_amount',
        'exchange_amount',
        'difference_amount',
        'difference_type',
        'settlement_status',
        'settled_at',
        'settlement_notes',
        'settlement_snapshot',
        'approval_snapshot',
        'inspection_snapshot',
        'disposition_summary',
        'inspection_attachments',
        'status',
        'inspection_status',
        'approved_at',
        'pharmacist_approved_at',
        'owner_approved_at',
        'inspection_started_at',
        'inspection_completed_at',
        'inventory_posted_at',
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
        'inspection_notes',
        'attachments',
        'policy_warnings',
        'supporting_documents',
        'shipping_history',
        'document_notes',
        'customer_return_checklist',
        'customer_return_eligibility',
        'eligibility_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => ReturnOrderType::class,
            'return_date' => 'date',
            'subtotal' => 'decimal:2',
            'return_amount' => 'decimal:2',
            'exchange_amount' => 'decimal:2',
            'difference_amount' => 'decimal:2',
            'settled_at' => 'datetime',
            'settlement_snapshot' => 'array',
            'approval_snapshot' => 'array',
            'inspection_snapshot' => 'array',
            'disposition_summary' => 'array',
            'inspection_attachments' => 'array',
            'status' => ReturnOrderStatus::class,
            'approved_at' => 'datetime',
            'pharmacist_approved_at' => 'datetime',
            'owner_approved_at' => 'datetime',
            'inspection_started_at' => 'datetime',
            'inspection_completed_at' => 'datetime',
            'inventory_posted_at' => 'datetime',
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
            'customer_return_checklist' => 'array',
            'customer_return_eligibility' => 'array',
            'eligibility_checked_at' => 'datetime',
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

    public function pharmacistApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pharmacist_approved_by');
    }

    public function ownerApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_approved_by');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    public function inventoryPoster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inventory_posted_by');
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

    public function hasRegisteredCreditNote(): bool
    {
        if ($this->relationLoaded('creditNote')) {
            return $this->getRelation('creditNote') instanceof CreditNote;
        }

        return $this->creditNote()->exists();
    }

    /**
     * @return BelongsTo<SupplierInvoice, $this>
     */
    public function supplierInvoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class, 'supplier_invoice_number', 'invoice_number');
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
        return $this->status === ReturnOrderStatus::Draft
            && in_array($this->type, [ReturnOrderType::Purchase, ReturnOrderType::Sale], true);
    }

    public function canBeApproved(): bool
    {
        return in_array($this->status, [
            ReturnOrderStatus::WaitingApproval,
            ReturnOrderStatus::Submitted,
            ReturnOrderStatus::WaitingPharmacistApproval,
            ReturnOrderStatus::WaitingOwnerApproval,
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
                ReturnOrderStatus::CreditNoteRegistered,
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
            ReturnOrderStatus::WaitingPharmacistApproval,
            ReturnOrderStatus::WaitingOwnerApproval,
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
            ReturnOrderStatus::WaitingPharmacistApproval,
            ReturnOrderStatus::WaitingOwnerApproval,
            ReturnOrderStatus::Pending,
        ], true);
    }
}
