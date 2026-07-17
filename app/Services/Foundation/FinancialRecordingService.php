<?php

namespace App\Services\Foundation;

use App\Enums\FinancialAccountType;
use App\Enums\FinancialPaymentStatus;
use App\Enums\FinancialRecordDirection;
use App\Enums\FinancialRecordStatus;
use App\Enums\FinancialRecordType;
use App\Enums\OperationalExpenseCategory;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\FinancialRecord;
use App\Models\PatientReceivable;
use App\Models\PatientReceivablePayment;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinancialRecordingService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly IdempotencyService $idempotencyService
    ) {}

    /**
     * @return Builder<FinancialRecord>
     */
    public function query(array $filters = []): Builder
    {
        return FinancialRecord::query()
            ->with(['branch:id,code,name', 'creator:id,name,email'])
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('transaction_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('transaction_date', '<=', $date))
            ->when($filters['branch_id'] ?? null, fn (Builder $query, string $branchId): Builder => $query->where('branch_id', $branchId))
            ->when($filters['transaction_type'] ?? null, fn (Builder $query, string $type): Builder => $query->where('transaction_type', $type))
            ->when($filters['direction'] ?? null, fn (Builder $query, string $direction): Builder => $query->where('direction', $direction))
            ->when($filters['account_type'] ?? null, fn (Builder $query, string $accountType): Builder => $query->where('account_type', $accountType))
            ->when($filters['payment_status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('payment_status', $status))
            ->latest('transaction_date')
            ->latest('id');
    }

    public function recordPurchaseReceived(PurchaseOrder $purchase, User $actor): FinancialRecord
    {
        $actor->authorizeBranch($purchase->branch_id);
        $purchase->loadMissing(['supplier:id,code,name', 'branch:id,code,name', 'items:id,purchase_order_id,tax_base']);
        $grandTotal = $this->money($purchase->grand_total);
        $cashAmount = min($this->money($purchase->cash_amount ?? 0), $grandTotal);
        $bankAmount = min($this->money($purchase->bank_amount ?? 0), max(round($grandTotal - $cashAmount, 2), 0));
        $allocatedAmount = round($cashAmount + $bankAmount, 2);

        if ($allocatedAmount <= 0) {
            $legacyPaidAmount = min($this->money($purchase->paid_amount), $grandTotal);

            if ($this->isCashMethod($purchase->payment_method)) {
                $cashAmount = $legacyPaidAmount;
            } elseif ($this->isBankMethod($purchase->payment_method)) {
                $bankAmount = $legacyPaidAmount;
            }

            $allocatedAmount = round($cashAmount + $bankAmount, 2);
        }

        $creditNoteAmount = min(
            $this->money($purchase->credit_note_amount ?? 0),
            max(round($grandTotal - $allocatedAmount, 2), 0)
        );
        $paidAmount = min(round($allocatedAmount + $creditNoteAmount, 2), $grandTotal);
        $outstanding = max(round($grandTotal - $paidAmount, 2), 0);
        $paymentStatus = $this->paymentStatus($paidAmount, $grandTotal);
        $accountType = $this->accountTypeForPurchase(
            (string) ($purchase->payment_method ?: 'credit'),
            $paidAmount,
            $outstanding,
            $cashAmount,
            $bankAmount,
            $creditNoteAmount
        );

        return $this->recordForReference($purchase, FinancialRecordType::PurchaseReceived, [
            'branch_id' => $purchase->branch_id,
            'created_by' => $actor->id,
            'reference_number' => $purchase->purchase_number,
            'direction' => $paidAmount > 0 ? FinancialRecordDirection::Expense : FinancialRecordDirection::Payable,
            'account_type' => $accountType,
            'payment_method' => $purchase->payment_method ?: 'credit',
            'payment_status' => $paymentStatus,
            'transaction_date' => $purchase->received_at ?? $purchase->purchase_date ?? now(),
            'party_type' => 'supplier',
            'party_id' => $purchase->supplier_id,
            'party_name' => $purchase->supplier?->name,
            'subtotal' => $purchase->subtotal,
            'discount_total' => $purchase->discount_total,
            'tax_base_total' => $this->taxBaseTotal($purchase->items),
            'tax_total' => $purchase->tax_total,
            'grand_total' => $grandTotal,
            'paid_amount' => $paidAmount,
            'outstanding_amount' => $outstanding,
            'cash_amount' => $cashAmount,
            'bank_amount' => $bankAmount,
            'payable_amount' => $outstanding,
            'inventory_amount' => $grandTotal,
            'audit_note' => 'Pembelian diterima dan berdampak ke persediaan serta keuangan.',
            'notes' => $purchase->notes,
            'meta' => [
                'supplier_invoice_number' => $purchase->supplier_invoice_number,
                'delivery_note_number' => $purchase->delivery_note_number,
                'payment_reference_number' => $purchase->payment_reference_number,
                'credit_note_amount' => $creditNoteAmount,
                'due_date' => $purchase->due_date?->toDateString(),
                'admin_fee' => $this->money($purchase->admin_fee ?? 0),
                'shipping_cost' => $this->money($purchase->shipping_cost ?? 0),
                'branch_code' => $purchase->branch?->code,
                'supplier_code' => $purchase->supplier?->code,
            ],
        ]);
    }

    public function recordSalePaid(Sale $sale, User $actor): FinancialRecord
    {
        $actor->authorizeBranch($sale->branch_id);
        $sale->loadMissing(['patient:id,patient_number,name', 'branch:id,code,name', 'items:id,sale_id,tax_base', 'payments']);
        $allocation = $this->salePaymentAllocation($sale);

        return $this->recordForReference($sale, FinancialRecordType::SalePaid, [
            'branch_id' => $sale->branch_id,
            'cash_session_id' => $sale->cash_session_id,
            'created_by' => $actor->id,
            'reference_number' => $sale->sale_number,
            'direction' => $allocation['receivable_amount'] > 0 ? FinancialRecordDirection::Receivable : FinancialRecordDirection::Income,
            'account_type' => $allocation['account_type'],
            'payment_method' => $sale->payment_method?->value,
            'payment_status' => $this->paymentStatus($allocation['paid_amount'], $this->money($sale->grand_total)),
            'transaction_date' => $sale->sale_date ?? now(),
            'party_type' => $sale->patient_id ? 'patient' : 'customer',
            'party_id' => $sale->patient_id,
            'party_name' => $sale->patient?->name ?? 'Umum',
            'subtotal' => $sale->subtotal,
            'discount_total' => $sale->discount_total,
            'tax_base_total' => $this->taxBaseTotal($sale->items),
            'tax_total' => $sale->tax_total,
            'grand_total' => $sale->grand_total,
            'paid_amount' => $allocation['paid_amount'],
            'outstanding_amount' => $allocation['receivable_amount'],
            'cash_amount' => $allocation['cash_amount'],
            'bank_amount' => $allocation['bank_amount'],
            'receivable_amount' => $allocation['receivable_amount'],
            'audit_note' => 'Penjualan berhasil dan tercatat sebagai pemasukan/piutang.',
            'notes' => $sale->notes,
            'meta' => [
                'change_amount' => $this->money($sale->change_amount),
                'payments' => $allocation['payments'],
            ],
        ]);
    }

    public function recordSaleVoid(Sale $sale, User $actor): FinancialRecord
    {
        $actor->authorizeBranch($sale->branch_id);
        $sale->loadMissing(['patient:id,patient_number,name', 'items:id,sale_id,tax_base', 'payments']);
        FinancialRecord::query()
            ->where('reference_type', $sale->getMorphClass())
            ->where('reference_id', $sale->getKey())
            ->where('transaction_type', FinancialRecordType::SalePaid->value)
            ->update([
                'status' => FinancialRecordStatus::Voided->value,
                'payment_status' => FinancialPaymentStatus::Cancelled->value,
                'audit_note' => 'Penjualan dibatalkan dan record asli ditandai void.',
                'updated_at' => now(),
            ]);

        $allocation = $this->salePaymentAllocation($sale);

        return $this->recordForReference($sale, FinancialRecordType::SaleVoid, [
            'branch_id' => $sale->branch_id,
            'cash_session_id' => $sale->cash_session_id,
            'created_by' => $actor->id,
            'reference_number' => $sale->sale_number,
            'direction' => FinancialRecordDirection::Reversal,
            'account_type' => $allocation['account_type'],
            'payment_method' => $sale->payment_method?->value,
            'payment_status' => FinancialPaymentStatus::Cancelled,
            'transaction_date' => $sale->voided_at ?? now(),
            'party_type' => $sale->patient_id ? 'patient' : 'customer',
            'party_id' => $sale->patient_id,
            'party_name' => $sale->patient?->name ?? 'Umum',
            'subtotal' => $sale->subtotal,
            'discount_total' => $sale->discount_total,
            'tax_base_total' => $this->taxBaseTotal($sale->items),
            'tax_total' => $sale->tax_total,
            'grand_total' => $sale->grand_total,
            'paid_amount' => $allocation['paid_amount'],
            'outstanding_amount' => $allocation['receivable_amount'],
            'cash_amount' => $allocation['cash_amount'],
            'bank_amount' => $allocation['bank_amount'],
            'receivable_amount' => $allocation['receivable_amount'],
            'audit_note' => 'Pembalik pencatatan keuangan karena penjualan dibatalkan.',
            'notes' => $sale->void_notes,
            'meta' => [
                'voided_by' => $actor->id,
                'voided_at' => $sale->voided_at?->toDateTimeString(),
            ],
        ]);
    }

    public function recordReturnApproved(ReturnOrder $returnOrder, User $actor): FinancialRecord
    {
        $actor->authorizeBranch($returnOrder->branch_id);
        $returnOrder->loadMissing([
            'branch:id,code,name',
            'patient:id,patient_number,name',
            'supplier:id,code,name',
            'sale:id,sale_number,payment_method',
            'purchaseOrder:id,purchase_number,payment_method',
            'items:id,return_order_id,discount_amount,tax_base,tax_amount,line_total',
        ]);

        $type = $returnOrder->type === ReturnOrderType::Purchase
            ? FinancialRecordType::PurchaseReturn
            : FinancialRecordType::SaleReturn;
        $method = $returnOrder->type === ReturnOrderType::Purchase
            ? $returnOrder->purchaseOrder?->payment_method
            : $returnOrder->sale?->payment_method?->value;
        $discountTotal = $this->taxBaseTotal($returnOrder->items, 'discount_amount', 2);
        $taxBaseTotal = $this->taxBaseTotal($returnOrder->items);
        $taxTotal = $this->taxBaseTotal($returnOrder->items, 'tax_amount');
        $amount = $this->money($returnOrder->items->sum(fn (mixed $item): float => (float) $item->line_total) ?: $returnOrder->subtotal);

        return $this->recordForReference($returnOrder, $type, [
            'branch_id' => $returnOrder->branch_id,
            'created_by' => $actor->id,
            'reference_number' => $returnOrder->return_number,
            'direction' => FinancialRecordDirection::Reversal,
            'account_type' => $this->accountTypeForMethod($method),
            'payment_method' => $method,
            'payment_status' => FinancialPaymentStatus::Paid,
            'transaction_date' => $returnOrder->completed_at ?? $returnOrder->approved_at ?? $returnOrder->return_date ?? now(),
            'party_type' => $returnOrder->type === ReturnOrderType::Purchase ? 'supplier' : 'patient',
            'party_id' => $returnOrder->type === ReturnOrderType::Purchase ? $returnOrder->supplier_id : $returnOrder->patient_id,
            'party_name' => $returnOrder->type === ReturnOrderType::Purchase ? $returnOrder->supplier?->name : ($returnOrder->patient?->name ?? 'Umum'),
            'subtotal' => $amount,
            'discount_total' => $discountTotal,
            'tax_base_total' => $taxBaseTotal,
            'tax_total' => $taxTotal,
            'grand_total' => $amount,
            'paid_amount' => $amount,
            'cash_amount' => $this->isCashMethod($method) ? $amount : 0,
            'bank_amount' => $this->isBankMethod($method) ? $amount : 0,
            'inventory_amount' => $amount,
            'audit_note' => $returnOrder->type === ReturnOrderType::Purchase
                ? 'Retur pembelian mengurangi nilai pembelian/persediaan.'
                : 'Retur penjualan mengurangi pendapatan.',
            'notes' => $returnOrder->approval_notes ?? $returnOrder->notes,
            'meta' => [
                'return_type' => $returnOrder->type->value,
                'source_sale_number' => $returnOrder->sale?->sale_number,
                'source_purchase_number' => $returnOrder->purchaseOrder?->purchase_number,
            ],
        ]);
    }

    public function recordExchangeSettlement(ReturnOrder $returnOrder, User $actor): ?FinancialRecord
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if ($returnOrder->type !== ReturnOrderType::Sale || $returnOrder->exchange_sale_id === null) {
            return null;
        }

        $returnOrder->loadMissing([
            'patient:id,patient_number,name',
            'sale:id,sale_number,payment_method',
            'exchangeSale:id,sale_number,payment_method,grand_total',
        ]);

        $difference = $this->money($returnOrder->difference_amount);
        if (abs($difference) < 0.01) {
            return null;
        }

        $amount = abs($difference);
        $method = $returnOrder->exchangeSale?->payment_method?->value
            ?? $returnOrder->sale?->payment_method?->value;
        $isMoreExpensive = $difference > 0;

        return $this->recordForReference($returnOrder, FinancialRecordType::CustomerExchangeSettlement, [
            'branch_id' => $returnOrder->branch_id,
            'created_by' => $actor->id,
            'reference_number' => $returnOrder->return_number,
            'direction' => $isMoreExpensive ? FinancialRecordDirection::Income : FinancialRecordDirection::Reversal,
            'account_type' => $this->accountTypeForMethod($method),
            'payment_method' => $method,
            'payment_status' => FinancialPaymentStatus::Paid,
            'transaction_date' => $returnOrder->settled_at ?? $returnOrder->return_date ?? now(),
            'party_type' => $returnOrder->patient_id ? 'patient' : 'customer',
            'party_id' => $returnOrder->patient_id,
            'party_name' => $returnOrder->patient?->name ?? 'Umum',
            'subtotal' => $amount,
            'discount_total' => 0,
            'tax_base_total' => $amount,
            'tax_total' => 0,
            'grand_total' => $amount,
            'paid_amount' => $amount,
            'cash_amount' => $this->isCashMethod($method) ? $amount : 0,
            'bank_amount' => $this->isBankMethod($method) ? $amount : 0,
            'audit_note' => $isMoreExpensive
                ? 'Selisih exchange customer lebih mahal dicatat sebagai pembayaran tambahan.'
                : 'Selisih exchange customer lebih murah dicatat sebagai refund difference, tanpa auto refund.',
            'notes' => $returnOrder->settlement_notes ?? $returnOrder->notes,
            'meta' => [
                'source_sale_number' => $returnOrder->sale?->sale_number,
                'exchange_sale_number' => $returnOrder->exchangeSale?->sale_number,
                'return_amount' => $this->money($returnOrder->return_amount),
                'exchange_amount' => $this->money($returnOrder->exchange_amount),
                'difference_amount' => $difference,
                'difference_type' => $returnOrder->difference_type,
                'settlement_status' => $returnOrder->settlement_status,
            ],
        ]);
    }

    public function recordSupplierDebtCreated(SupplierDebt $debt, User $actor): FinancialRecord
    {
        $actor->authorizeBranch($debt->branch_id);
        $debt->loadMissing(['supplier:id,code,name']);

        return $this->recordForReference($debt, FinancialRecordType::SupplierDebtCreated, [
            'branch_id' => $debt->branch_id,
            'created_by' => $actor->id,
            'reference_number' => $debt->invoice_number,
            'direction' => FinancialRecordDirection::Payable,
            'account_type' => FinancialAccountType::Payable,
            'payment_method' => 'credit',
            'payment_status' => $this->paymentStatus((float) $debt->paid_amount, (float) $debt->amount),
            'transaction_date' => $debt->invoice_date ?? now(),
            'party_type' => 'supplier',
            'party_id' => $debt->supplier_id,
            'party_name' => $debt->supplier?->name,
            'grand_total' => $debt->amount,
            'paid_amount' => $debt->paid_amount,
            'outstanding_amount' => $debt->remaining_amount,
            'payable_amount' => $debt->remaining_amount,
            'audit_note' => 'Hutang supplier manual dicatat sebagai payable.',
            'notes' => $debt->notes,
        ]);
    }

    public function recordSupplierDebtPayment(SupplierDebtPayment $payment, User $actor): FinancialRecord
    {
        $payment->loadMissing(['debt.supplier:id,code,name']);
        $actor->authorizeBranch($payment->debt?->branch_id);
        $amount = $this->money($payment->amount);

        return $this->recordForReference($payment, FinancialRecordType::SupplierDebtPayment, [
            'branch_id' => $payment->debt?->branch_id,
            'created_by' => $actor->id,
            'reference_number' => $payment->reference_number ?: $payment->debt?->invoice_number,
            'direction' => FinancialRecordDirection::Expense,
            'account_type' => $this->accountTypeForMethod($payment->payment_method),
            'payment_method' => $payment->payment_method,
            'payment_status' => FinancialPaymentStatus::Paid,
            'transaction_date' => $payment->payment_date ?? now(),
            'party_type' => 'supplier',
            'party_id' => $payment->debt?->supplier_id,
            'party_name' => $payment->debt?->supplier?->name,
            'grand_total' => $amount,
            'paid_amount' => $amount,
            'cash_amount' => $this->isCashMethod($payment->payment_method) ? $amount : 0,
            'bank_amount' => $this->isBankMethod($payment->payment_method) ? $amount : 0,
            'audit_note' => 'Pembayaran hutang supplier mengurangi kas/bank.',
            'notes' => $payment->notes,
            'meta' => ['supplier_debt_id' => $payment->supplier_debt_id],
        ]);
    }

    public function recordCreditNoteRegistered(CreditNote $creditNote, User $actor): FinancialRecord
    {
        $actor->authorizeBranch($creditNote->branch_id);
        $creditNote->loadMissing(['supplier:id,code,name', 'returnOrder:id,return_number']);
        $amount = $this->money($creditNote->initial_amount);

        return $this->recordForReference($creditNote, FinancialRecordType::CreditNoteRegistered, [
            'branch_id' => $creditNote->branch_id,
            'created_by' => $actor->id,
            'reference_number' => $creditNote->credit_note_number,
            'direction' => FinancialRecordDirection::Receivable,
            'account_type' => FinancialAccountType::Receivable,
            'payment_method' => 'credit_note',
            'payment_status' => FinancialPaymentStatus::Unpaid,
            'transaction_date' => $creditNote->issued_date ?? now(),
            'party_type' => 'supplier',
            'party_id' => $creditNote->supplier_id,
            'party_name' => $creditNote->supplier?->name,
            'grand_total' => $amount,
            'outstanding_amount' => $amount,
            'receivable_amount' => $amount,
            'audit_note' => 'Credit note supplier dicatat sebagai hak kredit administratif.',
            'notes' => $creditNote->notes,
            'meta' => [
                'return_order_id' => $creditNote->return_order_id,
                'return_number' => $creditNote->returnOrder?->return_number,
                'expired_at' => $creditNote->expired_at?->toDateString(),
            ],
        ]);
    }

    public function recordCreditNoteUsage(CreditNoteLedger $ledger, User $actor): FinancialRecord
    {
        $ledger->loadMissing(['creditNote.supplier:id,code,name', 'purchaseOrder:id,purchase_number']);
        $actor->authorizeBranch($ledger->creditNote?->branch_id);
        $amount = $this->money($ledger->debit_amount);

        return $this->recordForReference($ledger, FinancialRecordType::CreditNoteUsage, [
            'branch_id' => $ledger->creditNote?->branch_id,
            'created_by' => $actor->id,
            'reference_number' => $ledger->reference_number ?: $ledger->creditNote?->credit_note_number,
            'direction' => FinancialRecordDirection::Reversal,
            'account_type' => FinancialAccountType::Payable,
            'payment_method' => 'credit_note',
            'payment_status' => FinancialPaymentStatus::Paid,
            'transaction_date' => $ledger->entry_date ?? now(),
            'party_type' => 'supplier',
            'party_id' => $ledger->supplier_id,
            'party_name' => $ledger->creditNote?->supplier?->name,
            'grand_total' => $amount,
            'paid_amount' => $amount,
            'payable_amount' => $amount,
            'audit_note' => 'Credit note supplier digunakan untuk mengurangi payable supplier.',
            'notes' => $ledger->notes,
            'meta' => [
                'credit_note_id' => $ledger->credit_note_id,
                'credit_note_number' => $ledger->creditNote?->credit_note_number,
                'purchase_order_id' => $ledger->purchase_order_id,
                'purchase_number' => $ledger->purchaseOrder?->purchase_number,
                'ledger_meta' => $ledger->meta,
                'balance_after' => $ledger->balance_after,
            ],
        ]);
    }

    public function recordPatientReceivableCreated(PatientReceivable $receivable, User $actor): FinancialRecord
    {
        $actor->authorizeBranch($receivable->branch_id);
        $receivable->loadMissing(['patient:id,patient_number,name']);

        return $this->recordForReference($receivable, FinancialRecordType::PatientReceivableCreated, [
            'branch_id' => $receivable->branch_id,
            'created_by' => $actor->id,
            'reference_number' => $receivable->invoice_number,
            'direction' => FinancialRecordDirection::Receivable,
            'account_type' => FinancialAccountType::Receivable,
            'payment_method' => 'credit',
            'payment_status' => $this->paymentStatus((float) $receivable->paid_amount, (float) $receivable->amount),
            'transaction_date' => $receivable->invoice_date ?? now(),
            'party_type' => 'patient',
            'party_id' => $receivable->patient_id,
            'party_name' => $receivable->patient?->name,
            'grand_total' => $receivable->amount,
            'paid_amount' => $receivable->paid_amount,
            'outstanding_amount' => $receivable->remaining_amount,
            'receivable_amount' => $receivable->remaining_amount,
            'audit_note' => 'Piutang pasien manual dicatat sebagai receivable.',
            'notes' => $receivable->notes,
        ]);
    }

    public function recordPatientReceivablePayment(PatientReceivablePayment $payment, User $actor): FinancialRecord
    {
        $payment->loadMissing(['receivable.patient:id,patient_number,name']);
        $actor->authorizeBranch($payment->receivable?->branch_id);
        $amount = $this->money($payment->amount);

        return $this->recordForReference($payment, FinancialRecordType::PatientReceivablePayment, [
            'branch_id' => $payment->receivable?->branch_id,
            'created_by' => $actor->id,
            'reference_number' => $payment->reference_number ?: $payment->receivable?->invoice_number,
            'direction' => FinancialRecordDirection::Income,
            'account_type' => $this->accountTypeForMethod($payment->payment_method),
            'payment_method' => $payment->payment_method,
            'payment_status' => FinancialPaymentStatus::Paid,
            'transaction_date' => $payment->payment_date ?? now(),
            'party_type' => 'patient',
            'party_id' => $payment->receivable?->patient_id,
            'party_name' => $payment->receivable?->patient?->name,
            'grand_total' => $amount,
            'paid_amount' => $amount,
            'cash_amount' => $this->isCashMethod($payment->payment_method) ? $amount : 0,
            'bank_amount' => $this->isBankMethod($payment->payment_method) ? $amount : 0,
            'audit_note' => 'Pembayaran piutang pasien menambah kas/bank.',
            'notes' => $payment->notes,
            'meta' => ['patient_receivable_id' => $payment->patient_receivable_id],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordOperationalExpense(array $data, User $actor): FinancialRecord
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);
        $referenceNumber = strtoupper(str_replace(' ', '-', trim((string) ($data['reference_number'] ?? ''))));
        $notes = trim((string) ($data['notes'] ?? ''));

        if ($referenceNumber === '') {
            throw ValidationException::withMessages([
                'reference_number' => 'Nomor dokumen sumber wajib diisi.',
            ]);
        }

        if ($notes === '') {
            throw ValidationException::withMessages([
                'notes' => 'Catatan atau justifikasi pengeluaran wajib diisi.',
            ]);
        }

        $data['reference_number'] = $referenceNumber;
        $data['notes'] = $notes;

        /** @var FinancialRecord $record */
        $record = $this->idempotencyService->execute(
            'financial:operational-expense',
            $data['idempotency_key'] ?? null,
            $actor,
            $data,
            function () use ($data, $actor): FinancialRecord {
                $amount = $this->money($data['amount']);
                $date = Carbon::parse($data['transaction_date'] ?? now());
                $duplicate = FinancialRecord::query()
                    ->where('transaction_type', FinancialRecordType::OperationalExpense->value)
                    ->where('reference_number', $data['reference_number'])
                    ->when(
                        ($data['branch_id'] ?? null) === null,
                        fn (Builder $query): Builder => $query->whereNull('branch_id'),
                        fn (Builder $query): Builder => $query->where('branch_id', $data['branch_id'])
                    )
                    ->lockForUpdate()
                    ->first(['id']);

                if ($duplicate instanceof FinancialRecord) {
                    throw ValidationException::withMessages([
                        'reference_number' => 'Nomor dokumen sumber sudah pernah dicatat sebagai pengeluaran operasional pada cabang ini.',
                    ]);
                }

                return FinancialRecord::query()->create([
                    'branch_id' => $data['branch_id'] ?? null,
                    'created_by' => $actor->id,
                    'record_number' => $this->nextRecordNumber($date),
                    'reference_number' => $data['reference_number'],
                    'transaction_type' => FinancialRecordType::OperationalExpense,
                    'direction' => FinancialRecordDirection::Expense,
                    'account_type' => $this->accountTypeForMethod($data['payment_method']),
                    'payment_method' => $data['payment_method'],
                    'payment_status' => FinancialPaymentStatus::Paid,
                    'status' => FinancialRecordStatus::Posted,
                    'transaction_date' => $date,
                    'expense_category' => OperationalExpenseCategory::from($data['expense_category']),
                    'grand_total' => $amount,
                    'paid_amount' => $amount,
                    'cash_amount' => $this->isCashMethod($data['payment_method']) ? $amount : 0,
                    'bank_amount' => $this->isBankMethod($data['payment_method']) ? $amount : 0,
                    'audit_note' => 'Pengeluaran operasional dicatat manual oleh user.',
                    'notes' => $data['notes'],
                ]);
            },
            'reference_number'
        );

        return $record;
    }

    public function voidReference(Model $reference, FinancialRecordType $type, User $actor, ?string $note = null): void
    {
        $records = FinancialRecord::query()
            ->where('reference_type', $reference->getMorphClass())
            ->where('reference_id', $reference->getKey())
            ->where('transaction_type', $type->value)
            ->get(['id', 'branch_id']);

        $records->each(fn (FinancialRecord $record) => $actor->authorizeBranch($record->branch_id));

        FinancialRecord::query()
            ->whereKey($records->pluck('id'))
            ->update([
                'status' => FinancialRecordStatus::Voided->value,
                'payment_status' => FinancialPaymentStatus::Cancelled->value,
                'audit_note' => $note ?: 'Record keuangan dibatalkan mengikuti transaksi sumber.',
                'updated_at' => now(),
            ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recordForReference(Model $reference, FinancialRecordType $type, array $attributes): FinancialRecord
    {
        return DB::transaction(function () use ($reference, $type, $attributes): FinancialRecord {
            $record = FinancialRecord::query()
                ->where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey())
                ->where('transaction_type', $type->value)
                ->lockForUpdate()
                ->first();

            $date = Carbon::parse($attributes['transaction_date'] ?? now());
            $payload = array_merge($attributes, [
                'reference_type' => $reference->getMorphClass(),
                'reference_id' => $reference->getKey(),
                'transaction_type' => $type,
                'status' => $attributes['status'] ?? FinancialRecordStatus::Posted,
                'transaction_date' => $date,
            ]);

            if ($record === null) {
                $payload['record_number'] = $this->nextRecordNumber($date);

                return FinancialRecord::query()->create($payload);
            }

            $record->fill($payload)->save();

            return $record->refresh();
        });
    }

    private function taxBaseTotal(iterable $items, string $column = 'tax_base', int $precision = 4): float
    {
        $total = 0.0;

        foreach ($items as $item) {
            $total += (float) ($item->{$column} ?? 0);
        }

        return round($total, $precision);
    }

    /**
     * @return array{cash_amount: float, bank_amount: float, receivable_amount: float, paid_amount: float, account_type: FinancialAccountType, payments: array<int, array<string, mixed>>}
     */
    private function salePaymentAllocation(Sale $sale): array
    {
        $grandTotal = $this->money($sale->grand_total);
        $change = $this->money($sale->change_amount);
        $cashAmount = 0.0;
        $bankAmount = 0.0;
        $payments = [];

        if ($sale->payment_method === SalePaymentMethod::Mixed) {
            $cashRaw = 0.0;

            $sale->payments->each(function (SalePayment $payment) use (&$cashRaw, &$bankAmount, &$payments): void {
                $amount = $this->money($payment->amount);
                $payments[] = [
                    'method' => $payment->payment_method->value,
                    'amount' => $amount,
                    'reference_number' => $payment->reference_number,
                ];

                if ($payment->payment_method === SalePaymentMethod::Cash) {
                    $cashRaw += $amount;

                    return;
                }

                $bankAmount += $amount;
            });

            $cashAmount = max(round($cashRaw - $change, 2), 0);
            $bankAmount = min($bankAmount, max(round($grandTotal - $cashAmount, 2), 0));
        } elseif ($sale->payment_method === SalePaymentMethod::Cash) {
            $cashAmount = $grandTotal;
        } elseif ($sale->payment_method === SalePaymentMethod::Credit) {
            $cashAmount = min($this->money($sale->paid_amount), $grandTotal);
            if ($cashAmount > 0) {
                $payments[] = [
                    'method' => 'credit_down_payment',
                    'amount' => $cashAmount,
                    'reference_number' => null,
                ];
            }
        } elseif ($sale->payment_method !== SalePaymentMethod::Credit) {
            $bankAmount = $grandTotal;
        }

        $paidAmount = min(round($cashAmount + $bankAmount, 2), $grandTotal);
        $receivableAmount = max(round($grandTotal - $paidAmount, 2), 0);
        $accountType = match (true) {
            ($cashAmount > 0 || $bankAmount > 0) && $receivableAmount > 0 => FinancialAccountType::Mixed,
            $cashAmount > 0 && $bankAmount > 0 => FinancialAccountType::Mixed,
            $cashAmount > 0 => FinancialAccountType::Cash,
            $bankAmount > 0 => FinancialAccountType::Bank,
            $receivableAmount > 0 => FinancialAccountType::Receivable,
            default => FinancialAccountType::None,
        };

        return [
            'cash_amount' => round($cashAmount, 2),
            'bank_amount' => round($bankAmount, 2),
            'receivable_amount' => round($receivableAmount, 2),
            'paid_amount' => $paidAmount,
            'account_type' => $accountType,
            'payments' => $payments,
        ];
    }

    private function paymentStatus(float $paidAmount, float $grandTotal): FinancialPaymentStatus
    {
        if ($paidAmount <= 0) {
            return FinancialPaymentStatus::Unpaid;
        }

        if ($paidAmount + 0.000001 >= $grandTotal) {
            return FinancialPaymentStatus::Paid;
        }

        return FinancialPaymentStatus::Partial;
    }

    private function accountTypeForPurchase(
        string $method,
        float $paidAmount,
        float $outstanding,
        float $cashAmount = 0,
        float $bankAmount = 0,
        float $creditNoteAmount = 0
    ): FinancialAccountType {
        if ($creditNoteAmount > 0 && ($cashAmount > 0 || $bankAmount > 0)) {
            return FinancialAccountType::Mixed;
        }

        if ($creditNoteAmount > 0) {
            return $outstanding > 0 ? FinancialAccountType::Mixed : FinancialAccountType::None;
        }

        if ($cashAmount > 0 && $bankAmount > 0) {
            return FinancialAccountType::Mixed;
        }

        if ($cashAmount > 0) {
            return $outstanding > 0 ? FinancialAccountType::Mixed : FinancialAccountType::Cash;
        }

        if ($bankAmount > 0) {
            return $outstanding > 0 ? FinancialAccountType::Mixed : FinancialAccountType::Bank;
        }

        if ($paidAmount > 0 && $outstanding > 0) {
            return FinancialAccountType::Mixed;
        }

        return $outstanding > 0 ? FinancialAccountType::Payable : $this->accountTypeForMethod($method);
    }

    private function accountTypeForMethod(?string $method): FinancialAccountType
    {
        if ($this->isCashMethod($method)) {
            return FinancialAccountType::Cash;
        }

        if ($this->isBankMethod($method)) {
            return FinancialAccountType::Bank;
        }

        if (in_array($method, ['credit', 'tempo', 'payable'], true)) {
            return FinancialAccountType::Payable;
        }

        return FinancialAccountType::None;
    }

    private function isCashMethod(?string $method): bool
    {
        return in_array($method, ['cash', 'tunai'], true);
    }

    private function isBankMethod(?string $method): bool
    {
        return in_array($method, ['transfer', 'qris', 'debit_card', 'credit_card', 'e_wallet', 'card', 'bank'], true);
    }

    private function money(mixed $value): float
    {
        return round((float) $value, 2);
    }

    private function nextRecordNumber(Carbon $date): string
    {
        return $this->documentNumberService->resolve(
            'financial-record',
            null,
            'financial_records',
            'record_number',
            null,
            $date
        );
    }
}
