<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicineStatus;
use App\Enums\ProductType;
use App\Enums\ReturnOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CustomerType;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineManufacturer;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\Patient;
use App\Models\ReportRegistry;
use App\Models\ReturnOrderItem;
use App\Models\ReturnReason;
use App\Models\Sale;
use App\Models\User;
use App\Services\Master\ImportExportService;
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
            'branches' => Branch::query()->accessibleTo(request()->user())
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
            'cashiers' => User::query()->accessibleTo(request()->user())
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'pharmacists' => User::query()->accessibleTo(request()->user())
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'patients' => Patient::query()
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'patient_number', 'name']),
            'returnReasons' => ReturnReason::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['code', 'name']),
            'returnStatuses' => [
                ReturnOrderStatus::Draft,
                ReturnOrderStatus::Submitted,
                ReturnOrderStatus::WaitingApproval,
                ReturnOrderStatus::WaitingPharmacistApproval,
                ReturnOrderStatus::WaitingOwnerApproval,
                ReturnOrderStatus::Pending,
                ReturnOrderStatus::Approved,
                ReturnOrderStatus::Completed,
                ReturnOrderStatus::Rejected,
                ReturnOrderStatus::Cancelled,
            ],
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

    public function customerReturnSummary(Request $request, ReportService $reportService): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');

        return response()->json([
            'data' => $reportService->customerReturnReport($this->customerReturnFilters($request), $request->user()),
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
            $request->string('customer_type_id')->toString(),
            $request->string('medicine_id')->toString()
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
            ->addColumn('customer_return_total', fn (Sale $sale): float => round((float) ($sale->customer_return_total ?? 0), 2))
            ->addColumn('customer_return_total_label', fn (Sale $sale): string => $this->money($sale->customer_return_total ?? 0))
            ->addColumn('net_total_label', fn (Sale $sale): string => $this->money(round((float) $sale->grand_total - (float) ($sale->customer_return_total ?? 0), 2)))
            ->toJson();
    }

    public function customerReturnsDatatable(Request $request, ReportService $reportService): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');
        $reportService->markGenerated('reports.customer-returns', $request->user());

        return DataTables::eloquent($reportService->customerReturnItemsQuery($this->customerReturnFilters($request)))
            ->addColumn('return_number', fn (ReturnOrderItem $item): string => $item->returnOrder?->return_number ?? '-')
            ->addColumn('return_date_label', fn (ReturnOrderItem $item): string => date_id($item->returnOrder?->return_date))
            ->addColumn('branch_name', fn (ReturnOrderItem $item): string => $item->returnOrder?->branch?->name ?? '-')
            ->addColumn('sale_number', fn (ReturnOrderItem $item): string => $item->returnOrder?->sale?->sale_number ?? '-')
            ->addColumn('exchange_sale_number', fn (ReturnOrderItem $item): string => $item->returnOrder?->exchangeSale?->sale_number ?? '-')
            ->addColumn('customer_name', fn (ReturnOrderItem $item): string => $item->returnOrder?->patient?->name ?? 'Umum')
            ->addColumn('cashier_name', fn (ReturnOrderItem $item): string => $item->returnOrder?->sale?->cashier?->name ?? '-')
            ->addColumn('pharmacist_name', fn (ReturnOrderItem $item): string => $item->returnOrder?->pharmacistApprover?->name ?? '-')
            ->addColumn('medicine_name', fn (ReturnOrderItem $item): string => $item->medicine?->name ?? '-')
            ->addColumn('quantity_label', fn (ReturnOrderItem $item): string => number($item->quantity, 2).' '.($item->unit?->symbol ?? $item->medicine?->unit?->symbol ?? 'Unit'))
            ->addColumn('batch_number', fn (ReturnOrderItem $item): string => $item->stock?->batch_number ?? '-')
            ->addColumn('expired_at_label', fn (ReturnOrderItem $item): string => date_id($item->stock?->expired_at))
            ->addColumn('reason_label', fn (ReturnOrderItem $item): string => $item->reason ?: $item->reason_code ?: '-')
            ->addColumn('line_total_label', fn (ReturnOrderItem $item): string => $this->money($item->line_total))
            ->addColumn('return_amount_label', fn (ReturnOrderItem $item): string => $this->money($item->returnOrder?->return_amount ?? 0))
            ->addColumn('exchange_amount_label', fn (ReturnOrderItem $item): string => $this->money($item->returnOrder?->exchange_amount ?? 0))
            ->addColumn('difference_amount_label', fn (ReturnOrderItem $item): string => $this->money($item->returnOrder?->difference_amount ?? 0))
            ->addColumn('settlement_status_label', fn (ReturnOrderItem $item): string => $this->settlementStatusLabel($item->returnOrder?->settlement_status))
            ->addColumn('status_label', fn (ReturnOrderItem $item): string => $item->returnOrder?->status?->label() ?? '-')
            ->addColumn('inspection_status_label', fn (ReturnOrderItem $item): string => $this->inspectionStatusLabel($item->returnOrder?->inspection_status))
            ->addColumn('document_status_label', fn (ReturnOrderItem $item): string => $this->documentStatusLabel($item->returnOrder))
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
        $reportService->recordExport('reports.sales', 'csv', $request->user(), $request->only(['date_from', 'date_to', 'branch_id', 'customer_type_id', 'medicine_id']));

        $query = $reportService->salesQuery(
            $request->string('date_from')->toString(),
            $request->string('date_to')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('customer_type_id')->toString(),
            $request->string('medicine_id')->toString()
        );

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['No Penjualan', 'Tanggal', 'Cabang', 'Pasien', 'Customer Type', 'Kasir', 'Subtotal', 'Diskon', 'Pajak', 'Total Bruto', 'Customer Return', 'Net Total']);

            foreach ($query->cursor() as $sale) {
                $customerReturnTotal = round((float) ($sale->customer_return_total ?? 0), 2);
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
                    $customerReturnTotal,
                    round((float) $sale->grand_total - $customerReturnTotal, 2),
                ]);
            }

            fclose($output);
        }, 'laporan-penjualan-'.now()->format('YmdHis').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportCustomerReturns(Request $request, ReportService $reportService): StreamedResponse
    {
        Gate::authorize('permission', 'reports.export');
        $filters = $this->customerReturnFilters($request);
        $reportService->recordExport('reports.customer-returns', 'csv', $request->user(), $filters);
        $query = $reportService->customerReturnItemsQuery($filters);

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['No Return', 'Tanggal', 'Cabang', 'Invoice', 'Exchange Sale', 'Customer', 'Kasir', 'Produk', 'Batch', 'Expired', 'Qty', 'Reason', 'Line Return', 'Total Return', 'Exchange Total', 'Difference', 'Settlement', 'Status', 'Inspection']);

            foreach ($query->cursor() as $item) {
                $returnOrder = $item->returnOrder;
                fputcsv($output, [
                    $returnOrder?->return_number,
                    date_id($returnOrder?->return_date),
                    $returnOrder?->branch?->name,
                    $returnOrder?->sale?->sale_number,
                    $returnOrder?->exchangeSale?->sale_number,
                    $returnOrder?->patient?->name ?? 'Umum',
                    $returnOrder?->sale?->cashier?->name,
                    $item->medicine?->name,
                    $item->stock?->batch_number,
                    date_id($item->stock?->expired_at),
                    number($item->quantity, 2),
                    $item->reason ?: $item->reason_code,
                    $item->line_total,
                    $returnOrder?->return_amount,
                    $returnOrder?->exchange_amount,
                    $returnOrder?->difference_amount,
                    $this->settlementStatusLabel($returnOrder?->settlement_status),
                    $returnOrder?->status?->label(),
                    $this->inspectionStatusLabel($returnOrder?->inspection_status),
                ]);
            }

            fclose($output);
        }, 'laporan-customer-return-'.now()->format('YmdHis').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportCustomerReturnsFormat(Request $request, string $format, ReportService $reportService, ImportExportService $importExportService)
    {
        Gate::authorize('permission', 'reports.export');
        abort_unless(in_array($format, ['csv', 'excel', 'pdf'], true), 404);

        $filters = $this->customerReturnFilters($request);
        $reportService->recordExport('reports.customer-returns', $format, $request->user(), $filters);
        $reportService->recordExport('reports.customer-returns.aging', $format, $request->user(), $filters);
        $export = $reportService->customerReturnExportRows($filters);
        $filename = $export['filename'].'-'.now()->format('YmdHis');

        if ($format === 'csv') {
            return response($importExportService->csv($export['headers'], $export['rows']), 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
            ]);
        }

        if ($format === 'excel') {
            return response($importExportService->excelHtml($export['headers'], $export['rows'], [
                'title' => 'Laporan Retur Pelanggan',
                'filters' => $filters,
            ]), 200, [
                'Content-Type' => ImportExportService::EXCEL_MIME_TYPE,
                'Content-Disposition' => "attachment; filename=\"{$filename}.".ImportExportService::EXCEL_EXTENSION.'"',
            ]);
        }

        return response($importExportService->pdf($export['headers'], $export['rows'], [
            'title' => 'Laporan Retur Pelanggan',
            'filters' => $filters,
        ]), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}.pdf\"",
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

    /**
     * @return array<string, string>
     */
    private function customerReturnFilters(Request $request): array
    {
        return collect($request->only([
            'date_from',
            'date_to',
            'branch_id',
            'customer_type_id',
            'patient_id',
            'cashier_id',
            'pharmacist_id',
            'medicine_id',
            'return_status',
            'reason',
        ]))
            ->map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '')
            ->filter(fn (string $value): bool => $value !== '')
            ->all();
    }

    private function settlementStatusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => 'Menunggu Perhitungan',
            'balanced' => 'Seimbang',
            'additional_payment_required' => 'Pembayaran Tambahan Tercatat',
            'refund_difference' => 'Selisih Refund Tercatat (Belum Dibayar)',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => '-',
        };
    }

    private function inspectionStatusLabel(?string $status): string
    {
        return match ($status) {
            'waiting_inspection' => 'Menunggu Pemeriksaan',
            'inspection_in_progress' => 'Pemeriksaan Berlangsung',
            'inspection_completed' => 'Pemeriksaan Selesai',
            default => '-',
        };
    }

    private function documentStatusLabel(mixed $returnOrder): string
    {
        if ($returnOrder === null) {
            return '-';
        }

        $customerNote = filled($returnOrder->customer_return_note_number ?? null);
        $settlementNote = filled($returnOrder->exchange_settlement_note_number ?? null);

        return match (true) {
            $customerNote && $settlementNote => 'Dokumen Final Tersedia',
            $customerNote => 'Nota Customer Return Tersedia',
            $settlementNote => 'Nota Settlement Exchange Tersedia',
            default => 'Dokumen Belum Tersedia',
        };
    }
}
