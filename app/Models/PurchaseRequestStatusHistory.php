<?php

namespace App\Models;

use App\Enums\PurchaseRequestStatus;
use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRequestStatusHistory extends Model
{
    use BelongsToAccessibleBranchThrough;

    protected const ACCESSIBLE_BRANCH_RELATION = 'purchaseRequest';

    protected $fillable = [
        'purchase_request_id',
        'changed_by',
        'from_status',
        'to_status',
        'notes',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'from_status' => PurchaseRequestStatus::class,
            'to_status' => PurchaseRequestStatus::class,
            'changed_at' => 'datetime',
        ];
    }

    public function purchaseRequest(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
