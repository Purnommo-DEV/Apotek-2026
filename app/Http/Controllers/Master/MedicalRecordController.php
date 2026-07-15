<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicalRecordAttachmentCategory;
use App\Enums\PatientStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\MedicalRecord\ArchiveMedicalRecordAttachmentRequest;
use App\Http\Requests\MedicalRecord\StoreMedicalRecordAttachmentRequest;
use App\Http\Requests\MedicalRecord\UpdateMedicalRecordAttachmentRequest;
use App\Models\Branch;
use App\Models\MedicalExamination;
use App\Models\MedicalRecordAttachment;
use App\Models\MedicalRecordAudit;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\Prescription;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Master\MedicalRecordService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class MedicalRecordController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', MedicalRecordAttachment::class);

        return view('master.medical-records.index', [
            'categories' => MedicalRecordAttachmentCategory::cases(),
            'patients' => Patient::query()
                ->where('status', PatientStatus::Active)
                ->orderBy('name')
                ->get(['id', 'patient_number', 'name', 'phone', 'allergy_notes']),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'examinations' => MedicalExamination::query()
                ->with('patient:id,name')
                ->latest('examination_date')
                ->limit(100)
                ->get(['id', 'patient_id', 'examination_number', 'examination_date']),
            'visits' => PatientVisit::query()
                ->with('patient:id,name')
                ->latest('visit_date')
                ->limit(100)
                ->get(['id', 'patient_id', 'visit_number', 'visit_date']),
            'prescriptions' => Prescription::query()
                ->with('patient:id,name')
                ->latest('prescription_date')
                ->limit(100)
                ->get(['id', 'patient_id', 'prescription_number', 'prescription_date']),
        ]);
    }

    public function summary(Patient $patient, MedicalRecordService $service): JsonResponse
    {
        Gate::authorize('viewAny', MedicalRecordAttachment::class);

        return response()->json([
            'data' => $service->summary($patient),
        ]);
    }

    public function timeline(Request $request, MedicalRecordService $service): JsonResponse
    {
        Gate::authorize('viewAny', MedicalRecordAttachment::class);

        return response()->json([
            'data' => $service->timeline(
                $request->string('patient_id')->toString(),
                $request->string('type')->toString(),
                $request->string('from')->toString(),
                $request->string('to')->toString()
            ),
        ]);
    }

    public function attachmentsDatatable(Request $request, MedicalRecordService $service): JsonResponse
    {
        Gate::authorize('viewAny', MedicalRecordAttachment::class);

        return DataTables::eloquent($service->attachmentsQuery(
            $request->string('patient_id')->toString(),
            $request->string('category')->toString(),
            $request->string('active')->toString()
        ))
            ->addColumn('patient_number', fn (MedicalRecordAttachment $attachment): string => $attachment->patient?->patient_number ?? '-')
            ->addColumn('patient_name', fn (MedicalRecordAttachment $attachment): string => $attachment->patient?->name ?? '-')
            ->addColumn('branch_name', fn (MedicalRecordAttachment $attachment): string => $attachment->branch?->name ?? '-')
            ->addColumn('category_label', fn (MedicalRecordAttachment $attachment): string => $attachment->category->label())
            ->addColumn('file_size_label', fn (MedicalRecordAttachment $attachment): string => $this->fileSize($attachment->file_size))
            ->addColumn('uploaded_by_name', fn (MedicalRecordAttachment $attachment): string => $attachment->uploader?->name ?? '-')
            ->addColumn('created_at_label', fn (MedicalRecordAttachment $attachment): string => $this->dateTimeValue($attachment->created_at))
            ->addColumn('status_label', fn (MedicalRecordAttachment $attachment): string => $attachment->is_active ? 'Aktif' : 'Arsip')
            ->addColumn('reference_label', fn (MedicalRecordAttachment $attachment): string => $this->referenceLabel($attachment))
            ->addColumn('can_edit', fn (MedicalRecordAttachment $attachment): bool => $request->user()->can('update', $attachment))
            ->toJson();
    }

    public function auditsDatatable(Request $request, MedicalRecordService $service): JsonResponse
    {
        Gate::authorize('viewAny', MedicalRecordAttachment::class);

        return DataTables::eloquent($service->auditsQuery(
            $request->string('patient_id')->toString(),
            $request->string('action')->toString()
        ))
            ->addColumn('created_at_label', fn (MedicalRecordAudit $audit): string => $this->dateTimeValue($audit->created_at))
            ->addColumn('patient_number', fn (MedicalRecordAudit $audit): string => $audit->patient?->patient_number ?? '-')
            ->addColumn('patient_name', fn (MedicalRecordAudit $audit): string => $audit->patient?->name ?? '-')
            ->addColumn('actor_name', fn (MedicalRecordAudit $audit): string => $audit->actor?->name ?? '-')
            ->toJson();
    }

    public function store(StoreMedicalRecordAttachmentRequest $request, MedicalRecordService $service): JsonResponse
    {
        $attachment = $service->storeAttachment(
            $request->validated(),
            $request->file('file'),
            $request->user()
        );

        return response()->json([
            'message' => 'Lampiran rekam medis berhasil ditambahkan.',
            'data' => $this->attachmentPayload($attachment),
        ], 201);
    }

    public function show(MedicalRecordAttachment $attachment): JsonResponse
    {
        Gate::authorize('view', $attachment);

        return response()->json([
            'data' => $this->attachmentPayload($attachment->load(['patient', 'branch', 'examination', 'visit', 'prescription', 'uploader'])),
        ]);
    }

    public function update(
        UpdateMedicalRecordAttachmentRequest $request,
        MedicalRecordAttachment $attachment,
        MedicalRecordService $service
    ): JsonResponse {
        $attachment = $service->updateAttachment(
            $attachment,
            $request->validated(),
            $request->user(),
            $request->file('file')
        );

        return response()->json([
            'message' => 'Lampiran rekam medis berhasil diperbarui.',
            'data' => $this->attachmentPayload($attachment),
        ]);
    }

    public function archive(
        ArchiveMedicalRecordAttachmentRequest $request,
        MedicalRecordAttachment $attachment,
        MedicalRecordService $service
    ): JsonResponse {
        $attachment = $service->archiveAttachment(
            $attachment,
            $request->user(),
            $request->validated('reason')
        );

        return response()->json([
            'message' => 'Lampiran rekam medis berhasil diarsipkan.',
            'data' => $this->attachmentPayload($attachment),
        ]);
    }

    public function download(string $attachment, AttachmentLifecycleService $attachmentLifecycleService): StreamedResponse
    {
        $attachment = MedicalRecordAttachment::withoutGlobalScope('accessible_branch')->findOrFail($attachment);
        Gate::authorize('view', $attachment);

        if (! Storage::disk('local')->exists($attachment->file_path)
            && Storage::disk('public')->exists($attachment->file_path)) {
            abort_unless(
                $attachmentLifecycleService->relocateVerified('public', 'local', $attachment->file_path),
                503
            );
        }

        abort_unless(Storage::disk('local')->exists($attachment->file_path), 404);

        return Storage::disk('local')->download($attachment->file_path, $attachment->file_name);
    }

    /**
     * @return array<string, mixed>
     */
    private function attachmentPayload(MedicalRecordAttachment $attachment): array
    {
        return [
            'id' => $attachment->id,
            'patient_id' => $attachment->patient_id,
            'patient_number' => $attachment->patient?->patient_number,
            'patient_name' => $attachment->patient?->name,
            'branch_id' => $attachment->branch_id,
            'branch_name' => $attachment->branch?->name,
            'medical_examination_id' => $attachment->medical_examination_id,
            'examination_number' => $attachment->examination?->examination_number,
            'patient_visit_id' => $attachment->patient_visit_id,
            'visit_number' => $attachment->visit?->visit_number,
            'prescription_id' => $attachment->prescription_id,
            'prescription_number' => $attachment->prescription?->prescription_number,
            'title' => $attachment->title,
            'category' => $attachment->category->value,
            'category_label' => $attachment->category->label(),
            'file_name' => $attachment->file_name,
            'file_size_label' => $this->fileSize($attachment->file_size),
            'mime_type' => $attachment->mime_type,
            'notes' => $attachment->notes,
            'is_active' => $attachment->is_active,
            'status_label' => $attachment->is_active ? 'Aktif' : 'Arsip',
            'uploaded_by_name' => $attachment->uploader?->name,
            'created_at_label' => $this->dateTimeValue($attachment->created_at),
            'download_url' => route('medical-records.attachments.download', $attachment),
        ];
    }

    private function referenceLabel(MedicalRecordAttachment $attachment): string
    {
        return $attachment->examination?->examination_number
            ?? $attachment->visit?->visit_number
            ?? $attachment->prescription?->prescription_number
            ?? '-';
    }

    private function fileSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1048576) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / 1048576, 1).' MB';
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }
}
