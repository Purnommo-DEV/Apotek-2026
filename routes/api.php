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
        Route::post('auth/login', [AuthController::class, 'login'])->name('api.v1.auth.login');

        Route::middleware('api.token')->group(function (): void {
            Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::get('auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
            Route::get('docs', [ApiDocumentationController::class, 'index'])->name('api.v1.docs');

            Route::get('patients', [PatientApiController::class, 'index'])->name('api.v1.patients.index');
            Route::get('patients/{patient}', [PatientApiController::class, 'show'])->name('api.v1.patients.show');

            Route::get('medicines', [MedicineApiController::class, 'index'])->name('api.v1.medicines.index');
            Route::get('medicines/{medicine}', [MedicineApiController::class, 'show'])->name('api.v1.medicines.show');

            Route::get('doctors', [DoctorApiController::class, 'index'])->name('api.v1.doctors.index');
            Route::get('doctors/{doctor}', [DoctorApiController::class, 'show'])->name('api.v1.doctors.show');

            Route::get('sales', [SaleApiController::class, 'index'])->name('api.v1.sales.index');
            Route::get('sales/{sale}', [SaleApiController::class, 'show'])->name('api.v1.sales.show');

            Route::get('stocks', [StockApiController::class, 'index'])->name('api.v1.stocks.index');
            Route::get('stocks/{stock}', [StockApiController::class, 'show'])->name('api.v1.stocks.show');
        });
    });
