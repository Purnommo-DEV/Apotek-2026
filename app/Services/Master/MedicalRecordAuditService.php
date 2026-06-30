<?php

namespace App\Services\Master;

use App\Models\MedicalExamination;
use App\Models\MedicalRecordAttachment;
use App\Models\MedicalRecordAudit;
use App\Models\PatientVisit;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class MedicalRecordAuditService
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        int $patientId,
        string $action,
        ?User $actor,
        ?Model $source = null,
        ?array $before = null,
        ?array $after = null,
        ?string $notes = null
    ): MedicalRecordAudit {
        $payload = [
            'patient_id' => $patientId,
            'actor_id' => $actor?->id,
            'action' => $action,
            'source_type' => $source ? $source::class : null,
            'source_id' => $source?->getKey(),
            'before' => $before,
            'after' => $after,
            'notes' => $notes,
            'created_at' => now(),
        ];

        if ($source instanceof MedicalExamination) {
            $payload['medical_examination_id'] = $source->id;
        }

        if ($source instanceof PatientVisit) {
            $payload['patient_visit_id'] = $source->id;
        }

        if ($source instanceof Prescription) {
            $payload['prescription_id'] = $source->id;
        }

        if ($source instanceof MedicalRecordAttachment) {
            $payload['medical_record_attachment_id'] = $source->id;
        }

        return MedicalRecordAudit::query()->create($payload);
    }
}
