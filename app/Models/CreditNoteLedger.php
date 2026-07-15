<?php

namespace App\Models;

use App\Enums\CreditNoteLedgerType;
use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class CreditNoteLedger extends Model
{
    use BelongsToAccessibleBranchThrough;

    protected const ACCESSIBLE_BRANCH_RELATION = 'creditNote';

    protected $fillable = [
        'credit_note_id',
        'supplier_id',
        'return_order_id',
        'purchase_order_id',
        'financial_record_id',
        'created_by',
        'reference_type',
        'reference_id',
        'entry_type',
        'entry_date',
        'credit_amount',
        'debit_amount',
        'balance_after',
        'reference_number',
        'notes',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'entry_type' => CreditNoteLedgerType::class,
            'entry_date' => 'datetime',
            'credit_amount' => 'decimal:2',
            'debit_amount' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'meta' => 'array',
        ];
    }

    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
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

    public function financialRecord(): BelongsTo
    {
        return $this->belongsTo(FinancialRecord::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
