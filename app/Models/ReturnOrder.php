<?php

namespace App\Models;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use Database\Factories\ReturnOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'patient_id',
        'supplier_id',
        'created_by',
        'approved_by',
        'return_number',
        'type',
        'return_date',
        'subtotal',
        'status',
        'approved_at',
        'notes',
        'approval_notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => ReturnOrderType::class,
            'return_date' => 'date',
            'subtotal' => 'decimal:2',
            'status' => ReturnOrderStatus::class,
            'approved_at' => 'datetime',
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

    public function items(): HasMany
    {
        return $this->hasMany(ReturnOrderItem::class);
    }

    public function isPending(): bool
    {
        return $this->status === ReturnOrderStatus::Pending;
    }
}
