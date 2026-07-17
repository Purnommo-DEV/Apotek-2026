<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Enums\SupplierStatus;
use App\Enums\WarehouseStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\MedicineCategory;
use App\Models\MedicineStock;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Master\ReportService;
use App\Services\System\SystemSettingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class ExpiredProductController extends Controller
{
    public function index(SystemSettingService $systemSettingService): View
    {
        Gate::authorize('viewAny', MedicineStock::class);

        return view('master.expired-products.index', [
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'warehouses' => Warehouse::query()
                ->with('branch:id,code,name')
                ->where('status', WarehouseStatus::Active)
                ->orderBy('name')
                ->get(['id', 'branch_id', 'code', 'name']),
            'suppliers' => Supplier::query()
                ->where('status', SupplierStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'categories' => MedicineCategory::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'productTypes' => ProductType::cases(),
            'nearExpiredDays' => $this->nearExpiredDays($systemSettingService),
        ]);
    }

    public function summary(Request $request, SystemSettingService $systemSettingService, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', MedicineStock::class);
        $reportService->markGenerated('expired-products.report', $request->user());

        $nearExpiredDays = $this->nearExpiredDays($systemSettingService);

        return response()->json([
            'data' => $this->summaryPayload($this->query($request, $nearExpiredDays)->get(), $nearExpiredDays),
        ]);
    }

    public function datatable(Request $request, SystemSettingService $systemSettingService, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', MedicineStock::class);
        $reportService->markGenerated('expired-products.report', $request->user());

        $nearExpiredDays = $this->nearExpiredDays($systemSettingService);

        return DataTables::eloquent($this->query($request, $nearExpiredDays))
            ->addColumn('medicine_name', fn (MedicineStock $stock): string => $stock->medicine?->name ?? '-')
            ->addColumn('product_type_label', fn (MedicineStock $stock): string => $stock->medicine?->product_type?->label() ?? ProductType::Medicine->label())
            ->addColumn('category_name', fn (MedicineStock $stock): string => $stock->medicine?->category?->name ?? '-')
            ->addColumn('expired_at_label', fn (MedicineStock $stock): string => date_id($stock->expired_at))
            ->addColumn('days_remaining', fn (MedicineStock $stock): int => $this->daysRemaining($stock))
            ->addColumn('days_remaining_label', fn (MedicineStock $stock): string => $this->daysRemainingLabel($stock))
            ->addColumn('quantity_label', fn (MedicineStock $stock): string => number($stock->quantity, 2).' '.($stock->medicine?->unit?->symbol ?? ''))
            ->addColumn('location_label', fn (MedicineStock $stock): string => $this->locationLabel($stock))
            ->addColumn('supplier_name', fn (MedicineStock $stock): string => $this->supplierFor($stock)?->name ?? '-')
            ->addColumn('status_ed', fn (MedicineStock $stock): string => $this->status($stock, $nearExpiredDays))
            ->addColumn('status_label', fn (MedicineStock $stock): string => $this->statusLabel($this->status($stock, $nearExpiredDays)))
            ->addColumn('return_status', fn (MedicineStock $stock): string => $this->returnStatus($this->supplierFor($stock)))
            ->addColumn('recommendations', fn (MedicineStock $stock): array => $this->recommendations($stock, $nearExpiredDays))
            ->addColumn('stock_value_label', fn (MedicineStock $stock): string => currency($this->stockValue($stock)))
            ->toJson();
    }

    /**
     * @return Builder<MedicineStock>
     */
    private function query(Request $request, int $nearExpiredDays): Builder
    {
        $productType = ProductType::tryFrom($request->string('product_type')->toString())?->value;

        $query = MedicineStock::query()
            ->select('medicine_stocks.*')
            ->with([
                'branch:id,code,name',
                'warehouse:id,branch_id,code,name',
                'medicine:id,code,barcode,name,product_type,medicine_category_id,medicine_unit_id,purchase_price',
                'medicine.category:id,code,name',
                'medicine.unit:id,name,symbol',
                'medicine.productSuppliers' => fn ($query) => $query
                    ->with('supplier:id,code,name,supports_expired_return')
                    ->orderByDesc('is_favorite')
                    ->orderByDesc('last_purchase_date')
                    ->orderByDesc('id'),
                'latestGoodsReceiptItem.receipt.supplier:id,code,name,supports_expired_return',
            ])
            ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
            ->whereNull('medicines.deleted_at')
            ->where('medicine_stocks.quantity', '>', 0)
            ->when($request->filled('branch_id'), fn (Builder $query) => $query->where('medicine_stocks.branch_id', $request->string('branch_id')->toString()))
            ->when($request->filled('warehouse_id'), fn (Builder $query) => $query->where('medicine_stocks.warehouse_id', $request->string('warehouse_id')->toString()))
            ->when($request->filled('category_id'), fn (Builder $query) => $query->where('medicines.medicine_category_id', $request->string('category_id')->toString()))
            ->when($productType !== null, fn (Builder $query) => $query->where('medicines.product_type', $productType))
            ->when($request->filled('expired_from'), fn (Builder $query) => $query->whereDate('medicine_stocks.expired_at', '>=', $request->date('expired_from')?->toDateString()))
            ->when($request->filled('expired_to'), fn (Builder $query) => $query->whereDate('medicine_stocks.expired_at', '<=', $request->date('expired_to')?->toDateString()))
            ->when($request->filled('supplier_id'), function (Builder $query) use ($request): void {
                $supplierId = $request->string('supplier_id')->toString();

                $query->where(function (Builder $supplierQuery) use ($supplierId): void {
                    $supplierQuery
                        ->whereHas('goodsReceiptItems.receipt', fn (Builder $receiptQuery) => $receiptQuery->where('supplier_id', $supplierId))
                        ->orWhereHas('medicine.productSuppliers', fn (Builder $productSupplierQuery) => $productSupplierQuery->where('supplier_id', $supplierId));
                });
            });

        $this->applyStatusFilter($query, $request->string('status_ed')->toString(), $nearExpiredDays);

        return $query
            ->orderBy('medicine_stocks.expired_at')
            ->orderBy('medicine_stocks.id');
    }

    private function applyStatusFilter(Builder $query, string $status, int $nearExpiredDays): void
    {
        $today = now()->toDateString();
        $nearExpiredDate = now()->addDays($nearExpiredDays)->toDateString();

        match ($status) {
            'normal' => $query->whereDate('medicine_stocks.expired_at', '>', $nearExpiredDate),
            'near_expired' => $query
                ->whereDate('medicine_stocks.expired_at', '>=', $today)
                ->whereDate('medicine_stocks.expired_at', '<=', $nearExpiredDate),
            'expired' => $query->whereDate('medicine_stocks.expired_at', '<', $today),
            default => null,
        };
    }

    /**
     * @param  Collection<int, MedicineStock>  $stocks
     * @return array<string, mixed>
     */
    private function summaryPayload(Collection $stocks, int $nearExpiredDays): array
    {
        $normal = $stocks->filter(fn (MedicineStock $stock): bool => $this->status($stock, $nearExpiredDays) === 'normal');
        $nearExpired = $stocks->filter(fn (MedicineStock $stock): bool => $this->status($stock, $nearExpiredDays) === 'near_expired');
        $expired = $stocks->filter(fn (MedicineStock $stock): bool => $this->status($stock, $nearExpiredDays) === 'expired');
        $nearExpiredValue = $nearExpired->sum(fn (MedicineStock $stock): float => $this->stockValue($stock));
        $expiredValue = $expired->sum(fn (MedicineStock $stock): float => $this->stockValue($stock));

        return [
            'threshold_days' => $nearExpiredDays,
            'normal_count' => $normal->count(),
            'near_expired_count' => $nearExpired->count(),
            'expired_count' => $expired->count(),
            'near_expired_value' => round($nearExpiredValue, 2),
            'near_expired_value_label' => currency($nearExpiredValue),
            'expired_value' => round($expiredValue, 2),
            'expired_value_label' => currency($expiredValue),
        ];
    }

    private function status(MedicineStock $stock, int $nearExpiredDays): string
    {
        if ($stock->expired_at === null) {
            return 'normal';
        }

        if ($stock->expired_at->lt(now()->startOfDay())) {
            return 'expired';
        }

        if ($stock->expired_at->lte(now()->addDays($nearExpiredDays))) {
            return 'near_expired';
        }

        return 'normal';
    }

    private function statusLabel(string $status): string
    {
        return match ($status) {
            'near_expired' => 'Mendekati Kedaluwarsa',
            'expired' => 'Expired',
            default => 'Normal',
        };
    }

    private function daysRemaining(MedicineStock $stock): int
    {
        if ($stock->expired_at === null) {
            return 0;
        }

        return (int) now()->startOfDay()->diffInDays($stock->expired_at->copy()->startOfDay(), false);
    }

    private function daysRemainingLabel(MedicineStock $stock): string
    {
        $days = $this->daysRemaining($stock);

        if ($days < 0) {
            return abs($days).' hari lewat ED';
        }

        if ($days === 0) {
            return 'ED hari ini';
        }

        return $days.' hari';
    }

    private function locationLabel(MedicineStock $stock): string
    {
        $branch = $stock->branch?->name ?? '-';
        $warehouse = $stock->warehouse?->name;

        return $warehouse ? "{$branch} / {$warehouse}" : $branch;
    }

    private function supplierFor(MedicineStock $stock): ?Supplier
    {
        $receiptSupplier = $stock->latestGoodsReceiptItem?->receipt?->supplier;

        if ($receiptSupplier instanceof Supplier) {
            return $receiptSupplier;
        }

        return $stock->medicine?->productSuppliers?->first()?->supplier;
    }

    private function returnStatus(?Supplier $supplier): string
    {
        return $this->supportsExpiredReturn($supplier) ? 'Masih bisa diretur' : 'Retur Tidak Tersedia';
    }

    private function supportsExpiredReturn(?Supplier $supplier): bool
    {
        if ($supplier === null) {
            return false;
        }

        foreach (['supports_expired_return', 'allow_expired_return', 'can_return_expired'] as $attribute) {
            if (array_key_exists($attribute, $supplier->getAttributes())) {
                return (bool) $supplier->getAttribute($attribute);
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function recommendations(MedicineStock $stock, int $nearExpiredDays): array
    {
        $status = $this->status($stock, $nearExpiredDays);
        $returnAction = $this->supportsExpiredReturn($this->supplierFor($stock))
            ? 'Retur ke Supplier'
            : 'Retur Tidak Tersedia';

        if ($status === 'expired') {
            return ['Karantina', $returnAction, 'Pemusnahan'];
        }

        if ($status === 'near_expired') {
            return ['Prioritaskan Penjualan', $returnAction, 'Diskon', 'Karantina', 'Pemusnahan'];
        }

        return ['Pantau FEFO'];
    }

    private function stockValue(MedicineStock $stock): float
    {
        return round((float) $stock->quantity * (float) ($stock->medicine?->purchase_price ?? 0), 2);
    }

    private function nearExpiredDays(SystemSettingService $systemSettingService): int
    {
        $configured = (int) ($systemSettingService->values()['expired_warning_days'] ?? 90);

        return max(1, $configured);
    }
}
