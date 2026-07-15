<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderStatusHistory extends Model
{
    use BelongsToAccessibleBranchThrough;

    protected const ACCESSIBLE_BRANCH_RELATION = 'purchaseOrder';

    protected $fillable = [
        'purchase_order_id',
        'user_id',
        'from_status',
        'to_status',
        'action',
        'notes',
        'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'changed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
