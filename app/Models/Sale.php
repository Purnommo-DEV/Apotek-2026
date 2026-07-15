<?php

namespace App\Models;

use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\SaleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Sale extends Model
{
    /** @use HasFactory<SaleFactory> */
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'patient_id',
        'customer_type_id',
        'prescription_id',
        'promotion_id',
        'cash_session_id',
        'cashier_id',
        'voided_by',
        'sale_number',
        'sale_date',
        'payment_method',
        'subtotal',
        'discount_total',
        'promo_discount_amount',
        'tax_total',
        'grand_total',
        'paid_amount',
        'change_amount',
        'status',
        'voided_at',
        'notes',
        'void_notes',
    ];

    protected function casts(): array
    {
        return [
            'sale_date' => 'datetime',
            'payment_method' => SalePaymentMethod::class,
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'promo_discount_amount' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'status' => SaleStatus::class,
            'voided_at' => 'datetime',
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
     * @return BelongsTo<Patient, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /**
     * @return BelongsTo<CustomerType, $this>
     */
    public function customerType(): BelongsTo
    {
        return $this->belongsTo(CustomerType::class);
    }

    /**
     * @return BelongsTo<Prescription, $this>
     */
    public function prescription(): BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

    /**
     * @return BelongsTo<Promotion, $this>
     */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /**
     * @return BelongsTo<CashSession, $this>
     */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * @return HasMany<ReturnOrder, $this>
     */
    public function returnOrders(): HasMany
    {
        return $this->hasMany(ReturnOrder::class, 'sale_id');
    }

    /**
     * @return HasMany<ReturnOrder, $this>
     */
    public function exchangeReturnOrders(): HasMany
    {
        return $this->hasMany(ReturnOrder::class, 'exchange_sale_id');
    }

    /**
     * @return HasMany<SalePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }

    /**
     * @return HasMany<LoyaltyPointTransaction, $this>
     */
    public function loyaltyPointTransactions(): HasMany
    {
        return $this->hasMany(LoyaltyPointTransaction::class);
    }

    /**
     * @return HasMany<PatientReceivable, $this>
     */
    public function patientReceivables(): HasMany
    {
        return $this->hasMany(PatientReceivable::class);
    }

    public function isPaid(): bool
    {
        return $this->status === SaleStatus::Paid;
    }
}
