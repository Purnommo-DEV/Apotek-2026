<?php

namespace App\Models;

use App\Enums\WarehouseTransferStatus;
use Database\Factories\WarehouseTransferFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

class WarehouseTransfer extends Model
{
    /** @use HasFactory<WarehouseTransferFactory> */
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        static::addGlobalScope('accessible_branch', function (Builder $builder): void {
            $user = Auth::user();

            if ($user instanceof User) {
                $builder->accessibleTo($user);
            }
        });

        static::saving(function (WarehouseTransfer $transfer): void {
            $user = Auth::user();

            if ($user instanceof User && ! $transfer->isAccessibleTo($user)) {
                throw new AuthorizationException('Transfer gudang berada di luar cabang yang dapat diakses.');
            }
        });
    }

    public function scopeAccessibleTo(Builder $builder, User $user): Builder
    {
        if ($user->canAccessAllBranches()) {
            return $builder;
        }

        return $builder
            ->whereHas('sourceWarehouse', fn (Builder $query): Builder => $query->accessibleTo($user))
            ->whereHas('destinationWarehouse', fn (Builder $query): Builder => $query->accessibleTo($user));
    }

    public function isAccessibleTo(User $user): bool
    {
        $this->loadMissing(['sourceWarehouse:id,branch_id', 'destinationWarehouse:id,branch_id']);

        return $this->sourceWarehouse !== null
            && $this->destinationWarehouse !== null
            && $user->canAccessBranch($this->sourceWarehouse->branch_id)
            && $user->canAccessBranch($this->destinationWarehouse->branch_id);
    }

    protected $fillable = [
        'source_warehouse_id',
        'destination_warehouse_id',
        'requested_by',
        'approved_by',
        'shipped_by',
        'received_by',
        'transfer_number',
        'requested_at',
        'approved_at',
        'shipped_at',
        'received_at',
        'status',
        'notes',
        'rejection_notes',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'shipped_at' => 'datetime',
            'received_at' => 'datetime',
            'status' => WarehouseTransferStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function sourceWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'source_warehouse_id');
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function destinationWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'destination_warehouse_id');
    }

    /**
     * @return HasMany<WarehouseTransferItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(WarehouseTransferItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function shipper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shipped_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
