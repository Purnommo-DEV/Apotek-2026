<?php

namespace App\Services\Foundation;

use App\Enums\StockMovementType;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Support\ProductGenericSupport;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryEngine
{
    public function __construct(private readonly PolicyEngine $policyEngine) {}

    public function availableForSale(int $branchId, Medicine $medicine): float
    {
        $stockQuery = MedicineStock::query()
            ->where('branch_id', $branchId)
            ->where('medicine_id', $medicine->id)
            ->where('quantity', '>', 0);

        if ($this->usesExpiry($medicine)) {
            $stockQuery->whereDate('expired_at', '>=', now()->toDateString());
        }

        $available = (float) $stockQuery->sum('quantity');

        if (! $this->policyEngine->bool('enable_reserved_stock', true)) {
            return round($available, 2);
        }

        $reserved = (float) StockReservation::query()
            ->where('branch_id', $branchId)
            ->where('medicine_id', $medicine->id)
            ->where('status', 'reserved')
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->sum('reserved_quantity');

        return max(round($available - $reserved, 2), 0);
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
