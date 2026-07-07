<?php

namespace App\Services\Master;

use App\Enums\SupplierDebtStatus;
use App\Enums\FinancialRecordType;
use App\Models\SupplierDebt;
use App\Models\SupplierDebtPayment;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class SupplierDebtService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly FinancialRecordingService $financialRecordingService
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
        $amount = round((float) $data['amount'], 2);

        return DB::transaction(function () use ($data, $actor, $amount): SupplierDebt {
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
        return DB::transaction(function () use ($debt, $data, $actor): SupplierDebt {
            $debt = SupplierDebt::query()->lockForUpdate()->findOrFail($debt->id);
            $wasManual = $debt->purchase_order_id === null;
            $paid = (float) $debt->payments()->sum('amount');
            $amount = round((float) $data['amount'], 2);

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
                    'Hutang supplier dihubungkan ke pembelian, record manual dibatalkan agar tidak double recording.'
                );
            }

            return $debt->refresh();
        });
    }

    public function delete(SupplierDebt $debt): void
    {
        DB::transaction(function () use ($debt): void {
            $debt = SupplierDebt::query()->lockForUpdate()->findOrFail($debt->id);

            if ($debt->purchase_order_id === null) {
                $this->financialRecordingService->voidReference(
                    $debt,
                    FinancialRecordType::SupplierDebtCreated,
                    'Hutang supplier manual dihapus, record payable dibatalkan.'
                );
            }

            $debt->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(SupplierDebt $debt, array $data, User $actor): SupplierDebtPayment
    {
        return DB::transaction(function () use ($debt, $data, $actor): SupplierDebtPayment {
            $debt = SupplierDebt::query()->lockForUpdate()->findOrFail($debt->id);
            $amount = round((float) $data['amount'], 2);

            if ($amount > (float) $debt->remaining_amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran lebih besar dari sisa hutang.',
                ]);
            }

            $payment = $debt->payments()->create([
                'paid_by' => $actor->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'payment_method' => $data['payment_method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $paid = round((float) $debt->paid_amount + $amount, 2);
            $remaining = max(round((float) $debt->amount - $paid, 2), 0);

            $debt->fill([
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'status' => $this->status($paid, $remaining, $debt->due_date?->toDateString()),
            ])->save();

            $this->financialRecordingService->recordSupplierDebtPayment($payment->refresh(), $actor);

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
            'purchase_order_id' => $data['purchase_order_id'] ?? null,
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
}
