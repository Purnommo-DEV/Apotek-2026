<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\PatientReceivableStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\PatientReceivable\StorePatientReceivablePaymentRequest;
use App\Http\Requests\PatientReceivable\StorePatientReceivableRequest;
use App\Http\Requests\PatientReceivable\UpdatePatientReceivableRequest;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\PatientReceivable;
use App\Models\PatientReceivablePayment;
use App\Models\Sale;
use App\Services\Master\PatientReceivableService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PatientReceivableController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', PatientReceivable::class);

        return view('master.patient-receivables.index', [
            'statuses' => PatientReceivableStatus::cases(),
            'branches' => Branch::query()->accessibleTo(request()->user())->where('status', BranchStatus::Active)->orderBy('name')->get(['id', 'code', 'name']),
            'patients' => Patient::query()->orderBy('name')->get(['id', 'patient_number', 'name', 'phone']),
            'sales' => Sale::query()->latest('id')->limit(200)->get(['id', 'sale_number', 'patient_id', 'branch_id', 'grand_total']),
        ]);
    }

    public function datatable(Request $request, PatientReceivableService $receivableService): JsonResponse
    {
        Gate::authorize('viewAny', PatientReceivable::class);

        return DataTables::eloquent($receivableService->query(
            $request->string('status')->toString(),
            $request->string('patient_id')->toString(),
            $request->string('branch_id')->toString()
        ))
            ->addColumn('branch_name', fn (PatientReceivable $receivable): string => $receivable->branch?->name ?? '-')
            ->addColumn('patient_name', fn (PatientReceivable $receivable): string => $receivable->patient?->name ?? '-')
            ->addColumn('patient_number', fn (PatientReceivable $receivable): string => $receivable->patient?->patient_number ?? '-')
            ->addColumn('sale_number', fn (PatientReceivable $receivable): string => $receivable->sale?->sale_number ?? '-')
            ->addColumn('invoice_label', fn (PatientReceivable $receivable): string => $this->dateValue($receivable->invoice_date))
            ->addColumn('due_label', fn (PatientReceivable $receivable): string => $this->dateValue($receivable->due_date))
            ->addColumn('amount_label', fn (PatientReceivable $receivable): string => $this->money($receivable->amount))
            ->addColumn('paid_label', fn (PatientReceivable $receivable): string => $this->money($receivable->paid_amount))
            ->addColumn('remaining_label', fn (PatientReceivable $receivable): string => $this->money($receivable->remaining_amount))
            ->addColumn('status_label', fn (PatientReceivable $receivable): string => $receivable->status->label())
            ->addColumn('can_edit', fn (PatientReceivable $receivable): bool => $request->user()->can('update', $receivable))
            ->addColumn('can_delete', fn (PatientReceivable $receivable): bool => $request->user()->can('delete', $receivable))
            ->toJson();
    }

    public function paymentsDatatable(Request $request, PatientReceivableService $receivableService): JsonResponse
    {
        Gate::authorize('viewAny', PatientReceivable::class);

        return DataTables::eloquent($receivableService->paymentQuery($request->string('receivable_id')->toString()))
            ->addColumn('invoice_number', fn (PatientReceivablePayment $payment): string => $payment->receivable?->invoice_number ?? '-')
            ->addColumn('patient_name', fn (PatientReceivablePayment $payment): string => $payment->receivable?->patient?->name ?? '-')
            ->addColumn('payment_label', fn (PatientReceivablePayment $payment): string => $this->dateValue($payment->payment_date))
            ->addColumn('amount_label', fn (PatientReceivablePayment $payment): string => $this->money($payment->amount))
            ->addColumn('paid_by_name', fn (PatientReceivablePayment $payment): string => $payment->payer?->name ?? '-')
            ->toJson();
    }

    public function store(StorePatientReceivableRequest $request, PatientReceivableService $receivableService): JsonResponse
    {
        $receivable = $receivableService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Piutang pasien berhasil ditambahkan.',
            'data' => $this->payload($receivable),
        ], 201);
    }

    public function show(PatientReceivable $receivable): JsonResponse
    {
        Gate::authorize('view', $receivable);

        return response()->json(['data' => $this->payload($receivable->load(['branch', 'patient', 'sale']))]);
    }

    public function update(UpdatePatientReceivableRequest $request, PatientReceivable $receivable, PatientReceivableService $receivableService): JsonResponse
    {
        $receivable = $receivableService->update($receivable, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Piutang pasien berhasil diperbarui.',
            'data' => $this->payload($receivable),
        ]);
    }

    public function destroy(PatientReceivable $receivable, PatientReceivableService $receivableService): JsonResponse
    {
        Gate::authorize('delete', $receivable);

        $receivableService->delete($receivable, request()->user());

        return response()->json(['message' => 'Piutang pasien berhasil dihapus.']);
    }

    public function pay(StorePatientReceivablePaymentRequest $request, PatientReceivable $receivable, PatientReceivableService $receivableService): JsonResponse
    {
        $payment = $receivableService->pay($receivable, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Pembayaran piutang pasien berhasil dicatat.',
            'data' => [
                'id' => $payment->id,
                'patient_receivable_id' => $payment->patient_receivable_id,
                'amount' => $payment->amount,
                'payment_date' => $payment->payment_date?->toDateString(),
            ],
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PatientReceivable $receivable): array
    {
        return [
            'id' => $receivable->id,
            'branch_id' => $receivable->branch_id,
            'patient_id' => $receivable->patient_id,
            'sale_id' => $receivable->sale_id,
            'invoice_number' => $receivable->invoice_number,
            'invoice_date' => $receivable->invoice_date?->toDateString(),
            'term_days' => $receivable->term_days,
            'due_date' => $receivable->due_date?->toDateString(),
            'amount' => $receivable->amount,
            'paid_amount' => $receivable->paid_amount,
            'remaining_amount' => $receivable->remaining_amount,
            'status' => $receivable->status->value,
            'status_label' => $receivable->status->label(),
            'notes' => $receivable->notes,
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
}
