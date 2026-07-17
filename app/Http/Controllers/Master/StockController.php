<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicineStatus;
use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreStockAdjustmentRequest;
use App\Http\Requests\Stock\StoreStockOpnameRequest;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\StockMovement;
use App\Services\Foundation\InventoryEngine;
use App\Services\Master\StockService;
use App\Services\System\SystemSettingService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class StockController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', MedicineStock::class);

        return view('master.stocks.index', [
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'medicines' => Medicine::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'barcode', 'name', 'minimum_stock', 'uses_batch', 'uses_expiry']),
            'movementTypes' => StockMovementType::cases(),
            'adjustmentTypes' => [
                StockMovementType::AdjustmentIn,
                StockMovementType::AdjustmentOut,
                StockMovementType::Correction,
            ],
        ]);
    }

    public function datatable(
        Request $request,
        StockService $stockService,
        SystemSettingService $systemSettingService,
        InventoryEngine $inventoryEngine
    ): JsonResponse {
        Gate::authorize('viewAny', MedicineStock::class);

        $nearExpiredDays = $this->nearExpiredDays($systemSettingService);
        $quarantineWarehouseIds = $inventoryEngine->quarantineWarehouseIds();

        return DataTables::eloquent($stockService->query(
            $request->string('branch_id')->toString(),
            $request->string('medicine_id')->toString(),
            $request->string('expiry_status')->toString(),
            $request->string('strategy', 'fefo')->toString()
        ))
            ->addColumn('branch_name', fn (MedicineStock $stock): string => $stock->branch?->name ?? '-')
            ->addColumn('warehouse_name', fn (MedicineStock $stock): string => $stock->warehouse?->name ?? 'Stok Cabang (Legacy)')
            ->addColumn('medicine_name', fn (MedicineStock $stock): string => $stock->medicine?->name ?? '-')
            ->addColumn('medicine_barcode', fn (MedicineStock $stock): string => $stock->medicine?->barcode ?? '-')
            ->addColumn('unit_symbol', fn (MedicineStock $stock): string => $stock->medicine?->unit?->symbol ?? '-')
            ->addColumn('quantity_label', fn (MedicineStock $stock): string => $this->quantity($stock->quantity))
            ->addColumn('minimum_stock_label', fn (MedicineStock $stock): string => $this->quantity($stock->medicine?->minimum_stock ?? 0))
            ->addColumn('expired_at_label', fn (MedicineStock $stock): string => date_id($stock->expired_at))
            ->addColumn('received_at_label', fn (MedicineStock $stock): string => date_id($stock->received_at))
            ->addColumn('stock_status_label', fn (MedicineStock $stock): string => $this->stockStatusLabel($stock))
            ->addColumn('expiry_status_label', fn (MedicineStock $stock): string => $this->expiryStatusLabel($stock, $nearExpiredDays))
            ->addColumn('availability_status', fn (MedicineStock $stock): string => $this->availabilityStatus($stock, $inventoryEngine, $quarantineWarehouseIds)['code'])
            ->addColumn('availability_status_label', fn (MedicineStock $stock): string => $this->availabilityStatus($stock, $inventoryEngine, $quarantineWarehouseIds)['label'])
            ->addColumn('can_opname', fn (MedicineStock $stock): bool => $request->user()->can('opname', $stock))
            ->toJson();
    }

    public function movementsDatatable(Request $request, StockService $stockService): JsonResponse
    {
        Gate::authorize('viewAny', MedicineStock::class);

        return DataTables::eloquent($stockService->movementQuery(
            $request->string('branch_id')->toString(),
            $request->string('medicine_id')->toString(),
            $request->string('movement_type')->toString()
        ))
            ->addColumn('movement_at_label', fn (StockMovement $movement): string => $this->dateTimeValue($movement->movement_at))
            ->addColumn('branch_name', fn (StockMovement $movement): string => $movement->branch?->name ?? '-')
            ->addColumn('warehouse_name', fn (StockMovement $movement): string => $movement->warehouse?->name ?? 'Stok Cabang (Legacy)')
            ->addColumn('medicine_name', fn (StockMovement $movement): string => $movement->medicine?->name ?? '-')
            ->addColumn('medicine_barcode', fn (StockMovement $movement): string => $movement->medicine?->barcode ?? '-')
            ->addColumn('unit_symbol', fn (StockMovement $movement): string => $movement->medicine?->unit?->symbol ?? '-')
            ->addColumn('movement_type_label', fn (StockMovement $movement): string => $movement->movement_type->label())
            ->addColumn('quantity_before_label', fn (StockMovement $movement): string => $this->quantity($movement->quantity_before))
            ->addColumn('quantity_change_label', fn (StockMovement $movement): string => $this->signedQuantity($movement->quantity_change))
            ->addColumn('quantity_after_label', fn (StockMovement $movement): string => $this->quantity($movement->quantity_after))
            ->addColumn('expired_at_label', fn (StockMovement $movement): string => date_id($movement->expired_at))
            ->addColumn('created_by_name', fn (StockMovement $movement): string => $movement->creator?->name ?? '-')
            ->toJson();
    }

    public function show(MedicineStock $stock, SystemSettingService $systemSettingService, InventoryEngine $inventoryEngine): JsonResponse
    {
        Gate::authorize('view', $stock);

        return response()->json([
            'data' => $this->payload(
                $stock->load(['branch', 'warehouse', 'medicine.unit']),
                $this->nearExpiredDays($systemSettingService),
                $inventoryEngine,
                $inventoryEngine->quarantineWarehouseIds()
            ),
        ]);
    }

    public function storeAdjustment(StoreStockAdjustmentRequest $request, StockService $stockService): JsonResponse
    {
        Gate::authorize('adjust', MedicineStock::class);

        if (! $stockService->canApplyAdjustment($request->user())) {
            $approval = $stockService->requestAdjustment($request->validated(), $request->user());

            return response()->json([
                'message' => 'Penyesuaian stok menunggu approval.',
                'data' => $this->approvalPayload($approval),
            ], 202);
        }

        $stock = $stockService->adjust($request->validated(), $request->user());

        return response()->json([
            'message' => 'Penyesuaian stok berhasil disimpan.',
            'data' => $this->payload($stock),
        ], 201);
    }

    public function approveAdjustment(Request $request, ApprovalRequest $approvalRequest, StockService $stockService): JsonResponse
    {
        Gate::authorize('permission', 'stocks.approve');

        $validated = $request->validate([
            'approval_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $stock = $stockService->approveAdjustmentRequest($approvalRequest, $request->user(), $validated['approval_notes'] ?? null);

        return response()->json([
            'message' => 'Approval penyesuaian stok berhasil diproses.',
            'data' => $this->payload($stock),
        ]);
    }

    public function storeOpname(StoreStockOpnameRequest $request, StockService $stockService): JsonResponse
    {
        $stock = MedicineStock::query()->findOrFail($request->integer('medicine_stock_id'));

        Gate::authorize('opname', $stock);

        $opname = $stockService->opname($request->validated(), $request->user());

        return response()->json([
            'message' => 'Stock opname berhasil disimpan.',
            'data' => [
                'id' => $opname->id,
                'opname_number' => $opname->opname_number,
                'status' => $opname->status->value,
                'status_label' => $opname->status->label(),
                'approval_status' => $opname->status->value === 'pending_approval' ? 'pending' : 'not_required',
            ],
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(
        MedicineStock $stock,
        ?int $nearExpiredDays = null,
        ?InventoryEngine $inventoryEngine = null,
        ?array $quarantineWarehouseIds = null
    ): array {
        $nearExpiredDays ??= $this->nearExpiredDays(app(SystemSettingService::class));
        $inventoryEngine ??= app(InventoryEngine::class);
        $quarantineWarehouseIds ??= $inventoryEngine->quarantineWarehouseIds();
        $availability = $this->availabilityStatus($stock, $inventoryEngine, $quarantineWarehouseIds);

        return [
            'id' => $stock->id,
            'branch_id' => $stock->branch_id,
            'branch_name' => $stock->branch?->name,
            'branch_code' => $stock->branch?->code,
            'warehouse_id' => $stock->warehouse_id,
            'warehouse_name' => $stock->warehouse?->name ?? 'Stok Cabang (Legacy)',
            'warehouse_code' => $stock->warehouse?->code,
            'medicine_id' => $stock->medicine_id,
            'medicine_name' => $stock->medicine?->name,
            'medicine_barcode' => $stock->medicine?->barcode,
            'unit_symbol' => $stock->medicine?->unit?->symbol,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at?->toDateString(),
            'expired_at_label' => date_id($stock->expired_at),
            'received_at' => $stock->received_at?->toDateString(),
            'received_at_label' => date_id($stock->received_at),
            'quantity' => $stock->quantity,
            'quantity_label' => $this->quantity($stock->quantity),
            'minimum_stock' => $stock->medicine?->minimum_stock ?? 0,
            'minimum_stock_label' => $this->quantity($stock->medicine?->minimum_stock ?? 0),
            'stock_status_label' => $this->stockStatusLabel($stock),
            'expiry_status_label' => $this->expiryStatusLabel($stock, $nearExpiredDays),
            'availability_status' => $availability['code'],
            'availability_status_label' => $availability['label'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function approvalPayload(ApprovalRequest $approval): array
    {
        return [
            'id' => $approval->id,
            'module' => $approval->module,
            'action' => $approval->action,
            'status' => $approval->status,
            'reason' => $approval->reason,
        ];
    }

    private function stockStatusLabel(MedicineStock $stock): string
    {
        if ((float) $stock->quantity <= 0) {
            return 'Kosong';
        }

        if ($stock->isLowStock()) {
            return 'Menipis';
        }

        return 'Aman';
    }

    private function expiryStatusLabel(MedicineStock $stock, int $nearExpiredDays): string
    {
        if ($stock->expired_at === null) {
            return '-';
        }

        if ($stock->expired_at->lt(now()->startOfDay())) {
            return 'Expired';
        }

        if ($stock->expired_at->lte(now()->addDays($nearExpiredDays))) {
            return 'Mendekati Expired';
        }

        return 'Aktif';
    }

    /**
     * @param  array<int, int>  $quarantineWarehouseIds
     * @return array{code: string, label: string}
     */
    private function availabilityStatus(MedicineStock $stock, InventoryEngine $inventoryEngine, array $quarantineWarehouseIds): array
    {
        if ($stock->warehouse_id !== null && in_array((int) $stock->warehouse_id, $quarantineWarehouseIds, true)) {
            return ['code' => 'quarantine', 'label' => 'Karantina / Ditahan'];
        }

        if ((float) $stock->quantity <= 0) {
            return ['code' => 'empty', 'label' => 'Tidak Tersedia'];
        }

        if ($inventoryEngine->usesExpiry($stock->medicine) && $stock->expired_at?->lt(now()->startOfDay())) {
            return ['code' => 'expired', 'label' => 'Tidak Dapat Dijual - Expired'];
        }

        return ['code' => 'sellable', 'label' => 'Stok Operasional'];
    }

    private function nearExpiredDays(SystemSettingService $systemSettingService): int
    {
        $configured = (int) ($systemSettingService->values()['expired_warning_days'] ?? 90);

        return max(1, $configured);
    }

    private function quantity(mixed $value): string
    {
        return number($value, 2);
    }

    private function signedQuantity(mixed $value): string
    {
        $numeric = (float) $value;
        $prefix = $numeric > 0 ? '+' : '';

        return $prefix.$this->quantity($numeric);
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }
}
