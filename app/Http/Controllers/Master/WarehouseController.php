<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\WarehouseStatus;
use App\Enums\WarehouseType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouse\StoreWarehouseMappingRequest;
use App\Http\Requests\Warehouse\StoreWarehouseRequest;
use App\Http\Requests\Warehouse\UpdateWarehouseMappingRequest;
use App\Http\Requests\Warehouse\UpdateWarehouseRequest;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Models\WarehouseMapping;
use App\Services\Master\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class WarehouseController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Warehouse::class);

        return view('master.warehouses.index', [
            'types' => WarehouseType::cases(),
            'statuses' => WarehouseStatus::cases(),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'warehouses' => Warehouse::query()
                ->where('status', WarehouseStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'type']),
        ]);
    }

    public function datatable(Request $request, WarehouseService $warehouseService): JsonResponse
    {
        Gate::authorize('viewAny', Warehouse::class);

        return DataTables::eloquent($warehouseService->query(
            $request->string('type')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('status')->toString()
        ))
            ->addColumn('branch_name', fn (Warehouse $warehouse): string => $warehouse->branch?->name ?? 'Pusat')
            ->addColumn('type_label', fn (Warehouse $warehouse): string => $warehouse->type->label())
            ->addColumn('status_label', fn (Warehouse $warehouse): string => $warehouse->status->label())
            ->addColumn('default_label', fn (Warehouse $warehouse): string => $warehouse->is_default ? 'Default' : '-')
            ->addColumn('can_edit', fn (Warehouse $warehouse): bool => $request->user()->can('update', $warehouse))
            ->addColumn('can_delete', fn (Warehouse $warehouse): bool => $request->user()->can('delete', $warehouse))
            ->toJson();
    }

    public function mappingsDatatable(Request $request, WarehouseService $warehouseService): JsonResponse
    {
        Gate::authorize('viewAny', WarehouseMapping::class);

        return DataTables::eloquent($warehouseService->mappingQuery($request->string('branch_id')->toString()))
            ->addColumn('branch_name', fn (WarehouseMapping $mapping): string => $mapping->branch?->name ?? '-')
            ->addColumn('warehouse_code', fn (WarehouseMapping $mapping): string => $mapping->warehouse?->code ?? '-')
            ->addColumn('warehouse_name', fn (WarehouseMapping $mapping): string => $mapping->warehouse?->name ?? '-')
            ->addColumn('warehouse_type', fn (WarehouseMapping $mapping): string => $mapping->warehouse?->type->label() ?? '-')
            ->addColumn('primary_label', fn (WarehouseMapping $mapping): string => $mapping->is_primary ? 'Primary' : '-')
            ->addColumn('can_edit', fn (WarehouseMapping $mapping): bool => $request->user()->can('update', $mapping))
            ->addColumn('can_delete', fn (WarehouseMapping $mapping): bool => $request->user()->can('delete', $mapping))
            ->toJson();
    }

    public function store(StoreWarehouseRequest $request, WarehouseService $warehouseService): JsonResponse
    {
        $warehouse = $warehouseService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Gudang berhasil ditambahkan.',
            'data' => $this->warehousePayload($warehouse),
        ], 201);
    }

    public function show(Warehouse $warehouse): JsonResponse
    {
        Gate::authorize('view', $warehouse);

        return response()->json(['data' => $this->warehousePayload($warehouse)]);
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse, WarehouseService $warehouseService): JsonResponse
    {
        $warehouse = $warehouseService->update($warehouse, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Gudang berhasil diperbarui.',
            'data' => $this->warehousePayload($warehouse),
        ]);
    }

    public function destroy(Warehouse $warehouse, WarehouseService $warehouseService): JsonResponse
    {
        Gate::authorize('delete', $warehouse);

        $warehouseService->delete($warehouse, request()->user());

        return response()->json(['message' => 'Gudang berhasil dihapus.']);
    }

    public function storeMapping(StoreWarehouseMappingRequest $request, WarehouseService $warehouseService): JsonResponse
    {
        $mapping = $warehouseService->createMapping($request->validated(), $request->user());

        return response()->json([
            'message' => 'Mapping gudang berhasil ditambahkan.',
            'data' => $this->mappingPayload($mapping->load(['branch', 'warehouse'])),
        ], 201);
    }

    public function showMapping(WarehouseMapping $mapping): JsonResponse
    {
        Gate::authorize('view', $mapping);

        return response()->json(['data' => $this->mappingPayload($mapping->load(['branch', 'warehouse']))]);
    }

    public function updateMapping(UpdateWarehouseMappingRequest $request, WarehouseMapping $mapping, WarehouseService $warehouseService): JsonResponse
    {
        $mapping = $warehouseService->updateMapping($mapping, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Mapping gudang berhasil diperbarui.',
            'data' => $this->mappingPayload($mapping->load(['branch', 'warehouse'])),
        ]);
    }

    public function destroyMapping(WarehouseMapping $mapping, WarehouseService $warehouseService): JsonResponse
    {
        Gate::authorize('delete', $mapping);

        $warehouseService->deleteMapping($mapping, request()->user());

        return response()->json(['message' => 'Mapping gudang berhasil dihapus.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function warehousePayload(Warehouse $warehouse): array
    {
        return [
            'id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
            'code' => $warehouse->code,
            'name' => $warehouse->name,
            'type' => $warehouse->type->value,
            'type_label' => $warehouse->type->label(),
            'status' => $warehouse->status->value,
            'status_label' => $warehouse->status->label(),
            'is_default' => $warehouse->is_default,
            'address' => $warehouse->address,
            'phone' => $warehouse->phone,
            'notes' => $warehouse->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mappingPayload(WarehouseMapping $mapping): array
    {
        return [
            'id' => $mapping->id,
            'branch_id' => $mapping->branch_id,
            'branch_name' => $mapping->branch?->name,
            'warehouse_id' => $mapping->warehouse_id,
            'warehouse_name' => $mapping->warehouse?->name,
            'is_primary' => $mapping->is_primary,
            'notes' => $mapping->notes,
        ];
    }
}
