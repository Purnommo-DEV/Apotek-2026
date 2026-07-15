<?php

namespace App\Models;

use App\Enums\PromotionType;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\PromotionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Promotion extends Model
{
    /** @use HasFactory<PromotionFactory> */
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'medicine_category_id',
        'supplier_id',
        'buy_medicine_id',
        'get_medicine_id',
        'code',
        'name',
        'type',
        'discount_percent',
        'discount_amount',
        'minimum_purchase',
        'buy_quantity',
        'get_quantity',
        'starts_at',
        'ends_at',
        'usage_limit',
        'usage_count',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => PromotionType::class,
            'discount_percent' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'minimum_purchase' => 'decimal:2',
            'buy_quantity' => 'integer',
            'get_quantity' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'usage_limit' => 'integer',
            'usage_count' => 'integer',
            'is_active' => 'boolean',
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
     * @return BelongsTo<MedicineCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(MedicineCategory::class, 'medicine_category_id');
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function buyMedicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'buy_medicine_id');
    }

    /**
     * @return BelongsTo<Medicine, $this>
     */
    public function getMedicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class, 'get_medicine_id');
    }

    /**
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
