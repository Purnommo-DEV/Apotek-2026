<?php

namespace App\Models;

use App\Enums\SupplierInvoiceStatus;
use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierInvoiceStatusHistory extends Model
{
    use BelongsToAccessibleBranchThrough;

    protected const ACCESSIBLE_BRANCH_RELATION = 'supplierInvoice';

    protected $fillable = [
        'supplier_invoice_id',
        'changed_by',
        'from_status',
        'to_status',
        'notes',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'from_status' => SupplierInvoiceStatus::class,
            'to_status' => SupplierInvoiceStatus::class,
            'changed_at' => 'datetime',
        ];
    }

    public function supplierInvoice(): BelongsTo
    {
        return $this->belongsTo(SupplierInvoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
