<?php

namespace App\Models;

use App\Enums\WarehouseStatus;
use App\Enums\WarehouseType;
use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use BelongsToAccessibleBranch, HasFactory, SoftDeletes;

    protected $fillable = [
        'branch_id',
        'code',
        'name',
        'type',
        'status',
        'is_default',
        'address',
        'phone',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => WarehouseType::class,
            'status' => WarehouseStatus::class,
            'is_default' => 'boolean',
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
     * @return HasMany<WarehouseMapping, $this>
     */
    public function mappings(): HasMany
    {
        return $this->hasMany(WarehouseMapping::class);
    }

    /**
     * @return HasMany<MedicineStock, $this>
     */
    public function stocks(): HasMany
    {
        return $this->hasMany(MedicineStock::class);
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
