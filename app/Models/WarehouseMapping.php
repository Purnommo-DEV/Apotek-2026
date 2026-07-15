<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessibleBranch;
use Database\Factories\WarehouseMappingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseMapping extends Model
{
    /** @use HasFactory<WarehouseMappingFactory> */
    use BelongsToAccessibleBranch, HasFactory;

    protected $fillable = [
        'branch_id',
        'warehouse_id',
        'is_primary',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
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
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
