<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\DoctorStatus;
use App\Enums\MedicalExaminationStatus;
use App\Enums\PatientStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Examination\StoreMedicalExaminationRequest;
use App\Http\Requests\Examination\UpdateMedicalExaminationRequest;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalExamination;
use App\Models\Patient;
use App\Models\PatientQueue;
use App\Services\Master\MedicalExaminationService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class MedicalExaminationController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', MedicalExamination::class);

        return view('master.examinations.index', [
            'statuses' => MedicalExaminationStatus::cases(),
            'today' => now()->toDateString(),
            'now' => now()->format('Y-m-d\TH:i'),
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
                ->get(['id', 'patient_number', 'name', 'phone', 'allergy_notes']),
            'queues' => PatientQueue::query()
                ->with(['patient:id,patient_number,name', 'doctor:id,code,name'])
                ->whereDate('queue_date', now()->toDateString())
                ->whereIn('status', ['called', 'serving'])
                ->orderBy('sequence')
                ->get(['id', 'branch_id', 'doctor_id', 'patient_id', 'patient_visit_id', 'queue_number', 'queue_date', 'status', 'sequence']),
        ]);
    }

    public function datatable(Request $request, MedicalExaminationService $service): JsonResponse
    {
        Gate::authorize('viewAny', MedicalExamination::class);

        return DataTables::eloquent($service->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('doctor_id')->toString(),
            $request->string('patient_id')->toString(),
            $request->string('date')->toString()
        ))
            ->addColumn('examination_date_label', fn (MedicalExamination $examination): string => $this->dateTimeValue($examination->examination_date))
            ->addColumn('branch_name', fn (MedicalExamination $examination): string => $examination->branch?->name ?? '-')
            ->addColumn('doctor_name', fn (MedicalExamination $examination): string => $examination->doctor?->name ?? '-')
            ->addColumn('patient_number', fn (MedicalExamination $examination): string => $examination->patient?->patient_number ?? '-')
            ->addColumn('patient_name', fn (MedicalExamination $examination): string => $examination->patient?->name ?? '-')
            ->addColumn('queue_number', fn (MedicalExamination $examination): string => $examination->queue?->queue_number ?? '-')
            ->addColumn('status_label', fn (MedicalExamination $examination): string => $examination->status->label())
            ->addColumn('completed_at_label', fn (MedicalExamination $examination): string => $this->dateTimeValue($examination->completed_at))
            ->addColumn('can_edit', fn (MedicalExamination $examination): bool => $examination->canBeEdited() && $request->user()->can('update', $examination))
            ->addColumn('can_complete', fn (MedicalExamination $examination): bool => $examination->canBeCompleted() && $request->user()->can('update', $examination))
            ->addColumn('can_delete', fn (MedicalExamination $examination): bool => $examination->canBeCancelled() && $request->user()->can('delete', $examination))
            ->toJson();
    }

    public function store(StoreMedicalExaminationRequest $request, MedicalExaminationService $service): JsonResponse
    {
        $examination = $service->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Pemeriksaan berhasil dibuat.',
            'data' => $this->payload($examination),
        ], 201);
    }

    public function show(MedicalExamination $examination): JsonResponse
    {
        Gate::authorize('view', $examination);

        return response()->json([
            'data' => $this->payload($examination->load(['branch', 'doctor', 'patient', 'visit', 'queue', 'creator'])),
        ]);
    }

    public function update(UpdateMedicalExaminationRequest $request, MedicalExamination $examination, MedicalExaminationService $service): JsonResponse
    {
        $examination = $service->update($examination, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Pemeriksaan berhasil diperbarui.',
            'data' => $this->payload($examination),
        ]);
    }

    public function complete(MedicalExamination $examination, MedicalExaminationService $service): JsonResponse
    {
        Gate::authorize('update', $examination);

        $examination = $service->complete($examination, request()->user());

        return response()->json([
            'message' => 'Pemeriksaan berhasil diselesaikan.',
            'data' => $this->payload($examination),
        ]);
    }

    public function destroy(MedicalExamination $examination, MedicalExaminationService $service): JsonResponse
    {
        Gate::authorize('delete', $examination);

        $service->cancel($examination, request()->user());

        return response()->json([
            'message' => 'Pemeriksaan berhasil dibatalkan.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(MedicalExamination $examination): array
    {
        return [
            'id' => $examination->id,
            'branch_id' => $examination->branch_id,
            'branch_name' => $examination->branch?->name,
            'doctor_id' => $examination->doctor_id,
            'doctor_name' => $examination->doctor?->name,
            'patient_id' => $examination->patient_id,
            'patient_number' => $examination->patient?->patient_number,
            'patient_name' => $examination->patient?->name,
            'patient_visit_id' => $examination->patient_visit_id,
            'visit_number' => $examination->visit?->visit_number,
            'patient_queue_id' => $examination->patient_queue_id,
            'queue_number' => $examination->queue?->queue_number,
            'examination_number' => $examination->examination_number,
            'examination_date' => $examination->examination_date?->format('Y-m-d\TH:i'),
            'examination_date_label' => $this->dateTimeValue($examination->examination_date),
            'status' => $examination->status->value,
            'status_label' => $examination->status->label(),
            'subjective_complaint' => $examination->subjective_complaint,
            'subjective_disease_history' => $examination->subjective_disease_history,
            'subjective_allergy_history' => $examination->subjective_allergy_history,
            'blood_pressure' => $examination->blood_pressure,
            'weight_kg' => $examination->weight_kg,
            'height_cm' => $examination->height_cm,
            'temperature_celsius' => $examination->temperature_celsius,
            'pulse_per_minute' => $examination->pulse_per_minute,
            'oxygen_saturation' => $examination->oxygen_saturation,
            'respiration_per_minute' => $examination->respiration_per_minute,
            'assessment_diagnosis' => $examination->assessment_diagnosis,
            'icd_code' => $examination->icd_code,
            'icd_name' => $examination->icd_name,
            'plan_treatment' => $examination->plan_treatment,
            'plan_education' => $examination->plan_education,
            'plan_medication' => $examination->plan_medication,
            'plan_control' => $examination->plan_control,
            'control_date' => $examination->control_date?->toDateString(),
            'notes' => $examination->notes,
            'completed_at' => $this->dateTimeValue($examination->completed_at),
            'created_by_name' => $examination->creator?->name,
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
