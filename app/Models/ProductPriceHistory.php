<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranchThroughOptional;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductPriceHistory extends Model
{
    use BelongsToAccessibleBranchThroughOptional;

    protected const ACCESSIBLE_BRANCH_FOREIGN_KEY = 'purchase_order_id';

    protected const ACCESSIBLE_BRANCH_RELATION = 'purchaseOrder';

    protected $fillable = [
        'medicine_id',
        'supplier_id',
        'purchase_order_id',
        'purchase_order_item_id',
        'changed_by',
        'old_purchase_price',
        'new_purchase_price',
        'recommended_selling_price',
        'effective_date',
        'change_notes',
    ];

    protected function casts(): array
    {
        return [
            'old_purchase_price' => 'decimal:2',
            'new_purchase_price' => 'decimal:2',
            'recommended_selling_price' => 'decimal:2',
            'effective_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
