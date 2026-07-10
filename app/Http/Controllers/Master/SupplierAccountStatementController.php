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
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Services\Master\AnalyticsService;
use App\Services\Master\AuditTrailService;
use App\Services\Master\CreditNoteService;
use App\Services\Master\PurchaseService;
use App\Services\Master\ReportService;
use App\Services\Master\ReturnOrderService;
use App\Services\Master\SupplierDebtService;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Dompdf\Dompdf;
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
        private readonly AuditTrailService $auditTrailService
    ) {}

    public function index(): View
    {
        Gate::authorize('permission', 'reports.view');

        $suppliers = Supplier::query()
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'pic_name', 'phone', 'email', 'status']);

        return view('master.supplier-account-statements.index', [
            'suppliers' => $suppliers,
            'selectedSupplierId' => $suppliers->first()?->id,
            'dateFrom' => now()->startOfMonth()->toDateString(),
            'dateTo' => now()->toDateString(),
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

        $this->reportService->recordExport(self::REPORT_KEY, 'csv', $request->user(), $this->filters($request));

        return response()->streamDownload(function () use ($statement): void {
            $output = fopen('php://output', 'w');

            fputcsv($output, ['Supplier Account Statement']);
            fputcsv($output, ['Supplier', $statement['supplier']['name']]);
            fputcsv($output, ['Kode', $statement['supplier']['code']]);
            fputcsv($output, ['Periode', $statement['period']['label']]);
            fputcsv($output, []);

            fputcsv($output, ['Financial Summary']);
            foreach ($statement['financial_summary'] as $row) {
                fputcsv($output, [$row['label'], $row['value']]);
            }

            fputcsv($output, []);
            fputcsv($output, ['Purchase Summary']);
            foreach ($statement['purchase_summary'] as $row) {
                fputcsv($output, [$row['label'], $row['value']]);
            }

            fputcsv($output, []);
            fputcsv($output, ['Supplier Return Summary']);
            foreach ($statement['return_summary'] as $row) {
                fputcsv($output, [$row['label'], $row['value']]);
            }

            fputcsv($output, []);
            fputcsv($output, ['Credit Note Summary']);
            foreach ($statement['credit_note_summary'] as $row) {
                fputcsv($output, [$row['label'], $row['value']]);
            }

            fputcsv($output, []);
            fputcsv($output, ['Aging Supplier Debt']);
            fputcsv($output, ['Bucket', 'Nilai', 'Invoice']);
            foreach ($statement['aging'] as $row) {
                fputcsv($output, [$row['label'], $row['amount'], $row['count']]);
            }

            fputcsv($output, []);
            fputcsv($output, ['Credit Note Ledger']);
            fputcsv($output, ['Tanggal', 'Dokumen', 'Tipe', 'Catatan', 'Debit', 'Credit', 'Running Balance']);
            foreach ($statement['credit_note_ledger'] as $row) {
                fputcsv($output, [
                    $row['entry_date'],
                    $row['document'],
                    $row['entry_type'],
                    $row['notes'],
                    $row['debit_amount'],
                    $row['credit_amount'],
                    $row['running_balance'],
                ]);
            }

            fclose($output);
        }, 'supplier-account-statement-'.$supplier->code.'-'.now()->format('YmdHis').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportPdf(Request $request)
    {
        Gate::authorize('permission', 'reports.export');
        $supplier = $this->supplierFromRequest($request);
        $statement = $this->statementFor($supplier, $request, 500);
        $this->reportService->recordExport(self::REPORT_KEY, 'pdf', $request->user(), $this->filters($request));

        $html = view('master.supplier-account-statements.print', [
            'statement' => $statement,
            'autoPrint' => false,
            'pdfMode' => true,
        ])->render();

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="supplier-account-statement-'.$supplier->code.'.pdf"',
        ]);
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
            ['label' => 'View Purchase', 'permission' => 'purchases.view', 'url' => route('purchases.index', ['supplier_id' => $supplier->id])],
            ['label' => 'View Supplier Return', 'permission' => 'returns.view', 'url' => route('returns.index', ['supplier_id' => $supplier->id, 'type' => ReturnOrderType::Purchase->value])],
            ['label' => 'View Credit Note', 'permission' => 'credit-notes.view', 'url' => route('credit-notes.index', ['supplier_id' => $supplier->id])],
            ['label' => 'View Supplier Debt', 'permission' => 'supplier-debts.view', 'url' => route('supplier-debts.index', ['supplier_id' => $supplier->id])],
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
