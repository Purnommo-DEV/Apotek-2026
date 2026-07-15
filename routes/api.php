<?php

use App\Http\Controllers\Api\V1\ApiDocumentationController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DoctorApiController;
use App\Http\Controllers\Api\V1\MedicineApiController;
use App\Http\Controllers\Api\V1\PatientApiController;
use App\Http\Controllers\Api\V1\SaleApiController;
use App\Http\Controllers\Api\V1\StockApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->middleware(['api.json', 'throttle:60,1'])
    ->group(function (): void {
        Route::post('auth/login', [AuthController::class, 'login'])
            ->middleware('throttle:10,1')
            ->name('api.v1.auth.login');

        Route::middleware(['api.token', 'branch.access'])->group(function (): void {
            Route::post('auth/logout', [AuthController::class, 'logout'])->middleware('api.ability:auth.logout')->name('api.v1.auth.logout');
            Route::get('auth/me', [AuthController::class, 'me'])->middleware('api.ability:profile.view')->name('api.v1.auth.me');
            Route::get('docs', [ApiDocumentationController::class, 'index'])->middleware('api.ability:docs.view')->name('api.v1.docs');

            Route::get('patients', [PatientApiController::class, 'index'])->middleware('api.ability:patients.view')->name('api.v1.patients.index');
            Route::get('patients/{patient}', [PatientApiController::class, 'show'])->middleware('api.ability:patients.view')->name('api.v1.patients.show');

            Route::get('medicines', [MedicineApiController::class, 'index'])->middleware('api.ability:medicines.view')->name('api.v1.medicines.index');
            Route::get('medicines/{medicine}', [MedicineApiController::class, 'show'])->middleware('api.ability:medicines.view')->name('api.v1.medicines.show');

            Route::get('doctors', [DoctorApiController::class, 'index'])->middleware('api.ability:doctors.view')->name('api.v1.doctors.index');
            Route::get('doctors/{doctor}', [DoctorApiController::class, 'show'])->middleware('api.ability:doctors.view')->name('api.v1.doctors.show');

            Route::get('sales', [SaleApiController::class, 'index'])->middleware('api.ability:sales.view')->name('api.v1.sales.index');
            Route::get('sales/{sale}', [SaleApiController::class, 'show'])->middleware('api.ability:sales.view')->name('api.v1.sales.show');

            Route::get('stocks', [StockApiController::class, 'index'])->middleware('api.ability:stocks.view')->name('api.v1.stocks.index');
            Route::get('stocks/{stock}', [StockApiController::class, 'show'])->middleware('api.ability:stocks.view')->name('api.v1.stocks.show');
        });
    });
