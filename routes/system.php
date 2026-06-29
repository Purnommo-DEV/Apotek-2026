<?php

use App\Http\Controllers\System\SystemSettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'user.active', 'session.timeout', 'password.changed'])->group(function (): void {
    Route::get('settings', [SystemSettingController::class, 'index'])
        ->middleware('permission:settings.view')
        ->name('settings.index');
    Route::post('settings', [SystemSettingController::class, 'update'])
        ->middleware('permission:settings.edit')
        ->name('settings.update');
    Route::post('settings/backups', [SystemSettingController::class, 'backup'])
        ->middleware('permission:settings.export')
        ->name('settings.backups.store');
    Route::post('settings/restore', [SystemSettingController::class, 'restore'])
        ->middleware('permission:settings.import')
        ->name('settings.restore');
    Route::get('settings/backups/{backup}/download', [SystemSettingController::class, 'download'])
        ->middleware('permission:settings.export')
        ->name('settings.backups.download');
});
