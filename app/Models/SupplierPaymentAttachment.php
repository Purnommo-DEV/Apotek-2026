<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPaymentAttachment extends Model
{
    use BelongsToAccessibleBranchThrough;

    protected const ACCESSIBLE_BRANCH_RELATION = 'supplierPayment';

    protected $fillable = [
        'supplier_payment_id',
        'uploaded_by',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'content_hash',
    ];

    public function supplierPayment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
