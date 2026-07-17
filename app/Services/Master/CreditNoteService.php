<?php

namespace App\Services\Master;

use App\Enums\CreditNoteLedgerType;
use App\Enums\CreditNoteStatus;
use App\Enums\FinancialRecordType;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\ReturnReason;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use App\Services\Foundation\PolicyEngine;
use App\Support\TransactionRetry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreditNoteService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly FinancialRecordingService $financialRecordingService,
        private readonly AuditTrailService $auditTrailService,
        private readonly PolicyEngine $policyEngine,
        private readonly TransactionRetry $transactionRetry
    ) {}

    /**
     * @return Builder<CreditNote>
     */
    public function query(array $filters = []): Builder
    {
        return CreditNote::query()
            ->with(['branch:id,code,name', 'supplier:id,code,name', 'returnOrder:id,return_number,status', 'purchaseOrder:id,purchase_number', 'registrar:id,name'])
            ->when($filters['supplier_id'] ?? null, fn (Builder $query, string $supplierId): Builder => $query->where('supplier_id', $supplierId))
            ->when($filters['branch_id'] ?? null, fn (Builder $query, string $branchId): Builder => $query->where('branch_id', $branchId))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status): Builder => $query->where('status', $status))
            ->when($filters['expired'] ?? null, function (Builder $query, string $expired): void {
                if ($expired === 'yes') {
                    $query->whereNotNull('expired_at')->whereDate('expired_at', '<', now()->toDateString());
                } elseif ($expired === 'near') {
                    $query->whereNotNull('expired_at')
                        ->whereDate('expired_at', '>=', now()->toDateString())
                        ->whereDate('expired_at', '<=', now()->addDays(max($this->reminderDays()))->toDateString());
                }
            })
            ->latest('issued_date')
            ->latest('id');
    }

    /**
     * @return Builder<CreditNoteLedger>
     */
    public function ledgerQuery(array $filters = []): Builder
    {
        return CreditNoteLedger::query()
            ->whereHas('creditNote')
            ->with(['creditNote:id,credit_note_number,status', 'supplier:id,code,name', 'purchaseOrder:id,purchase_number', 'returnOrder:id,return_number', 'creator:id,name'])
            ->when($filters['supplier_id'] ?? null, fn (Builder $query, string $supplierId): Builder => $query->where('supplier_id', $supplierId))
            ->when($filters['credit_note_id'] ?? null, fn (Builder $query, string $creditNoteId): Builder => $query->where('credit_note_id', $creditNoteId))
            ->when($filters['entry_type'] ?? null, fn (Builder $query, string $entryType): Builder => $query->where('entry_type', $entryType))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('entry_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('entry_date', '<=', $date))
            ->latest('entry_date')
            ->latest('id');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function registrationOptions(): Collection
    {
        $reasonLabels = ReturnReason::query()
            ->where('is_active', true)
            ->pluck('name', 'code');

        return ReturnOrder::query()
            ->with([
                'supplier:id,code,name',
                'purchaseOrder:id,purchase_number,supplier_invoice_number',
                'goodsReceipt:id,receipt_number,supplier_invoice_number',
                'items:id,return_order_id,medicine_id,quantity,unit_price,discount_amount,tax_base,tax_percent,tax_mode,tax_amount,line_total,reason_code,reason,notes',
                'items.medicine:id,name',
            ])
            ->where('type', ReturnOrderType::Purchase->value)
            ->whereIn('status', [
                ReturnOrderStatus::WaitingCreditNote->value,
                ReturnOrderStatus::ReceivedBySupplier->value,
                ReturnOrderStatus::Approved->value,
            ])
            ->doesntHave('creditNote')
            ->latest('id')
            ->limit(200)
            ->get([
                'id',
                'purchase_order_id',
                'goods_receipt_id',
                'supplier_id',
                'return_number',
                'return_note_number',
                'return_date',
                'subtotal',
                'credit_note_amount',
                'credit_note_number',
                'credit_note_date',
                'credit_note_reference',
                'supplier_invoice_number',
                'outstanding_credit_amount',
                'document_notes',
                'notes',
                'status',
            ])
            ->map(fn (ReturnOrder $returnOrder): array => $this->registrationOptionPayload($returnOrder, $reasonLabels->all()))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registerFromReturn(ReturnOrder $returnOrder, User $actor, array $data = []): CreditNote
    {
        $actor->authorizeBranch($returnOrder->branch_id);

        if ($returnOrder->type !== ReturnOrderType::Purchase) {
            throw ValidationException::withMessages(['return_order_id' => 'Credit note hanya dapat dibuat dari retur supplier.']);
        }

        if ($returnOrder->hasRegisteredCreditNote()) {
            throw ValidationException::withMessages(['return_order_id' => 'Supplier Return ini sudah memiliki Credit Note terdaftar.']);
        }

        if (! in_array($returnOrder->status, [
            ReturnOrderStatus::WaitingCreditNote,
            ReturnOrderStatus::ReceivedBySupplier,
            ReturnOrderStatus::Approved,
        ], true)) {
            throw ValidationException::withMessages(['return_order_id' => 'Credit note hanya dapat dibuat setelah retur supplier siap credit note.']);
        }

        return DB::transaction(function () use ($returnOrder, $actor, $data): CreditNote {
            $returnOrder = ReturnOrder::query()
                ->with(['supplier:id,code,name', 'purchaseOrder:id,purchase_number,supplier_invoice_number', 'goodsReceipt:id,supplier_invoice_number'])
                ->lockForUpdate()
                ->findOrFail($returnOrder->id);

            $existing = CreditNote::query()
                ->where('return_order_id', $returnOrder->id)
                ->lockForUpdate()
                ->first();

            if ($existing instanceof CreditNote) {
                throw ValidationException::withMessages(['return_order_id' => 'Supplier Return ini sudah memiliki Credit Note terdaftar.']);
            }

            $issuedDate = CarbonImmutable::parse($data['issued_date'] ?? $data['credit_note_date'] ?? $returnOrder->credit_note_date ?? now());
            $effectiveDate = CarbonImmutable::parse($data['effective_date'] ?? $issuedDate);
            $amountSource = $data['initial_amount'] ?? $data['credit_note_amount'] ?? null;
            if ($amountSource === null || $amountSource === '') {
                $amountSource = (float) $returnOrder->credit_note_amount > 0
                    ? $returnOrder->credit_note_amount
                    : $returnOrder->subtotal;
            }
            $amount = round((float) $amountSource, 2);
            $returnValue = round((float) $returnOrder->subtotal, 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages(['initial_amount' => 'Nilai credit note harus lebih besar dari nol.']);
            }

            if ($amount > $returnValue) {
                throw ValidationException::withMessages([
                    'credit_note_amount' => 'Nilai Credit Note tidak boleh melebihi nilai Supplier Return sebesar '.currency($returnValue).'.',
                ]);
            }

            $number = $this->documentNumberService->resolve(
                'credit-note',
                $data['credit_note_number'] ?? $returnOrder->credit_note_number,
                'credit_notes',
                'credit_note_number',
                null,
                $issuedDate
            );

            $creditNote = CreditNote::query()->create([
                'branch_id' => $returnOrder->branch_id,
                'supplier_id' => $returnOrder->supplier_id,
                'return_order_id' => $returnOrder->id,
                'purchase_order_id' => $returnOrder->purchase_order_id,
                'registered_by' => $actor->id,
                'credit_note_number' => $number,
                'supplier_invoice_number' => $returnOrder->supplier_invoice_number
                    ?: $returnOrder->goodsReceipt?->supplier_invoice_number
                    ?: $returnOrder->purchaseOrder?->supplier_invoice_number,
                'invoice_reference' => ($data['invoice_reference'] ?? null)
                    ?: $returnOrder->credit_note_reference
                    ?: $returnOrder->supplier_invoice_number
                    ?: $returnOrder->goodsReceipt?->supplier_invoice_number
                    ?: $returnOrder->purchaseOrder?->supplier_invoice_number
                    ?: $returnOrder->purchaseOrder?->purchase_number,
                'issued_date' => $issuedDate->toDateString(),
                'effective_date' => $effectiveDate->toDateString(),
                'expired_at' => $this->resolveExpiredDate($effectiveDate, $data['expired_at'] ?? null),
                'initial_amount' => $amount,
                'status' => CreditNoteStatus::Active,
                'registered_at' => now(),
                'notes' => ($data['notes'] ?? null) ?: $returnOrder->document_notes ?: $returnOrder->notes,
                'meta' => [
                    'source' => 'supplier_return',
                    'return_number' => $returnOrder->return_number,
                    'module' => '001C',
                ],
            ]);

            $ledger = $this->recordLedger($creditNote, CreditNoteLedgerType::Registration, $amount, $actor, [
                'return_order_id' => $returnOrder->id,
                'purchase_order_id' => $returnOrder->purchase_order_id,
                'reference' => $returnOrder,
                'reference_number' => $returnOrder->return_number,
                'notes' => 'Credit note registered from supplier return.',
            ]);

            $financialRecord = $this->financialRecordingService->recordCreditNoteRegistered($creditNote->refresh(), $actor);
            $ledger->forceFill(['financial_record_id' => $financialRecord->id])->save();
            $this->syncReturnOrderRegistration($returnOrder, $creditNote, $actor);
            $this->audit($creditNote, 'credit-note.registered', 'registered', $actor, null, [
                'credit_note_number' => $creditNote->credit_note_number,
                'supplier_id' => $creditNote->supplier_id,
                'initial_amount' => $amount,
                'return_order_id' => $returnOrder->id,
            ], 'Credit note supplier registered from supplier return.');

            return $creditNote->load(['supplier', 'returnOrder', 'ledgers']);
        });
    }

    /**
     * @param  array<string, string>  $reasonLabels
     * @return array<string, mixed>
     */
    private function registrationOptionPayload(ReturnOrder $returnOrder, array $reasonLabels): array
    {
        $returnValue = round((float) $returnOrder->subtotal, 2);
        $outstanding = min(
            round((float) ($returnOrder->outstanding_credit_amount ?: $returnValue), 2),
            $returnValue
        );
        $suggestedAmount = min(
            round((float) ($returnOrder->credit_note_amount ?: $outstanding ?: $returnValue), 2),
            $returnValue
        );
        $taxBaseTotal = round((float) $returnOrder->items->sum('tax_base'), 2);
        $taxTotal = round((float) $returnOrder->items->sum('tax_amount'), 2);
        $invoiceReference = $returnOrder->credit_note_reference
            ?: $returnOrder->supplier_invoice_number
            ?: $returnOrder->goodsReceipt?->supplier_invoice_number
            ?: $returnOrder->purchaseOrder?->supplier_invoice_number
            ?: $returnOrder->purchaseOrder?->purchase_number;

        return [
            'id' => $returnOrder->id,
            'return_number' => $returnOrder->return_number,
            'return_note_number' => $returnOrder->return_note_number,
            'return_date' => $returnOrder->return_date?->toDateString(),
            'return_date_label' => date_id($returnOrder->return_date),
            'supplier_id' => $returnOrder->supplier_id,
            'supplier_code' => $returnOrder->supplier?->code,
            'supplier_name' => $returnOrder->supplier?->name,
            'purchase_order_id' => $returnOrder->purchase_order_id,
            'purchase_number' => $returnOrder->purchaseOrder?->purchase_number,
            'goods_receipt_id' => $returnOrder->goods_receipt_id,
            'goods_receipt_number' => $returnOrder->goodsReceipt?->receipt_number,
            'supplier_invoice_number' => $returnOrder->supplier_invoice_number
                ?: $returnOrder->goodsReceipt?->supplier_invoice_number
                ?: $returnOrder->purchaseOrder?->supplier_invoice_number,
            'invoice_reference' => $invoiceReference,
            'return_value' => $returnValue,
            'return_value_label' => currency($returnValue),
            'outstanding_credit' => $outstanding,
            'outstanding_credit_label' => currency($outstanding),
            'suggested_credit_note_amount' => $suggestedAmount,
            'suggested_credit_note_amount_label' => currency($suggestedAmount),
            'total_quantity' => round((float) $returnOrder->items->sum('quantity'), 2),
            'total_quantity_label' => number($returnOrder->items->sum('quantity'), 2),
            'tax_base_total' => $taxBaseTotal,
            'tax_base_total_label' => currency($taxBaseTotal),
            'tax_total' => $taxTotal,
            'tax_total_label' => currency($taxTotal),
            'credit_note_number' => $returnOrder->credit_note_number,
            'credit_note_date' => $returnOrder->credit_note_date?->toDateString(),
            'notes' => $returnOrder->document_notes ?: $returnOrder->notes,
            'status' => $returnOrder->status->value,
            'status_label' => $returnOrder->status->label(),
            'items' => $returnOrder->items->map(function ($item) use ($reasonLabels): array {
                $reason = $item->reason
                    ?: ($reasonLabels[$item->reason_code] ?? ($item->reason_code ? str($item->reason_code)->replace('_', ' ')->title()->toString() : '-'));

                return [
                    'medicine_name' => $item->medicine?->name ?? '-',
                    'quantity' => (float) $item->quantity,
                    'quantity_label' => number($item->quantity, 2),
                    'unit_price' => round((float) $item->unit_price, 2),
                    'unit_price_label' => currency((float) $item->unit_price),
                    'discount_amount' => round((float) $item->discount_amount, 2),
                    'discount_amount_label' => currency((float) $item->discount_amount),
                    'tax_base' => round((float) $item->tax_base, 2),
                    'tax_base_label' => currency((float) $item->tax_base),
                    'tax_percent' => round((float) $item->tax_percent, 2),
                    'tax_mode' => $item->tax_mode,
                    'tax_amount' => round((float) $item->tax_amount, 2),
                    'tax_amount_label' => currency((float) $item->tax_amount),
                    'reason' => $reason,
                    'line_total' => round((float) $item->line_total, 2),
                    'line_total_label' => currency((float) $item->line_total),
                    'notes' => $item->notes,
                ];
            })->values()->all(),
        ];
    }

    private function syncReturnOrderRegistration(ReturnOrder $returnOrder, CreditNote $creditNote, User $actor): void
    {
        $balance = $this->balance($creditNote);
        $before = [
            'status' => $returnOrder->status->value,
            'credit_note_number' => $returnOrder->credit_note_number,
            'credit_settlement_status' => $returnOrder->credit_settlement_status,
        ];
        $history = $returnOrder->shipping_history ?? [];
        $history[] = [
            'event' => 'credit_note_created',
            'event_label' => 'Nota Kredit Terdaftar',
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'at' => now()->toDateTimeString(),
            'meta' => [
                'credit_note_id' => $creditNote->id,
                'credit_note_number' => $creditNote->credit_note_number,
                'credit_note_amount' => (float) $creditNote->initial_amount,
            ],
        ];

        $returnOrder->forceFill([
            'status' => ReturnOrderStatus::CreditNoteRegistered,
            'credit_note_created_by' => $actor->id,
            'credit_note_created_at' => now(),
            'credit_note_number' => $creditNote->credit_note_number,
            'credit_note_date' => $creditNote->issued_date?->toDateString(),
            'credit_note_reference' => $creditNote->invoice_reference,
            'credit_note_amount' => $creditNote->initial_amount,
            'outstanding_credit_amount' => $balance,
            'credit_balance_amount' => $balance,
            'credit_settlement_status' => 'credit_note_created',
            'shipping_history' => array_values($history),
        ])->save();

        $this->auditTrailService->record(
            'return.credit_note_created',
            'credit_note_created',
            $actor->id,
            'returns',
            $returnOrder,
            $before,
            [
                'status' => ReturnOrderStatus::CreditNoteRegistered->value,
                'credit_note_id' => $creditNote->id,
                'credit_note_number' => $creditNote->credit_note_number,
                'credit_note_amount' => (float) $creditNote->initial_amount,
            ],
            'Credit Note supplier terdaftar dan Supplier Return siap diselesaikan.'
        );
    }

    private function syncReturnOrderCancellation(CreditNote $creditNote, User $actor, ?string $reason): void
    {
        if ($creditNote->return_order_id === null) {
            return;
        }

        $returnOrder = ReturnOrder::query()->lockForUpdate()->find($creditNote->return_order_id);
        if (! $returnOrder instanceof ReturnOrder) {
            return;
        }

        $before = [
            'status' => $returnOrder->status->value,
            'outstanding_credit_amount' => (float) $returnOrder->outstanding_credit_amount,
            'credit_balance_amount' => (float) $returnOrder->credit_balance_amount,
            'credit_settlement_status' => $returnOrder->credit_settlement_status,
        ];
        $history = $returnOrder->shipping_history ?? [];
        $history[] = [
            'event' => 'credit_note_cancelled',
            'event_label' => 'Credit Note Dibatalkan',
            'user_id' => $actor->id,
            'user_name' => $actor->name,
            'at' => now()->toDateTimeString(),
            'meta' => [
                'credit_note_id' => $creditNote->id,
                'credit_note_number' => $creditNote->credit_note_number,
                'reason' => $reason,
            ],
        ];

        $returnOrder->forceFill([
            'outstanding_credit_amount' => 0,
            'credit_balance_amount' => 0,
            'credit_settlement_status' => CreditNoteStatus::Cancelled->value,
            'shipping_history' => array_values($history),
        ])->save();

        $this->auditTrailService->record(
            'return.credit_note_cancelled',
            'credit_note_cancelled',
            $actor->id,
            'returns',
            $returnOrder,
            $before,
            [
                'status' => $returnOrder->status->value,
                'credit_note_id' => $creditNote->id,
                'credit_note_number' => $creditNote->credit_note_number,
                'outstanding_credit_amount' => 0,
                'credit_balance_amount' => 0,
                'credit_settlement_status' => CreditNoteStatus::Cancelled->value,
                'reason' => $reason,
            ],
            'Saldo Supplier Return disinkronkan setelah Credit Note dibatalkan.'
        );
    }

    /**
     * @return array{amount: float, entries: list<array<string, mixed>>}
     */
    public function syncPurchaseUsage(PurchaseOrder $purchase, User $actor, string $mode = 'none', float $requestedAmount = 0): array
    {
        $actor->authorizeBranch($purchase->branch_id);

        return $this->transactionRetry->run(function () use ($purchase, $actor, $mode, $requestedAmount): array {
            $purchase = PurchaseOrder::query()->lockForUpdate()->findOrFail($purchase->id);
            $this->releasePurchaseUsage($purchase, $actor, 'Credit note usage resynced for purchase.');

            $mode = in_array($mode, ['all', 'partial'], true) ? $mode : 'none';
            if ($mode === 'none') {
                return ['amount' => 0.0, 'entries' => []];
            }

            $maxUsage = max(round((float) $purchase->grand_total - (float) $purchase->cash_amount - (float) $purchase->bank_amount, 2), 0);
            if ($maxUsage <= 0) {
                return ['amount' => 0.0, 'entries' => []];
            }

            $available = $this->availableNotesForSupplier((int) $purchase->supplier_id, true);
            $availableBalance = round($available->sum(fn (CreditNote $creditNote): float => $this->balance($creditNote)), 2);
            $amount = $mode === 'all'
                ? min($availableBalance, $maxUsage)
                : round($requestedAmount, 2);

            if ($amount <= 0) {
                return ['amount' => 0.0, 'entries' => []];
            }

            if ($amount > $availableBalance + 0.000001) {
                throw ValidationException::withMessages(['credit_note_usage_amount' => 'Nominal penggunaan credit note melebihi saldo supplier.']);
            }

            if ($amount > $maxUsage + 0.000001) {
                throw ValidationException::withMessages(['credit_note_usage_amount' => 'Nominal penggunaan credit note melebihi sisa grand total pembelian.']);
            }

            $remaining = $amount;
            $entries = [];

            foreach ($available as $creditNote) {
                if ($remaining <= 0) {
                    break;
                }

                $balance = $this->balance($creditNote);
                $use = min($balance, $remaining);
                if ($use <= 0) {
                    continue;
                }

                $ledger = $this->recordLedger($creditNote, CreditNoteLedgerType::Usage, $use, $actor, [
                    'purchase_order_id' => $purchase->id,
                    'reference' => $purchase,
                    'reference_number' => $purchase->purchase_number,
                    'notes' => 'Credit note used for purchase.',
                ], false);

                $financialRecord = $this->financialRecordingService->recordCreditNoteUsage($ledger->refresh(), $actor);
                $ledger->forceFill(['financial_record_id' => $financialRecord->id])->save();

                $entries[] = [
                    'credit_note_id' => $creditNote->id,
                    'credit_note_number' => $creditNote->credit_note_number,
                    'amount' => round($use, 2),
                    'balance_after' => round((float) $ledger->balance_after, 2),
                    'expired_at' => $creditNote->expired_at?->toDateString(),
                ];

                $remaining = round($remaining - $use, 2);
            }

            $this->auditTrailService->record(
                'credit-note.used',
                'used',
                $actor->id,
                'credit-notes',
                $purchase,
                null,
                [
                    'purchase_order_id' => $purchase->id,
                    'purchase_number' => $purchase->purchase_number,
                    'amount' => $amount,
                    'entries' => $entries,
                ],
                'Credit note supplier digunakan untuk pembelian '.$purchase->purchase_number.'.'
            );

            return ['amount' => round($amount - max($remaining, 0), 2), 'entries' => $entries];
        }, 'credit_note_usage_amount');
    }

    public function releasePurchaseUsage(PurchaseOrder $purchase, User $actor, ?string $reason = null): void
    {
        $actor->authorizeBranch($purchase->branch_id);

        $usages = CreditNoteLedger::query()
            ->with('creditNote')
            ->where('purchase_order_id', $purchase->id)
            ->where('entry_type', CreditNoteLedgerType::Usage->value)
            ->get()
            ->groupBy('credit_note_id');

        foreach ($usages as $creditNoteId => $rows) {
            $used = round((float) $rows->sum('debit_amount'), 2);
            $released = round((float) CreditNoteLedger::query()
                ->where('purchase_order_id', $purchase->id)
                ->where('credit_note_id', $creditNoteId)
                ->where('entry_type', CreditNoteLedgerType::Adjustment->value)
                ->sum('credit_amount'), 2);
            $remainingRelease = round($used - $released, 2);

            if ($remainingRelease <= 0) {
                continue;
            }

            foreach ($rows as $row) {
                $this->financialRecordingService->voidReference(
                    $row,
                    FinancialRecordType::CreditNoteUsage,
                    $actor,
                    'Credit note usage dilepas karena purchase dibatalkan atau disinkronkan ulang.'
                );
            }

            $creditNote = CreditNote::query()->lockForUpdate()->find($creditNoteId);
            if (! $creditNote instanceof CreditNote || in_array($creditNote->status, [CreditNoteStatus::Expired, CreditNoteStatus::Cancelled], true)) {
                continue;
            }

            $this->recordLedger($creditNote, CreditNoteLedgerType::Adjustment, $remainingRelease, $actor, [
                'purchase_order_id' => $purchase->id,
                'reference' => $purchase,
                'reference_number' => $purchase->purchase_number,
                'notes' => $reason ?? 'Credit note usage released.',
            ]);
        }
    }

    /**
     * @return array{amount: float, entries: array<int, array<string, mixed>>}
     */
    public function useForSupplierDebtPayment(SupplierDebt $debt, SupplierDebtPayment $payment, User $actor, string $mode = 'none', float $requestedAmount = 0): array
    {
        $actor->authorizeBranch($debt->branch_id);

        return $this->transactionRetry->run(function () use ($debt, $payment, $actor, $mode, $requestedAmount): array {
            $debt = SupplierDebt::query()->lockForUpdate()->findOrFail($debt->id);
            $payment = SupplierDebtPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ((int) $payment->supplier_debt_id !== (int) $debt->id) {
                throw ValidationException::withMessages(['credit_note_usage_amount' => 'Pembayaran tidak sesuai dengan hutang supplier.']);
            }

            $mode = in_array($mode, ['all', 'partial'], true) ? $mode : 'none';
            if ($mode === 'none') {
                return ['amount' => 0.0, 'entries' => []];
            }

            $available = $this->availableNotesForSupplier((int) $debt->supplier_id, true);
            $availableBalance = round($available->sum(fn (CreditNote $creditNote): float => $this->balance($creditNote)), 2);
            $maxUsage = min(round((float) $debt->remaining_amount, 2), round((float) $payment->amount, 2));
            $amount = $mode === 'all'
                ? min($availableBalance, $maxUsage)
                : round($requestedAmount, 2);

            if ($amount <= 0) {
                return ['amount' => 0.0, 'entries' => []];
            }

            if ($amount > $availableBalance + 0.000001) {
                throw ValidationException::withMessages(['credit_note_usage_amount' => 'Nominal penggunaan credit note melebihi saldo supplier.']);
            }

            if ($amount > $maxUsage + 0.000001) {
                throw ValidationException::withMessages(['credit_note_usage_amount' => 'Nominal penggunaan credit note melebihi sisa hutang supplier.']);
            }

            $remaining = $amount;
            $entries = [];

            foreach ($available as $creditNote) {
                if ($remaining <= 0) {
                    break;
                }

                if ((int) $creditNote->supplier_id !== (int) $debt->supplier_id) {
                    throw ValidationException::withMessages(['credit_note_usage_amount' => 'Credit note hanya dapat digunakan untuk supplier yang sama.']);
                }

                $balance = $this->balance($creditNote);
                $use = min($balance, $remaining);
                if ($use <= 0) {
                    continue;
                }

                $ledger = $this->recordLedger($creditNote, CreditNoteLedgerType::Usage, $use, $actor, [
                    'reference' => $payment,
                    'reference_number' => $debt->invoice_number,
                    'notes' => 'Credit note used for supplier debt payment.',
                    'meta' => [
                        'supplier_debt_id' => $debt->id,
                        'supplier_debt_payment_id' => $payment->id,
                        'invoice_number' => $debt->invoice_number,
                    ],
                ], false);

                $financialRecord = $this->financialRecordingService->recordCreditNoteUsage($ledger->refresh(), $actor);
                $ledger->forceFill(['financial_record_id' => $financialRecord->id])->save();

                $entries[] = [
                    'credit_note_id' => $creditNote->id,
                    'credit_note_number' => $creditNote->credit_note_number,
                    'amount' => round($use, 2),
                    'balance_after' => round((float) $ledger->balance_after, 2),
                    'expired_at' => $creditNote->expired_at?->toDateString(),
                ];

                $remaining = round($remaining - $use, 2);
            }

            $used = round($amount - max($remaining, 0), 2);
            $this->auditTrailService->record(
                'credit-note.used',
                'used',
                $actor->id,
                'credit-notes',
                $payment,
                null,
                [
                    'supplier_debt_id' => $debt->id,
                    'supplier_debt_payment_id' => $payment->id,
                    'invoice_number' => $debt->invoice_number,
                    'amount' => $used,
                    'entries' => $entries,
                ],
                'Credit note supplier digunakan untuk pembayaran hutang '.$debt->invoice_number.'.'
            );

            return ['amount' => $used, 'entries' => $entries];
        }, 'credit_note_usage_amount');
    }

    public function expireCredits(?User $actor = null): int
    {
        $count = 0;

        CreditNote::query()
            ->whereIn('status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value])
            ->whereNotNull('expired_at')
            ->whereDate('expired_at', '<', now()->toDateString())
            ->orderBy('id')
            ->chunkById(100, function (Collection $notes) use ($actor, &$count): void {
                foreach ($notes as $creditNote) {
                    DB::transaction(function () use ($creditNote, $actor, &$count): void {
                        $creditNote = CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);
                        $balance = $this->balance($creditNote);
                        if ($balance <= 0) {
                            $this->syncStatus($creditNote);

                            return;
                        }

                        $this->recordLedger($creditNote, CreditNoteLedgerType::Expired, $balance, $actor, [
                            'reference' => $creditNote,
                            'reference_number' => $creditNote->credit_note_number,
                            'notes' => 'Credit note expired.',
                        ], false);

                        $creditNote->forceFill(['status' => CreditNoteStatus::Expired])->save();
                        $this->audit($creditNote, 'credit-note.expired', 'expired', $actor, null, [
                            'credit_note_number' => $creditNote->credit_note_number,
                            'expired_amount' => $balance,
                        ], 'Credit note supplier expired.');
                        $count++;
                    });
                }
            });

        return $count;
    }

    public function cancel(CreditNote $creditNote, User $actor, ?string $reason = null): CreditNote
    {
        $actor->authorizeBranch($creditNote->branch_id);

        return DB::transaction(function () use ($creditNote, $actor, $reason): CreditNote {
            $creditNote = CreditNote::query()->lockForUpdate()->findOrFail($creditNote->id);
            if ($creditNote->status === CreditNoteStatus::Cancelled) {
                return $creditNote;
            }

            $balance = $this->balance($creditNote);
            if ($balance > 0) {
                $this->recordLedger($creditNote, CreditNoteLedgerType::Cancelled, $balance, $actor, [
                    'reference' => $creditNote,
                    'reference_number' => $creditNote->credit_note_number,
                    'notes' => $reason ?? 'Credit note cancelled.',
                ], false);
            }

            $before = ['status' => $creditNote->status->value, 'balance' => $balance];
            $creditNote->forceFill([
                'status' => CreditNoteStatus::Cancelled,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();
            $this->financialRecordingService->voidReference(
                $creditNote,
                FinancialRecordType::CreditNoteRegistered,
                $actor,
                'Credit note supplier dibatalkan.'
            );
            $this->syncReturnOrderCancellation($creditNote, $actor, $reason);

            $this->audit($creditNote, 'credit-note.cancelled', 'cancelled', $actor, $before, [
                'status' => CreditNoteStatus::Cancelled->value,
                'reason' => $reason,
            ], 'Credit note supplier dibatalkan.');

            return $creditNote->refresh();
        });
    }

    public function balance(CreditNote $creditNote): float
    {
        return round((float) CreditNoteLedger::query()
            ->where('credit_note_id', $creditNote->id)
            ->sum(DB::raw('credit_amount - debit_amount')), 2);
    }

    public function supplierBalance(int $supplierId): float
    {
        return round((float) CreditNoteLedger::query()
            ->where('supplier_id', $supplierId)
            ->sum(DB::raw('credit_amount - debit_amount')), 2);
    }

    /**
     * @return Collection<int, CreditNote>
     */
    public function availableNotesForSupplier(int $supplierId, bool $lockForUpdate = false): Collection
    {
        $today = now()->toDateString();

        $query = CreditNote::query()
            ->with('ledgers')
            ->where('supplier_id', $supplierId)
            ->whereIn('status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value])
            ->whereDate('effective_date', '<=', $today)
            ->where(function (Builder $query) use ($today): void {
                $query->whereNull('expired_at')->orWhereDate('expired_at', '>=', $today);
            })
            ->orderByRaw('CASE WHEN expired_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expired_at')
            ->orderBy('issued_date')
            ->orderBy('id');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query
            ->get()
            ->filter(fn (CreditNote $creditNote): bool => $this->balance($creditNote) > 0)
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    public function supplierCreditSummary(int $supplierId): array
    {
        $notes = $this->availableNotesForSupplier($supplierId);

        return [
            'supplier_id' => $supplierId,
            'balance' => round($notes->sum(fn (CreditNote $creditNote): float => $this->balance($creditNote)), 2),
            'credit_notes' => $notes->map(fn (CreditNote $creditNote): array => $this->payload($creditNote))->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(?string $branchId = null): array
    {
        $base = CreditNote::query()
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId));
        $ledgerBase = CreditNoteLedger::query()
            ->whereHas('creditNote', fn (Builder $query) => $query
                ->when($branchId !== null && $branchId !== '', fn (Builder $note) => $note->where('branch_id', $branchId)));
        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();
        $nearDays = max($this->reminderDays());

        return [
            'cards' => [
                'total_credit_balance' => round((float) (clone $ledgerBase)->sum(DB::raw('credit_amount - debit_amount')), 2),
                'active_credit_notes' => (clone $base)->whereIn('status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value])->count(),
                'near_expired_credit_notes' => (clone $base)->whereIn('status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value])
                    ->whereNotNull('expired_at')
                    ->whereDate('expired_at', '>=', now()->toDateString())
                    ->whereDate('expired_at', '<=', now()->addDays($nearDays)->toDateString())
                    ->count(),
                'expired_credit_notes' => (clone $base)->where('status', CreditNoteStatus::Expired->value)->count(),
                'waiting_credit_note' => ReturnOrder::query()
                    ->where('type', ReturnOrderType::Purchase->value)
                    ->where('status', ReturnOrderStatus::WaitingCreditNote->value)
                    ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
                    ->count(),
                'monthly_credit' => round((float) (clone $ledgerBase)->where('entry_type', CreditNoteLedgerType::Registration->value)->whereBetween('entry_date', [$monthStart, $monthEnd])->sum('credit_amount'), 2),
                'credit_usage_this_month' => round((float) (clone $ledgerBase)->where('entry_type', CreditNoteLedgerType::Usage->value)->whereBetween('entry_date', [$monthStart, $monthEnd])->sum('debit_amount'), 2),
            ],
            'top_suppliers' => CreditNoteLedger::query()
                ->whereHas('creditNote', fn (Builder $query) => $query
                    ->when($branchId !== null && $branchId !== '', fn (Builder $note) => $note->where('branch_id', $branchId)))
                ->join('suppliers', 'suppliers.id', '=', 'credit_note_ledgers.supplier_id')
                ->selectRaw('suppliers.id, suppliers.name, COALESCE(SUM(credit_note_ledgers.credit_amount - credit_note_ledgers.debit_amount), 0) as balance')
                ->groupBy('suppliers.id', 'suppliers.name')
                ->havingRaw('COALESCE(SUM(credit_note_ledgers.credit_amount - credit_note_ledgers.debit_amount), 0) > 0')
                ->orderByDesc('balance')
                ->limit(5)
                ->get(),
            'reminders' => $this->expirationReminderSummary($branchId),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function expirationReminderSummary(?string $branchId = null): array
    {
        return collect($this->reminderDays())
            ->map(function (int $days) use ($branchId): array {
                $target = now()->addDays($days)->toDateString();

                return [
                    'days' => $days,
                    'count' => CreditNote::query()
                        ->whereIn('status', [CreditNoteStatus::Active->value, CreditNoteStatus::Partial->value])
                        ->whereDate('expired_at', '<=', $target)
                        ->whereDate('expired_at', '>=', now()->toDateString())
                        ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
                        ->count(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, int>
     */
    public function reminderDays(): array
    {
        return $this->policyEngine->creditNoteReminderDays();
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(CreditNote $creditNote): array
    {
        $balance = $this->balance($creditNote);

        return [
            'id' => $creditNote->id,
            'credit_note_number' => $creditNote->credit_note_number,
            'supplier_id' => $creditNote->supplier_id,
            'supplier_name' => $creditNote->supplier?->name,
            'return_number' => $creditNote->returnOrder?->return_number,
            'purchase_number' => $creditNote->purchaseOrder?->purchase_number,
            'supplier_invoice_number' => $creditNote->supplier_invoice_number,
            'invoice_reference' => $creditNote->invoice_reference,
            'issued_date' => $creditNote->issued_date?->toDateString(),
            'effective_date' => $creditNote->effective_date?->toDateString(),
            'expired_at' => $creditNote->expired_at?->toDateString(),
            'initial_amount' => $creditNote->initial_amount,
            'balance' => $balance,
            'status' => $creditNote->status->value,
            'status_label' => $creditNote->status->label(),
            'notes' => $creditNote->notes,
        ];
    }

    private function resolveExpiredDate(CarbonImmutable $effectiveDate, mixed $manual): ?string
    {
        if ($manual !== null && $manual !== '') {
            return CarbonImmutable::parse($manual)->toDateString();
        }

        $validityDays = $this->policyEngine->creditNoteValidityDays();
        if ($validityDays <= 0) {
            return null;
        }

        return $effectiveDate->addDays($validityDays)->toDateString();
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function recordLedger(CreditNote $creditNote, CreditNoteLedgerType $type, float $amount, ?User $actor, array $context = [], bool $isCredit = true): CreditNoteLedger
    {
        $amount = round($amount, 2);
        $balanceBefore = $this->balance($creditNote);
        $balanceAfter = round($balanceBefore + ($isCredit ? $amount : -$amount), 2);
        $reference = $context['reference'] ?? null;

        $ledger = CreditNoteLedger::query()->create([
            'credit_note_id' => $creditNote->id,
            'supplier_id' => $creditNote->supplier_id,
            'return_order_id' => $context['return_order_id'] ?? $creditNote->return_order_id,
            'purchase_order_id' => $context['purchase_order_id'] ?? null,
            'created_by' => $actor?->id,
            'reference_type' => is_object($reference) && method_exists($reference, 'getMorphClass') ? $reference->getMorphClass() : null,
            'reference_id' => is_object($reference) && method_exists($reference, 'getKey') ? $reference->getKey() : null,
            'entry_type' => $type,
            'entry_date' => now(),
            'credit_amount' => $isCredit ? $amount : 0,
            'debit_amount' => $isCredit ? 0 : $amount,
            'balance_after' => $balanceAfter,
            'reference_number' => $context['reference_number'] ?? null,
            'notes' => $context['notes'] ?? null,
            'meta' => $context['meta'] ?? null,
        ]);

        $this->syncStatus($creditNote->refresh());

        return $ledger;
    }

    private function syncStatus(CreditNote $creditNote): void
    {
        if (in_array($creditNote->status, [CreditNoteStatus::Cancelled, CreditNoteStatus::Expired], true)) {
            return;
        }

        $balance = $this->balance($creditNote);
        $status = match (true) {
            $balance <= 0 => CreditNoteStatus::Used,
            $balance + 0.000001 < (float) $creditNote->initial_amount => CreditNoteStatus::Partial,
            default => CreditNoteStatus::Active,
        };

        $creditNote->forceFill(['status' => $status])->save();
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(CreditNote $creditNote, string $event, string $action, ?User $actor, ?array $before, ?array $after, string $description): void
    {
        $this->auditTrailService->record(
            $event,
            $action,
            $actor?->id,
            'credit-notes',
            $creditNote,
            $before,
            $after,
            $description
        );
    }
}
