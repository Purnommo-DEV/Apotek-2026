<?php

namespace App\Services\Master;

use App\Models\MedicalExamination;
use App\Models\MedicalRecordAttachment;
use App\Models\MedicalRecordAudit;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\Prescription;
use App\Models\User;
use App\Services\Foundation\AttachmentLifecycleService;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class MedicalRecordService
{
    public function __construct(
        private readonly MedicalRecordAuditService $auditService,
        private readonly AttachmentLifecycleService $attachmentLifecycleService
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Patient $patient): array
    {
        $patient->loadCount([
            'visits',
            'examinations',
            'prescriptions',
            'medicalRecordAttachments',
        ]);

        $latestExamination = $patient->examinations()
            ->with('doctor:id,name')
            ->latest('examination_date')
            ->first();

        return [
            'patient' => [
                'id' => $patient->id,
                'patient_number' => $patient->patient_number,
                'name' => $patient->name,
                'gender_label' => $patient->gender->label(),
                'birth_date_label' => $patient->birth_date?->format('d/m/Y') ?? '-',
                'age_label' => $patient->birth_date ? $patient->birth_date->age.' tahun' : '-',
                'phone' => $patient->phone,
                'allergy_notes' => $patient->allergy_notes ?: '-',
            ],
            'counts' => [
                'visits' => $patient->visits_count,
                'examinations' => $patient->examinations_count,
                'prescriptions' => $patient->prescriptions_count,
                'attachments' => $patient->medical_record_attachments_count,
            ],
            'latest' => [
                'examination_number' => $latestExamination?->examination_number ?? '-',
                'examination_date' => $this->dateTimeValue($latestExamination?->examination_date),
                'doctor_name' => $latestExamination?->doctor?->name ?? '-',
                'diagnosis' => $latestExamination?->assessment_diagnosis ?? '-',
            ],
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function timeline(?string $patientId, ?string $type = null, ?string $from = null, ?string $to = null): Collection
    {
        if ($patientId === null || $patientId === '') {
            return collect();
        }

        $rows = collect();

        if ($type === null || $type === '' || $type === 'visit') {
            PatientVisit::query()
                ->with(['branch:id,name', 'doctor:id,name', 'patient:id,patient_number,name'])
                ->where('patient_id', $patientId)
                ->when($from, fn (Builder $query) => $query->whereDate('visit_date', '>=', $from))
                ->when($to, fn (Builder $query) => $query->whereDate('visit_date', '<=', $to))
                ->get()
                ->each(fn (PatientVisit $visit) => $rows->push($this->visitTimeline($visit)));
        }

        if ($type === null || $type === '' || $type === 'examination') {
            MedicalExamination::query()
                ->with(['branch:id,name', 'doctor:id,name', 'patient:id,patient_number,name'])
                ->where('patient_id', $patientId)
                ->when($from, fn (Builder $query) => $query->whereDate('examination_date', '>=', $from))
                ->when($to, fn (Builder $query) => $query->whereDate('examination_date', '<=', $to))
                ->get()
                ->each(fn (MedicalExamination $examination) => $rows->push($this->examinationTimeline($examination)));
        }

        if ($type === null || $type === '' || $type === 'prescription') {
            Prescription::query()
                ->with(['branch:id,name', 'doctor:id,name', 'patient:id,patient_number,name'])
                ->withCount('items')
                ->where('patient_id', $patientId)
                ->when($from, fn (Builder $query) => $query->whereDate('prescription_date', '>=', $from))
                ->when($to, fn (Builder $query) => $query->whereDate('prescription_date', '<=', $to))
                ->get()
                ->each(fn (Prescription $prescription) => $rows->push($this->prescriptionTimeline($prescription)));
        }

        if ($type === null || $type === '' || $type === 'attachment') {
            MedicalRecordAttachment::query()
                ->with(['branch:id,name', 'patient:id,patient_number,name'])
                ->where('patient_id', $patientId)
                ->when($from, fn (Builder $query) => $query->whereDate('created_at', '>=', $from))
                ->when($to, fn (Builder $query) => $query->whereDate('created_at', '<=', $to))
                ->get()
                ->each(fn (MedicalRecordAttachment $attachment) => $rows->push($this->attachmentTimeline($attachment)));
        }

        return $rows
            ->sortByDesc('occurred_at_sort')
            ->values();
    }

    /**
     * @return Builder<MedicalRecordAttachment>
     */
    public function attachmentsQuery(?string $patientId = null, ?string $category = null, ?string $active = null): Builder
    {
        return MedicalRecordAttachment::query()
            ->with([
                'patient:id,patient_number,name',
                'branch:id,code,name',
                'examination:id,examination_number',
                'visit:id,visit_number',
                'prescription:id,prescription_number',
                'uploader:id,name',
            ])
            ->when($patientId !== null && $patientId !== '', fn (Builder $query) => $query->where('patient_id', $patientId))
            ->when($category !== null && $category !== '', fn (Builder $query) => $query->where('category', $category))
            ->when($active !== null && $active !== '', fn (Builder $query) => $query->where('is_active', $active === '1'))
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * @return Builder<MedicalRecordAudit>
     */
    public function auditsQuery(?string $patientId = null, ?string $action = null): Builder
    {
        return MedicalRecordAudit::query()
            ->with(['patient:id,patient_number,name', 'actor:id,name'])
            ->when($patientId !== null && $patientId !== '', fn (Builder $query) => $query->where('patient_id', $patientId))
            ->when($action !== null && $action !== '', fn (Builder $query) => $query->where('action', $action))
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function storeAttachment(array $data, UploadedFile $file, User $actor): MedicalRecordAttachment
    {
        $this->authorizePermission($actor, 'medical-records.create');
        $actor->authorizeBranch($data['branch_id'] ?? null);
        $patient = Patient::query()->withoutGlobalScope('accessible_patient')->findOrFail($data['patient_id']);

        if (! $patient->isAccessibleTo($actor)) {
            throw new AuthorizationException('Pasien berada di luar cabang yang dapat diakses.');
        }

        $this->validateAttachmentFile($file);

        $pendingFiles = [];
        try {
            $result = DB::transaction(function () use ($data, $file, $actor, &$pendingFiles): MedicalRecordAttachment {
                $pending = $this->attachmentLifecycleService->stage(
                    $file,
                    'medical-records/'.$data['patient_id'],
                    'local',
                    'file'
                );

                $attachment = MedicalRecordAttachment::query()->create(array_merge($this->attachmentPayload($data), [
                    'uploaded_by' => $actor->id,
                    'file_path' => $pending['temporary_path'],
                    'file_name' => $file->getClientOriginalName(),
                    'mime_type' => $file->getClientMimeType(),
                    'file_size' => $file->getSize() ?: 0,
                    'is_active' => true,
                ]));
                $pendingFiles[] = $this->attachmentLifecycleService->bind($pending, $attachment, 'file_path');

                $this->auditService->record(
                    (int) $attachment->patient_id,
                    'medical-record.attachment.created',
                    $actor,
                    $attachment,
                    null,
                    $this->auditPayload($attachment),
                    'Lampiran rekam medis ditambahkan.'
                );

                return $attachment->load(['patient', 'branch', 'examination', 'visit', 'prescription', 'uploader']);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);

        return $result->refresh()->load(['patient', 'branch', 'examination', 'visit', 'prescription', 'uploader']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAttachment(MedicalRecordAttachment $attachment, array $data, User $actor, ?UploadedFile $file = null): MedicalRecordAttachment
    {
        $this->authorizePermission($actor, 'medical-records.edit');
        $actor->authorizeBranch($attachment->branch_id);

        if (! $attachment->patient?->isAccessibleTo($actor)) {
            throw new AuthorizationException('Pasien berada di luar cabang yang dapat diakses.');
        }

        $this->validateAttachmentFile($file);

        if (! $attachment->canBeEdited()) {
            throw ValidationException::withMessages([
                'status' => 'Lampiran yang sudah diarsipkan tidak bisa diperbarui.',
            ]);
        }

        $pendingFiles = [];
        $deletions = [];
        try {
            $result = DB::transaction(function () use ($attachment, $data, $actor, $file, &$pendingFiles, &$deletions): MedicalRecordAttachment {
                $before = $this->auditPayload($attachment);
                $payload = $this->attachmentPayload(array_merge($attachment->only([
                    'patient_id',
                    'branch_id',
                    'medical_examination_id',
                    'patient_visit_id',
                    'prescription_id',
                ]), $data));
                $oldPath = null;
                $pending = null;

                if ($file !== null) {
                    $oldPath = $attachment->file_path;
                    $pending = $this->attachmentLifecycleService->stage(
                        $file,
                        'medical-records/'.$attachment->patient_id,
                        'local',
                        'file'
                    );
                    $payload['file_path'] = $pending['temporary_path'];
                    $payload['file_name'] = $file->getClientOriginalName();
                    $payload['mime_type'] = $file->getClientMimeType();
                    $payload['file_size'] = $file->getSize() ?: 0;
                }

                $attachment->fill($payload)->save();

                if (is_array($pending)) {
                    $pendingFiles[] = $this->attachmentLifecycleService->bind($pending, $attachment, 'file_path');
                }
                if ($oldPath !== null) {
                    $deletions[] = $this->attachmentLifecycleService->prepareDeletion(
                        $attachment,
                        'file_path',
                        'local',
                        $oldPath,
                        false,
                        'file'
                    );
                }

                $this->auditService->record(
                    (int) $attachment->patient_id,
                    'medical-record.attachment.updated',
                    $actor,
                    $attachment,
                    $before,
                    $this->auditPayload($attachment),
                    'Metadata lampiran rekam medis diperbarui.'
                );

                return $attachment->load(['patient', 'branch', 'examination', 'visit', 'prescription', 'uploader']);
            });
        } catch (Throwable $exception) {
            $this->attachmentLifecycleService->discardAll($pendingFiles);
            $this->attachmentLifecycleService->cancelDeletions($deletions);
            throw $exception;
        }

        $this->attachmentLifecycleService->publishAll($pendingFiles);
        $this->attachmentLifecycleService->commitDeletions($deletions);

        return $result->refresh()->load(['patient', 'branch', 'examination', 'visit', 'prescription', 'uploader']);
    }

    public function archiveAttachment(MedicalRecordAttachment $attachment, User $actor, ?string $reason = null): MedicalRecordAttachment
    {
        $this->authorizePermission($actor, 'medical-records.edit');
        $actor->authorizeBranch($attachment->branch_id);

        if (! $attachment->patient?->isAccessibleTo($actor)) {
            throw new AuthorizationException('Pasien berada di luar cabang yang dapat diakses.');
        }

        if (! $attachment->canBeEdited()) {
            throw ValidationException::withMessages([
                'status' => 'Lampiran sudah berada di arsip.',
            ]);
        }

        return DB::transaction(function () use ($attachment, $actor, $reason): MedicalRecordAttachment {
            $before = $this->auditPayload($attachment);

            $attachment->fill([
                'is_active' => false,
                'archived_at' => now(),
            ])->save();

            $this->auditService->record(
                (int) $attachment->patient_id,
                'medical-record.attachment.archived',
                $actor,
                $attachment,
                $before,
                $this->auditPayload($attachment),
                $reason ?: 'Lampiran rekam medis diarsipkan.'
            );

            return $attachment->load(['patient', 'branch', 'examination', 'visit', 'prescription', 'uploader']);
        });
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola rekam medis.');
        }
    }

    private function validateAttachmentFile(?UploadedFile $file): void
    {
        if (! $file instanceof UploadedFile) {
            return;
        }

        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], true)
            || $file->getSize() > 5 * 1024 * 1024) {
            throw ValidationException::withMessages([
                'file' => 'Lampiran rekam medis harus berupa PDF, JPG, PNG, DOC, atau DOCX maksimal 5 MB.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attachmentPayload(array $data): array
    {
        return [
            'patient_id' => $data['patient_id'],
            'branch_id' => $data['branch_id'] ?? null,
            'medical_examination_id' => $data['medical_examination_id'] ?? null,
            'patient_visit_id' => $data['patient_visit_id'] ?? null,
            'prescription_id' => $data['prescription_id'] ?? null,
            'title' => $data['title'],
            'category' => $data['category'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function auditPayload(MedicalRecordAttachment $attachment): array
    {
        return [
            'title' => $attachment->title,
            'category' => $attachment->category?->value,
            'file_name' => $attachment->file_name,
            'file_path' => $attachment->file_path,
            'is_active' => $attachment->is_active,
            'notes' => $attachment->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function visitTimeline(PatientVisit $visit): array
    {
        return [
            'type' => 'visit',
            'type_label' => 'Kunjungan',
            'occurred_at_sort' => $visit->visit_date?->timestamp ?? 0,
            'occurred_at_label' => $this->dateTimeValue($visit->visit_date),
            'reference_number' => $visit->visit_number,
            'patient_name' => $visit->patient?->name ?? '-',
            'branch_name' => $visit->branch?->name ?? '-',
            'doctor_name' => $visit->doctor?->name ?? '-',
            'title' => $visit->complaint ?: 'Kunjungan pasien',
            'diagnosis' => $visit->diagnosis ?: '-',
            'treatment' => $visit->treatment_notes ?: '-',
            'status_label' => $visit->status->label(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function examinationTimeline(MedicalExamination $examination): array
    {
        return [
            'type' => 'examination',
            'type_label' => 'Pemeriksaan',
            'occurred_at_sort' => $examination->examination_date?->timestamp ?? 0,
            'occurred_at_label' => $this->dateTimeValue($examination->examination_date),
            'reference_number' => $examination->examination_number,
            'patient_name' => $examination->patient?->name ?? '-',
            'branch_name' => $examination->branch?->name ?? '-',
            'doctor_name' => $examination->doctor?->name ?? '-',
            'title' => $examination->subjective_complaint ?: 'SOAP dokter',
            'diagnosis' => $examination->assessment_diagnosis ?: '-',
            'treatment' => $examination->plan_treatment ?: '-',
            'status_label' => $examination->status->label(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function prescriptionTimeline(Prescription $prescription): array
    {
        return [
            'type' => 'prescription',
            'type_label' => 'Resep',
            'occurred_at_sort' => $prescription->prescription_date?->timestamp ?? 0,
            'occurred_at_label' => $prescription->prescription_date?->format('d/m/Y') ?? '-',
            'reference_number' => $prescription->prescription_number,
            'patient_name' => $prescription->patient?->name ?? '-',
            'branch_name' => $prescription->branch?->name ?? '-',
            'doctor_name' => $prescription->doctor?->name ?? '-',
            'title' => $prescription->items_count.' item obat',
            'diagnosis' => '-',
            'treatment' => $prescription->notes ?: '-',
            'status_label' => $prescription->status->label(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attachmentTimeline(MedicalRecordAttachment $attachment): array
    {
        return [
            'type' => 'attachment',
            'type_label' => 'Lampiran',
            'occurred_at_sort' => $attachment->created_at?->timestamp ?? 0,
            'occurred_at_label' => $this->dateTimeValue($attachment->created_at),
            'reference_number' => $attachment->file_name,
            'patient_name' => $attachment->patient?->name ?? '-',
            'branch_name' => $attachment->branch?->name ?? '-',
            'doctor_name' => '-',
            'title' => $attachment->title,
            'diagnosis' => $attachment->category->label(),
            'treatment' => $attachment->notes ?: '-',
            'status_label' => $attachment->is_active ? 'Aktif' : 'Arsip',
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
