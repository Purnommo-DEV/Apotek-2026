<?php

namespace App\Models;

use App\Enums\BatchHealth;
use App\Enums\BatchLifecycleState;
use App\Models\Concerns\BelongsToAccessibleBranchThrough;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class BatchLifecycleSnapshot extends Model
{
    use BelongsToAccessibleBranchThrough;

    public $timestamps = false;

    protected const ACCESSIBLE_BRANCH_RELATION = 'stock';

    protected $fillable = [
        'medicine_stock_id',
        'stock_movement_id',
        'actor_id',
        'stock_identity',
        'snapshot_uid',
        'sequence',
        'state',
        'health',
        'event_key',
        'event_type',
        'module',
        'reference_type',
        'reference_id',
        'reference_number',
        'reason',
        'payload',
        'integrity_hash',
        'occurred_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'state' => BatchLifecycleState::class,
            'health' => BatchHealth::class,
            'payload' => 'array',
            'occurred_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Batch lifecycle snapshots are immutable.');
        });
        static::deleting(function (): never {
            throw new LogicException('Batch lifecycle snapshots are immutable.');
        });
    }

    public function stock(): BelongsTo
    {
        return $this->belongsTo(MedicineStock::class, 'medicine_stock_id');
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
