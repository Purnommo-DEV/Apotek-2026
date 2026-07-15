<?php

namespace App\Http\Controllers\Master;

use App\Enums\CreditNoteLedgerType;
use App\Enums\CreditNoteStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\ReturnReason;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Services\Master\AnalyticsService;
use App\Services\Master\AuditTrailService;
use App\Services\Master\CreditNoteService;
use App\Services\Master\ImportExportService;
use App\Services\Master\PurchaseService;
use App\Services\Master\ReportService;
use App\Services\Master\ReturnOrderService;
use App\Services\Master\SupplierDebtService;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierAccountStatementController extends Controller
{
    private const REPORT_KEY = 'supplier-account-statements.report';

    public function __construct(
        private readonly PurchaseService $purchaseService,
        private readonly SupplierDebtService $supplierDebtService,
        private readonly CreditNoteService $creditNoteService,
        private readonly ReturnOrderService $returnOrderService,
        private readonly AnalyticsService $analyticsService,
        private readonly ReportService $reportService,
        private readonly AuditTrailService $auditTrailService,
        private readonly ImportExportService $importExportService
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('permission', 'reports.view');

        $suppliers = Supplier::query()
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'pic_name', 'phone', 'email', 'status']);

        return view('master.supplier-account-statements.index', [
            'suppliers' => $suppliers,
            'selectedSupplierId' => $suppliers->firstWhere('id', $request->integer('supplier_id'))?->id
                ?? $suppliers->first()?->id,
            'dateFrom' => now()->startOfMonth()->toDateString(),
            'dateTo' => now()->toDateString(),
        ]);
    }

    public function supplier360(Request $request, Supplier $supplier): View
    {
        Gate::authorize('view', $supplier);
        $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        $statement = $this->statementFor($supplier, $request, 50);
        $supplier360 = array_merge($statement, $this->supplier360Performance($supplier, $request, $statement));

        $this->auditTrailService->record(
            'supplier-360.viewed',
            'viewed',
            $request->user()?->id,
            'suppliers',
            $supplier,
            null,
            [
                'supplier_id' => $supplier->id,
                'period' => $supplier360['period'],
                'read_only' => true,
            ],
            'Supplier 360 viewed for '.$supplier->code.'.'
        );

        return view('master.suppliers.360', [
            'supplier360' => $supplier360,
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        Gate::authorize('permission', 'reports.view');
        $supplier = $this->supplierFromRequest($request);
        $this->reportService->markGenerated(self::REPORT_KEY, $request->user());

        return response()->json([
            'data' => $this->statementFor($supplier, $request),
        ]);
    }

    public function preview(Request $request): View
    {
        Gate::authorize('permission', 'reports.view');
        $supplier = $this->supplierFromRequest($request);
        $statement = $this->statementFor($supplier, $request, 500);
        $this->reportService->markGenerated(self::REPORT_KEY, $request->user());
        $this->auditStatement($request, $supplier, 'previewed', $statement);

        return view('master.supplier-account-statements.print', [
            'statement' => $statement,
            'autoPrint' => false,
        ]);
    }

    public function print(Request $request): View
    {
        Gate::authorize('permission', 'reports.view');
        $supplier = $this->supplierFromRequest($request);
        $statement = $this->statementFor($supplier, $request, 500);
        $this->reportService->markGenerated(self::REPORT_KEY, $request->user());
        $this->auditStatement($request, $supplier, 'printed', $statement);

        return view('master.supplier-account-statements.print', [
            'statement' => $statement,
            'autoPrint' => true,
        ]);
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        Gate::authorize('permission', 'reports.export');
        $supplier = $this->supplierFromRequest($request);
        $statement = $this->statementFor($supplier, $request, 1000);
        $export = $this->supplierStatementExportRows($statement);
        $contents = $this->importExportService->excelHtml($export['headers'], $export['rows'], [
            'title' => 'Supplier Account Statement - '.$supplier->name,
            'filters' => $this->filters($request),
            'orientation' => 'landscape',
        ]);

        $this->reportService->recordExport(self::REPORT_KEY, 'excel', $request->user(), $this->filters($request));

        return response()->streamDownload(function () use ($contents): void {
            echo $contents;
        }, 'supplier-account-statement-'.$supplier->code.'-'.now()->format('YmdHis').'.'.ImportExportService::EXCEL_EXTENSION, [
            'Content-Type' => ImportExportService::EXCEL_MIME_TYPE,
        ]);
    }

    public function exportPdf(Request $request)
    {
        Gate::authorize('permission', 'reports.export');
        $supplier = $this->supplierFromRequest($request);
        $statement = $this->statementFor($supplier, $request, 500);
        $export = $this->supplierStatementExportRows($statement);
        $contents = $this->importExportService->pdf($export['headers'], $export['rows'], [
            'title' => 'Supplier Account Statement - '.$supplier->name,
            'filters' => $this->filters($request),
            'orientation' => 'landscape',
        ]);

        $this->reportService->recordExport(self::REPORT_KEY, 'pdf', $request->user(), $this->filters($request));

        return response($contents, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="supplier-account-statement-'.$supplier->code.'.pdf"',
        ]);
    }

    /**
     * @param  array<string, mixed>  $statement
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>}
     */
    private function supplierStatementExportRows(array $statement): array
    {
        $rows = [
            ['Informasi', 'Supplier', $statement['supplier']['name'], $statement['supplier']['code'], null, null, null],
            ['Informasi', 'Periode', $statement['period']['label'], null, null, null, null],
        ];

        foreach ([
            'Financial Summary' => $statement['financial_summary'],
            'Purchase Summary' => $statement['purchase_summary'],
            'Supplier Return Summary' => $statement['return_summary'],
            'Credit Note Summary' => $statement['credit_note_summary'],
        ] as $section => $metrics) {
            foreach ($metrics as $metric) {
                $rows[] = [$section, $metric['label'], $metric['value'], $metric['hint'], null, null, null];
            }
        }

        foreach ($statement['aging'] as $aging) {
            $rows[] = [
                'Aging Supplier Debt',
                $aging['label'],
                number((int) $aging['count']).' invoice',
                null,
                null,
                null,
                $aging['amount'],
            ];
        }

        foreach ($statement['credit_note_ledger'] as $ledger) {
            $rows[] = [
                'Credit Note Ledger',
                $ledger['entry_date'],
                $ledger['document'],
                trim($ledger['entry_type'].' - '.$ledger['notes'], ' -'),
                $ledger['debit_amount'],
                $ledger['credit_amount'],
                $ledger['running_balance'],
            ];
        }

        return [
            'headers' => ['Bagian', 'Tanggal / Label', 'Dokumen / Nilai', 'Keterangan', 'Debit Amount', 'Credit Amount', 'Balance Amount'],
            'rows' => $rows,
        ];
    }

    private function supplierFromRequest(Request $request): Supplier
    {
        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

        return Supplier::query()->findOrFail($validated['supplier_id']);
    }

    /**
     * @return array<string, mixed>
     */
    private function statementFor(Supplier $supplier, Request $request, int $ledgerLimit = 200): array
    {
        [$from, $to] = $this->period($request);

        $currentDebtQuery = $this->supplierDebtService
            ->query(null, (string) $supplier->id, null)
            ->where('remaining_amount', '>', 0);
        $currentDebtRows = (clone $currentDebtQuery)->get();
        $outstandingDebt = round((float) (clone $currentDebtQuery)->sum('remaining_amount'), 2);
        $outstandingInvoiceCount = (clone $currentDebtQuery)->count();

        $creditSummary = $this->creditNoteService->supplierCreditSummary((int) $supplier->id);
        $availableCredit = round((float) ($creditSummary['balance'] ?? 0), 2);
        $netPayable = round($outstandingDebt - $availableCredit, 2);

        $purchaseQuery = $this->dateFiltered(
            $this->purchaseService
                ->query(null, null, (string) $supplier->id)
                ->whereIn('status', PurchaseStatus::receivedValues()),
            'purchase_date',
            $from,
            $to
        );
        $purchaseCount = (clone $purchaseQuery)->count();
        $purchaseValue = round((float) (clone $purchaseQuery)->sum('grand_total'), 2);

        $returnQuery = $this->dateFiltered(
            $this->returnOrderService
                ->query(ReturnOrderType::Purchase->value, null, null)
                ->where('supplier_id', $supplier->id),
            'return_date',
            $from,
            $to
        );
        $returnCount = (clone $returnQuery)->count();
        $returnValue = round((float) (clone $returnQuery)->sum('subtotal'), 2);
        $openReturnStatuses = collect(ReturnOrderStatus::cases())
            ->filter(fn (ReturnOrderStatus $status): bool => $status->isOpenReturnable())
            ->map(fn (ReturnOrderStatus $status): string => $status->value)
            ->all();

        $creditNoteQuery = $this->dateFiltered(
            $this->creditNoteService
                ->query(['supplier_id' => (string) $supplier->id])
                ->where('status', '!=', CreditNoteStatus::Cancelled->value),
            'issued_date',
            $from,
            $to
        );
        $totalCreditNote = round((float) (clone $creditNoteQuery)->sum('initial_amount'), 2);
        $creditNoteCount = (clone $creditNoteQuery)->count();

        $ledgerQuery = $this->creditNoteService->ledgerQuery([
            'supplier_id' => (string) $supplier->id,
            'date_from' => $from?->toDateString(),
            'date_to' => $to?->toDateString(),
        ]);
        $ledgerRows = (clone $ledgerQuery)->limit($ledgerLimit)->get();

        $analytics = $this->analyticsService->summary($from?->toDateString(), $to?->toDateString(), null);

        return [
            'supplier' => $this->supplierPayload($supplier),
            'period' => $this->periodPayload($from, $to),
            'financial_summary' => [
                $this->metric('Outstanding Supplier Debt', $outstandingDebt, currency($outstandingDebt), 'Jumlah hutang supplier yang masih terbuka.'),
                $this->metric('Available Credit Note', $availableCredit, currency($availableCredit), 'Saldo credit note supplier yang dapat digunakan.'),
                $this->metric('Net Payable', $netPayable, currency($netPayable), 'Outstanding debt dikurangi available credit note.'),
                $this->metric('Outstanding Invoice Count', $outstandingInvoiceCount, number($outstandingInvoiceCount), 'Jumlah invoice hutang yang belum lunas.'),
            ],
            'purchase_summary' => [
                $this->metric('Total Purchase', $purchaseCount, number($purchaseCount), 'Jumlah pembelian diterima pada periode.'),
                $this->metric('Purchase Value', $purchaseValue, currency($purchaseValue), 'Nilai pembelian diterima pada periode.'),
                $this->metric('Last Purchase Date', $this->lastPurchaseDate($supplier), $this->dateValue($this->lastPurchaseDate($supplier)), 'Tanggal pembelian terakhir.'),
                $this->metric('Last Payment Date', $this->lastSupplierPaymentDate($supplier), $this->dateValue($this->lastSupplierPaymentDate($supplier)), 'Tanggal pembayaran hutang supplier terakhir.'),
            ],
            'return_summary' => [
                $this->metric('Return Count', $returnCount, number($returnCount), 'Jumlah retur supplier pada periode.'),
                $this->metric('Return Value', $returnValue, currency($returnValue), 'Nilai retur supplier pada periode.'),
                $this->metric('Open Return', (clone $returnQuery)->whereIn('status', $openReturnStatuses)->count(), number((clone $returnQuery)->whereIn('status', $openReturnStatuses)->count()), 'Retur supplier yang belum selesai.'),
                $this->metric('Completed Return', (clone $returnQuery)->where('status', ReturnOrderStatus::Completed->value)->count(), number((clone $returnQuery)->where('status', ReturnOrderStatus::Completed->value)->count()), 'Retur supplier selesai.'),
            ],
            'credit_note_summary' => [
                $this->metric('Total Credit Note', $totalCreditNote, currency($totalCreditNote), $creditNoteCount.' dokumen credit note.'),
                $this->metric('Available', $availableCredit, currency($availableCredit), 'Credit note aktif dan belum expired.'),
                $this->metric('Used', $this->creditLedgerDebit($supplier, CreditNoteLedgerType::Usage, $from, $to), currency($this->creditLedgerDebit($supplier, CreditNoteLedgerType::Usage, $from, $to)), 'Credit note yang sudah digunakan.'),
                $this->metric('Expired', $this->creditLedgerDebit($supplier, CreditNoteLedgerType::Expired, $from, $to), currency($this->creditLedgerDebit($supplier, CreditNoteLedgerType::Expired, $from, $to)), 'Credit note yang expired.'),
            ],
            'aging' => $this->aging($currentDebtRows),
            'credit_note_ledger' => $this->ledgerPayload($ledgerRows),
            'timeline' => $this->timeline($supplier),
            'quick_actions' => $this->quickActions($request, $supplier),
            'analytics_context' => [
                'revenue_total' => $analytics['cards']['revenue_total'] ?? 0,
                'revenue_total_label' => currency($analytics['cards']['revenue_total'] ?? 0),
                'low_stock_count' => $analytics['cards']['low_stock_count'] ?? 0,
                'expired_stock_count' => $analytics['cards']['expired_stock_count'] ?? 0,
            ],
            'generated_at' => datetime_id(now()),
            'generated_by' => $request->user()?->name ?? '-',
        ];
    }

    /**
     * @param  array<string, mixed>  $statement
     * @return array<string, mixed>
     */
    private function supplier360Performance(Supplier $supplier, Request $request, array $statement): array
    {
        [$from, $to] = $this->period($request);
        $purchaseQuery = $this->dateFiltered(
            $this->purchaseService
                ->query(null, null, (string) $supplier->id)
                ->whereIn('status', PurchaseStatus::receivedValues()),
            'purchase_date',
            $from,
            $to
        );
        $allPurchaseQuery = $this->dateFiltered(
            $this->purchaseService
                ->query(null, null, (string) $supplier->id)
                ->where('status', '!=', PurchaseStatus::Cancelled->value),
            'purchase_date',
            $from,
            $to
        );
        $receiptQuery = $this->dateFiltered(
            GoodsReceipt::query()->where('supplier_id', $supplier->id),
            'receipt_date',
            $from,
            $to
        );
        $returnQuery = $this->dateFiltered(
            $this->returnOrderService
                ->query(ReturnOrderType::Purchase->value, null, null)
                ->where('supplier_id', $supplier->id),
            'return_date',
            $from,
            $to
        );
        $creditQuery = $this->dateFiltered(
            $this->creditNoteService
                ->query(['supplier_id' => (string) $supplier->id])
                ->where('status', '!=', CreditNoteStatus::Cancelled->value),
            'issued_date',
            $from,
            $to
        );
        $debtQuery = $this->dateFiltered(
            $this->supplierDebtService->query(null, (string) $supplier->id, null),
            'invoice_date',
            $from,
            $to
        );
        $paymentQuery = $this->dateFiltered(
            SupplierDebtPayment::query()
                ->whereHas('debt', fn (Builder $query): Builder => $query->where('supplier_id', $supplier->id)),
            'payment_date',
            $from,
            $to
        );

        $purchaseCount = (clone $purchaseQuery)->count();
        $purchaseValue = round((float) (clone $purchaseQuery)->sum('grand_total'), 2);
        $returnCount = (clone $returnQuery)->count();
        $returnValue = round((float) (clone $returnQuery)->sum('subtotal'), 2);
        $returnRate = $purchaseValue > 0 ? round(($returnValue / $purchaseValue) * 100, 2) : 0.0;
        $availableCredit = (float) $this->metricRaw($statement['financial_summary'], 'Available Credit Note');
        $outstandingDebt = (float) $this->metricRaw($statement['financial_summary'], 'Outstanding Supplier Debt');
        $netPayable = (float) $this->metricRaw($statement['financial_summary'], 'Net Payable');
        $leadTime = $this->leadTimeAnalysis(clone $receiptQuery);
        $delivery = $this->deliveryPerformance(clone $receiptQuery);
        $creditSummary = $this->supplier360CreditSummary($supplier, clone $creditQuery, clone $returnQuery, $from, $to, $availableCredit);
        $debtSummary = $this->supplier360DebtSummary(clone $debtQuery, $availableCredit);
        $globalAverageLeadTime = $this->globalAverageLeadTime($from, $to);

        $context = [
            'purchase_value' => $purchaseValue,
            'return_rate' => $returnRate,
            'available_credit' => $availableCredit,
            'outstanding_debt' => $outstandingDebt,
            'net_payable' => $netPayable,
            'lead_time_average' => $leadTime['average_days'],
            'global_lead_time_average' => $globalAverageLeadTime,
            'delivery_accuracy' => $delivery['accuracy'],
            'over_delivery_count' => $delivery['over_delivery'],
        ];

        return [
            'overview' => [
                $this->metric('Total Purchase', $purchaseValue, currency($purchaseValue), $purchaseCount.' purchase diterima.'),
                $this->metric('Jumlah Purchase', $purchaseCount, number($purchaseCount), 'Purchase berstatus received/fully received/closed.'),
                $this->metric('Outstanding Hutang', $outstandingDebt, currency($outstandingDebt), 'Saldo hutang supplier yang masih terbuka.'),
                $this->metric('Saldo Credit Note', $availableCredit, currency($availableCredit), 'Credit Note aktif yang masih dapat digunakan.'),
                $this->metric('Net Payable', $netPayable, currency($netPayable), 'Outstanding hutang dikurangi saldo Credit Note.'),
                $this->metric('Return Rate', $returnRate, number($returnRate, 2).'%', 'Nilai retur dibanding nilai purchase diterima.'),
                $this->metric('Lead Time', $leadTime['average_days'], $leadTime['average_label'], 'Rata-rata Purchase ke Goods Receive.'),
                $this->metric('Delivery Accuracy', $delivery['accuracy'], $delivery['accuracy_label'], 'Persentase receive tanpa over/under delivery.'),
            ],
            'transaction_summary' => [
                $this->transactionMetric('Purchase', $purchaseCount, $purchaseValue, 'purchase'),
                $this->transactionMetric('Goods Receive', (clone $receiptQuery)->count(), (float) (clone $receiptQuery)->sum('total_received_qty'), 'quantity'),
                $this->transactionMetric('Supplier Return', $returnCount, $returnValue, 'return'),
                $this->transactionMetric('Credit Note', (clone $creditQuery)->count(), (float) (clone $creditQuery)->sum('initial_amount'), 'credit'),
                $this->transactionMetric('Supplier Debt', (clone $debtQuery)->count(), (float) (clone $debtQuery)->sum('amount'), 'debt'),
                $this->transactionMetric('Payment', (clone $paymentQuery)->count(), (float) (clone $paymentQuery)->sum('amount'), 'payment'),
            ],
            'activity_timeline' => $this->supplierActivityTimeline($supplier, $from, $to),
            'top_products' => $this->topPurchasedProducts($supplier, $from, $to),
            'return_analysis' => $this->supplierReturnAnalysis($supplier, $from, $to),
            'credit_360_summary' => $creditSummary,
            'debt_360_summary' => $debtSummary,
            'lead_time_analysis' => $leadTime,
            'delivery_performance' => $delivery,
            'document_summary' => $this->documentSummary(
                clone $allPurchaseQuery,
                clone $receiptQuery,
                clone $returnQuery,
                clone $creditQuery
            ),
            'business_insights' => $this->businessInsights($context),
            'recommendations' => $this->recommendations($context),
            'quick_reports' => $this->quickReports($request, $supplier),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $metrics
     */
    private function metricRaw(array $metrics, string $label): mixed
    {
        return collect($metrics)->firstWhere('label', $label)['raw'] ?? 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function transactionMetric(string $label, int $count, float $amount, string $type): array
    {
        $isQuantity = $type === 'quantity';

        return [
            'label' => $label,
            'count' => $count,
            'count_label' => number($count).' transaksi',
            'amount' => round($amount, 2),
            'amount_label' => $isQuantity ? number($amount, 2).' qty' : currency($amount),
            'type' => $type,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function leadTimeAnalysis(Builder $receiptQuery): array
    {
        $days = $receiptQuery
            ->with('purchaseOrder:id,purchase_date')
            ->get(['id', 'purchase_order_id', 'receipt_date'])
            ->map(function (GoodsReceipt $receipt): ?int {
                if ($receipt->purchaseOrder?->purchase_date === null || $receipt->receipt_date === null) {
                    return null;
                }

                return max($receipt->purchaseOrder->purchase_date->diffInDays($receipt->receipt_date), 0);
            })
            ->filter(fn (?int $value): bool => $value !== null)
            ->values();

        $average = $days->isEmpty() ? 0.0 : round((float) $days->average(), 1);
        $fastest = $days->isEmpty() ? 0 : (int) $days->min();
        $longest = $days->isEmpty() ? 0 : (int) $days->max();

        return [
            'sample_count' => $days->count(),
            'average_days' => $average,
            'average_label' => number($average, 1).' Hari',
            'fastest_days' => $fastest,
            'fastest_label' => number($fastest).' Hari',
            'longest_days' => $longest,
            'longest_label' => number($longest).' Hari',
        ];
    }

    private function globalAverageLeadTime(?CarbonImmutable $from, ?CarbonImmutable $to): float
    {
        $query = $this->dateFiltered(GoodsReceipt::query(), 'receipt_date', $from, $to);
        $values = $query
            ->with('purchaseOrder:id,purchase_date')
            ->limit(5000)
            ->get(['id', 'purchase_order_id', 'receipt_date'])
            ->map(fn (GoodsReceipt $receipt): ?int => $receipt->purchaseOrder?->purchase_date && $receipt->receipt_date
                ? max($receipt->purchaseOrder->purchase_date->diffInDays($receipt->receipt_date), 0)
                : null)
            ->filter(fn (?int $value): bool => $value !== null);

        return $values->isEmpty() ? 0.0 : round((float) $values->average(), 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function deliveryPerformance(Builder $receiptQuery): array
    {
        $counts = [
            'completed' => 0,
            'partial_receive' => 0,
            'over_delivery' => 0,
            'under_delivery' => 0,
        ];

        foreach ($receiptQuery->get() as $receipt) {
            $status = $this->receiptDeliveryStatus($receipt);
            if ($status === 'over_received') {
                $counts['over_delivery']++;
            } elseif ($status === 'partial_receive') {
                $counts['partial_receive']++;
                $counts['under_delivery']++;
            } else {
                $counts['completed']++;
            }
        }

        $total = array_sum([$counts['completed'], $counts['partial_receive'], $counts['over_delivery']]);
        $accuracy = $total > 0 ? round(($counts['completed'] / $total) * 100, 2) : 0.0;

        return array_merge($counts, [
            'total_delivery' => $total,
            'accuracy' => $accuracy,
            'accuracy_label' => number($accuracy, 2).'%',
        ]);
    }

    private function receiptDeliveryStatus(GoodsReceipt $receipt): string
    {
        $stored = (string) data_get($receipt->verification_checklist, 'delivery_exception_status', '');
        if ($stored !== '') {
            return $stored;
        }

        if ((float) $receipt->total_received_qty > (float) $receipt->total_ordered_qty) {
            return 'over_received';
        }

        return (float) $receipt->total_remaining_qty > 0 ? 'partial_receive' : 'completed';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function topPurchasedProducts(Supplier $supplier, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        return PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->join('medicines', 'medicines.id', '=', 'purchase_order_items.medicine_id')
            ->where('purchase_orders.supplier_id', $supplier->id)
            ->whereNull('purchase_orders.deleted_at')
            ->whereIn('purchase_orders.status', PurchaseStatus::receivedValues())
            ->when($from !== null, fn (Builder $query): Builder => $query->whereDate('purchase_orders.purchase_date', '>=', $from->toDateString()))
            ->when($to !== null, fn (Builder $query): Builder => $query->whereDate('purchase_orders.purchase_date', '<=', $to->toDateString()))
            ->selectRaw('medicines.id as medicine_id, medicines.name as product_name, COALESCE(SUM(purchase_order_items.quantity), 0) as total_quantity, COALESCE(SUM(purchase_order_items.line_total), 0) as total_value, COUNT(DISTINCT purchase_order_items.purchase_order_id) as frequency')
            ->groupBy('medicines.id', 'medicines.name')
            ->orderByDesc('total_quantity')
            ->limit(10)
            ->get()
            ->map(fn ($row): array => [
                'medicine_id' => (int) $row->medicine_id,
                'product_name' => $row->product_name,
                'quantity' => round((float) $row->total_quantity, 2),
                'quantity_label' => number($row->total_quantity, 2),
                'value' => round((float) $row->total_value, 2),
                'value_label' => currency($row->total_value),
                'frequency' => (int) $row->frequency,
                'frequency_label' => number($row->frequency).' purchase',
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function supplierReturnAnalysis(Supplier $supplier, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        $rows = ReturnOrderItem::query()
            ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
            ->where('return_orders.supplier_id', $supplier->id)
            ->where('return_orders.type', ReturnOrderType::Purchase->value)
            ->whereNull('return_orders.deleted_at')
            ->when($from !== null, fn (Builder $query): Builder => $query->whereDate('return_orders.return_date', '>=', $from->toDateString()))
            ->when($to !== null, fn (Builder $query): Builder => $query->whereDate('return_orders.return_date', '<=', $to->toDateString()))
            ->selectRaw('return_order_items.reason_code, COUNT(*) as total_count, COALESCE(SUM(return_order_items.line_total), 0) as total_value')
            ->groupBy('return_order_items.reason_code')
            ->get()
            ->keyBy(fn ($row): string => (string) ($row->reason_code ?: 'other'));
        $reasons = ReturnReason::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['code', 'name'])
            ->mapWithKeys(fn (ReturnReason $reason): array => [$reason->code => $reason->name]);

        foreach ($rows->keys() as $code) {
            if (! $reasons->has($code)) {
                $reasons->put($code, $code === 'other' ? 'Lainnya' : str($code)->replace('_', ' ')->title()->toString());
            }
        }

        $total = max((int) $rows->sum('total_count'), 0);

        return $reasons
            ->map(function (string $name, string $code) use ($rows, $total): array {
                $row = $rows->get($code);
                $count = (int) ($row?->total_count ?? 0);
                $value = round((float) ($row?->total_value ?? 0), 2);
                $percentage = $total > 0 ? round(($count / $total) * 100, 2) : 0.0;

                return [
                    'code' => $code,
                    'name' => $name,
                    'count' => $count,
                    'count_label' => number($count),
                    'percentage' => $percentage,
                    'percentage_label' => number($percentage, 2).'%',
                    'value' => $value,
                    'value_label' => currency($value),
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function supplier360CreditSummary(
        Supplier $supplier,
        Builder $creditQuery,
        Builder $returnQuery,
        ?CarbonImmutable $from,
        ?CarbonImmutable $to,
        float $availableCredit
    ): array {
        $total = round((float) (clone $creditQuery)->sum('initial_amount'), 2);
        $active = (clone $creditQuery)
            ->whereIn('status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value])
            ->count();
        $used = $this->creditLedgerDebit($supplier, CreditNoteLedgerType::Usage, $from, $to);
        $expired = $this->creditLedgerDebit($supplier, CreditNoteLedgerType::Expired, $from, $to);
        $expiredCount = (clone $creditQuery)->where('status', CreditNoteStatus::Expired->value)->count();
        $waiting = (clone $returnQuery)
            ->where('status', ReturnOrderStatus::WaitingCreditNote->value)
            ->doesntHave('creditNote')
            ->count();

        return [
            $this->metric('Total Credit Note', $total, currency($total), (clone $creditQuery)->count().' dokumen.'),
            $this->metric('Credit Note Aktif', $active, number($active), 'Status aktif atau terpakai sebagian.'),
            $this->metric('Credit Note Digunakan', $used, currency($used), 'Pemakaian Credit Note pada periode.'),
            $this->metric('Credit Note Menunggu', $waiting, number($waiting), 'Supplier Return berstatus Waiting Credit Note.'),
            $this->metric('Credit Note Expired', $expired, currency($expired), number($expiredCount).' dokumen expired.'),
            $this->metric('Remaining Credit', $availableCredit, currency($availableCredit), 'Saldo yang masih tersedia untuk digunakan.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function supplier360DebtSummary(Builder $debtQuery, float $availableCredit): array
    {
        $total = round((float) (clone $debtQuery)->sum('amount'), 2);
        $paid = round((float) (clone $debtQuery)->sum('paid_amount'), 2);
        $outstanding = round((float) (clone $debtQuery)->sum('remaining_amount'), 2);
        $netPayable = round($outstanding - $availableCredit, 2);

        return [
            $this->metric('Total Hutang', $total, currency($total), (clone $debtQuery)->count().' invoice hutang.'),
            $this->metric('Sudah Dibayar', $paid, currency($paid), 'Akumulasi pembayaran hutang supplier.'),
            $this->metric('Outstanding', $outstanding, currency($outstanding), 'Saldo hutang yang masih terbuka.'),
            $this->metric('Net Payable', $netPayable, currency($netPayable), 'Outstanding dikurangi remaining Credit Note.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function documentSummary(Builder $purchaseQuery, Builder $receiptQuery, Builder $returnQuery, Builder $creditQuery): array
    {
        $supplierInvoices = collect((clone $purchaseQuery)->whereNotNull('supplier_invoice_number')->pluck('supplier_invoice_number'))
            ->merge((clone $receiptQuery)->whereNotNull('supplier_invoice_number')->pluck('supplier_invoice_number'))
            ->filter()
            ->unique()
            ->count();

        return [
            $this->metric('Purchase Order', (clone $purchaseQuery)->count(), number((clone $purchaseQuery)->count()), 'Dokumen Purchase Order pada periode.'),
            $this->metric('Goods Receive', (clone $receiptQuery)->count(), number((clone $receiptQuery)->count()), 'Dokumen Goods Receive pada periode.'),
            $this->metric('Return Note', (clone $returnQuery)->whereNotNull('return_note_number')->count(), number((clone $returnQuery)->whereNotNull('return_note_number')->count()), 'Return Note resmi yang tersedia.'),
            $this->metric('Credit Note', (clone $creditQuery)->count(), number((clone $creditQuery)->count()), 'Dokumen Credit Note supplier.'),
            $this->metric('Supplier Invoice', $supplierInvoices, number($supplierInvoices), 'Nomor invoice supplier unik.'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function supplierActivityTimeline(Supplier $supplier, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        $items = collect();
        $purchases = $this->dateFiltered(
            $this->purchaseService->query(null, null, (string) $supplier->id)->where('status', '!=', PurchaseStatus::Cancelled->value),
            'purchase_date',
            $from,
            $to
        )->limit(8)->get();
        foreach ($purchases as $purchase) {
            $items->push($this->activityItem(
                'purchase',
                'Purchase',
                $purchase->purchase_number,
                $purchase->purchase_date,
                currency($purchase->grand_total),
                $purchase->status->label()
            ));
        }

        $receipts = $this->dateFiltered(
            GoodsReceipt::query()->where('supplier_id', $supplier->id)->latest('receipt_date')->latest('id'),
            'receipt_date',
            $from,
            $to
        )->limit(8)->get();
        foreach ($receipts as $receipt) {
            $items->push($this->activityItem(
                'goods_receive',
                'Goods Receive',
                $receipt->receipt_number,
                $receipt->receipt_date,
                number($receipt->total_received_qty, 2).' qty',
                $this->deliveryStatusLabel($this->receiptDeliveryStatus($receipt))
            ));
        }

        $returns = $this->dateFiltered(
            $this->returnOrderService
                ->query(ReturnOrderType::Purchase->value, null, null)
                ->where('supplier_id', $supplier->id),
            'return_date',
            $from,
            $to
        )->limit(8)->get();
        foreach ($returns as $returnOrder) {
            $items->push($this->activityItem(
                'supplier_return',
                'Supplier Return',
                $returnOrder->return_number,
                $returnOrder->return_date,
                currency($returnOrder->subtotal),
                $returnOrder->status->label()
            ));
        }

        $creditNotes = $this->dateFiltered(
            $this->creditNoteService->query(['supplier_id' => (string) $supplier->id]),
            'issued_date',
            $from,
            $to
        )->limit(8)->get();
        foreach ($creditNotes as $creditNote) {
            $items->push($this->activityItem(
                'credit_note',
                'Credit Note',
                $creditNote->credit_note_number,
                $creditNote->issued_date,
                currency($creditNote->initial_amount),
                $creditNote->status->label()
            ));
        }

        $debts = $this->dateFiltered(
            $this->supplierDebtService->query(null, (string) $supplier->id, null),
            'invoice_date',
            $from,
            $to
        )->limit(8)->get();
        foreach ($debts as $debt) {
            $items->push($this->activityItem(
                'supplier_debt',
                'Supplier Debt',
                $debt->invoice_number,
                $debt->invoice_date,
                currency($debt->amount),
                $debt->status->label()
            ));
        }

        $payments = $this->dateFiltered(
            $this->supplierDebtService
                ->paymentQuery()
                ->whereHas('debt', fn (Builder $query): Builder => $query->where('supplier_id', $supplier->id)),
            'payment_date',
            $from,
            $to
        )->limit(8)->get();
        foreach ($payments as $payment) {
            $items->push($this->activityItem(
                'payment',
                'Payment',
                $payment->reference_number ?: ($payment->debt?->invoice_number ?? '-'),
                $payment->payment_date,
                currency($payment->amount),
                str($payment->payment_method)->replace('_', ' ')->title()->toString()
            ));
        }

        return $items
            ->filter(fn (array $item): bool => $item['timestamp'] !== null)
            ->sortByDesc('timestamp')
            ->take(30)
            ->map(function (array $item): array {
                unset($item['timestamp']);

                return $item;
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function activityItem(string $type, string $label, string $document, mixed $date, string $value, string $status): array
    {
        $parsed = $date ? CarbonImmutable::parse($date) : null;

        return [
            'type' => $type,
            'label' => $label,
            'document' => $document,
            'date' => $parsed?->toDateString(),
            'date_label' => $this->dateValue($date),
            'value' => $value,
            'status' => $status,
            'timestamp' => $parsed?->getTimestamp(),
        ];
    }

    private function deliveryStatusLabel(string $status): string
    {
        return match ($status) {
            'over_received' => 'Over Delivery',
            'partial_receive' => 'Partial Receive / Under Delivery',
            default => 'Completed',
        };
    }

    /**
     * @param  array<string, float|int>  $context
     * @return array<int, array<string, mixed>>
     */
    private function businessInsights(array $context): array
    {
        $insights = collect();

        if ($context['over_delivery_count'] > 0) {
            $insights->push($this->insight(
                'Supplier sering mengalami Over Delivery',
                'Terdapat receive dengan kuantitas lebih besar dari Purchase Order.',
                number($context['over_delivery_count']).' kejadian Over Delivery',
                'warning'
            ));
        }

        if ($context['return_rate'] >= 5) {
            $insights->push($this->insight(
                'Return Rate supplier tinggi',
                'Nilai retur sudah mencapai atau melewati 5% dari nilai purchase diterima.',
                number($context['return_rate'], 2).'% Return Rate',
                'danger'
            ));
        } elseif ($context['purchase_value'] > 0) {
            $insights->push($this->insight(
                'Return Rate supplier terkendali',
                'Nilai retur masih di bawah ambang evaluasi 5%.',
                number($context['return_rate'], 2).'% Return Rate',
                'positive'
            ));
        }

        if ($context['lead_time_average'] > 0 && $context['global_lead_time_average'] > 0) {
            $faster = $context['lead_time_average'] < $context['global_lead_time_average'];
            $insights->push($this->insight(
                $faster ? 'Lead Time supplier lebih cepat dibanding rata-rata' : 'Lead Time supplier perlu dipantau',
                $faster
                    ? 'Rata-rata penerimaan supplier ini lebih cepat dari keseluruhan supplier.'
                    : 'Rata-rata penerimaan supplier ini sama atau lebih lambat dari keseluruhan supplier.',
                number($context['lead_time_average'], 1).' hari vs '.number($context['global_lead_time_average'], 1).' hari',
                $faster ? 'positive' : 'warning'
            ));
        }

        if ($context['outstanding_debt'] > 0) {
            $ratio = $context['purchase_value'] > 0
                ? round(($context['outstanding_debt'] / $context['purchase_value']) * 100, 2)
                : 100;
            $insights->push($this->insight(
                $ratio >= 25 ? 'Outstanding Hutang cukup tinggi' : 'Outstanding Hutang masih terbuka',
                'Saldo hutang perlu dipertimbangkan bersama termin pembayaran dan Credit Note tersedia.',
                currency($context['outstanding_debt']).' atau '.number($ratio, 2).'% dari purchase periode',
                $ratio >= 25 ? 'danger' : 'info'
            ));
        }

        if ($context['available_credit'] > 0) {
            $insights->push($this->insight(
                'Credit Note masih tersedia',
                'Saldo Credit Note dapat dipertimbangkan pada pembelian atau pembayaran hutang berikutnya.',
                currency($context['available_credit']).' remaining credit',
                'info'
            ));
        }

        if ($insights->isEmpty()) {
            $insights->push($this->insight(
                'Aktivitas supplier belum cukup untuk dianalisis',
                'Tambahkan transaksi aktual agar indikator hubungan supplier semakin representatif.',
                'Belum ada evidence transaksi pada periode',
                'neutral'
            ));
        }

        return $insights->values()->all();
    }

    /**
     * @param  array<string, float|int>  $context
     * @return array<int, array<string, mixed>>
     */
    private function recommendations(array $context): array
    {
        $recommendations = collect();

        if ($context['delivery_accuracy'] >= 95 && $context['return_rate'] < 3 && $context['purchase_value'] > 0) {
            $recommendations->push($this->insight(
                'Prioritaskan supplier ini',
                'Delivery Accuracy tinggi dan Return Rate rendah mendukung prioritas operasional.',
                number($context['delivery_accuracy'], 2).'% accuracy; '.number($context['return_rate'], 2).'% return rate',
                'positive'
            ));
        }

        if ($context['delivery_accuracy'] < 90 || $context['return_rate'] >= 5) {
            $recommendations->push($this->insight(
                'Evaluasi supplier',
                'Tinjau kualitas pengiriman, alasan retur, dan kesesuaian dokumen sebelum purchase berikutnya.',
                number($context['delivery_accuracy'], 2).'% accuracy; '.number($context['return_rate'], 2).'% return rate',
                'warning'
            ));
        }

        if ($context['available_credit'] > 0) {
            $recommendations->push($this->insight(
                'Gunakan Credit Note pada pembelian berikutnya',
                'Pemanfaatan saldo dapat mengurangi net payable tanpa mengubah workflow pembayaran.',
                currency($context['available_credit']).' available credit',
                'info'
            ));
        }

        if ($context['net_payable'] > 0) {
            $recommendations->push($this->insight(
                'Lakukan pembayaran hutang sesuai jatuh tempo',
                'Gunakan aging Supplier Debt dan termin supplier sebagai dasar jadwal pembayaran.',
                currency($context['net_payable']).' net payable',
                'warning'
            ));
        }

        if ($recommendations->isEmpty()) {
            $recommendations->push($this->insight(
                'Lanjutkan monitoring supplier',
                'Belum ada kondisi yang memerlukan tindakan khusus pada periode ini.',
                'Suggestion only; tidak ada automation',
                'neutral'
            ));
        }

        return $recommendations
            ->map(fn (array $item): array => array_merge($item, ['suggestion_only' => true]))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function insight(string $title, string $description, string $evidence, string $tone): array
    {
        return compact('title', 'description', 'evidence', 'tone');
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function quickReports(Request $request, Supplier $supplier): array
    {
        $user = $request->user();
        $reports = [
            ['label' => 'Purchase', 'permission' => 'purchases.view', 'url' => route('purchases.index', ['supplier_id' => $supplier->id])],
            ['label' => 'Return', 'permission' => 'returns.view', 'url' => route('returns.index', ['supplier_id' => $supplier->id, 'type' => ReturnOrderType::Purchase->value])],
            ['label' => 'Credit Note', 'permission' => 'credit-notes.view', 'url' => route('credit-notes.index', ['supplier_id' => $supplier->id])],
            ['label' => 'Supplier Account Statement', 'permission' => 'reports.view', 'url' => route('supplier-account-statements.index', ['supplier_id' => $supplier->id])],
            ['label' => 'Export Statement', 'permission' => 'reports.export', 'url' => route('supplier-account-statements.export.excel', ['supplier_id' => $supplier->id])],
        ];

        return collect($reports)
            ->filter(fn (array $report): bool => $user?->can('permission', $report['permission']) ?? false)
            ->map(fn (array $report): array => [
                'label' => $report['label'],
                'url' => $report['url'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function supplierPayload(Supplier $supplier): array
    {
        return [
            'id' => $supplier->id,
            'code' => $supplier->code,
            'name' => $supplier->name,
            'status' => $supplier->status?->value,
            'status_label' => $supplier->status?->label() ?? '-',
            'pic_name' => $supplier->pic_name ?: '-',
            'phone' => $supplier->phone ?: '-',
            'email' => $supplier->email ?: '-',
            'contact' => collect([$supplier->phone, $supplier->email])->filter()->implode(' / ') ?: '-',
        ];
    }

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function period(Request $request): array
    {
        $from = $request->filled('date_from') ? CarbonImmutable::parse($request->string('date_from')->toString())->startOfDay() : null;
        $to = $request->filled('date_to') ? CarbonImmutable::parse($request->string('date_to')->toString())->endOfDay() : null;

        if ($from !== null && $to !== null && $from->greaterThan($to)) {
            return [$to->startOfDay(), $from->endOfDay()];
        }

        return [$from, $to];
    }

    /**
     * @return array<string, string|null>
     */
    private function periodPayload(?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        $fromLabel = $from ? date_id($from) : 'Awal';
        $toLabel = $to ? date_id($to) : 'Hari ini';

        return [
            'from' => $from?->toDateString(),
            'to' => $to?->toDateString(),
            'from_label' => $fromLabel,
            'to_label' => $toLabel,
            'label' => $fromLabel.' - '.$toLabel,
        ];
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function dateFiltered(Builder $query, string $column, ?CarbonImmutable $from, ?CarbonImmutable $to): Builder
    {
        return $query
            ->when($from !== null, fn (Builder $builder): Builder => $builder->whereDate($column, '>=', $from->toDateString()))
            ->when($to !== null, fn (Builder $builder): Builder => $builder->whereDate($column, '<=', $to->toDateString()));
    }

    /**
     * @return array<string, mixed>
     */
    private function metric(string $label, mixed $raw, string $value, string $hint): array
    {
        return compact('label', 'raw', 'value', 'hint');
    }

    private function lastPurchaseDate(Supplier $supplier): mixed
    {
        return $this->purchaseService
            ->query(null, null, (string) $supplier->id)
            ->where('status', '!=', PurchaseStatus::Cancelled->value)
            ->latest('purchase_date')
            ->value('purchase_date');
    }

    private function lastSupplierPaymentDate(Supplier $supplier): mixed
    {
        return SupplierDebtPayment::query()
            ->whereHas('debt', fn (Builder $query): Builder => $query->where('supplier_id', $supplier->id))
            ->latest('payment_date')
            ->value('payment_date');
    }

    private function creditLedgerDebit(Supplier $supplier, CreditNoteLedgerType $type, ?CarbonImmutable $from, ?CarbonImmutable $to): float
    {
        return round((float) $this->dateFiltered(
            CreditNoteLedger::query()
                ->where('supplier_id', $supplier->id)
                ->where('entry_type', $type->value),
            'entry_date',
            $from,
            $to
        )->sum('debit_amount'), 2);
    }

    /**
     * @param  Collection<int, SupplierDebt>  $debts
     * @return array<int, array<string, mixed>>
     */
    private function aging(Collection $debts): array
    {
        $today = now()->toImmutable()->startOfDay();
        $buckets = [
            'not_due' => ['label' => 'Belum Jatuh Tempo', 'amount' => 0.0, 'count' => 0],
            '1_30' => ['label' => '1 - 30 Hari', 'amount' => 0.0, 'count' => 0],
            '31_60' => ['label' => '31 - 60 Hari', 'amount' => 0.0, 'count' => 0],
            '61_90' => ['label' => '61 - 90 Hari', 'amount' => 0.0, 'count' => 0],
            'over_90' => ['label' => '> 90 Hari', 'amount' => 0.0, 'count' => 0],
        ];

        foreach ($debts as $debt) {
            $amount = round((float) $debt->remaining_amount, 2);
            $dueDate = $debt->due_date?->toImmutable();
            $key = 'not_due';

            if ($dueDate !== null && $dueDate->lessThan($today)) {
                $days = $dueDate->diffInDays($today);
                $key = match (true) {
                    $days <= 30 => '1_30',
                    $days <= 60 => '31_60',
                    $days <= 90 => '61_90',
                    default => 'over_90',
                };
            }

            $buckets[$key]['amount'] = round($buckets[$key]['amount'] + $amount, 2);
            $buckets[$key]['count']++;
        }

        return collect($buckets)
            ->map(fn (array $bucket): array => array_merge($bucket, [
                'amount_label' => currency($bucket['amount']),
                'count_label' => number($bucket['count']).' invoice',
            ]))
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, CreditNoteLedger>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function ledgerPayload(Collection $rows): array
    {
        return $rows->map(fn (CreditNoteLedger $ledger): array => [
            'entry_date' => datetime_id($ledger->entry_date),
            'document' => $ledger->creditNote?->credit_note_number ?? $ledger->reference_number ?? '-',
            'entry_type' => $ledger->entry_type->label(),
            'notes' => $ledger->notes ?: '-',
            'debit_amount' => (float) $ledger->debit_amount,
            'debit_amount_label' => currency($ledger->debit_amount),
            'credit_amount' => (float) $ledger->credit_amount,
            'credit_amount_label' => currency($ledger->credit_amount),
            'running_balance' => (float) $ledger->balance_after,
            'running_balance_label' => currency($ledger->balance_after),
            'reference_number' => $ledger->reference_number ?: '-',
            'purchase_number' => $ledger->purchaseOrder?->purchase_number ?? '-',
            'return_number' => $ledger->returnOrder?->return_number ?? '-',
        ])->values()->all();
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function timeline(Supplier $supplier): array
    {
        $purchase = PurchaseOrder::query()
            ->where('supplier_id', $supplier->id)
            ->where('status', '!=', PurchaseStatus::Cancelled->value)
            ->latest('purchase_date')
            ->latest('id')
            ->first(['id', 'purchase_number', 'purchase_date', 'grand_total']);
        $return = ReturnOrder::query()
            ->where('supplier_id', $supplier->id)
            ->where('type', ReturnOrderType::Purchase->value)
            ->latest('return_date')
            ->latest('id')
            ->first(['id', 'return_number', 'return_date', 'subtotal', 'status']);
        $creditNote = CreditNote::query()
            ->where('supplier_id', $supplier->id)
            ->latest('issued_date')
            ->latest('id')
            ->first(['id', 'credit_note_number', 'issued_date', 'initial_amount', 'status']);
        $payment = SupplierDebtPayment::query()
            ->with('debt:id,invoice_number,supplier_id')
            ->whereHas('debt', fn (Builder $query): Builder => $query->where('supplier_id', $supplier->id))
            ->latest('payment_date')
            ->latest('id')
            ->first(['id', 'supplier_debt_id', 'payment_date', 'amount', 'payment_method']);

        return [
            $this->timelineItem('Last Purchase', $purchase?->purchase_date, $purchase ? $purchase->purchase_number.' - '.currency($purchase->grand_total) : null),
            $this->timelineItem('Last Supplier Return', $return?->return_date, $return ? $return->return_number.' - '.$return->status->label().' - '.currency($return->subtotal) : null),
            $this->timelineItem('Last Credit Note', $creditNote?->issued_date, $creditNote ? $creditNote->credit_note_number.' - '.$creditNote->status->label().' - '.currency($creditNote->initial_amount) : null),
            $this->timelineItem('Last Supplier Payment', $payment?->payment_date, $payment ? ($payment->debt?->invoice_number ?? '-').' - '.currency($payment->amount).' - '.str($payment->payment_method)->replace('_', ' ')->title() : null),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function timelineItem(string $label, mixed $date, ?string $description): array
    {
        return [
            'label' => $label,
            'date' => $this->dateValue($date),
            'description' => $description ?: 'Belum ada data.',
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function quickActions(Request $request, Supplier $supplier): array
    {
        $user = $request->user();
        $actions = [
            ['label' => 'Buat Purchase', 'permission' => 'purchases.create', 'url' => route('purchases.index', ['action' => 'create', 'supplier_id' => $supplier->id])],
            ['label' => 'View Purchase', 'permission' => 'purchases.view', 'url' => route('purchases.index', ['supplier_id' => $supplier->id])],
            ['label' => 'View Supplier Return', 'permission' => 'returns.view', 'url' => route('returns.index', ['supplier_id' => $supplier->id, 'type' => ReturnOrderType::Purchase->value])],
            ['label' => 'View Credit Note', 'permission' => 'credit-notes.view', 'url' => route('credit-notes.index', ['supplier_id' => $supplier->id])],
            ['label' => 'View Supplier Debt', 'permission' => 'supplier-debts.view', 'url' => route('supplier-debts.index', ['supplier_id' => $supplier->id])],
            ['label' => 'Supplier Account Statement', 'permission' => 'reports.view', 'url' => route('supplier-account-statements.index', ['supplier_id' => $supplier->id])],
        ];

        return collect($actions)
            ->filter(fn (array $action): bool => $user?->can('permission', $action['permission']) ?? false)
            ->map(fn (array $action): array => [
                'label' => $action['label'],
                'url' => $action['url'],
            ])
            ->values()
            ->all();
    }

    private function dateValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return date_id($value);
        }

        return $value ? date_id($value) : '-';
    }

    /**
     * @return array<string, string>
     */
    private function filters(Request $request): array
    {
        return collect($request->only(['supplier_id', 'date_from', 'date_to']))
            ->map(fn (mixed $value): string => is_scalar($value) ? (string) $value : '')
            ->filter(fn (string $value): bool => $value !== '')
            ->all();
    }

    private function auditStatement(Request $request, Supplier $supplier, string $action, array $statement): void
    {
        $this->auditTrailService->record(
            'supplier-account-statement.'.$action,
            $action,
            $request->user()?->id,
            'reports',
            $supplier,
            null,
            [
                'supplier_id' => $supplier->id,
                'supplier_code' => $supplier->code,
                'period' => $statement['period']['label'],
                'generated_at' => now()->toDateTimeString(),
            ],
            'Supplier Account Statement '.$action.' untuk supplier '.$supplier->code.'.'
        );
    }
}
