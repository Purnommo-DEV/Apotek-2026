<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\SupplierDebtStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\SupplierDebt\StoreSupplierDebtPaymentRequest;
use App\Http\Requests\SupplierDebt\StoreSupplierDebtRequest;
use App\Http\Requests\SupplierDebt\UpdateSupplierDebtRequest;
use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Services\Master\SupplierDebtService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class SupplierDebtController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', SupplierDebt::class);

        return view('master.supplier-debts.index', [
            'statuses' => SupplierDebtStatus::cases(),
            'branches' => Branch::query()->accessibleTo(request()->user())->where('status', BranchStatus::Active)->orderBy('name')->get(['id', 'code', 'name']),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'code', 'name']),
            'purchases' => PurchaseOrder::query()->latest('id')->limit(200)->get(['id', 'purchase_number', 'supplier_id', 'branch_id', 'grand_total']),
        ]);
    }

    public function datatable(Request $request, SupplierDebtService $supplierDebtService): JsonResponse
    {
        Gate::authorize('viewAny', SupplierDebt::class);

        return DataTables::eloquent($supplierDebtService->query(
            $request->string('status')->toString(),
            $request->string('supplier_id')->toString(),
            $request->string('branch_id')->toString()
        ))
            ->addColumn('branch_name', fn (SupplierDebt $debt): string => $debt->branch?->name ?? '-')
            ->addColumn('supplier_name', fn (SupplierDebt $debt): string => $debt->supplier?->name ?? '-')
            ->addColumn('purchase_number', fn (SupplierDebt $debt): string => $debt->purchaseOrder?->purchase_number ?? '-')
            ->addColumn('invoice_label', fn (SupplierDebt $debt): string => $this->dateValue($debt->invoice_date))
            ->addColumn('due_label', fn (SupplierDebt $debt): string => $this->dateValue($debt->due_date))
            ->addColumn('amount_label', fn (SupplierDebt $debt): string => $this->money($debt->amount))
            ->addColumn('paid_label', fn (SupplierDebt $debt): string => $this->money($debt->paid_amount))
            ->addColumn('remaining_label', fn (SupplierDebt $debt): string => $this->money($debt->remaining_amount))
            ->addColumn('status_label', fn (SupplierDebt $debt): string => $debt->status->label())
            ->addColumn('can_edit', fn (SupplierDebt $debt): bool => $request->user()->can('update', $debt))
            ->addColumn('can_delete', fn (SupplierDebt $debt): bool => $request->user()->can('delete', $debt))
            ->toJson();
    }

    public function paymentsDatatable(Request $request, SupplierDebtService $supplierDebtService): JsonResponse
    {
        Gate::authorize('viewAny', SupplierDebt::class);

        return DataTables::eloquent($supplierDebtService->paymentQuery($request->string('debt_id')->toString()))
            ->addColumn('invoice_number', fn (SupplierDebtPayment $payment): string => $payment->debt?->invoice_number ?? '-')
            ->addColumn('supplier_name', fn (SupplierDebtPayment $payment): string => $payment->debt?->supplier?->name ?? '-')
            ->addColumn('payment_label', fn (SupplierDebtPayment $payment): string => $this->dateValue($payment->payment_date))
            ->addColumn('amount_label', fn (SupplierDebtPayment $payment): string => $this->money($payment->amount))
            ->addColumn('payment_method_label', fn (SupplierDebtPayment $payment): string => $this->paymentMethodLabel($payment->payment_method))
            ->addColumn('credit_note_usage_label', fn (SupplierDebtPayment $payment): string => $this->creditNoteUsageLabel($payment->credit_note_usage ?? []))
            ->addColumn('paid_by_name', fn (SupplierDebtPayment $payment): string => $payment->payer?->name ?? '-')
            ->toJson();
    }

    public function store(StoreSupplierDebtRequest $request, SupplierDebtService $supplierDebtService): JsonResponse
    {
        $debt = $supplierDebtService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Hutang supplier berhasil ditambahkan.',
            'data' => $this->payload($debt),
        ], 201);
    }

    public function show(SupplierDebt $debt): JsonResponse
    {
        Gate::authorize('view', $debt);

        return response()->json(['data' => $this->payload($debt->load(['branch', 'supplier', 'purchaseOrder']))]);
    }

    public function update(UpdateSupplierDebtRequest $request, SupplierDebt $debt, SupplierDebtService $supplierDebtService): JsonResponse
    {
        $debt = $supplierDebtService->update($debt, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Hutang supplier berhasil diperbarui.',
            'data' => $this->payload($debt),
        ]);
    }

    public function destroy(SupplierDebt $debt, SupplierDebtService $supplierDebtService): JsonResponse
    {
        Gate::authorize('delete', $debt);

        $supplierDebtService->delete($debt, request()->user());

        return response()->json(['message' => 'Hutang supplier berhasil dihapus.']);
    }

    public function pay(StoreSupplierDebtPaymentRequest $request, SupplierDebt $debt, SupplierDebtService $supplierDebtService): JsonResponse
    {
        $payment = $supplierDebtService->pay($debt, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Pembayaran hutang supplier berhasil dicatat.',
            'data' => [
                'id' => $payment->id,
                'supplier_debt_id' => $payment->supplier_debt_id,
                'amount' => $payment->amount,
                'payment_date' => $payment->payment_date?->toDateString(),
                'payment_method' => $payment->payment_method,
                'credit_note_usage' => $payment->credit_note_usage ?? [],
            ],
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(SupplierDebt $debt): array
    {
        return [
            'id' => $debt->id,
            'branch_id' => $debt->branch_id,
            'supplier_id' => $debt->supplier_id,
            'purchase_order_id' => $debt->purchase_order_id,
            'invoice_number' => $debt->invoice_number,
            'invoice_date' => $debt->invoice_date?->toDateString(),
            'term_days' => $debt->term_days,
            'due_date' => $debt->due_date?->toDateString(),
            'amount' => $debt->amount,
            'paid_amount' => $debt->paid_amount,
            'remaining_amount' => $debt->remaining_amount,
            'status' => $debt->status->value,
            'status_label' => $debt->status->label(),
            'notes' => $debt->notes,
        ];
    }

    private function money(mixed $value): string
    {
        return currency($value);
    }

    private function dateValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return date_id($value);
        }

        return '-';
    }

    private function paymentMethodLabel(?string $method): string
    {
        return match ($method) {
            'cash' => 'Tunai',
            'transfer' => 'Transfer',
            'qris' => 'QRIS',
            'card' => 'Kartu',
            'credit_note' => 'Credit Note',
            default => $method ? str($method)->replace('_', ' ')->title()->toString() : '-',
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $usage
     */
    private function creditNoteUsageLabel(array $usage): string
    {
        if ($usage === []) {
            return '-';
        }

        return collect($usage)
            ->map(fn (array $entry): string => ($entry['credit_note_number'] ?? '-').' ('.$this->money($entry['amount'] ?? 0).')')
            ->implode(', ');
    }
}
