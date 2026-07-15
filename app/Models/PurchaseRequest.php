<?php

namespace App\Models;

use App\Enums\PurchaseRequestPriority;
use App\Enums\PurchaseRequestStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseRequest extends Model
{
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'warehouse_id',
        'requested_by',
        'submitted_by',
        'approved_by',
        'rejected_by',
        'cancelled_by',
        'converted_by',
        'converted_purchase_order_id',
        'request_number',
        'request_date',
        'priority',
        'estimated_needed_date',
        'status',
        'lock_version',
        'product_count',
        'total_quantity',
        'estimated_value',
        'notes',
        'rejection_reason',
        'cancellation_reason',
        'submitted_at',
        'approved_at',
        'rejected_at',
        'cancelled_at',
        'converted_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'request_date' => 'date',
            'estimated_needed_date' => 'date',
            'priority' => PurchaseRequestPriority::class,
            'status' => PurchaseRequestStatus::class,
            'lock_version' => 'integer',
            'total_quantity' => 'decimal:2',
            'estimated_value' => 'decimal:2',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'converted_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function convertedPurchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'converted_purchase_order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PurchaseRequestAttachment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(PurchaseRequestStatusHistory::class)->latest('changed_at')->latest('id');
    }

    public function approvalRequests(): MorphMany
    {
        return $this->morphMany(ApprovalRequest::class, 'approvable')->latest('id');
    }

    public function isEditable(): bool
    {
        return $this->status === PurchaseRequestStatus::Draft;
    }

    public function canSubmit(): bool
    {
        return $this->status === PurchaseRequestStatus::Draft && $this->items()->exists();
    }

    public function canCancel(): bool
    {
        return in_array($this->status, [
            PurchaseRequestStatus::Draft,
            PurchaseRequestStatus::Submitted,
            PurchaseRequestStatus::WaitingApproval,
            PurchaseRequestStatus::Approved,
        ], true);
    }

    public function canConvert(): bool
    {
        return $this->status === PurchaseRequestStatus::Approved && $this->converted_purchase_order_id === null;
    }
}
