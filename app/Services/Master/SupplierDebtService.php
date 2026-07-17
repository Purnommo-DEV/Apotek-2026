<?php

namespace App\Services\Master;

use App\Enums\FinancialRecordType;
use App\Enums\SupplierDebtStatus;
use App\Models\PurchaseOrder;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierDebtService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly FinancialRecordingService $financialRecordingService,
        private readonly CreditNoteService $creditNoteService,
        private readonly AuditTrailService $auditTrailService
    ) {}

    /**
     * @return Builder<SupplierDebt>
     */
    public function query(?string $status = null, ?string $supplierId = null, ?string $branchId = null): Builder
    {
        return SupplierDebt::query()
            ->with(['branch:id,code,name', 'supplier:id,code,name', 'purchaseOrder:id,purchase_number', 'creator:id,name,email'])
            ->withCount('payments')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($supplierId !== null && $supplierId !== '', fn (Builder $query) => $query->where('supplier_id', $supplierId))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->latest('id');
    }

    /**
     * @return Builder<SupplierDebtPayment>
     */
    public function paymentQuery(?string $debtId = null): Builder
    {
        return SupplierDebtPayment::query()
            ->with(['debt:id,invoice_number,supplier_id', 'debt.supplier:id,code,name', 'payer:id,name,email'])
            ->when($debtId !== null && $debtId !== '', fn (Builder $query) => $query->where('supplier_debt_id', $debtId))
            ->latest('payment_date')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): SupplierDebt
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);

        $amount = round((float) $data['amount'], 2);

        return DB::transaction(function () use ($data, $actor, $amount): SupplierDebt {
            $this->assertPurchaseSource($data);
            $debt = SupplierDebt::query()->create(array_merge($this->attributes($data), [
                'created_by' => $actor->id,
                'paid_amount' => 0,
                'remaining_amount' => $amount,
                'status' => $this->status(0, $amount, $data['due_date'] ?? $this->dueDate($data)),
            ]));

            if (empty($data['purchase_order_id'])) {
                $this->financialRecordingService->recordSupplierDebtCreated($debt->refresh(), $actor);
            }

            return $debt;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(SupplierDebt $debt, array $data, User $actor): SupplierDebt
    {
        $actor->authorizeBranch($debt->branch_id);
        $actor->authorizeBranch($data['branch_id'] ?? $debt->branch_id);

        return DB::transaction(function () use ($debt, $data, $actor): SupplierDebt {
            $debt = SupplierDebt::query()->lockForUpdate()->findOrFail($debt->id);
            $wasManual = $debt->purchase_order_id === null;
            $paid = (float) $debt->payments()->sum('amount');
            $amount = round((float) $data['amount'], 2);
            $this->assertPurchaseSource($data, $debt);

            if ($paid > $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal hutang tidak boleh lebih kecil dari total pembayaran.',
                ]);
            }

            $remaining = round($amount - $paid, 2);
            $debt->fill(array_merge($this->attributes($data, $debt), [
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'status' => $this->status($paid, $remaining, $data['due_date'] ?? $this->dueDate($data)),
            ]))->save();

            if (empty($data['purchase_order_id'])) {
                $this->financialRecordingService->recordSupplierDebtCreated($debt->refresh(), $actor);
            } elseif ($wasManual) {
                $this->financialRecordingService->voidReference(
                    $debt,
                    FinancialRecordType::SupplierDebtCreated,
                    $actor,
                    'Hutang supplier dihubungkan ke pembelian, record manual dibatalkan agar tidak double recording.'
                );
            }

            return $debt->refresh();
        });
    }

    public function delete(SupplierDebt $debt, User $actor): void
    {
        $actor->authorizeBranch($debt->branch_id);

        DB::transaction(function () use ($debt, $actor): void {
            $debt = SupplierDebt::query()->lockForUpdate()->findOrFail($debt->id);

            if ($debt->payments()->exists()) {
                throw ValidationException::withMessages([
                    'invoice_number' => 'Hutang yang sudah memiliki pembayaran tidak dapat dihapus karena riwayat settlement harus tetap utuh.',
                ]);
            }

            if ($debt->purchase_order_id !== null) {
                throw ValidationException::withMessages([
                    'invoice_number' => 'Hutang dari Purchase Order hanya dapat ditutup melalui lifecycle dokumen sumber.',
                ]);
            }

            $this->financialRecordingService->voidReference(
                $debt,
                FinancialRecordType::SupplierDebtCreated,
                $actor,
                'Hutang supplier manual dihapus, record payable dibatalkan.'
            );

            $debt->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(SupplierDebt $debt, array $data, User $actor): SupplierDebtPayment
    {
        $actor->authorizeBranch($debt->branch_id);

        return DB::transaction(function () use ($debt, $data, $actor): SupplierDebtPayment {
            $debt = SupplierDebt::query()->lockForUpdate()->findOrFail($debt->id);
            $referenceNumber = trim((string) ($data['reference_number'] ?? ''));

            if ($referenceNumber !== '' && $debt->payments()
                ->where('reference_number', $referenceNumber)
                ->exists()) {
                throw ValidationException::withMessages([
                    'reference_number' => 'Nomor referensi pembayaran sudah digunakan untuk hutang ini.',
                ]);
            }

            $creditMode = $this->creditNoteUsageMode($data);
            $creditPayment = $this->creditNotePaymentAmount($debt, $data, $creditMode);
            $amount = $creditPayment['amount'];

            if ($amount > (float) $debt->remaining_amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran lebih besar dari sisa hutang.',
                ]);
            }

            $payment = $debt->payments()->create([
                'paid_by' => $actor->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'payment_method' => $creditPayment['uses_credit_note'] ? 'credit_note' : $data['payment_method'],
                'reference_number' => $referenceNumber !== '' ? $referenceNumber : null,
                'notes' => $data['notes'] ?? null,
            ]);

            $creditUsage = ['amount' => 0.0, 'entries' => []];
            if ($creditPayment['uses_credit_note']) {
                $creditUsage = $this->creditNoteService->useForSupplierDebtPayment(
                    $debt,
                    $payment,
                    $actor,
                    $creditMode,
                    $creditPayment['credit_note_amount']
                );

                if (round((float) $creditUsage['amount'], 2) !== round((float) $amount, 2)) {
                    throw ValidationException::withMessages([
                        'credit_note_usage_amount' => 'Nominal credit note yang berhasil digunakan tidak sesuai pembayaran.',
                    ]);
                }

                $payment->forceFill(['credit_note_usage' => $creditUsage['entries']])->save();
            }

            $paid = round((float) $debt->paid_amount + $amount, 2);
            $remaining = max(round((float) $debt->amount - $paid, 2), 0);

            $debt->fill([
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'status' => $this->status($paid, $remaining, $debt->due_date?->toDateString()),
            ])->save();

            if (! $creditPayment['uses_credit_note']) {
                $this->financialRecordingService->recordSupplierDebtPayment($payment->refresh(), $actor);
            }

            $this->auditTrailService->record(
                'supplier-debt.payment-recorded',
                'paid',
                $actor->id,
                'supplier-debts',
                $payment->refresh(),
                null,
                [
                    'supplier_debt_id' => $debt->id,
                    'invoice_number' => $debt->invoice_number,
                    'payment_method' => $payment->payment_method,
                    'amount' => $amount,
                    'credit_note_usage' => $creditUsage['entries'],
                    'remaining_amount' => $remaining,
                ],
                'Pembayaran hutang supplier dicatat.'
            );

            return $payment->load(['debt.supplier', 'payer']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?SupplierDebt $debt = null): array
    {
        $dueDate = $data['due_date'] ?? $this->dueDate($data);

        return [
            'branch_id' => $data['branch_id'] ?? null,
            'supplier_id' => $data['supplier_id'],
            'purchase_order_id' => $data['purchase_order_id'] ?? $debt?->purchase_order_id,
            'invoice_number' => $this->documentNumberService->resolve(
                'supplier-debt',
                $data['invoice_number'] ?? null,
                'supplier_debts',
                'invoice_number',
                $debt?->id,
                Carbon::parse($data['invoice_date'])
            ),
            'invoice_date' => $data['invoice_date'],
            'term_days' => $data['term_days'],
            'due_date' => $dueDate,
            'amount' => round((float) $data['amount'], 2),
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function dueDate(array $data): string
    {
        return Carbon::parse($data['invoice_date'])->addDays((int) $data['term_days'])->toDateString();
    }

    private function status(float $paid, float $remaining, ?string $dueDate): SupplierDebtStatus
    {
        if ($remaining <= 0) {
            return SupplierDebtStatus::Paid;
        }

        if ($dueDate !== null && now()->toDateString() > $dueDate) {
            return SupplierDebtStatus::Overdue;
        }

        return $paid > 0 ? SupplierDebtStatus::Partial : SupplierDebtStatus::Unpaid;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function creditNoteUsageMode(array $data): string
    {
        $mode = (string) ($data['credit_note_usage_mode'] ?? 'none');

        if (($data['payment_method'] ?? null) === 'credit_note' && $mode === 'none') {
            return 'partial';
        }

        return in_array($mode, ['all', 'partial'], true) ? $mode : 'none';
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{amount: float, credit_note_amount: float, uses_credit_note: bool}
     */
    private function creditNotePaymentAmount(SupplierDebt $debt, array $data, string $mode): array
    {
        $baseAmount = round((float) $data['amount'], 2);
        if ($mode === 'none') {
            return [
                'amount' => $baseAmount,
                'credit_note_amount' => 0.0,
                'uses_credit_note' => false,
            ];
        }

        $availableBalance = round((float) ($this->creditNoteService->supplierCreditSummary((int) $debt->supplier_id)['balance'] ?? 0), 2);
        $remainingDebt = round((float) $debt->remaining_amount, 2);
        $requested = $mode === 'all'
            ? min($availableBalance, $remainingDebt)
            : round((float) ($data['credit_note_usage_amount'] ?? $baseAmount), 2);

        if ($mode === 'partial' && $requested <= 0 && $baseAmount > 0) {
            $requested = $baseAmount;
        }

        if ($requested <= 0) {
            throw ValidationException::withMessages([
                'credit_note_usage_amount' => 'Nominal credit note harus lebih besar dari 0.',
            ]);
        }

        if ($requested > $availableBalance + 0.000001) {
            throw ValidationException::withMessages([
                'credit_note_usage_amount' => 'Nominal penggunaan credit note melebihi saldo supplier.',
            ]);
        }

        if ($requested > $remainingDebt + 0.000001) {
            throw ValidationException::withMessages([
                'credit_note_usage_amount' => 'Nominal penggunaan credit note melebihi sisa hutang supplier.',
            ]);
        }

        return [
            'amount' => round($requested, 2),
            'credit_note_amount' => round($requested, 2),
            'uses_credit_note' => true,
        ];
    }

    /** @param array<string, mixed> $data */
    private function assertPurchaseSource(array $data, ?SupplierDebt $current = null): void
    {
        $purchaseId = array_key_exists('purchase_order_id', $data)
            ? $data['purchase_order_id']
            : $current?->purchase_order_id;

        if ($current?->purchase_order_id !== null && (string) $purchaseId !== (string) $current->purchase_order_id) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'Sumber Purchase Order hutang tidak dapat diubah atau dilepas.',
            ]);
        }

        if ($purchaseId === null || $purchaseId === '') {
            return;
        }

        $purchase = PurchaseOrder::query()->lockForUpdate()->find($purchaseId);
        if (! $purchase instanceof PurchaseOrder) {
            throw ValidationException::withMessages(['purchase_order_id' => 'Purchase Order sumber tidak ditemukan.']);
        }

        if ((int) $purchase->branch_id !== (int) ($data['branch_id'] ?? $current?->branch_id)
            || (int) $purchase->supplier_id !== (int) ($data['supplier_id'] ?? $current?->supplier_id)) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'Cabang atau supplier hutang tidak sesuai dengan Purchase Order sumber.',
            ]);
        }
    }
}
