<?php

namespace App\Services\Policy\Simulation;

use App\Enums\BatchHealth;
use App\Enums\BatchLifecycleState;
use App\Enums\MedicineStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseStatus;
use App\Models\BatchLifecycleSnapshot;
use App\Models\FinancialRecord;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Services\Policy\Adapters\CostReferencePolicyAdapter;
use App\Services\Policy\Batch\BatchHealthPolicy;
use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class SimulationFactProjector
{
    public function __construct(
        private CostReferencePolicyAdapter $costReferences,
        private BatchHealthPolicy $batchHealth
    ) {}

    /**
     * @param  array<string, float|int>  $projectionInputs
     * @return array<string, mixed>
     */
    public function project(PolicyEvaluationRequest $request, array $projectionInputs): array
    {
        $medicineIds = collect($request->lines)
            ->map(fn (array $line): int => (int) ($line['medicine_id'] ?? 0))
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values();
        $branchId = (int) ($request->scope['branch_id'] ?? 0);
        $warehouseId = isset($request->scope['warehouse_id'])
            ? (int) $request->scope['warehouse_id']
            : null;

        $medicines = Medicine::query()
            ->withTrashed()
            ->whereIn('id', $medicineIds)
            ->get()
            ->keyBy('id');
        $stocks = $this->stocks($medicineIds, $branchId, $warehouseId);
        $stockIds = $stocks->pluck('id')->map(fn (mixed $id): int => (int) $id);
        $reservations = $this->reservations($stockIds, $request->effectiveAt);
        $latestSnapshots = $this->latestSnapshots($stockIds);
        $movementFacts = $this->movementFacts(
            $stockIds,
            $request->effectiveAt,
            (int) $projectionInputs['projection_days']
        );
        $costReferences = $medicines->mapWithKeys(function (Medicine $medicine): array {
            return [(int) $medicine->id => $this->costReferences->reference($medicine)];
        });

        $batches = $stocks->map(function (MedicineStock $stock) use (
            $request,
            $reservations,
            $latestSnapshots,
            $costReferences,
            $movementFacts
        ): array {
            $snapshot = $latestSnapshots->get((int) $stock->id);
            $reserved = round((float) ($reservations[(int) $stock->id] ?? 0), 2);
            $persistedHealth = $snapshot?->health;
            $persistedState = $snapshot?->state;
            $decision = $this->batchHealth->decide([
                'expired_at' => $stock->expired_at?->toDateString(),
                'reserved_quantity' => $reserved,
                'product_active' => $stock->medicine?->status === MedicineStatus::Active,
                'warehouse_active' => $stock->warehouse === null
                    || $stock->warehouse->status === WarehouseStatus::Active,
                'quarantined' => $persistedHealth === BatchHealth::Quarantine
                    || $persistedState === BatchLifecycleState::Quarantine,
                'damaged' => $persistedHealth === BatchHealth::Damaged
                    || $persistedState === BatchLifecycleState::Damaged,
                'destroyed' => $persistedHealth === BatchHealth::Destroyed
                    || $persistedState === BatchLifecycleState::Destroyed,
                'returned' => $persistedHealth === BatchHealth::Returned
                    || in_array($persistedState, [
                        BatchLifecycleState::CustomerReturn,
                        BatchLifecycleState::SupplierReturn,
                    ], true),
                'blocked' => $persistedHealth === BatchHealth::Blocked,
            ], $request->effectiveAt);
            $quantity = round((float) $stock->quantity, 2);
            $available = max(round($quantity - $reserved, 2), 0);
            $cost = $costReferences->get((int) $stock->medicine_id);
            $costValue = is_numeric($cost['value'] ?? null) ? (float) $cost['value'] : null;
            $remainingDays = $stock->expired_at === null
                ? null
                : (int) $request->effectiveAt->startOfDay()->diffInDays(
                    CarbonImmutable::parse($stock->expired_at)->startOfDay(),
                    false
                );
            $movement = $movementFacts->get((int) $stock->id, [
                'sale_units' => 0.0,
                'movement_profile' => 'no_movement',
                'transfer_in_units' => 0.0,
                'transfer_out_units' => 0.0,
                'transfer_net_units' => 0.0,
                'last_movement_at' => null,
            ]);

            return [
                'medicine_stock_id' => (int) $stock->id,
                'stock_identity' => (string) $stock->stock_identity,
                'medicine_id' => (int) $stock->medicine_id,
                'warehouse_id' => $stock->warehouse_id !== null ? (int) $stock->warehouse_id : null,
                'warehouse_name' => $stock->warehouse?->name,
                'batch_number' => (string) $stock->batch_number,
                'expired_at' => $stock->expired_at?->toDateString(),
                'remaining_days' => $remainingDays,
                'on_hand' => $quantity,
                'reserved' => $reserved,
                'available' => $available,
                'health' => $decision['health'],
                'health_reason_code' => $decision['reason_code'],
                'persisted_health' => $persistedHealth?->value,
                'persisted_state' => $persistedState?->value,
                'cost_reference' => $cost,
                'inventory_value' => $costValue === null ? null : round($quantity * $costValue, 2),
                'source_snapshot_id' => $snapshot?->id,
                'source_snapshot_hash' => $snapshot?->integrity_hash,
                'movement' => $movement,
                'mutation_performed' => false,
            ];
        })->values();

        $demand = $this->demandFacts(
            $request,
            $medicineIds,
            $branchId,
            $warehouseId,
            $projectionInputs
        );
        $supplierDependency = $this->supplierDependency($medicineIds, $branchId, $warehouseId);
        $financial = $this->financialFacts($branchId);
        $healthCounts = $batches->countBy('health')->sortKeys()->all();
        $nearExpired = $batches->where('health', BatchHealth::NearExpired->value);
        $expired = $batches->where('health', BatchHealth::Expired->value);
        $blockedHealth = [
            BatchHealth::Blocked->value,
            BatchHealth::Quarantine->value,
            BatchHealth::Damaged->value,
            BatchHealth::Destroyed->value,
        ];
        $inventoryValue = round((float) $batches->sum(
            fn (array $batch): float => (float) ($batch['inventory_value'] ?? 0)
        ), 2);
        $unvaluedQuantity = round((float) $batches
            ->filter(fn (array $batch): bool => $batch['inventory_value'] === null)
            ->sum('on_hand'), 2);
        $minimumStock = round((float) $medicines->sum('minimum_stock'), 2);
        $maximumStock = round((float) $medicines->sum('maximum_stock'), 2);
        $fefoSequence = $batches
            ->filter(fn (array $batch): bool => (float) $batch['available'] > 0
                && ! in_array($batch['health'], [...$blockedHealth, BatchHealth::Expired->value], true))
            ->sortBy([
                [fn (array $batch): int => $batch['expired_at'] === null ? 1 : 0, 'asc'],
                ['expired_at', 'asc'],
                ['medicine_stock_id', 'asc'],
            ])
            ->values()
            ->map(fn (array $batch, int $index): array => [
                'sequence' => $index + 1,
                'medicine_stock_id' => $batch['medicine_stock_id'],
                'medicine_id' => $batch['medicine_id'],
                'warehouse_id' => $batch['warehouse_id'],
                'batch_number' => $batch['batch_number'],
                'expired_at' => $batch['expired_at'],
                'available' => $batch['available'],
            ])->all();

        $facts = [
            'scope' => [
                'branch_id' => $branchId,
                'warehouse_id' => $warehouseId,
                'medicine_ids' => $medicineIds->all(),
                'effective_at' => $request->effectiveAt->toIso8601String(),
            ],
            'inventory' => [
                'on_hand_quantity' => round((float) $batches->sum('on_hand'), 2),
                'reserved_quantity' => round((float) $batches->sum('reserved'), 2),
                'available_quantity' => round((float) $batches->sum('available'), 2),
                'minimum_stock_quantity' => $minimumStock,
                'maximum_stock_quantity' => $maximumStock,
                'inventory_value' => $inventoryValue,
                'unvalued_quantity' => $unvaluedQuantity,
                'valuation_source' => 'existing_cost_reference_engine',
                'batch_count' => $batches->count(),
            ],
            'batch' => [
                'health_counts' => $healthCounts,
                'near_expiry_quantity' => round((float) $nearExpired->sum('on_hand'), 2),
                'near_expiry_value' => round((float) $nearExpired->sum(
                    fn (array $batch): float => (float) ($batch['inventory_value'] ?? 0)
                ), 2),
                'expired_quantity' => round((float) $expired->sum('on_hand'), 2),
                'expired_value' => round((float) $expired->sum(
                    fn (array $batch): float => (float) ($batch['inventory_value'] ?? 0)
                ), 2),
                'blocked_quantity' => round((float) $batches
                    ->whereIn('health', $blockedHealth)
                    ->sum('on_hand'), 2),
                'movement_profile_counts' => $batches
                    ->countBy(fn (array $batch): string => (string) $batch['movement']['movement_profile'])
                    ->sortKeys()
                    ->all(),
                'transfer' => [
                    'in_units' => round((float) $batches->sum(
                        fn (array $batch): float => (float) $batch['movement']['transfer_in_units']
                    ), 2),
                    'out_units' => round((float) $batches->sum(
                        fn (array $batch): float => (float) $batch['movement']['transfer_out_units']
                    ), 2),
                    'net_units' => round((float) $batches->sum(
                        fn (array $batch): float => (float) $batch['movement']['transfer_net_units']
                    ), 2),
                    'source' => 'existing_stock_movements',
                    'transfer_performed' => false,
                ],
                'batches' => $batches->all(),
                'fefo_sequence' => $fefoSequence,
                'fefo_sequence_generated' => true,
                'allocation_performed' => false,
            ],
            'demand' => $demand,
            'supplier_dependency' => $supplierDependency,
            'financial' => $financial,
            'warehouse' => $this->warehouseFacts($batches, $projectionInputs),
            'projection_inputs' => $projectionInputs,
            'source' => 'live_read_only_database_and_policy_decision',
            'captured_from_database' => true,
            'mutation_performed' => false,
        ];
        $facts['facts_hash'] = PolicyPayloadHasher::hash($facts);

        return $facts;
    }

    /**
     * @param  Collection<int, int>  $medicineIds
     * @return Collection<int, MedicineStock>
     */
    private function stocks(Collection $medicineIds, int $branchId, ?int $warehouseId): Collection
    {
        if ($medicineIds->isEmpty() || $branchId <= 0) {
            return collect();
        }

        return MedicineStock::query()
            ->withoutGlobalScopes()
            ->with(['medicine', 'warehouse'])
            ->where('branch_id', $branchId)
            ->whereIn('medicine_id', $medicineIds)
            ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
            ->orderBy('medicine_id')
            ->orderByRaw('CASE WHEN expired_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expired_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, int>  $stockIds
     * @return Collection<int, float>
     */
    private function reservations(Collection $stockIds, CarbonImmutable $effectiveAt): Collection
    {
        if ($stockIds->isEmpty()) {
            return collect();
        }

        return StockReservation::query()
            ->withoutGlobalScopes()
            ->whereIn('medicine_stock_id', $stockIds)
            ->whereIn('status', ['active', 'reserved'])
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', $effectiveAt))
            ->selectRaw('medicine_stock_id, SUM(reserved_quantity) as reserved_quantity')
            ->groupBy('medicine_stock_id')
            ->pluck('reserved_quantity', 'medicine_stock_id')
            ->map(fn (mixed $value): float => round((float) $value, 2));
    }

    /**
     * @param  Collection<int, int>  $stockIds
     * @return Collection<int, BatchLifecycleSnapshot>
     */
    private function latestSnapshots(Collection $stockIds): Collection
    {
        if ($stockIds->isEmpty()) {
            return collect();
        }

        $latestSequences = BatchLifecycleSnapshot::query()
            ->withoutGlobalScopes()
            ->whereIn('medicine_stock_id', $stockIds)
            ->selectRaw('medicine_stock_id, MAX(sequence) as latest_sequence')
            ->groupBy('medicine_stock_id');

        return BatchLifecycleSnapshot::query()
            ->withoutGlobalScopes()
            ->from('batch_lifecycle_snapshots as snapshots')
            ->joinSub($latestSequences, 'latest', fn ($join) => $join
                ->on('latest.medicine_stock_id', '=', 'snapshots.medicine_stock_id')
                ->on('latest.latest_sequence', '=', 'snapshots.sequence'))
            ->select([
                'snapshots.id',
                'snapshots.medicine_stock_id',
                'snapshots.state',
                'snapshots.health',
                'snapshots.integrity_hash',
            ])
            ->orderBy('snapshots.medicine_stock_id')
            ->orderByDesc('snapshots.id')
            ->get()
            ->unique('medicine_stock_id')
            ->keyBy('medicine_stock_id');
    }

    /**
     * @param  Collection<int, int>  $stockIds
     * @return Collection<int, array<string, mixed>>
     */
    private function movementFacts(
        Collection $stockIds,
        CarbonImmutable $effectiveAt,
        int $projectionDays
    ): Collection {
        if ($stockIds->isEmpty()) {
            return collect();
        }

        $movements = StockMovement::query()
            ->withoutGlobalScopes()
            ->whereIn('medicine_stock_id', $stockIds)
            ->where('movement_at', '>=', $effectiveAt->subDays($projectionDays))
            ->where('movement_at', '<=', $effectiveAt)
            ->orderBy('movement_at')
            ->orderBy('id')
            ->get()
            ->groupBy('medicine_stock_id');
        $saleUnits = $stockIds->mapWithKeys(function (int $stockId) use ($movements): array {
            $units = abs(round((float) $movements->get($stockId, collect())
                ->where('movement_type', StockMovementType::Sale)
                ->sum('quantity_change'), 2));

            return [$stockId => $units];
        });
        $positiveMedian = $saleUnits->filter(fn (float $units): bool => $units > 0)->median();

        return $stockIds->mapWithKeys(function (int $stockId) use (
            $movements,
            $saleUnits,
            $positiveMedian,
            $projectionDays
        ): array {
            $items = $movements->get($stockId, collect());
            $sales = (float) $saleUnits->get($stockId, 0);
            $transferIn = round((float) $items
                ->where('movement_type', StockMovementType::TransferIn)
                ->sum('quantity_change'), 2);
            $transferOut = abs(round((float) $items
                ->where('movement_type', StockMovementType::TransferOut)
                ->sum('quantity_change'), 2));
            $profile = $sales <= 0
                ? 'no_movement'
                : ($positiveMedian !== null && $sales >= (float) $positiveMedian
                    ? 'fast_moving'
                    : 'slow_moving');

            return [$stockId => [
                'window_days' => $projectionDays,
                'sale_units' => $sales,
                'movement_profile' => $profile,
                'profile_rule' => 'positive_sales_at_or_above_scoped_median_is_fast',
                'scoped_positive_sales_median' => $positiveMedian !== null
                    ? round((float) $positiveMedian, 2)
                    : null,
                'transfer_in_units' => $transferIn,
                'transfer_out_units' => $transferOut,
                'transfer_net_units' => round($transferIn - $transferOut, 2),
                'last_movement_at' => $items->last()?->movement_at?->toIso8601String(),
            ]];
        });
    }

    /**
     * @param  Collection<int, int>  $medicineIds
     * @param  array<string, float|int>  $projectionInputs
     * @return array<string, mixed>
     */
    private function demandFacts(
        PolicyEvaluationRequest $request,
        Collection $medicineIds,
        int $branchId,
        ?int $warehouseId,
        array $projectionInputs
    ): array {
        $days = (int) $projectionInputs['projection_days'];
        $historicalUnits = $medicineIds->isEmpty() || $branchId <= 0
            ? 0.0
            : abs(round((float) StockMovement::query()
                ->withoutGlobalScopes()
                ->where('branch_id', $branchId)
                ->whereIn('medicine_id', $medicineIds)
                ->when($warehouseId !== null, fn ($query) => $query->where('warehouse_id', $warehouseId))
                ->where('movement_type', StockMovementType::Sale->value)
                ->where('movement_at', '>=', $request->effectiveAt->subDays($days))
                ->where('movement_at', '<=', $request->effectiveAt)
                ->sum('quantity_change'), 2));
        $requestUnits = round((float) collect($request->lines)->sum(
            fn (array $line): float => (float) ($line['base_quantity'] ?? $line['quantity'] ?? 0)
        ), 2);
        $explicitDemand = isset($projectionInputs['demand_units'])
            ? (float) $projectionInputs['demand_units']
            : null;
        $basis = $explicitDemand ?? ($historicalUnits > 0 ? $historicalUnits : $requestUnits);
        $source = $explicitDemand !== null
            ? 'scenario_input'
            : ($historicalUnits > 0 ? 'historical_stock_movements' : 'policy_request_quantity');

        return [
            'historical_window_days' => $days,
            'historical_sale_units' => $historicalUnits,
            'request_units' => $requestUnits,
            'base_units' => round($basis, 2),
            'volume_multiplier' => (float) $projectionInputs['volume_multiplier'],
            'projected_units' => round($basis * (float) $projectionInputs['volume_multiplier'], 2),
            'source' => $source,
        ];
    }

    /**
     * @param  Collection<int, int>  $medicineIds
     * @return array<string, mixed>
     */
    private function supplierDependency(Collection $medicineIds, int $branchId, ?int $warehouseId): array
    {
        if ($medicineIds->isEmpty() || $branchId <= 0) {
            return ['suppliers' => [], 'highest_share_percent' => 0.0, 'basis' => 'goods_receipts'];
        }

        $rows = DB::table('goods_receipt_items as items')
            ->join('goods_receipts as receipts', 'receipts.id', '=', 'items.goods_receipt_id')
            ->leftJoin('medicine_stocks as stocks', 'stocks.id', '=', 'items.medicine_stock_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'receipts.supplier_id')
            ->where('receipts.branch_id', $branchId)
            ->whereIn('items.medicine_id', $medicineIds)
            ->when($warehouseId !== null, fn ($query) => $query->where('stocks.warehouse_id', $warehouseId))
            ->groupBy('receipts.supplier_id', 'suppliers.name')
            ->selectRaw('receipts.supplier_id, suppliers.name, SUM(items.base_received_quantity) as units')
            ->orderByDesc('units')
            ->get();
        $total = (float) $rows->sum(fn (object $row): float => (float) $row->units);
        $suppliers = $rows->map(fn (object $row): array => [
            'supplier_id' => $row->supplier_id !== null ? (int) $row->supplier_id : null,
            'supplier_name' => $row->name,
            'received_units' => round((float) $row->units, 2),
            'share_percent' => $total > 0 ? round(((float) $row->units / $total) * 100, 2) : 0.0,
        ])->values()->all();

        return [
            'suppliers' => $suppliers,
            'total_received_units' => round($total, 2),
            'highest_share_percent' => (float) ($suppliers[0]['share_percent'] ?? 0),
            'basis' => 'all_existing_goods_receipts_in_scope',
        ];
    }

    /** @return array<string, mixed> */
    private function financialFacts(int $branchId): array
    {
        if ($branchId <= 0) {
            return ['outstanding_amount' => 0.0, 'inventory_amount' => 0.0, 'record_count' => 0];
        }

        $query = FinancialRecord::query()->withoutGlobalScopes()->where('branch_id', $branchId);

        return [
            'outstanding_amount' => round((float) (clone $query)->sum('outstanding_amount'), 2),
            'inventory_amount' => round((float) (clone $query)->sum('inventory_amount'), 2),
            'record_count' => (clone $query)->count(),
            'source' => 'existing_financial_records',
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $batches
     * @param  array<string, float|int>  $projectionInputs
     * @return array<string, mixed>
     */
    private function warehouseFacts(Collection $batches, array $projectionInputs): array
    {
        $capacity = isset($projectionInputs['warehouse_capacity_quantity'])
            ? (float) $projectionInputs['warehouse_capacity_quantity']
            : null;
        $onHand = round((float) $batches->sum('on_hand'), 2);

        return [
            'distribution' => $batches->groupBy(fn (array $batch): string => (string) ($batch['warehouse_id'] ?? 'none'))
                ->map(fn (Collection $items): array => [
                    'warehouse_id' => $items->first()['warehouse_id'] ?? null,
                    'warehouse_name' => $items->first()['warehouse_name'] ?? null,
                    'on_hand_quantity' => round((float) $items->sum('on_hand'), 2),
                    'available_quantity' => round((float) $items->sum('available'), 2),
                    'batch_count' => $items->count(),
                ])->values()->all(),
            'capacity_quantity' => $capacity,
            'capacity_source' => $capacity === null ? 'not_configured' : 'scenario_input',
            'utilization_percent' => $capacity !== null && $capacity > 0
                ? round(($onHand / $capacity) * 100, 2)
                : null,
        ];
    }
}
