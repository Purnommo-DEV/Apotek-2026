<?php

namespace App\Models;

use App\Enums\CreditNoteStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class CreditNote extends Model
{
    use BelongsToAccessibleBranch, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'supplier_id',
        'return_order_id',
        'purchase_order_id',
        'registered_by',
        'cancelled_by',
        'credit_note_number',
        'supplier_invoice_number',
        'invoice_reference',
        'issued_date',
        'effective_date',
        'expired_at',
        'initial_amount',
        'status',
        'registered_at',
        'cancelled_at',
        'cancel_reason',
        'notes',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'issued_date' => 'date',
            'effective_date' => 'date',
            'expired_at' => 'date',
            'initial_amount' => 'decimal:2',
            'status' => CreditNoteStatus::class,
            'registered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'meta' => 'array',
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

    public function returnOrder(): BelongsTo
    {
        return $this->belongsTo(ReturnOrder::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function ledgers(): HasMany
    {
        return $this->hasMany(CreditNoteLedger::class);
    }

    public function supplierInvoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class, 'supplier_invoice_number', 'invoice_number');
    }

    public function currentBalance(): float
    {
        return round((float) $this->ledgers()->sum(DB::raw('credit_amount - debit_amount')), 2);
    }

    public function isExpired(): bool
    {
        return $this->expired_at !== null && $this->expired_at->toDateString() < now()->toDateString();
    }

    public function isUsable(): bool
    {
        return $this->status->isUsable() && ! $this->isExpired() && $this->currentBalance() > 0;
    }
}
