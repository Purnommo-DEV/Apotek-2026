<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\FinancialAccountType;
use App\Enums\FinancialPaymentStatus;
use App\Enums\FinancialRecordDirection;
use App\Enums\FinancialRecordStatus;
use App\Enums\FinancialRecordType;
use App\Enums\OperationalExpenseCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Financial\StoreOperationalExpenseRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\FinancialRecord;
use App\Models\PatientReceivable;
use App\Models\PatientReceivablePayment;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Sale;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Services\Printing\ReceiptService;
use App\Services\Foundation\FinancialRecordingService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class FinancialRecordController extends Controller
{
    public function index(): View
    {
        Gate::authorize('permission', 'financial-records.view');

        return view('master.financial-records.index', [
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'types' => FinancialRecordType::cases(),
            'directions' => FinancialRecordDirection::cases(),
            'accountTypes' => FinancialAccountType::cases(),
            'paymentStatuses' => FinancialPaymentStatus::cases(),
            'expenseCategories' => OperationalExpenseCategory::cases(),
            'dateFrom' => now()->startOfMonth()->toDateString(),
            'dateTo' => now()->toDateString(),
        ]);
    }

    public function datatable(Request $request, FinancialRecordingService $financialRecordingService): JsonResponse
    {
        Gate::authorize('permission', 'financial-records.view');

        return DataTables::eloquent($financialRecordingService->query($request->only([
            'date_from',
            'date_to',
            'branch_id',
            'transaction_type',
            'direction',
            'account_type',
            'payment_status',
        ])))
            ->addColumn('transaction_date_label', fn (FinancialRecord $record): string => $this->dateTimeValue($record->transaction_date))
            ->addColumn('branch_name', fn (FinancialRecord $record): string => $record->branch?->name ?? '-')
            ->addColumn('creator_name', fn (FinancialRecord $record): string => $record->creator?->name ?? '-')
            ->addColumn('reference_url', fn (FinancialRecord $record): ?string => $this->referenceUrl($record))
            ->addColumn('transaction_type_label', fn (FinancialRecord $record): string => $record->transaction_type->label())
            ->addColumn('direction_label', fn (FinancialRecord $record): string => $record->direction->label())
            ->addColumn('account_type_label', fn (FinancialRecord $record): string => $record->account_type->label())
            ->addColumn('payment_method_label', fn (FinancialRecord $record): string => $this->paymentMethodLabel($record->payment_method))
            ->addColumn('payment_status_label', fn (FinancialRecord $record): string => $record->payment_status->label())
            ->addColumn('status_label', fn (FinancialRecord $record): string => $record->status->label())
            ->addColumn('expense_category_label', fn (FinancialRecord $record): string => $record->expense_category?->label() ?? '-')
            ->addColumn('subtotal_label', fn (FinancialRecord $record): string => $this->money($record->subtotal))
            ->addColumn('discount_total_label', fn (FinancialRecord $record): string => $this->money($record->discount_total))
            ->addColumn('tax_base_total_label', fn (FinancialRecord $record): string => $this->money($record->tax_base_total))
            ->addColumn('tax_total_label', fn (FinancialRecord $record): string => $this->money($record->tax_total))
            ->addColumn('grand_total_label', fn (FinancialRecord $record): string => $this->money($record->grand_total))
            ->addColumn('paid_amount_label', fn (FinancialRecord $record): string => $this->money($record->paid_amount))
            ->addColumn('outstanding_amount_label', fn (FinancialRecord $record): string => $this->money($record->outstanding_amount))
            ->addColumn('cash_amount_label', fn (FinancialRecord $record): string => $this->money($record->cash_amount))
            ->addColumn('bank_amount_label', fn (FinancialRecord $record): string => $this->money($record->bank_amount))
            ->addColumn('receivable_amount_label', fn (FinancialRecord $record): string => $this->money($record->receivable_amount))
            ->addColumn('payable_amount_label', fn (FinancialRecord $record): string => $this->money($record->payable_amount))
            ->addColumn('inventory_amount_label', fn (FinancialRecord $record): string => $this->money($record->inventory_amount))
            ->toJson();
    }

    public function storeOperationalExpense(
        StoreOperationalExpenseRequest $request,
        FinancialRecordingService $financialRecordingService
    ): JsonResponse {
        $record = $financialRecordingService->recordOperationalExpense($request->validated(), $request->user());

        return response()->json([
            'message' => 'Pengeluaran operasional berhasil dicatat.',
            'data' => $this->payload($record->load(['branch', 'creator'])),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(FinancialRecord $record): array
    {
        return [
            'id' => $record->id,
            'record_number' => $record->record_number,
            'reference_number' => $record->reference_number,
            'reference_url' => $this->referenceUrl($record),
            'transaction_type' => $record->transaction_type->value,
            'transaction_type_label' => $record->transaction_type->label(),
            'direction' => $record->direction->value,
            'direction_label' => $record->direction->label(),
            'account_type' => $record->account_type->value,
            'account_type_label' => $record->account_type->label(),
            'payment_method' => $record->payment_method,
            'payment_method_label' => $this->paymentMethodLabel($record->payment_method),
            'payment_status' => $record->payment_status->value,
            'payment_status_label' => $record->payment_status->label(),
            'status' => $record->status->value,
            'status_label' => $record->status->label(),
            'branch_name' => $record->branch?->name,
            'creator_name' => $record->creator?->name,
            'transaction_date' => $record->transaction_date?->toDateString(),
            'transaction_date_label' => $this->dateTimeValue($record->transaction_date),
            'party_name' => $record->party_name,
            'expense_category' => $record->expense_category?->value,
            'expense_category_label' => $record->expense_category?->label(),
            'subtotal' => $record->subtotal,
            'subtotal_label' => $this->money($record->subtotal),
            'discount_total' => $record->discount_total,
            'discount_total_label' => $this->money($record->discount_total),
            'tax_base_total' => $record->tax_base_total,
            'tax_base_total_label' => $this->money($record->tax_base_total),
            'tax_total' => $record->tax_total,
            'tax_total_label' => $this->money($record->tax_total),
            'grand_total' => $record->grand_total,
            'grand_total_label' => $this->money($record->grand_total),
            'cash_amount' => $record->cash_amount,
            'bank_amount' => $record->bank_amount,
            'notes' => $record->notes,
            'audit_note' => $record->audit_note,
        ];
    }

    private function paymentMethodLabel(?string $method): string
    {
        return match ($method) {
            'cash', 'tunai' => 'Tunai',
            'transfer' => 'Transfer Bank',
            'qris' => 'QRIS',
            'debit_card' => 'Kartu Debit',
            'credit_card' => 'Kartu Kredit',
            'e_wallet' => 'E-Wallet',
            'credit', 'tempo', 'payable' => 'Tempo',
            'mixed' => 'Campuran',
            'bank' => 'Bank',
            'card' => 'Kartu',
            default => '-',
        };
    }

    private function referenceUrl(FinancialRecord $record): ?string
    {
        if ($record->reference_type === null || $record->reference_id === null) {
            return null;
        }

        return match ($record->reference_type) {
            PurchaseOrder::class => route('prints.preview', [
                'type' => $record->transaction_type === FinancialRecordType::PurchaseReceived
                    ? ReceiptService::PURCHASE_RECEIPT
                    : ReceiptService::PURCHASE_ORDER,
                'id' => $record->reference_id,
            ]),
            Sale::class => route('prints.preview', ['type' => ReceiptService::SALES_RECEIPT, 'id' => $record->reference_id]),
            ReturnOrder::class => route('prints.preview', ['type' => ReceiptService::RETURN_RECEIPT, 'id' => $record->reference_id]),
            CashSession::class => route('prints.preview', ['type' => ReceiptService::CASH_SESSION, 'id' => $record->reference_id]),
            SupplierDebt::class => route('supplier-debts.show', ['debt' => $record->reference_id]),
            PatientReceivable::class => route('patient-receivables.show', ['receivable' => $record->reference_id]),
            SupplierDebtPayment::class => route('supplier-debts.index'),
            PatientReceivablePayment::class => route('patient-receivables.index'),
            default => null,
        };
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
}
