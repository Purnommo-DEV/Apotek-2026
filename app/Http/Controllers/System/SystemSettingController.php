<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\System\RestoreDatabaseBackupRequest;
use App\Http\Requests\System\UpdateSystemSettingRequest;
use App\Models\DatabaseBackup;
use App\Models\SystemSetting;
use App\Services\System\DatabaseBackupService;
use App\Services\System\SystemSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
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
}
