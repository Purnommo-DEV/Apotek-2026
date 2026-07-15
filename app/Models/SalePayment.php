<?php

namespace App\Models;

use App\Enums\SalePaymentMethod;
use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalePayment extends Model
{
    use BelongsToAccessibleBranchThrough;

    protected const ACCESSIBLE_BRANCH_RELATION = 'sale';

    protected $fillable = [
        'sale_id',
        'payment_method',
        'amount',
        'reference_number',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'payment_method' => SalePaymentMethod::class,
            'amount' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}
