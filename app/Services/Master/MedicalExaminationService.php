<?php

namespace App\Services\Master;

use App\Enums\MedicalExaminationStatus;
use App\Enums\PatientQueueStatus;
use App\Models\MedicalExamination;
use App\Models\PatientQueue;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MedicalExaminationService
{
    public function __construct(
        private readonly MedicalRecordAuditService $auditService,
        private readonly DocumentNumberService $documentNumberService
    ) {}

    /**
     * @return Builder<MedicalExamination>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $doctorId = null, ?string $patientId = null, ?string $date = null): Builder
    {
        return MedicalExamination::query()
            ->with(['branch:id,code,name', 'doctor:id,code,name', 'patient:id,patient_number,name,phone', 'visit:id,visit_number', 'queue:id,queue_number', 'creator:id,name,email'])
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($doctorId !== null && $doctorId !== '', fn (Builder $query) => $query->where('doctor_id', $doctorId))
            ->when($patientId !== null && $patientId !== '', fn (Builder $query) => $query->where('patient_id', $patientId))
            ->when($date !== null && $date !== '', fn (Builder $query) => $query->whereDate('examination_date', $date))
            ->latest('examination_date')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): MedicalExamination
    {
        return DB::transaction(function () use ($data, $actor): MedicalExamination {
            $queue = $this->queue($data['patient_queue_id'] ?? null);
            $payload = $this->payload($data);

            if ($queue !== null) {
                $payload['branch_id'] = $queue->branch_id;
                $payload['patient_id'] = $queue->patient_id;
                $payload['patient_queue_id'] = $queue->id;
                $payload['patient_visit_id'] = $queue->patient_visit_id;
                $payload['doctor_id'] = $queue->doctor_id ?? $payload['doctor_id'];

                if ($queue->status === PatientQueueStatus::Called) {
                    $queue->fill([
                        'status' => PatientQueueStatus::Serving,
                        'serving_at' => now(),
                    ])->save();
                }
            }

            $actor->authorizeBranch($payload['branch_id'] ?? null);

            $payload['created_by'] = $actor->id;
            $payload['examination_number'] = $this->documentNumberService->resolve(
                'medical-examination',
                $data['examination_number'] ?? null,
                'medical_examinations',
                'examination_number',
                null,
                Carbon::parse($payload['examination_date'])
            );
            $payload['status'] = $data['status'];

            $examination = MedicalExamination::query()->create($payload);

            $this->auditService->record(
                (int) $examination->patient_id,
                'medical-examination.created',
                $actor,
                $examination,
                null,
                $this->auditPayload($examination),
                'Pemeriksaan dokter dibuat.'
            );

            return $examination->load(['branch', 'doctor', 'patient', 'visit', 'queue', 'creator']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(MedicalExamination $examination, array $data, User $actor): MedicalExamination
    {
        $actor->authorizeBranch($examination->branch_id);

        if (! $examination->canBeEdited()) {
            throw ValidationException::withMessages([
                'status' => 'Pemeriksaan yang sudah selesai atau dibatalkan tidak bisa diperbarui.',
            ]);
        }

        $before = $this->auditPayload($examination);

        $payload = $this->payload($data);
        $actor->authorizeBranch($payload['branch_id'] ?? null);

        $examination->fill(array_merge($payload, [
            'examination_number' => $this->documentNumberService->resolve(
                'medical-examination',
                $data['examination_number'] ?? null,
                'medical_examinations',
                'examination_number',
                $examination->id,
                Carbon::parse($data['examination_date'])
            ),
            'status' => $data['status'],
        ]))->save();

        $this->auditService->record(
            (int) $examination->patient_id,
            'medical-examination.updated',
            $actor,
            $examination,
            $before,
            $this->auditPayload($examination),
            'Pemeriksaan dokter diperbarui.'
        );

        return $examination->load(['branch', 'doctor', 'patient', 'visit', 'queue', 'creator']);
    }

    public function complete(MedicalExamination $examination, User $actor): MedicalExamination
    {
        $actor->authorizeBranch($examination->branch_id);

        if (! $examination->canBeCompleted()) {
            throw ValidationException::withMessages([
                'status' => 'Pemeriksaan hanya bisa diselesaikan dari status draft.',
            ]);
        }

        return DB::transaction(function () use ($examination, $actor): MedicalExamination {
            $before = $this->auditPayload($examination);

            $examination->fill([
                'status' => MedicalExaminationStatus::Completed,
                'completed_at' => now(),
            ])->save();

            if ($examination->patient_queue_id !== null) {
                PatientQueue::query()
                    ->whereKey($examination->patient_queue_id)
                    ->where('status', PatientQueueStatus::Serving)
                    ->update([
                        'status' => PatientQueueStatus::Finished,
                        'finished_at' => now(),
                    ]);
            }

            $this->auditService->record(
                (int) $examination->patient_id,
                'medical-examination.completed',
                $actor,
                $examination,
                $before,
                $this->auditPayload($examination),
                'Pemeriksaan dokter diselesaikan.'
            );

            return $examination->load(['branch', 'doctor', 'patient', 'visit', 'queue', 'creator']);
        });
    }

    public function cancel(MedicalExamination $examination, User $actor): void
    {
        $actor->authorizeBranch($examination->branch_id);

        if (! $examination->canBeCancelled()) {
            throw ValidationException::withMessages([
                'status' => 'Pemeriksaan tidak bisa dibatalkan dari status saat ini.',
            ]);
        }

        $before = $this->auditPayload($examination);

        $examination->fill([
            'status' => MedicalExaminationStatus::Cancelled,
        ])->save();

        $this->auditService->record(
            (int) $examination->patient_id,
            'medical-examination.cancelled',
            $actor,
            $examination,
            $before,
            $this->auditPayload($examination),
            'Pemeriksaan dokter dibatalkan.'
        );

        $examination->delete();
    }

    private function queue(mixed $queueId): ?PatientQueue
    {
        if ($queueId === null || $queueId === '') {
            return null;
        }

        return PatientQueue::query()->findOrFail($queueId);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data): array
    {
        return [
            'branch_id' => $data['branch_id'],
            'patient_id' => $data['patient_id'],
            'patient_visit_id' => $data['patient_visit_id'] ?? null,
            'patient_queue_id' => $data['patient_queue_id'] ?? null,
            'doctor_id' => $data['doctor_id'],
            'examination_date' => $data['examination_date'],
            'subjective_complaint' => $data['subjective_complaint'] ?? null,
            'subjective_disease_history' => $data['subjective_disease_history'] ?? null,
            'subjective_allergy_history' => $data['subjective_allergy_history'] ?? null,
            'blood_pressure' => $data['blood_pressure'] ?? null,
            'weight_kg' => $data['weight_kg'] ?? null,
            'height_cm' => $data['height_cm'] ?? null,
            'temperature_celsius' => $data['temperature_celsius'] ?? null,
            'pulse_per_minute' => $data['pulse_per_minute'] ?? null,
            'oxygen_saturation' => $data['oxygen_saturation'] ?? null,
            'respiration_per_minute' => $data['respiration_per_minute'] ?? null,
            'assessment_diagnosis' => $data['assessment_diagnosis'] ?? null,
            'icd_code' => $data['icd_code'] ?? null,
            'icd_name' => $data['icd_name'] ?? null,
            'plan_treatment' => $data['plan_treatment'] ?? null,
            'plan_education' => $data['plan_education'] ?? null,
            'plan_medication' => $data['plan_medication'] ?? null,
            'plan_control' => $data['plan_control'] ?? null,
            'control_date' => $data['control_date'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function auditPayload(MedicalExamination $examination): array
    {
        return [
            'examination_number' => $examination->examination_number,
            'examination_date' => $examination->examination_date?->toDateTimeString(),
            'status' => $examination->status?->value,
            'subjective_complaint' => $examination->subjective_complaint,
            'assessment_diagnosis' => $examination->assessment_diagnosis,
            'icd_code' => $examination->icd_code,
            'plan_treatment' => $examination->plan_treatment,
            'completed_at' => $examination->completed_at?->toDateTimeString(),
        ];
    }
}
