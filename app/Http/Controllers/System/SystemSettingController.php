<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\System\RestoreDatabaseBackupRequest;
use App\Http\Requests\System\UpdateSystemSettingRequest;
use App\Models\DatabaseBackup;
use App\Models\DocumentNumberSetting;
use App\Models\DocumentPlatformDocument;
use App\Models\DocumentPlatformTemplate;
use App\Models\DocumentSignature;
use App\Models\Pharmacist;
use App\Models\SystemSetting;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Master\AuditTrailService;
use App\Services\System\DatabaseBackupService;
use App\Services\System\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SystemSettingController extends Controller
{
    public function index(SystemSettingService $systemSettingService): View
    {
        Gate::authorize('viewAny', SystemSetting::class);

        return view('system.settings.index', [
            'groupedSettings' => $systemSettingService->groupedSettings(),
            'groupLabels' => $systemSettingService->groupLabels(),
            'definitions' => $systemSettingService->definitions(),
            'values' => $systemSettingService->values(),
            'backups' => DatabaseBackup::query()
                ->with('creator:id,name')
                ->latest('id')
                ->limit(10)
                ->get(),
        ]);
    }

    public function update(
        UpdateSystemSettingRequest $request,
        SystemSettingService $systemSettingService
    ): JsonResponse {
        $systemSettingService->update($request->validated(), $request->user());

        return response()->json([
            'message' => 'Pengaturan sistem berhasil disimpan.',
        ]);
    }

    public function documentConfiguration(
        Request $request,
        SystemSettingService $systemSettingService,
        DocumentNumberService $documentNumberService
    ): View {
        Gate::authorize('viewAny', SystemSetting::class);

        $companyProfileKeys = [
            'company_name',
            'pharmacy_clinic_name',
            'logo',
            'company_address',
            'company_village',
            'company_district',
            'company_city',
            'company_province',
            'company_postal_code',
            'company_phone',
            'company_email',
            'company_website',
            'pharmacy_sia_number',
            'operational_letter_header',
            'operational_apj_degree',
            'operational_apj_position',
        ];
        $definitions = $systemSettingService->definitions();
        $values = $systemSettingService->values();

        return view('system.settings.documents', [
            'companyDefinitions' => array_intersect_key($definitions, array_flip($companyProfileKeys)),
            'companyValues' => array_intersect_key($values, array_flip($companyProfileKeys)),
            'numberingConfigurations' => $documentNumberService->operationalLetterConfigurations(),
            'pharmacists' => Pharmacist::query()
                ->withoutGlobalScopes()
                ->with('user.branches:id,name')
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'user_id', 'name', 'sip_number', 'str_number', 'phone']),
            'signatures' => DocumentSignature::query()
                ->with('user:id,name')
                ->where('is_active', true)
                ->latest('valid_from')
                ->latest('id')
                ->get(),
            'templates' => DocumentPlatformTemplate::query()
                ->with('documentType:id,code,name')
                ->where('active', true)
                ->get()
                ->filter(fn (DocumentPlatformTemplate $template): bool => in_array(
                    $template->documentType?->code,
                    ['REGULAR_DRUG_ORDER', 'PRECURSOR_ORDER', 'MEDICAL_DEVICE_ORDER', 'BMHP_ORDER'],
                    true
                ))
                ->values(),
            'canManageDocuments' => $request->user()?->hasPermission('documents.view') ?? false,
        ]);
    }

    public function updateCompanyProfile(
        UpdateSystemSettingRequest $request,
        SystemSettingService $systemSettingService
    ): JsonResponse {
        $systemSettingService->update($request->validated(), $request->user());

        return response()->json([
            'message' => 'Profil apotek untuk dokumen operasional berhasil disimpan.',
        ]);
    }

    public function updateDocumentNumbering(
        UpdateSystemSettingRequest $request,
        string $letterType,
        DocumentNumberService $documentNumberService,
        AuditTrailService $auditTrailService
    ): JsonResponse {
        $data = $request->validated();
        $configuration = $documentNumberService->operationalLetterConfiguration($letterType);
        $minimumLastNumber = $this->highestIssuedSequence(
            $configuration['document_type_code'],
            $configuration['number_type'],
            $documentNumberService
        );
        if ($data['last_number'] >= $minimumLastNumber) {
            $nextPreview = $documentNumberService->previewOperationalLetterFormat(
                $letterType,
                $data['format'],
                $data['number_length'],
                $data['last_number']
            );
            if (DocumentPlatformDocument::query()
                ->withoutGlobalScopes()
                ->where('official_document_number', $nextPreview)
                ->exists()) {
                throw ValidationException::withMessages([
                    'format' => 'Preview nomor berikutnya sudah pernah diterbitkan. Ubah format atau nomor terakhir.',
                ]);
            }
        }

        $result = $documentNumberService->updateOperationalLetterConfiguration(
            $letterType,
            $data,
            $minimumLastNumber
        );
        $setting = DocumentNumberSetting::query()
            ->where('type', $result['configuration']['number_type'])
            ->first();
        $auditTrailService->record(
            'document_numbering.updated',
            'updated',
            $request->user()->id,
            'document-number-settings',
            $setting,
            $result['before'],
            [...$result['after'], 'reason' => $data['reason'] ?? null],
            'Konfigurasi penomoran '.$result['configuration']['label'].' diperbarui.'
        );

        return response()->json([
            'message' => 'Konfigurasi penomoran surat berhasil disimpan.',
            'data' => $result['configuration'],
        ]);
    }

    public function backup(DatabaseBackupService $databaseBackupService): JsonResponse
    {
        Gate::authorize('createBackup', SystemSetting::class);

        $backup = $databaseBackupService->create(auth()->user());

        return response()->json([
            'message' => 'Backup database berhasil dibuat.',
            'data' => $this->backupPayload($backup->load('creator:id,name')),
        ], 201);
    }

    public function restore(
        RestoreDatabaseBackupRequest $request,
        DatabaseBackupService $databaseBackupService
    ): JsonResponse {
        $databaseBackupService->restore($request->file('backup_file'), $request->user());

        return response()->json([
            'message' => 'Restore database berhasil diproses.',
        ]);
    }

    public function download(DatabaseBackup $backup): StreamedResponse
    {
        Gate::authorize('createBackup', SystemSetting::class);

        abort_unless(Storage::disk($backup->disk)->exists($backup->path), 404);

        return Storage::disk($backup->disk)->download($backup->path, $backup->file_name);
    }

    /**
     * @return array<string, mixed>
     */
    private function backupPayload(DatabaseBackup $backup): array
    {
        return [
            'id' => $backup->id,
            'file_name' => $backup->file_name,
            'size' => $backup->size,
            'status' => $backup->status,
            'creator' => $backup->creator?->name,
            'completed_at' => $backup->completed_at ? datetime_id($backup->completed_at) : null,
            'download_url' => route('settings.backups.download', $backup),
        ];
    }

    private function highestIssuedSequence(
        string $documentTypeCode,
        string $numberType,
        DocumentNumberService $documentNumberService
    ): int {
        return DocumentPlatformDocument::query()
            ->withoutGlobalScopes()
            ->where('document_type_code', $documentTypeCode)
            ->whereNotNull('official_document_number')
            ->pluck('official_document_number')
            ->map(fn (string $number): int => $documentNumberService->sequenceFromNumber($numberType, $number) ?? 0)
            ->max() ?? 0;
    }
}
