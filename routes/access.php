<?php

use App\Http\Controllers\Access\PermissionController;
use App\Http\Controllers\Access\RoleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'user.active', 'session.timeout', 'password.changed'])->group(function (): void {
    Route::get('roles', [RoleController::class, 'index'])
        ->middleware('permission:roles.view')
        ->name('roles.index');
    Route::get('roles/datatable', [RoleController::class, 'datatable'])
        ->middleware('permission:roles.view')
        ->name('roles.datatable');
    Route::post('roles', [RoleController::class, 'store'])
        ->middleware('permission:roles.create')
        ->name('roles.store');
    Route::get('roles/{role}', [RoleController::class, 'show'])
        ->middleware('permission:roles.view')
        ->name('roles.show');
    Route::put('roles/{role}', [RoleController::class, 'update'])
        ->middleware('permission:roles.edit')
        ->name('roles.update');
    Route::delete('roles/{role}', [RoleController::class, 'destroy'])
        ->middleware('permission:roles.delete')
        ->name('roles.destroy');

    Route::get('permissions', [PermissionController::class, 'index'])
        ->middleware('permission:permissions.view')
        ->name('permissions.index');
    Route::get('permissions/datatable', [PermissionController::class, 'datatable'])
        ->middleware('permission:permissions.view')
        ->name('permissions.datatable');
    Route::post('permissions', [PermissionController::class, 'store'])
        ->middleware('permission:permissions.create')
        ->name('permissions.store');
    Route::get('permissions/{permission}', [PermissionController::class, 'show'])
        ->middleware('permission:permissions.view')
        ->name('permissions.show');
    Route::put('permissions/{permission}', [PermissionController::class, 'update'])
        ->middleware('permission:permissions.edit')
        ->name('permissions.update');
    Route::delete('permissions/{permission}', [PermissionController::class, 'destroy'])
        ->middleware('permission:permissions.delete')
        ->name('permissions.destroy');
});
