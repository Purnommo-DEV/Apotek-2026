<?php

use App\Http\Controllers\Master\CustomerTypeController;
use App\Http\Controllers\System\SystemSettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'user.active', 'session.timeout', 'password.changed'])->group(function (): void {
    Route::get('settings', [SystemSettingController::class, 'index'])
        ->middleware('permission:settings.view')
        ->name('settings.index');
    Route::post('settings', [SystemSettingController::class, 'update'])
        ->middleware('permission:settings.edit')
        ->name('settings.update');
    Route::get('settings/documents', [SystemSettingController::class, 'documentConfiguration'])
        ->middleware('permission:settings.view')
        ->name('settings.documents.index');
    Route::post('settings/company-profile', [SystemSettingController::class, 'updateCompanyProfile'])
        ->middleware('permission:settings.edit')
        ->name('settings.company-profile.update');
    Route::post('settings/documents/numbering/{letterType}', [SystemSettingController::class, 'updateDocumentNumbering'])
        ->middleware('permission:settings.edit')
        ->where('letterType', 'regular|precursor|alkes|bmhp')
        ->name('settings.documents.numbering.update');
    Route::post('settings/backups', [SystemSettingController::class, 'backup'])
        ->middleware('permission:settings.export')
        ->name('settings.backups.store');
    Route::post('settings/restore', [SystemSettingController::class, 'restore'])
        ->middleware('permission:settings.import')
        ->name('settings.restore');
    Route::get('settings/backups/{backup}/download', [SystemSettingController::class, 'download'])
        ->middleware('permission:settings.export')
        ->name('settings.backups.download');

    Route::get('customer-types', [CustomerTypeController::class, 'index'])
        ->middleware('permission:settings.view')
        ->name('customer-types.index');
    Route::get('customer-types/datatable', [CustomerTypeController::class, 'datatable'])
        ->middleware('permission:settings.view')
        ->name('customer-types.datatable');
    Route::post('customer-types', [CustomerTypeController::class, 'store'])
        ->middleware('permission:settings.create')
        ->name('customer-types.store');
    Route::get('customer-types/{customerType}', [CustomerTypeController::class, 'show'])
        ->middleware('permission:settings.view')
        ->name('customer-types.show');
    Route::put('customer-types/{customerType}', [CustomerTypeController::class, 'update'])
        ->middleware('permission:settings.edit')
        ->name('customer-types.update');
    Route::delete('customer-types/{customerType}', [CustomerTypeController::class, 'destroy'])
        ->middleware('permission:settings.delete')
        ->name('customer-types.destroy');
});
