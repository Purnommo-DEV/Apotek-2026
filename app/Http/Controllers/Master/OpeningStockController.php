<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicineStatus;
use App\Enums\OpeningStockSource;
use App\Enums\WarehouseStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Stock\StoreOpeningStockRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\OpeningStock;
use App\Models\Warehouse;
use App\Services\Master\OpeningStockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class OpeningStockController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', MedicineStock::class);

        return view('master.opening-stocks.index', [
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'warehouses' => Warehouse::query()
                ->where('status', WarehouseStatus::Active)
                ->orderBy('name')
                ->get(['id', 'branch_id', 'code', 'name']),
            'medicines' => Medicine::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'barcode', 'name', 'medicine_unit_id', 'uses_batch', 'uses_expiry']),
            'units' => MedicineUnit::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'symbol']),
            'sources' => OpeningStockSource::cases(),
        ]);
    }

    public function datatable(Request $request, OpeningStockService $openingStockService): JsonResponse
    {
        Gate::authorize('viewAny', MedicineStock::class);

        return DataTables::eloquent($openingStockService->query(
            $request->string('branch_id')->toString(),
            $request->string('medicine_id')->toString(),
            $request->string('source')->toString()
        ))
            ->addColumn('opening_date_label', fn (OpeningStock $openingStock): string => date_id($openingStock->opening_date))
            ->addColumn('branch_name', fn (OpeningStock $openingStock): string => $openingStock->branch?->name ?? '-')
            ->addColumn('warehouse_name', fn (OpeningStock $openingStock): string => $openingStock->warehouse?->name ?? '-')
            ->addColumn('medicine_name', fn (OpeningStock $openingStock): string => $openingStock->medicine?->name ?? '-')
            ->addColumn('medicine_barcode', fn (OpeningStock $openingStock): string => $openingStock->medicine?->barcode ?? '-')
            ->addColumn('source_label', fn (OpeningStock $openingStock): string => $openingStock->source->label())
            ->addColumn('quantity_label', fn (OpeningStock $openingStock): string => number($openingStock->base_quantity, 2))
            ->addColumn('unit_symbol', fn (OpeningStock $openingStock): string => $openingStock->medicine?->unit?->symbol ?? $openingStock->unit?->symbol ?? '-')
            ->addColumn('acquisition_cost_label', fn (OpeningStock $openingStock): string => currency($openingStock->acquisition_cost))
            ->addColumn('inventory_value_label', fn (OpeningStock $openingStock): string => currency($openingStock->inventory_value))
            ->addColumn('expired_at_label', fn (OpeningStock $openingStock): string => date_id($openingStock->expired_at))
            ->addColumn('created_by_name', fn (OpeningStock $openingStock): string => $openingStock->creator?->name ?? '-')
            ->toJson();
    }

    public function store(StoreOpeningStockRequest $request, OpeningStockService $openingStockService): JsonResponse
    {
        $openingStock = $openingStockService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Opening stock berhasil disimpan.',
            'data' => [
                'id' => $openingStock->id,
                'opening_number' => $openingStock->opening_number,
                'medicine_stock_id' => $openingStock->medicine_stock_id,
                'quantity' => $openingStock->base_quantity,
                'quantity_label' => number($openingStock->base_quantity, 2),
                'inventory_value_label' => currency($openingStock->inventory_value),
            ],
        ], 201);
    }
}
