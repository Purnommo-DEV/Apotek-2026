<?php

namespace App\Services\Foundation;

use App\Enums\StockMovementType;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\ReturnOrderItem;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Support\ProductGenericSupport;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryEngine
{
    public function __construct(private readonly PolicyEngine $policyEngine) {}

    public function availableForSale(int $branchId, Medicine $medicine): float
    {
        return $this->availability($branchId, $medicine)['available'];
    }

    /**
     * @return array{on_hand: float, reserved: float, available: float}
     */
    public function availability(int $branchId, Medicine $medicine, ?int $warehouseId = null): array
    {
        $onHand = round((float) $this->sellableStockQuery($branchId, $medicine, $warehouseId)->sum('quantity'), 2);

        if (! $this->policyEngine->bool('enable_reserved_stock', true)) {
            return [
                'on_hand' => $onHand,
                'reserved' => 0.0,
                'available' => $onHand,
            ];
        }

        $reserved = round((float) StockReservation::query()
            ->where('branch_id', $branchId)
            ->where('medicine_id', $medicine->id)
            ->where('status', 'reserved')
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->sum('reserved_quantity'), 2);

        return [
            'on_hand' => $onHand,
            'reserved' => $reserved,
            'available' => max(round($onHand - $reserved, 2), 0),
        ];
    }

    /**
     * @return Builder<MedicineStock>
     */
    public function sellableStockQuery(int $branchId, Medicine $medicine, ?int $warehouseId = null): Builder
    {
        $query = MedicineStock::query()
            ->where('branch_id', $branchId)
            ->where('medicine_id', $medicine->id)
            ->where('quantity', '>', 0)
            ->when($warehouseId !== null, fn (Builder $query): Builder => $query->where('warehouse_id', $warehouseId))
            ->where(function (Builder $query): void {
                $query->whereNull('warehouse_id')
                    ->orWhereNotIn('warehouse_id', ReturnOrderItem::query()
                        ->select('disposition_warehouse_id')
                        ->where('disposition', 'quarantined')
                        ->whereNotNull('disposition_warehouse_id'));
            });

        if ($this->usesExpiry($medicine)) {
            $query->whereDate('expired_at', '>=', now()->toDateString());
        }

        return $query;
    }

    /** @return array<int, int> */
    public function quarantineWarehouseIds(): array
    {
        return ReturnOrderItem::query()
            ->where('disposition', 'quarantined')
            ->whereNotNull('disposition_warehouse_id')
            ->distinct()
            ->pluck('disposition_warehouse_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * @return array{available: float, requested: float, shortage: float}
     */
    public function shortage(int $branchId, Medicine $medicine, float $requestedBaseQuantity): array
    {
        $available = $this->availableForSale($branchId, $medicine);
        $shortage = max(round($requestedBaseQuantity - $available, 2), 0);

        return [
            'available' => $available,
            'requested' => round($requestedBaseQuantity, 2),
            'shortage' => $shortage,
        ];
    }

    public function reserve(
        MedicineStock $stock,
        float $baseQuantity,
        User $actor,
        ?string $sessionKey = null,
        CarbonInterface|string|null $expiresAt = null
    ): StockReservation {
        $actor->authorizeBranch($stock->branch_id);
        if (! $this->policyEngine->bool('enable_reserved_stock', true)) {
            throw ValidationException::withMessages([
                'reservation' => 'Reserved stock dinonaktifkan oleh policy.',
            ]);
        }

        $baseQuantity = round($baseQuantity, 2);
        if ($baseQuantity <= 0) {
            throw ValidationException::withMessages([
                'reserved_quantity' => 'Jumlah reservasi harus lebih besar dari 0.',
            ]);
        }

        return DB::transaction(function () use ($stock, $baseQuantity, $actor, $sessionKey, $expiresAt): StockReservation {
            $stock = MedicineStock::query()->lockForUpdate()->findOrFail($stock->id);
            if (filled($sessionKey)) {
                $existing = StockReservation::query()
                    ->where('medicine_stock_id', $stock->id)
                    ->where('user_id', $actor->id)
                    ->where('session_key', $sessionKey)
                    ->where('status', 'reserved')
                    ->first();
                if ($existing !== null) {
                    if (abs((float) $existing->reserved_quantity - $baseQuantity) > 0.009) {
                        throw ValidationException::withMessages([
                            'reservation' => 'Kunci reservasi sudah digunakan dengan jumlah berbeda.',
                        ]);
                    }

                    return $existing;
                }
            }

            $activeReserved = round((float) StockReservation::query()
                ->where('medicine_stock_id', $stock->id)
                ->where('status', 'reserved')
                ->where(fn ($query) => $query
                    ->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now()))
                ->sum('reserved_quantity'), 2);
            if (round((float) $stock->quantity - $activeReserved, 2) < $baseQuantity) {
                throw ValidationException::withMessages([
                    'reserved_quantity' => 'Stok batch tidak mencukupi untuk reservasi.',
                ]);
            }

            return StockReservation::query()->create([
                'branch_id' => $stock->branch_id,
                'medicine_id' => $stock->medicine_id,
                'medicine_stock_id' => $stock->id,
                'user_id' => $actor->id,
                'session_key' => $sessionKey,
                'reserved_quantity' => $baseQuantity,
                'status' => 'reserved',
                'expires_at' => $expiresAt,
            ]);
        });
    }

    public function releaseReservation(
        StockReservation $reservation,
        User $actor,
        string $status = 'released'
    ): StockReservation {
        $actor->authorizeBranch($reservation->branch_id);
        if (! in_array($status, ['released', 'consumed', 'cancelled', 'expired'], true)) {
            throw ValidationException::withMessages([
                'status' => 'Status pelepasan reservasi tidak valid.',
            ]);
        }

        return DB::transaction(function () use ($reservation, $actor, $status): StockReservation {
            $reservation = StockReservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($reservation->status !== 'reserved') {
                return $reservation;
            }
            if ((int) $reservation->user_id !== (int) $actor->id
                && ! $actor->hasPermission('stocks.approve')) {
                throw ValidationException::withMessages([
                    'reservation' => 'User tidak memiliki hak melepas reservasi ini.',
                ]);
            }

            $reservation->fill(['status' => $status])->save();

            return $reservation->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function increase(array $data, StockMovementType $movementType, User $actor): MedicineStock
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);

        return $this->apply($data, $movementType, abs((float) $data['quantity']), $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function decrease(array $data, StockMovementType $movementType, User $actor, bool $allowNegative = false): MedicineStock
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);

        return $this->apply($data, $movementType, -abs((float) $data['quantity']), $actor, $allowNegative);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function correct(array $data, StockMovementType $movementType, User $actor): MedicineStock
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);

        return DB::transaction(function () use ($data, $movementType, $actor): MedicineStock {
            $stock = $this->findOrCreateStock($data, $actor);
            $before = (float) $stock->quantity;
            $target = round((float) $data['quantity'], 2);

            if ($target < 0) {
                throw ValidationException::withMessages([
                    'quantity' => 'Stok akhir tidak boleh kurang dari 0.',
                ]);
            }

            return $this->applyToLockedStock($stock, $movementType, round($target - $before, 2), $actor, $data);
        });
    }

    /**
     * @param  array<string, mixed>  $options
     */
    public function applyToStock(MedicineStock $stock, StockMovementType $movementType, float $baseQuantityChange, User $actor, array $options = [], bool $allowNegative = false): MedicineStock
    {
        $actor->authorizeBranch($stock->branch_id);

        return DB::transaction(function () use ($stock, $movementType, $baseQuantityChange, $actor, $options, $allowNegative): MedicineStock {
            $lockedStock = MedicineStock::query()
                ->lockForUpdate()
                ->findOrFail($stock->id);

            return $this->applyToLockedStock($lockedStock, $movementType, $baseQuantityChange, $actor, $options, $allowNegative);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function findOrCreateStock(array $data, User $actor): MedicineStock
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);

        $warehouseId = $data['warehouse_id'] ?? null;
        $expiredAt = $data['expired_at'];
        $identity = MedicineStock::identityFor(
            (int) $data['branch_id'],
            $warehouseId !== null ? (int) $warehouseId : null,
            (int) $data['medicine_id'],
            (string) $data['batch_number'],
            $expiredAt
        );
        $now = now();

        DB::table('medicine_stocks')->upsert([[
            'branch_id' => $data['branch_id'],
            'warehouse_id' => $warehouseId,
            'medicine_id' => $data['medicine_id'],
            'stock_identity' => $identity,
            'batch_number' => $data['batch_number'],
            'expired_at' => $expiredAt,
            'received_at' => $data['received_at'] ?? now()->toDateString(),
            'quantity' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]], ['stock_identity'], ['stock_identity']);

        return MedicineStock::query()
            ->where('stock_identity', $identity)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * @return Collection<int, MedicineStock>
     */
    public function summary(?int $branchId = null, ?int $medicineId = null): Collection
    {
        return MedicineStock::query()
            ->selectRaw('branch_id, warehouse_id, medicine_id, sum(quantity) as quantity')
            ->with(['branch:id,code,name', 'warehouse:id,code,name', 'medicine:id,barcode,name,medicine_unit_id', 'medicine.unit:id,name,symbol'])
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->when($medicineId !== null, fn ($query) => $query->where('medicine_id', $medicineId))
            ->groupBy('branch_id', 'warehouse_id', 'medicine_id')
            ->get();
    }

    public function stockMinusBatchNumber(): string
    {
        return 'STOCK-MINUS';
    }

    public function stockMinusExpiredAt(): string
    {
        return ProductGenericSupport::DEFAULT_EXPIRY_DATE;
    }

    public function usesExpiry(Medicine $medicine): bool
    {
        return (bool) ($medicine->uses_expiry ?? true);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function apply(array $data, StockMovementType $movementType, float $baseQuantityChange, User $actor, bool $allowNegative = false): MedicineStock
    {
        return DB::transaction(function () use ($data, $movementType, $baseQuantityChange, $actor, $allowNegative): MedicineStock {
            $stock = $this->findOrCreateStock($data, $actor);

            return $this->applyToLockedStock($stock, $movementType, round($baseQuantityChange, 2), $actor, $data, $allowNegative);
        });
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function applyToLockedStock(MedicineStock $stock, StockMovementType $movementType, float $baseQuantityChange, User $actor, array $options = [], bool $allowNegative = false): MedicineStock
    {
        $actor->authorizeBranch($stock->branch_id);

        $before = (float) $stock->quantity;
        $after = round($before + $baseQuantityChange, 2);

        if ($after < 0 && ! $allowNegative) {
            throw ValidationException::withMessages([
                'quantity' => 'Stok tidak mencukupi.',
            ]);
        }

        $stock->fill([
            'received_at' => $options['received_at'] ?? $stock->received_at,
            'quantity' => $after,
        ])->save();

        $this->recordMovement($stock, $movementType, $before, $baseQuantityChange, $after, $actor, $options);

        return $stock->refresh()->load(['branch', 'warehouse', 'medicine.unit']);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function recordMovement(MedicineStock $stock, StockMovementType $movementType, float $before, float $change, float $after, User $actor, array $options = []): StockMovement
    {
        return StockMovement::query()->create([
            'branch_id' => $stock->branch_id,
            'warehouse_id' => $stock->warehouse_id,
            'medicine_id' => $stock->medicine_id,
            'unit_id' => $options['unit_id'] ?? null,
            'medicine_stock_id' => $stock->id,
            'created_by' => $actor->id,
            'movement_type' => $movementType,
            'reference_number' => $options['reference_number'] ?? null,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'quantity_before' => $before,
            'quantity_change' => $change,
            'unit_quantity' => $options['unit_quantity'] ?? null,
            'conversion_factor' => $options['conversion_factor'] ?? 1,
            'quantity_after' => $after,
            'movement_at' => $options['movement_at'] ?? now(),
            'notes' => $options['notes'] ?? null,
        ]);
    }
}
