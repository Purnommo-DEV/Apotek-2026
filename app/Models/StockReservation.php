<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReservation extends Model
{
    use BelongsToAccessibleBranch;

    protected $fillable = [
        'branch_id',
        'medicine_id',
        'medicine_stock_id',
        'user_id',
        'session_key',
        'reserved_quantity',
        'status',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'reserved_quantity' => 'decimal:2',
            'expires_at' => 'datetime',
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
     * @return BelongsTo<Medicine, $this>
     */
    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    /**
     * @return BelongsTo<MedicineStock, $this>
     */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(MedicineStock::class, 'medicine_stock_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
