<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CustomerType;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineManufacturer;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\ReportRegistry;
use App\Models\Sale;
use App\Services\Master\ReportService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class ReportController extends Controller
{
    public function index(ReportService $reportService): View
    {
        Gate::authorize('permission', 'reports.view');

        return view('master.reports.index', [
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'customerTypes' => CustomerType::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'medicines' => Medicine::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'barcode', 'name']),
            'productTypes' => ProductType::cases(),
            'categories' => MedicineCategory::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'manufacturers' => MedicineManufacturer::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'units' => MedicineUnit::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'reportCategories' => $reportService->registries()->pluck('report_category')->unique()->sort()->values(),
            'reportModules' => $reportService->registries()->pluck('source_module')->unique()->sort()->values(),
            'dateFrom' => now()->startOfMonth()->toDateString(),
            'dateTo' => now()->toDateString(),
        ]);
    }

    public function summary(Request $request, ReportService $reportService): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');

        return response()->json([
            'data' => $reportService->summary(
                $request->string('date_from')->toString(),
                $request->string('date_to')->toString(),
                $request->string('branch_id')->toString(),
                $this->stockFilters($request),
                $request->string('customer_type_id')->toString(),
                $request->user()
            ),
        ]);
    }

    public function salesDatatable(Request $request, ReportService $reportService): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');
        $reportService->markGenerated('reports.sales', $request->user());

        return DataTables::eloquent($reportService->salesQuery(
            $request->string('date_from')->toString(),
            $request->string('date_to')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('customer_type_id')->toString()
        ))
            ->addColumn('sale_date_label', fn (Sale $sale): string => $this->dateTimeValue($sale->sale_date))
            ->addColumn('branch_name', fn (Sale $sale): string => $sale->branch?->name ?? '-')
            ->addColumn('patient_name', fn (Sale $sale): string => $sale->patient?->name ?? '-')
            ->addColumn('customer_type_name', fn (Sale $sale): string => $sale->customerType?->name ?? 'Umum')
            ->addColumn('cashier_name', fn (Sale $sale): string => $sale->cashier?->name ?? '-')
            ->addColumn('subtotal_label', fn (Sale $sale): string => $this->money($sale->subtotal))
            ->addColumn('discount_total_label', fn (Sale $sale): string => $this->money($sale->discount_total))
            ->addColumn('tax_total_label', fn (Sale $sale): string => $this->money($sale->tax_total))
            ->addColumn('grand_total_label', fn (Sale $sale): string => $this->money($sale->grand_total))
            ->toJson();
    }

    public function lowStocksDatatable(Request $request, ReportService $reportService): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');
        $reportService->markGenerated('reports.low-stocks', $request->user());

        return DataTables::eloquent($reportService->lowStocksQuery($request->string('branch_id')->toString(), $this->stockFilters($request)))
            ->addColumn('branch_name', fn (MedicineStock $stock): string => $stock->branch?->name ?? '-')
            ->addColumn('medicine_name', fn (MedicineStock $stock): string => $stock->medicine?->name ?? '-')
            ->addColumn('product_type_label', fn (MedicineStock $stock): string => $stock->medicine?->product_type?->label() ?? ProductType::Medicine->label())
            ->addColumn('brand', fn (MedicineStock $stock): string => $stock->medicine?->brand ?: '-')
            ->addColumn('manufacturer_name', fn (MedicineStock $stock): string => $stock->medicine?->manufacturer?->name ?? '-')
            ->addColumn('unit_symbol', fn (MedicineStock $stock): string => $stock->medicine?->unit?->symbol ?? '')
            ->addColumn('minimum_stock', fn (MedicineStock $stock): string => (string) ($stock->medicine?->minimum_stock ?? 0))
            ->addColumn('expired_at_label', fn (MedicineStock $stock): string => date_id($stock->expired_at))
            ->toJson();
    }

    public function nearExpiryDatatable(Request $request, ReportService $reportService): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');
        $reportService->markGenerated('reports.near-expiry', $request->user());

        return DataTables::eloquent($reportService->nearExpiryQuery($request->string('branch_id')->toString(), $this->stockFilters($request)))
            ->addColumn('branch_name', fn (MedicineStock $stock): string => $stock->branch?->name ?? '-')
            ->addColumn('medicine_name', fn (MedicineStock $stock): string => $stock->medicine?->name ?? '-')
            ->addColumn('product_type_label', fn (MedicineStock $stock): string => $stock->medicine?->product_type?->label() ?? ProductType::Medicine->label())
            ->addColumn('brand', fn (MedicineStock $stock): string => $stock->medicine?->brand ?: '-')
            ->addColumn('manufacturer_name', fn (MedicineStock $stock): string => $stock->medicine?->manufacturer?->name ?? '-')
            ->addColumn('unit_symbol', fn (MedicineStock $stock): string => $stock->medicine?->unit?->symbol ?? '')
            ->addColumn('expired_at_label', fn (MedicineStock $stock): string => date_id($stock->expired_at))
            ->toJson();
    }

    public function exportSales(Request $request, ReportService $reportService): StreamedResponse
    {
        Gate::authorize('permission', 'reports.export');
        $reportService->recordExport('reports.sales', 'csv', $request->user(), $request->only(['date_from', 'date_to', 'branch_id', 'customer_type_id']));

        $query = $reportService->salesQuery(
            $request->string('date_from')->toString(),
            $request->string('date_to')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('customer_type_id')->toString()
        );

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['No Penjualan', 'Tanggal', 'Cabang', 'Pasien', 'Customer Type', 'Kasir', 'Subtotal', 'Diskon', 'Pajak', 'Total']);

            foreach ($query->cursor() as $sale) {
                fputcsv($output, [
                    $sale->sale_number,
                    $this->dateTimeValue($sale->sale_date),
                    $sale->branch?->name,
                    $sale->patient?->name,
                    $sale->customerType?->name ?? 'Umum',
                    $sale->cashier?->name,
                    $sale->subtotal,
                    $sale->discount_total,
                    $sale->tax_total,
                    $sale->grand_total,
                ]);
            }

            fclose($output);
        }, 'laporan-penjualan-'.now()->format('YmdHis').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function registryDatatable(Request $request, ReportService $reportService): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');
        $filters = $request->only(['category', 'source_module']);
        $filters['search'] = $request->input('search.value', $request->input('search'));

        return DataTables::eloquent($reportService->registryQuery($filters))
            ->addColumn('filters_label', fn (ReportRegistry $registry): string => collect($registry->available_filters ?? [])->implode(', ') ?: '-')
            ->addColumn('export_formats_label', fn (ReportRegistry $registry): string => collect($registry->export_formats ?? [])->map(fn (string $format): string => strtoupper($format))->implode(', ') ?: '-')
            ->addColumn('last_generated_at_label', fn (ReportRegistry $registry): string => $this->dateTimeValue($registry->last_generated_at))
            ->addColumn('last_exported_at_label', fn (ReportRegistry $registry): string => $this->dateTimeValue($registry->last_exported_at))
            ->addColumn('generated_by_name', fn (ReportRegistry $registry): string => $registry->generator?->name ?? '-')
            ->addColumn('last_exported_by_name', fn (ReportRegistry $registry): string => $registry->lastExporter?->name ?? '-')
            ->toJson();
    }

    private function money(mixed $value): string
    {
        return currency($value);
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }

    /**
     * @return array<string, string>
     */
    private function stockFilters(Request $request): array
    {
        return collect($request->only([
            'medicine_id',
            'product_type',
            'category_id',
            'brand',
            'manufacturer_id',
            'unit_id',
            'batch_number',
            'expired_from',
            'expired_to',
        ]))
            ->map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '')
            ->filter(fn (string $value): bool => $value !== '')
            ->all();
    }
}
