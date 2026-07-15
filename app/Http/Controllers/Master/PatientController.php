<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\DoctorStatus;
use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use App\Enums\PatientVisitStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\StorePatientRequest;
use App\Http\Requests\Patient\StorePatientVisitRequest;
use App\Http\Requests\Patient\UpdatePatientRequest;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Services\Master\PatientService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PatientController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Patient::class);

        return view('master.patients.index', [
            'statuses' => PatientStatus::cases(),
            'genders' => PatientGender::cases(),
            'visitStatuses' => PatientVisitStatus::cases(),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'doctors' => Doctor::query()
                ->where('status', DoctorStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'specialization']),
            'patients' => Patient::query()
                ->where('status', PatientStatus::Active)
                ->orderBy('name')
                ->get(['id', 'patient_number', 'name', 'phone']),
        ]);
    }

    public function datatable(Request $request, PatientService $patientService): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        return DataTables::eloquent($patientService->query(
            $request->string('status')->toString(),
            $request->string('gender')->toString(),
            $request->string('city')->toString()
        ))
            ->addColumn('gender_label', fn (Patient $patient): string => $patient->gender->label())
            ->addColumn('status_label', fn (Patient $patient): string => $patient->status->label())
            ->addColumn('birth_date_label', fn (Patient $patient): string => $patient->birth_date?->format('d/m/Y') ?? '-')
            ->addColumn('age_label', fn (Patient $patient): string => $patient->birth_date ? $patient->birth_date->age.' tahun' : '-')
            ->addColumn('can_edit', fn (Patient $patient): bool => $request->user()->can('update', $patient))
            ->addColumn('can_delete', fn (Patient $patient): bool => $request->user()->can('delete', $patient))
            ->toJson();
    }

    public function visitsDatatable(Request $request, PatientService $patientService): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        return DataTables::eloquent($patientService->visitQuery(
            $request->string('patient_id')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('status')->toString()
        ))
            ->addColumn('visit_date_label', fn (PatientVisit $visit): string => $this->dateTimeValue($visit->visit_date))
            ->addColumn('patient_number', fn (PatientVisit $visit): string => $visit->patient?->patient_number ?? '-')
            ->addColumn('patient_name', fn (PatientVisit $visit): string => $visit->patient?->name ?? '-')
            ->addColumn('patient_phone', fn (PatientVisit $visit): string => $visit->patient?->phone ?? '-')
            ->addColumn('branch_name', fn (PatientVisit $visit): string => $visit->branch?->name ?? '-')
            ->addColumn('doctor_name', fn (PatientVisit $visit): string => $visit->doctor?->name ?? '-')
            ->addColumn('status_label', fn (PatientVisit $visit): string => $visit->status->label())
            ->addColumn('created_by_name', fn (PatientVisit $visit): string => $visit->creator?->name ?? '-')
            ->toJson();
    }

    public function store(StorePatientRequest $request, PatientService $patientService): JsonResponse
    {
        $patient = $patientService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Pasien berhasil ditambahkan.',
            'data' => $this->patientPayload($patient),
        ], 201);
    }

    public function show(Patient $patient): JsonResponse
    {
        Gate::authorize('view', $patient);

        return response()->json([
            'data' => $this->patientPayload($patient->loadCount('visits')),
        ]);
    }

    public function update(UpdatePatientRequest $request, Patient $patient, PatientService $patientService): JsonResponse
    {
        $patient = $patientService->update($patient, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Pasien berhasil diperbarui.',
            'data' => $this->patientPayload($patient),
        ]);
    }

    public function destroy(Patient $patient, PatientService $patientService): JsonResponse
    {
        Gate::authorize('delete', $patient);

        $patientService->delete($patient, request()->user());

        return response()->json([
            'message' => 'Pasien berhasil dihapus.',
        ]);
    }

    public function storeVisit(StorePatientVisitRequest $request, PatientService $patientService): JsonResponse
    {
        $visit = $patientService->createVisit($request->validated(), $request->user());

        return response()->json([
            'message' => 'Kunjungan pasien berhasil dicatat.',
            'data' => $this->visitPayload($visit),
        ], 201);
    }

    public function showVisit(PatientVisit $visit): JsonResponse
    {
        Gate::authorize('viewAny', Patient::class);

        return response()->json([
            'data' => $this->visitPayload($visit->load(['patient', 'branch', 'doctor', 'creator'])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function patientPayload(Patient $patient): array
    {
        return [
            'id' => $patient->id,
            'patient_number' => $patient->patient_number,
            'name' => $patient->name,
            'gender' => $patient->gender->value,
            'gender_label' => $patient->gender->label(),
            'birth_date' => $patient->birth_date?->toDateString(),
            'birth_date_label' => $patient->birth_date?->format('d/m/Y'),
            'age_label' => $patient->birth_date ? $patient->birth_date->age.' tahun' : '-',
            'identity_number' => $patient->identity_number,
            'phone' => $patient->phone,
            'email' => $patient->email,
            'address' => $patient->address,
            'city' => $patient->city,
            'province' => $patient->province,
            'postal_code' => $patient->postal_code,
            'emergency_contact_name' => $patient->emergency_contact_name,
            'emergency_contact_phone' => $patient->emergency_contact_phone,
            'allergy_notes' => $patient->allergy_notes,
            'status' => $patient->status->value,
            'status_label' => $patient->status->label(),
            'notes' => $patient->notes,
            'visits_count' => $patient->visits_count ?? $patient->visits()->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function visitPayload(PatientVisit $visit): array
    {
        return [
            'id' => $visit->id,
            'patient_id' => $visit->patient_id,
            'patient_number' => $visit->patient?->patient_number,
            'patient_name' => $visit->patient?->name,
            'patient_phone' => $visit->patient?->phone,
            'branch_id' => $visit->branch_id,
            'branch_name' => $visit->branch?->name,
            'branch_code' => $visit->branch?->code,
            'doctor_id' => $visit->doctor_id,
            'doctor_name' => $visit->doctor?->name,
            'visit_number' => $visit->visit_number,
            'visit_date' => $visit->visit_date?->format('Y-m-d\TH:i'),
            'visit_date_label' => $this->dateTimeValue($visit->visit_date),
            'complaint' => $visit->complaint,
            'diagnosis' => $visit->diagnosis,
            'treatment_notes' => $visit->treatment_notes,
            'status' => $visit->status->value,
            'status_label' => $visit->status->label(),
            'created_by_name' => $visit->creator?->name,
            'notes' => $visit->notes,
        ];
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }
}
