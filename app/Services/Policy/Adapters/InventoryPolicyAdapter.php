<?php

namespace App\Services\Policy\Adapters;

use App\Models\Medicine;
use App\Services\Foundation\InventoryEngine;
use App\Services\Policy\Contracts\ReadOnlyPolicyAdapter;
use App\Services\Policy\Support\PolicyFactCache;
use App\Services\Policy\Support\ReadOnlyPolicyEngine;

final readonly class InventoryPolicyAdapter implements ReadOnlyPolicyAdapter
{
    private InventoryEngine $inventoryEngine;

    public function __construct(
        ReadOnlyPolicyEngine $policyEngine,
        private PolicyFactCache $factCache
    ) {
        $this->inventoryEngine = new InventoryEngine($policyEngine);
    }

    public function name(): string
    {
        return 'inventory';
    }

    public function medicine(int $medicineId): Medicine
    {
        return $this->factCache->remember(
            "medicine:{$medicineId}",
            fn (): Medicine => Medicine::query()->findOrFail($medicineId)
        );
    }

    /**
     * @return array{on_hand: float, reserved: float, available: float}
     */
    public function availability(int $branchId, Medicine $medicine, ?int $warehouseId = null): array
    {
        return $this->factCache->remember(
            'availability:'.implode(':', [$branchId, $warehouseId ?? 0, $medicine->id]),
            fn (): array => $this->inventoryEngine->availability($branchId, $medicine, $warehouseId)
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function fefoCandidates(int $branchId, Medicine $medicine, ?int $warehouseId = null): array
    {
        return $this->factCache->remember(
            'fefo-candidates:'.implode(':', [$branchId, $warehouseId ?? 0, $medicine->id]),
            fn (): array => $this->inventoryEngine
                ->sellableStockQuery($branchId, $medicine, $warehouseId)
                ->select([
                    'id',
                    'branch_id',
                    'warehouse_id',
                    'medicine_id',
                    'stock_identity',
                    'batch_number',
                    'expired_at',
                    'received_at',
                    'quantity',
                ])
                ->orderBy('expired_at')
                ->orderByRaw('received_at is null')
                ->orderBy('received_at')
                ->orderBy('id')
                ->get()
                ->map(fn ($stock): array => [
                    'medicine_stock_id' => (int) $stock->id,
                    'branch_id' => (int) $stock->branch_id,
                    'warehouse_id' => $stock->warehouse_id !== null ? (int) $stock->warehouse_id : null,
                    'medicine_id' => (int) $stock->medicine_id,
                    'stock_identity' => $stock->stock_identity,
                    'batch_number' => $stock->batch_number,
                    'expired_at' => $stock->expired_at?->toDateString(),
                    'received_at' => $stock->received_at?->toDateString(),
                    'quantity' => round((float) $stock->quantity, 2),
                ])
                ->all()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function stockMinusCandidate(int $branchId, Medicine $medicine, float $quantity): array
    {
        return [
            'medicine_stock_id' => null,
            'branch_id' => $branchId,
            'warehouse_id' => null,
            'medicine_id' => (int) $medicine->id,
            'stock_identity' => null,
            'batch_number' => $this->inventoryEngine->stockMinusBatchNumber(),
            'expired_at' => $this->inventoryEngine->stockMinusExpiredAt(),
            'received_at' => now()->toDateString(),
            'quantity' => round($quantity, 2),
            'synthetic' => true,
        ];
    }
}
