<?php

namespace App\Services\Master;

use App\Enums\FinancialRecordType;
use App\Enums\PatientReceivableStatus;
use App\Models\PatientReceivable;
use App\Models\PatientReceivablePayment;
use App\Models\Sale;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PatientReceivableService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly FinancialRecordingService $financialRecordingService
    ) {}

    /**
     * @return Builder<PatientReceivable>
     */
    public function query(?string $status = null, ?string $patientId = null, ?string $branchId = null): Builder
    {
        return PatientReceivable::query()
            ->with(['branch:id,code,name', 'patient:id,patient_number,name,phone', 'sale:id,sale_number', 'creator:id,name,email'])
            ->withCount('payments')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($patientId !== null && $patientId !== '', fn (Builder $query) => $query->where('patient_id', $patientId))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->latest('id');
    }

    /**
     * @return Builder<PatientReceivablePayment>
     */
    public function paymentQuery(?string $receivableId = null): Builder
    {
        return PatientReceivablePayment::query()
            ->with(['receivable:id,invoice_number,patient_id', 'receivable.patient:id,patient_number,name', 'payer:id,name,email'])
            ->when($receivableId !== null && $receivableId !== '', fn (Builder $query) => $query->where('patient_receivable_id', $receivableId))
            ->latest('payment_date')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PatientReceivable
    {
        $actor->authorizeBranch($data['branch_id'] ?? null);
        $amount = round((float) $data['amount'], 2);

        return DB::transaction(function () use ($data, $actor, $amount): PatientReceivable {
            $receivable = PatientReceivable::query()->create(array_merge($this->attributes($data), [
                'created_by' => $actor->id,
                'paid_amount' => 0,
                'remaining_amount' => $amount,
                'status' => $this->status(0, $amount, $data['due_date'] ?? $this->dueDate($data)),
            ]));

            if (empty($data['sale_id'])) {
                $this->financialRecordingService->recordPatientReceivableCreated($receivable->refresh(), $actor);
            }

            return $receivable;
        });
    }

    public function createFromSale(Sale $sale, User $actor, float $amount, int $termDays = 14, ?string $dueDate = null): PatientReceivable
    {
        $actor->authorizeBranch($sale->branch_id);

        if ($sale->patient_id === null) {
            throw ValidationException::withMessages([
                'patient_id' => 'Piutang pasien membutuhkan data pasien.',
            ]);
        }

        $invoiceDate = $sale->sale_date?->toDateString() ?? now()->toDateString();
        $dueDate ??= Carbon::parse($invoiceDate)->addDays($termDays)->toDateString();

        return $this->create([
            'branch_id' => $sale->branch_id,
            'patient_id' => $sale->patient_id,
            'sale_id' => $sale->id,
            'invoice_number' => 'AR-'.$sale->sale_number,
            'invoice_date' => $invoiceDate,
            'term_days' => $termDays,
            'due_date' => $dueDate,
            'amount' => $amount,
            'notes' => 'Piutang dari penjualan '.$sale->sale_number.'.',
        ], $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PatientReceivable $receivable, array $data, User $actor): PatientReceivable
    {
        $actor->authorizeBranch($receivable->branch_id);
        $actor->authorizeBranch($data['branch_id'] ?? $receivable->branch_id);

        return DB::transaction(function () use ($receivable, $data, $actor): PatientReceivable {
            $receivable = PatientReceivable::query()->lockForUpdate()->findOrFail($receivable->id);
            $wasManual = $receivable->sale_id === null;
            $paid = (float) $receivable->payments()->sum('amount');
            $amount = round((float) $data['amount'], 2);

            if ($paid > $amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal piutang tidak boleh lebih kecil dari total pembayaran.',
                ]);
            }

            $remaining = round($amount - $paid, 2);
            $receivable->fill(array_merge($this->attributes($data, $receivable), [
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'status' => $this->status($paid, $remaining, $data['due_date'] ?? $this->dueDate($data)),
            ]))->save();

            if (empty($data['sale_id'])) {
                $this->financialRecordingService->recordPatientReceivableCreated($receivable->refresh(), $actor);
            } elseif ($wasManual) {
                $this->financialRecordingService->voidReference(
                    $receivable,
                    FinancialRecordType::PatientReceivableCreated,
                    $actor,
                    'Piutang pasien dihubungkan ke penjualan, record manual dibatalkan agar tidak double recording.'
                );
            }

            return $receivable->refresh();
        });
    }

    public function delete(PatientReceivable $receivable, User $actor): void
    {
        $actor->authorizeBranch($receivable->branch_id);

        DB::transaction(function () use ($receivable, $actor): void {
            $receivable = PatientReceivable::query()->lockForUpdate()->findOrFail($receivable->id);

            if ($receivable->sale_id === null) {
                $this->financialRecordingService->voidReference(
                    $receivable,
                    FinancialRecordType::PatientReceivableCreated,
                    $actor,
                    'Piutang pasien manual dihapus, record receivable dibatalkan.'
                );
            }

            $receivable->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function pay(PatientReceivable $receivable, array $data, User $actor): PatientReceivablePayment
    {
        $actor->authorizeBranch($receivable->branch_id);

        return DB::transaction(function () use ($receivable, $data, $actor): PatientReceivablePayment {
            $receivable = PatientReceivable::query()->lockForUpdate()->findOrFail($receivable->id);
            $amount = round((float) $data['amount'], 2);

            if ($amount > (float) $receivable->remaining_amount) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran lebih besar dari sisa piutang.',
                ]);
            }

            $payment = $receivable->payments()->create([
                'paid_by' => $actor->id,
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'payment_method' => $data['payment_method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $paid = round((float) $receivable->paid_amount + $amount, 2);
            $remaining = max(round((float) $receivable->amount - $paid, 2), 0);

            $receivable->fill([
                'paid_amount' => $paid,
                'remaining_amount' => $remaining,
                'status' => $this->status($paid, $remaining, $receivable->due_date?->toDateString()),
            ])->save();

            $this->financialRecordingService->recordPatientReceivablePayment($payment->refresh(), $actor);

            return $payment->load(['receivable.patient', 'payer']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, ?PatientReceivable $receivable = null): array
    {
        return [
            'branch_id' => $data['branch_id'] ?? null,
            'patient_id' => $data['patient_id'],
            'sale_id' => $data['sale_id'] ?? null,
            'invoice_number' => $this->documentNumberService->resolve(
                'patient-receivable',
                $data['invoice_number'] ?? null,
                'patient_receivables',
                'invoice_number',
                $receivable?->id,
                Carbon::parse($data['invoice_date'])
            ),
            'invoice_date' => $data['invoice_date'],
            'term_days' => $data['term_days'],
            'due_date' => $data['due_date'] ?? $this->dueDate($data),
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

    private function status(float $paid, float $remaining, ?string $dueDate): PatientReceivableStatus
    {
        if ($remaining <= 0) {
            return PatientReceivableStatus::Paid;
        }

        if ($dueDate !== null && now()->toDateString() > $dueDate) {
            return PatientReceivableStatus::Overdue;
        }

        return $paid > 0 ? PatientReceivableStatus::Installment : PatientReceivableStatus::Unpaid;
    }
}
