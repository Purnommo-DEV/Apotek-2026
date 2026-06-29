<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\MedicineStock;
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
    public function index(): View
    {
        Gate::authorize('permission', 'reports.view');

        return view('master.reports.index', [
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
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
                $request->string('branch_id')->toString()
            ),
        ]);
    }

    public function salesDatatable(Request $request, ReportService $reportService): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');

        return DataTables::eloquent($reportService->salesQuery(
            $request->string('date_from')->toString(),
            $request->string('date_to')->toString(),
            $request->string('branch_id')->toString()
        ))
            ->addColumn('sale_date_label', fn (Sale $sale): string => $this->dateTimeValue($sale->sale_date))
            ->addColumn('branch_name', fn (Sale $sale): string => $sale->branch?->name ?? '-')
            ->addColumn('patient_name', fn (Sale $sale): string => $sale->patient?->name ?? '-')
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

        return DataTables::eloquent($reportService->lowStocksQuery($request->string('branch_id')->toString()))
            ->addColumn('branch_name', fn (MedicineStock $stock): string => $stock->branch?->name ?? '-')
            ->addColumn('medicine_name', fn (MedicineStock $stock): string => $stock->medicine?->name ?? '-')
            ->addColumn('unit_symbol', fn (MedicineStock $stock): string => $stock->medicine?->unit?->symbol ?? '')
            ->addColumn('minimum_stock', fn (MedicineStock $stock): string => (string) ($stock->medicine?->minimum_stock ?? 0))
            ->addColumn('expired_at_label', fn (MedicineStock $stock): string => $stock->expired_at?->format('d/m/Y') ?? '-')
            ->toJson();
    }

    public function nearExpiryDatatable(Request $request, ReportService $reportService): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');

        return DataTables::eloquent($reportService->nearExpiryQuery($request->string('branch_id')->toString()))
            ->addColumn('branch_name', fn (MedicineStock $stock): string => $stock->branch?->name ?? '-')
            ->addColumn('medicine_name', fn (MedicineStock $stock): string => $stock->medicine?->name ?? '-')
            ->addColumn('unit_symbol', fn (MedicineStock $stock): string => $stock->medicine?->unit?->symbol ?? '')
            ->addColumn('expired_at_label', fn (MedicineStock $stock): string => $stock->expired_at?->format('d/m/Y') ?? '-')
            ->toJson();
    }

    public function exportSales(Request $request, ReportService $reportService): StreamedResponse
    {
        Gate::authorize('permission', 'reports.export');

        $query = $reportService->salesQuery(
            $request->string('date_from')->toString(),
            $request->string('date_to')->toString(),
            $request->string('branch_id')->toString()
        );

        return response()->streamDownload(function () use ($query): void {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['No Penjualan', 'Tanggal', 'Cabang', 'Pasien', 'Kasir', 'Subtotal', 'Diskon', 'Pajak', 'Total']);

            foreach ($query->cursor() as $sale) {
                fputcsv($output, [
                    $sale->sale_number,
                    $this->dateTimeValue($sale->sale_date),
                    $sale->branch?->name,
                    $sale->patient?->name,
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

    private function money(mixed $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }
}
