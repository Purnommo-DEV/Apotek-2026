<?php

namespace App\Http\Controllers\Master;

use App\Enums\CreditNoteLedgerType;
use App\Enums\CreditNoteStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Supplier;
use App\Services\Master\CreditNoteService;
use App\Services\Master\ReportService;
use DateTimeInterface;
use Dompdf\Dompdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class CreditNoteController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', CreditNote::class);

        return view('master.credit-notes.index', [
            'statuses' => CreditNoteStatus::cases(),
            'ledgerTypes' => CreditNoteLedgerType::cases(),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'code', 'name']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'code', 'name']),
            'returnOrders' => ReturnOrder::query()
                ->with('supplier:id,code,name')
                ->where('type', ReturnOrderType::Purchase->value)
                ->whereIn('status', [
                    ReturnOrderStatus::WaitingCreditNote->value,
                    ReturnOrderStatus::ReceivedBySupplier->value,
                    ReturnOrderStatus::Approved->value,
                ])
                ->doesntHave('creditNote')
                ->latest('id')
                ->limit(200)
                ->get(['id', 'return_number', 'supplier_id', 'subtotal', 'credit_note_amount', 'credit_note_number', 'credit_note_date', 'status']),
        ]);
    }

    public function datatable(Request $request, CreditNoteService $service, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', CreditNote::class);
        $reportService->markGenerated('credit-notes.report', $request->user());

        $filters = $request->only(['supplier_id', 'branch_id', 'status', 'expired']);
        $search = trim((string) $request->input('search.value', ''));
        $query = $service->query($filters);

        return DataTables::eloquent($query)
            ->filter(fn (Builder $query): Builder => $this->applyCreditNoteSearch($query, $search))
            ->order(fn (Builder $query): Builder => $this->applyCreditNoteOrdering($query, $request))
            ->addColumn('supplier_name', fn (CreditNote $creditNote): string => $creditNote->supplier?->name ?? '-')
            ->addColumn('branch_name', fn (CreditNote $creditNote): string => $creditNote->branch?->name ?? '-')
            ->addColumn('return_number', fn (CreditNote $creditNote): string => $creditNote->returnOrder?->return_number ?? '-')
            ->addColumn('purchase_number', fn (CreditNote $creditNote): string => $creditNote->purchaseOrder?->purchase_number ?? '-')
            ->addColumn('issued_date_label', fn (CreditNote $creditNote): string => date_id($creditNote->issued_date))
            ->addColumn('expired_at_label', fn (CreditNote $creditNote): string => date_id($creditNote->expired_at))
            ->addColumn('initial_amount_label', fn (CreditNote $creditNote): string => $this->money($creditNote->initial_amount))
            ->addColumn('balance', fn (CreditNote $creditNote): float => $service->balance($creditNote))
            ->addColumn('balance_label', fn (CreditNote $creditNote): string => $this->money($service->balance($creditNote)))
            ->addColumn('status_label', fn (CreditNote $creditNote): string => $creditNote->status->label())
            ->addColumn('can_cancel', fn (CreditNote $creditNote): bool => $request->user()->can('delete', $creditNote) && $creditNote->status->isUsable())
            ->with('summary', fn (): array => $this->creditNoteSummary($service, $filters, $search))
            ->toJson();
    }

    public function ledgerDatatable(Request $request, CreditNoteService $service, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', CreditNote::class);
        $reportService->markGenerated('credit-notes.ledger', $request->user());

        $filters = $request->only(['supplier_id', 'credit_note_id', 'entry_type', 'date_from', 'date_to']);
        $search = trim((string) $request->input('search.value', ''));

        return DataTables::eloquent($service->ledgerQuery($filters))
            ->filter(fn (Builder $query): Builder => $this->applyLedgerSearch($query, $search))
            ->order(fn (Builder $query): Builder => $this->applyLedgerOrdering($query, $request))
            ->addColumn('credit_note_number', fn (CreditNoteLedger $ledger): string => $ledger->creditNote?->credit_note_number ?? '-')
            ->addColumn('supplier_name', fn (CreditNoteLedger $ledger): string => $ledger->supplier?->name ?? '-')
            ->addColumn('purchase_number', fn (CreditNoteLedger $ledger): string => $ledger->purchaseOrder?->purchase_number ?? '-')
            ->addColumn('return_number', fn (CreditNoteLedger $ledger): string => $ledger->returnOrder?->return_number ?? '-')
            ->addColumn('entry_type_label', fn (CreditNoteLedger $ledger): string => $ledger->entry_type->label())
            ->addColumn('entry_date_label', fn (CreditNoteLedger $ledger): string => datetime_id($ledger->entry_date))
            ->addColumn('credit_amount_label', fn (CreditNoteLedger $ledger): string => $this->money($ledger->credit_amount))
            ->addColumn('debit_amount_label', fn (CreditNoteLedger $ledger): string => $this->money($ledger->debit_amount))
            ->addColumn('balance_after_label', fn (CreditNoteLedger $ledger): string => $this->money($ledger->balance_after))
            ->addColumn('created_by_name', fn (CreditNoteLedger $ledger): string => $ledger->creator?->name ?? '-')
            ->toJson();
    }

    public function dashboard(Request $request, CreditNoteService $service, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', CreditNote::class);
        $reportService->markGenerated('credit-notes.report', $request->user());

        return response()->json(['data' => $service->dashboard($request->string('branch_id')->toString())]);
    }

    public function supplierBalance(Supplier $supplier, CreditNoteService $service): JsonResponse
    {
        Gate::authorize('viewAny', CreditNote::class);

        return response()->json(['data' => $service->supplierCreditSummary((int) $supplier->id)]);
    }

    public function store(Request $request, CreditNoteService $service): JsonResponse
    {
        Gate::authorize('create', CreditNote::class);

        $validated = $request->validate([
            'return_order_id' => ['required', 'integer', 'exists:return_orders,id'],
            'credit_note_number' => ['nullable', 'string', 'max:120'],
            'credit_note_date' => ['nullable', 'date'],
            'issued_date' => ['nullable', 'date'],
            'effective_date' => ['nullable', 'date'],
            'expired_at' => ['nullable', 'date'],
            'credit_note_amount' => ['nullable', 'numeric', 'min:0.01', 'max:999999999999.99'],
            'invoice_reference' => ['nullable', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $creditNote = $service->registerFromReturn(ReturnOrder::query()->findOrFail($validated['return_order_id']), $request->user(), $validated);

        return response()->json([
            'message' => 'Credit note berhasil diregistrasi.',
            'data' => $service->payload($creditNote->refresh()),
        ]);
    }

    public function show(CreditNote $creditNote, CreditNoteService $service): JsonResponse
    {
        Gate::authorize('view', $creditNote);

        $creditNote->load(['supplier', 'returnOrder', 'purchaseOrder', 'ledgers.creator']);

        return response()->json([
            'data' => array_merge($service->payload($creditNote), [
                'ledgers' => $creditNote->ledgers
                    ->sortByDesc('entry_date')
                    ->map(fn (CreditNoteLedger $ledger): array => $this->ledgerPayload($ledger))
                    ->values(),
            ]),
        ]);
    }

    public function cancel(Request $request, CreditNote $creditNote, CreditNoteService $service): JsonResponse
    {
        Gate::authorize('delete', $creditNote);

        $validated = $request->validate([
            'cancel_reason' => ['nullable', 'string', 'max:500'],
        ]);

        $creditNote = $service->cancel($creditNote, $request->user(), $validated['cancel_reason'] ?? null);

        return response()->json([
            'message' => 'Credit note berhasil dibatalkan.',
            'data' => $service->payload($creditNote),
        ]);
    }

    public function expire(Request $request, CreditNoteService $service): JsonResponse
    {
        Gate::authorize('permission', 'credit-notes.edit');

        return response()->json([
            'message' => 'Proses expired credit note selesai.',
            'expired_count' => $service->expireCredits($request->user()),
        ]);
    }

    public function exportExcel(Request $request, CreditNoteService $service, ReportService $reportService): StreamedResponse
    {
        Gate::authorize('permission', 'credit-notes.export');
        $reportService->recordExport('credit-notes.report', 'csv', $request->user(), $request->only(['supplier_id', 'branch_id', 'status', 'expired']));

        $rows = $service->query($request->only(['supplier_id', 'branch_id', 'status', 'expired']))->get();

        return response()->streamDownload(function () use ($rows, $service): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Nomor', 'Supplier', 'Return', 'Invoice', 'Tanggal Terbit', 'Expired', 'Nilai Awal', 'Saldo', 'Status']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->credit_note_number,
                    $row->supplier?->name,
                    $row->returnOrder?->return_number,
                    $row->invoice_reference,
                    $row->issued_date?->toDateString(),
                    $row->expired_at?->toDateString(),
                    $row->initial_amount,
                    $service->balance($row),
                    $row->status->label(),
                ]);
            }

            fclose($handle);
        }, 'credit-notes.csv', ['Content-Type' => 'text/csv']);
    }

    public function exportPdf(Request $request, CreditNoteService $service, ReportService $reportService)
    {
        Gate::authorize('permission', 'credit-notes.export');
        $reportService->recordExport('credit-notes.report', 'pdf', $request->user(), $request->only(['supplier_id', 'branch_id', 'status', 'expired']));

        $rows = $service->query($request->only(['supplier_id', 'branch_id', 'status', 'expired']))->limit(500)->get();
        $html = view('master.credit-notes.pdf', ['rows' => $rows, 'service' => $service])->render();
        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->setPaper('a4', 'landscape');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="credit-notes.pdf"',
        ]);
    }

    private function ledgerPayload(CreditNoteLedger $ledger): array
    {
        return [
            'id' => $ledger->id,
            'entry_type' => $ledger->entry_type->value,
            'entry_type_label' => $ledger->entry_type->label(),
            'entry_date' => $this->dateTimeValue($ledger->entry_date),
            'credit_amount_label' => $this->money($ledger->credit_amount),
            'debit_amount_label' => $this->money($ledger->debit_amount),
            'balance_after_label' => $this->money($ledger->balance_after),
            'reference_number' => $ledger->reference_number,
            'purchase_number' => $ledger->purchaseOrder?->purchase_number,
            'return_number' => $ledger->returnOrder?->return_number,
            'created_by_name' => $ledger->creator?->name,
            'notes' => $ledger->notes,
        ];
    }

    private function money(mixed $value): string
    {
        return currency((float) ($value ?? 0));
    }

    /**
     * @return Builder<CreditNote>
     */
    private function applyCreditNoteSearch(Builder $query, string $search): Builder
    {
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $nested) use ($search): void {
            $nested
                ->where('credit_note_number', 'like', "%{$search}%")
                ->orWhere('invoice_reference', 'like', "%{$search}%")
                ->orWhere('supplier_invoice_number', 'like', "%{$search}%")
                ->orWhere('status', 'like', "%{$search}%")
                ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                ->orWhereHas('branch', fn (Builder $branch) => $branch->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                ->orWhereHas('returnOrder', fn (Builder $returnOrder) => $returnOrder->where('return_number', 'like', "%{$search}%"))
                ->orWhereHas('purchaseOrder', fn (Builder $purchaseOrder) => $purchaseOrder->where('purchase_number', 'like', "%{$search}%"));
        });
    }

    /**
     * @return Builder<CreditNote>
     */
    private function applyCreditNoteOrdering(Builder $query, Request $request): Builder
    {
        $columnIndex = (int) $request->input('order.0.column', 5);
        $column = (string) $request->input("columns.{$columnIndex}.data", 'issued_date_label');
        $direction = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query->reorder();

        match ($column) {
            'credit_note_number' => $query->orderBy('credit_note_number', $direction),
            'supplier_name' => $query->orderBy(
                Supplier::query()->select('name')->whereColumn('suppliers.id', 'credit_notes.supplier_id')->limit(1),
                $direction
            ),
            'branch_name' => $query->orderBy('branch_id', $direction),
            'return_number' => $query->orderBy(
                ReturnOrder::query()->select('return_number')->whereColumn('return_orders.id', 'credit_notes.return_order_id')->limit(1),
                $direction
            ),
            'purchase_number' => $query->orderBy(
                PurchaseOrder::query()->select('purchase_number')->whereColumn('purchase_orders.id', 'credit_notes.purchase_order_id')->limit(1),
                $direction
            ),
            'invoice_reference' => $query->orderBy('invoice_reference', $direction),
            'expired_at_label' => $query->orderBy('expired_at', $direction),
            'initial_amount_label' => $query->orderBy('initial_amount', $direction),
            'balance_label' => $query->orderBy(
                CreditNoteLedger::query()
                    ->selectRaw('COALESCE(SUM(credit_amount - debit_amount), 0)')
                    ->whereColumn('credit_note_ledgers.credit_note_id', 'credit_notes.id'),
                $direction
            ),
            'status_label' => $query->orderBy('status', $direction),
            default => $query->orderBy('issued_date', $direction),
        };

        return $query->orderBy('id', 'desc');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function creditNoteSummary(CreditNoteService $service, array $filters, string $search): array
    {
        $ids = $this->applyCreditNoteSearch($service->query($filters), $search)->pluck('credit_notes.id');
        $initialAmount = (float) CreditNote::query()->whereIn('id', $ids)->sum('initial_amount');
        $outstandingBalance = (float) CreditNoteLedger::query()
            ->whereIn('credit_note_id', $ids)
            ->sum(DB::raw('credit_amount - debit_amount'));

        return [
            'total_notes' => $ids->count(),
            'initial_amount' => round($initialAmount, 2),
            'initial_amount_label' => $this->money($initialAmount),
            'outstanding_balance' => round($outstandingBalance, 2),
            'outstanding_balance_label' => $this->money($outstandingBalance),
        ];
    }

    /**
     * @return Builder<CreditNoteLedger>
     */
    private function applyLedgerSearch(Builder $query, string $search): Builder
    {
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $nested) use ($search): void {
            $nested
                ->where('reference_number', 'like', "%{$search}%")
                ->orWhere('notes', 'like', "%{$search}%")
                ->orWhere('entry_type', 'like', "%{$search}%")
                ->orWhereHas('creditNote', fn (Builder $creditNote) => $creditNote->where('credit_note_number', 'like', "%{$search}%"))
                ->orWhereHas('supplier', fn (Builder $supplier) => $supplier->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                ->orWhereHas('purchaseOrder', fn (Builder $purchaseOrder) => $purchaseOrder->where('purchase_number', 'like', "%{$search}%"))
                ->orWhereHas('returnOrder', fn (Builder $returnOrder) => $returnOrder->where('return_number', 'like', "%{$search}%"))
                ->orWhereHas('creator', fn (Builder $creator) => $creator->where('name', 'like', "%{$search}%"));
        });
    }

    /**
     * @return Builder<CreditNoteLedger>
     */
    private function applyLedgerOrdering(Builder $query, Request $request): Builder
    {
        $columnIndex = (int) $request->input('order.0.column', 0);
        $column = (string) $request->input("columns.{$columnIndex}.data", 'entry_date_label');
        $direction = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query->reorder();

        match ($column) {
            'credit_note_number' => $query->orderBy('credit_note_id', $direction),
            'supplier_name' => $query->orderBy('supplier_id', $direction),
            'entry_type_label' => $query->orderBy('entry_type', $direction),
            'credit_amount_label' => $query->orderBy('credit_amount', $direction),
            'debit_amount_label' => $query->orderBy('debit_amount', $direction),
            'balance_after_label' => $query->orderBy('balance_after', $direction),
            'reference_number' => $query->orderBy('reference_number', $direction),
            'purchase_number' => $query->orderBy('purchase_order_id', $direction),
            'return_number' => $query->orderBy('return_order_id', $direction),
            'created_by_name' => $query->orderBy('created_by', $direction),
            'notes' => $query->orderBy('notes', $direction),
            default => $query->orderBy('entry_date', $direction),
        };

        return $query->orderBy('id', 'desc');
    }

    private function dateTimeValue(null|string|DateTimeInterface $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return $value ? datetime_id($value) : '-';
    }
}
