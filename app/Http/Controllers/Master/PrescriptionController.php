<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\DoctorStatus;
use App\Enums\MedicineStatus;
use App\Enums\PatientStatus;
use App\Enums\PharmacistStatus;
use App\Enums\PrescriptionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Prescription\GeneratePrescriptionFromExaminationRequest;
use App\Http\Requests\Prescription\StorePrescriptionRequest;
use App\Http\Requests\Prescription\UpdatePrescriptionRequest;
use App\Http\Requests\Prescription\VerifyPrescriptionRequest;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalExamination;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\Pharmacist;
use App\Models\Prescription;
use App\Models\PrescriptionItem;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PolicyEngine;
use App\Services\Master\PrescriptionService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PrescriptionController extends Controller
{
    public function index(PolicyEngine $policyEngine, InventoryEngine $inventoryEngine): View
    {
        Gate::authorize('viewAny', Prescription::class);

        return view('master.prescriptions.index', [
            'statuses' => PrescriptionStatus::cases(),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'patients' => Patient::query()
                ->where('status', PatientStatus::Active)
                ->orderBy('name')
                ->get(['id', 'patient_number', 'name', 'phone']),
            'visits' => PatientVisit::query()
                ->with(['patient:id,patient_number,name', 'branch:id,code,name'])
                ->latest('visit_date')
                ->limit(200)
                ->get(['id', 'patient_id', 'branch_id', 'visit_number', 'visit_date']),
            'examinations' => MedicalExamination::query()
                ->with(['patient:id,patient_number,name', 'branch:id,code,name', 'doctor:id,code,name'])
                ->latest('examination_date')
                ->limit(200)
                ->get(['id', 'branch_id', 'patient_id', 'patient_visit_id', 'doctor_id', 'examination_number', 'examination_date', 'plan_medication']),
            'doctors' => Doctor::query()
                ->where('status', DoctorStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'specialization']),
            'pharmacists' => Pharmacist::query()
                ->where('status', PharmacistStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'medicines' => $this->prescriptionMedicineOptions($inventoryEngine->quarantineWarehouseIds()),
            'stockMinusPolicy' => $policyEngine->stockMinusPolicy(),
        ]);
    }

    public function datatable(Request $request, PrescriptionService $prescriptionService): JsonResponse
    {
        Gate::authorize('viewAny', Prescription::class);

        return DataTables::eloquent($prescriptionService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('patient_id')->toString()
        ))
            ->addColumn('prescription_date_label', fn (Prescription $prescription): string => $prescription->prescription_date?->format('d/m/Y') ?? '-')
            ->addColumn('branch_name', fn (Prescription $prescription): string => $prescription->branch?->name ?? '-')
            ->addColumn('patient_number', fn (Prescription $prescription): string => $prescription->patient?->patient_number ?? '-')
            ->addColumn('patient_name', fn (Prescription $prescription): string => $prescription->patient?->name ?? '-')
            ->addColumn('examination_number', fn (Prescription $prescription): string => $prescription->examination?->examination_number ?? '-')
            ->addColumn('doctor_name', fn (Prescription $prescription): string => $prescription->doctor?->name ?? '-')
            ->addColumn('pharmacist_name', fn (Prescription $prescription): string => $prescription->pharmacist?->name ?? '-')
            ->addColumn('status_label', fn (Prescription $prescription): string => $prescription->status->label())
            ->addColumn('verified_at_label', fn (Prescription $prescription): string => $this->dateTimeValue($prescription->verified_at))
            ->addColumn('can_edit', fn (Prescription $prescription): bool => $prescription->canBeEdited() && $request->user()->can('update', $prescription))
            ->addColumn('can_verify', fn (Prescription $prescription): bool => $prescription->canBeVerified() && $request->user()->can('verify', $prescription))
            ->addColumn('can_delete', fn (Prescription $prescription): bool => $prescription->canBeEdited() && $request->user()->can('delete', $prescription))
            ->toJson();
    }

    public function store(StorePrescriptionRequest $request, PrescriptionService $prescriptionService): JsonResponse
    {
        $prescription = $prescriptionService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Resep berhasil dibuat.',
            'data' => $this->payload($prescription),
        ], 201);
    }

    public function show(Prescription $prescription): JsonResponse
    {
        Gate::authorize('view', $prescription);

        return response()->json([
            'data' => $this->payload($prescription->load(['branch', 'patient', 'visit', 'examination', 'doctor', 'pharmacist', 'creator', 'verifier', 'items.medicine.unit'])),
        ]);
    }

    public function update(UpdatePrescriptionRequest $request, Prescription $prescription, PrescriptionService $prescriptionService): JsonResponse
    {
        $prescription = $prescriptionService->update($prescription, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Resep berhasil diperbarui.',
            'data' => $this->payload($prescription),
        ]);
    }

    public function verify(VerifyPrescriptionRequest $request, Prescription $prescription, PrescriptionService $prescriptionService): JsonResponse
    {
        $prescription = $prescriptionService->verify($prescription, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Resep berhasil diverifikasi.',
            'data' => $this->payload($prescription),
        ]);
    }

    public function generateFromExamination(
        GeneratePrescriptionFromExaminationRequest $request,
        MedicalExamination $examination,
        PrescriptionService $prescriptionService
    ): JsonResponse {
        $prescription = $prescriptionService->generateFromExamination($examination, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Resep berhasil dibuat dari pemeriksaan.',
            'data' => $this->payload($prescription),
        ], 201);
    }

    public function saleDraft(Prescription $prescription, PrescriptionService $prescriptionService): JsonResponse
    {
        return response()->json([
            'data' => $prescriptionService->saleDraft($prescription),
        ]);
    }

    public function destroy(Prescription $prescription, PrescriptionService $prescriptionService): JsonResponse
    {
        Gate::authorize('delete', $prescription);

        $prescriptionService->cancel($prescription, request()->user());

        return response()->json([
            'message' => 'Resep berhasil dibatalkan.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Prescription $prescription): array
    {
        return [
            'id' => $prescription->id,
            'branch_id' => $prescription->branch_id,
            'branch_name' => $prescription->branch?->name,
            'branch_code' => $prescription->branch?->code,
            'patient_id' => $prescription->patient_id,
            'patient_number' => $prescription->patient?->patient_number,
            'patient_name' => $prescription->patient?->name,
            'patient_phone' => $prescription->patient?->phone,
            'patient_visit_id' => $prescription->patient_visit_id,
            'visit_number' => $prescription->visit?->visit_number,
            'medical_examination_id' => $prescription->medical_examination_id,
            'examination_number' => $prescription->examination?->examination_number,
            'doctor_id' => $prescription->doctor_id,
            'doctor_name' => $prescription->doctor?->name,
            'doctor_code' => $prescription->doctor?->code,
            'pharmacist_id' => $prescription->pharmacist_id,
            'pharmacist_name' => $prescription->pharmacist?->name,
            'pharmacist_code' => $prescription->pharmacist?->code,
            'prescription_number' => $prescription->prescription_number,
            'prescription_date' => $prescription->prescription_date?->toDateString(),
            'prescription_date_label' => $prescription->prescription_date?->format('d/m/Y'),
            'verified_at' => $this->dateTimeValue($prescription->verified_at),
            'status' => $prescription->status->value,
            'status_label' => $prescription->status->label(),
            'created_by_name' => $prescription->creator?->name,
            'verified_by_name' => $prescription->verifier?->name,
            'notes' => $prescription->notes,
            'verification_notes' => $prescription->verification_notes,
            'items' => $prescription->items->map(fn (PrescriptionItem $item): array => [
                'id' => $item->id,
                'medicine_id' => $item->medicine_id,
                'medicine_name' => $item->medicine?->name,
                'medicine_barcode' => $item->medicine?->barcode,
                'unit_symbol' => $item->medicine?->unit?->symbol,
                'quantity' => $item->quantity,
                'dose' => $item->dose,
                'usage_rule' => $item->usage_rule,
                'duration' => $item->duration,
                'notes' => $item->notes,
            ])->values(),
        ];
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }

    /** @param array<int, int> $quarantineWarehouseIds */
    private function prescriptionMedicineOptions(array $quarantineWarehouseIds)
    {
        return Medicine::query()
            ->with([
                'unit:id,name,symbol',
                'stocks' => fn ($query) => $query
                    ->where('quantity', '>', 0)
                    ->when($quarantineWarehouseIds !== [], function ($query) use ($quarantineWarehouseIds): void {
                        $query->where(function ($scope) use ($quarantineWarehouseIds): void {
                            $scope->whereNull('warehouse_id')->orWhereNotIn('warehouse_id', $quarantineWarehouseIds);
                        });
                    })
                    ->orderByRaw('expired_at is null')
                    ->orderBy('expired_at')
                    ->orderBy('id'),
            ])
            ->where('status', MedicineStatus::Active)
            ->orderBy('name')
            ->get(['id', 'barcode', 'name', 'medicine_unit_id', 'allow_fraction_sale'])
            ->map(function (Medicine $medicine): array {
                $usableStocks = $medicine->stocks->filter(fn ($stock): bool => ! $stock->isExpired());
                $activeBatch = $usableStocks->first();
                $stockTotal = round((float) $usableStocks->sum(fn ($stock): float => (float) $stock->quantity), 2);

                return [
                    'id' => $medicine->id,
                    'barcode' => $medicine->barcode,
                    'name' => $medicine->name,
                    'unit_symbol' => $medicine->unit?->symbol,
                    'allow_fraction_sale' => (bool) $medicine->allow_fraction_sale,
                    'stock_total' => $stockTotal,
                    'stock_label' => number($stockTotal, 2),
                    'batch_number' => $activeBatch?->batch_number,
                    'expired_at_label' => $activeBatch?->expired_at ? date_id($activeBatch->expired_at) : '-',
                ];
            })
            ->values();
    }
}
