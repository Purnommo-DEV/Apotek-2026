<?php

namespace App\Models;

use App\Enums\FinancialAccountType;
use App\Enums\FinancialPaymentStatus;
use App\Enums\FinancialRecordDirection;
use App\Enums\FinancialRecordStatus;
use App\Enums\FinancialRecordType;
use App\Enums\OperationalExpenseCategory;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class FinancialRecord extends Model
{
    use BelongsToAccessibleBranch;

    protected $fillable = [
        'branch_id',
        'cash_session_id',
        'created_by',
        'record_number',
        'reference_type',
        'reference_id',
        'reference_number',
        'transaction_type',
        'direction',
        'account_type',
        'payment_method',
        'payment_status',
        'status',
        'transaction_date',
        'party_type',
        'party_id',
        'party_name',
        'expense_category',
        'subtotal',
        'discount_total',
        'tax_base_total',
        'tax_total',
        'grand_total',
        'paid_amount',
        'outstanding_amount',
        'cash_amount',
        'bank_amount',
        'receivable_amount',
        'payable_amount',
        'inventory_amount',
        'audit_note',
        'notes',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'transaction_type' => FinancialRecordType::class,
            'direction' => FinancialRecordDirection::class,
            'account_type' => FinancialAccountType::class,
            'payment_status' => FinancialPaymentStatus::class,
            'status' => FinancialRecordStatus::class,
            'expense_category' => OperationalExpenseCategory::class,
            'transaction_date' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_base_total' => 'decimal:4',
            'tax_total' => 'decimal:4',
            'grand_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'outstanding_amount' => 'decimal:2',
            'cash_amount' => 'decimal:2',
            'bank_amount' => 'decimal:2',
            'receivable_amount' => 'decimal:2',
            'payable_amount' => 'decimal:2',
            'inventory_amount' => 'decimal:2',
            'meta' => 'array',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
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
