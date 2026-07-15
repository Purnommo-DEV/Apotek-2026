<?php

namespace App\Models;

use App\Enums\SupplierPaymentStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SupplierPayment extends Model
{
    use BelongsToAccessibleBranch, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'supplier_id',
        'supplier_invoice_id',
        'supplier_debt_id',
        'supplier_debt_payment_id',
        'created_by',
        'verified_by',
        'settled_by',
        'cancelled_by',
        'payment_number',
        'payment_date',
        'invoice_total',
        'credit_note_amount',
        'amount',
        'outstanding_before',
        'outstanding_after',
        'payment_method',
        'reference_number',
        'status',
        'notes',
        'cancellation_reason',
        'verified_at',
        'settled_at',
        'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'invoice_total' => 'decimal:2',
            'credit_note_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'outstanding_before' => 'decimal:2',
            'outstanding_after' => 'decimal:2',
            'status' => SupplierPaymentStatus::class,
            'verified_at' => 'datetime',
            'settled_at' => 'datetime',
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

    public function supplierInvoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class);
    }

    public function supplierDebt(): BelongsTo
    {
        return $this->belongsTo(SupplierDebt::class);
    }

    public function supplierDebtPayment(): BelongsTo
    {
        return $this->belongsTo(SupplierDebtPayment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(SupplierPaymentAttachment::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(SupplierPaymentStatusHistory::class)->latest('changed_at')->latest('id');
    }

    public function isEditable(): bool
    {
        return $this->status === SupplierPaymentStatus::Draft;
    }

    public function canVerify(): bool
    {
        return $this->status === SupplierPaymentStatus::Draft;
    }

    public function canSettle(): bool
    {
        return $this->status === SupplierPaymentStatus::Verified;
    }

    public function canCancel(): bool
    {
        return in_array($this->status, [SupplierPaymentStatus::Draft, SupplierPaymentStatus::Verified], true);
    }
}
