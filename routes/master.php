<?php

use App\Http\Controllers\Master\BranchController;
use App\Http\Controllers\Master\CashController;
use App\Http\Controllers\Master\DoctorController;
use App\Http\Controllers\Master\MedicineController;
use App\Http\Controllers\Master\MedicineSupportController;
use App\Http\Controllers\Master\PatientController;
use App\Http\Controllers\Master\PharmacistController;
use App\Http\Controllers\Master\PrescriptionController;
use App\Http\Controllers\Master\PurchaseController;
use App\Http\Controllers\Master\ReportController;
use App\Http\Controllers\Master\SaleController;
use App\Http\Controllers\Master\ShiftController;
use App\Http\Controllers\Master\StockController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'user.active', 'session.timeout', 'password.changed'])->group(function (): void {
    Route::get('users', [UserController::class, 'index'])
        ->middleware('permission:users.view')
        ->name('users.index');
    Route::get('users/datatable', [UserController::class, 'datatable'])
        ->middleware('permission:users.view')
        ->name('users.datatable');
    Route::post('users', [UserController::class, 'store'])
        ->middleware('permission:users.create')
        ->name('users.store');
    Route::get('users/{user}/login-histories', [UserController::class, 'loginHistories'])
        ->middleware('permission:users.view')
        ->name('users.login-histories');
    Route::post('users/{user}/reset-password', [UserController::class, 'resetPassword'])
        ->middleware('permission:users.edit')
        ->name('users.reset-password');
    Route::post('users/{user}/activate', [UserController::class, 'activate'])
        ->middleware('permission:users.edit')
        ->name('users.activate');
    Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])
        ->middleware('permission:users.edit')
        ->name('users.deactivate');
    Route::get('users/{user}', [UserController::class, 'show'])
        ->middleware('permission:users.view')
        ->name('users.show');
    Route::put('users/{user}', [UserController::class, 'update'])
        ->middleware('permission:users.edit')
        ->name('users.update');
    Route::delete('users/{user}', [UserController::class, 'destroy'])
        ->middleware('permission:users.delete')
        ->name('users.destroy');

    Route::get('branches', [BranchController::class, 'index'])
        ->middleware('permission:branches.view')
        ->name('branches.index');
    Route::get('branches/datatable', [BranchController::class, 'datatable'])
        ->middleware('permission:branches.view')
        ->name('branches.datatable');
    Route::post('branches', [BranchController::class, 'store'])
        ->middleware('permission:branches.create')
        ->name('branches.store');
    Route::get('branches/{branch}', [BranchController::class, 'show'])
        ->middleware('permission:branches.view')
        ->name('branches.show');
    Route::put('branches/{branch}', [BranchController::class, 'update'])
        ->middleware('permission:branches.edit')
        ->name('branches.update');
    Route::delete('branches/{branch}', [BranchController::class, 'destroy'])
        ->middleware('permission:branches.delete')
        ->name('branches.destroy');

    Route::get('doctors', [DoctorController::class, 'index'])
        ->middleware('permission:doctors.view')
        ->name('doctors.index');
    Route::get('doctors/datatable', [DoctorController::class, 'datatable'])
        ->middleware('permission:doctors.view')
        ->name('doctors.datatable');
    Route::post('doctors', [DoctorController::class, 'store'])
        ->middleware('permission:doctors.create')
        ->name('doctors.store');
    Route::get('doctors/{doctor}', [DoctorController::class, 'show'])
        ->middleware('permission:doctors.view')
        ->name('doctors.show');
    Route::put('doctors/{doctor}', [DoctorController::class, 'update'])
        ->middleware('permission:doctors.edit')
        ->name('doctors.update');
    Route::delete('doctors/{doctor}', [DoctorController::class, 'destroy'])
        ->middleware('permission:doctors.delete')
        ->name('doctors.destroy');

    Route::get('pharmacists', [PharmacistController::class, 'index'])
        ->middleware('permission:pharmacists.view')
        ->name('pharmacists.index');
    Route::get('pharmacists/datatable', [PharmacistController::class, 'datatable'])
        ->middleware('permission:pharmacists.view')
        ->name('pharmacists.datatable');
    Route::post('pharmacists', [PharmacistController::class, 'store'])
        ->middleware('permission:pharmacists.create')
        ->name('pharmacists.store');
    Route::get('pharmacists/{pharmacist}/documents/{document}/download', [PharmacistController::class, 'downloadDocument'])
        ->middleware('permission:pharmacists.view')
        ->name('pharmacists.documents.download');
    Route::get('pharmacists/{pharmacist}', [PharmacistController::class, 'show'])
        ->middleware('permission:pharmacists.view')
        ->name('pharmacists.show');
    Route::put('pharmacists/{pharmacist}', [PharmacistController::class, 'update'])
        ->middleware('permission:pharmacists.edit')
        ->name('pharmacists.update');
    Route::delete('pharmacists/{pharmacist}', [PharmacistController::class, 'destroy'])
        ->middleware('permission:pharmacists.delete')
        ->name('pharmacists.destroy');

    Route::get('suppliers', [SupplierController::class, 'index'])
        ->middleware('permission:suppliers.view')
        ->name('suppliers.index');
    Route::get('suppliers/datatable', [SupplierController::class, 'datatable'])
        ->middleware('permission:suppliers.view')
        ->name('suppliers.datatable');
    Route::post('suppliers', [SupplierController::class, 'store'])
        ->middleware('permission:suppliers.create')
        ->name('suppliers.store');
    Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])
        ->middleware('permission:suppliers.view')
        ->name('suppliers.show');
    Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('permission:suppliers.edit')
        ->name('suppliers.update');
    Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])
        ->middleware('permission:suppliers.delete')
        ->name('suppliers.destroy');

    Route::get('medicines', [MedicineController::class, 'index'])
        ->middleware('permission:medicines.view')
        ->name('medicines.index');
    Route::get('medicines/datatable', [MedicineController::class, 'datatable'])
        ->middleware('permission:medicines.view')
        ->name('medicines.datatable');
    Route::post('medicines', [MedicineController::class, 'store'])
        ->middleware('permission:medicines.create')
        ->name('medicines.store');
    Route::get('medicines/{medicine}', [MedicineController::class, 'show'])
        ->middleware('permission:medicines.view')
        ->name('medicines.show');
    Route::put('medicines/{medicine}', [MedicineController::class, 'update'])
        ->middleware('permission:medicines.edit')
        ->name('medicines.update');
    Route::delete('medicines/{medicine}', [MedicineController::class, 'destroy'])
        ->middleware('permission:medicines.delete')
        ->name('medicines.destroy');

    Route::get('medicine-supports/{type}/datatable', [MedicineSupportController::class, 'datatable'])
        ->middleware('permission:medicines.view')
        ->name('medicine-supports.datatable');
    Route::post('medicine-supports/{type}', [MedicineSupportController::class, 'store'])
        ->middleware('permission:medicines.create')
        ->name('medicine-supports.store');
    Route::get('medicine-supports/{type}/{id}', [MedicineSupportController::class, 'show'])
        ->middleware('permission:medicines.view')
        ->name('medicine-supports.show');
    Route::put('medicine-supports/{type}/{id}', [MedicineSupportController::class, 'update'])
        ->middleware('permission:medicines.edit')
        ->name('medicine-supports.update');
    Route::delete('medicine-supports/{type}/{id}', [MedicineSupportController::class, 'destroy'])
        ->middleware('permission:medicines.delete')
        ->name('medicine-supports.destroy');

    Route::get('shifts', [ShiftController::class, 'index'])
        ->middleware('permission:shifts.view')
        ->name('shifts.index');
    Route::get('shifts/datatable', [ShiftController::class, 'datatable'])
        ->middleware('permission:shifts.view')
        ->name('shifts.datatable');
    Route::post('shifts', [ShiftController::class, 'store'])
        ->middleware('permission:shifts.create')
        ->name('shifts.store');
    Route::get('shifts/sessions/datatable', [ShiftController::class, 'sessionsDatatable'])
        ->middleware('permission:shifts.view')
        ->name('shifts.sessions.datatable');
    Route::post('shifts/sessions', [ShiftController::class, 'openSession'])
        ->middleware('permission:shifts.create')
        ->name('shifts.sessions.store');
    Route::get('shifts/sessions/{session}', [ShiftController::class, 'showSession'])
        ->middleware('permission:shifts.view')
        ->name('shifts.sessions.show');
    Route::post('shifts/sessions/{session}/close', [ShiftController::class, 'closeSession'])
        ->middleware('permission:shifts.edit')
        ->name('shifts.sessions.close');
    Route::get('shifts/{shift}', [ShiftController::class, 'show'])
        ->middleware('permission:shifts.view')
        ->name('shifts.show');
    Route::put('shifts/{shift}', [ShiftController::class, 'update'])
        ->middleware('permission:shifts.edit')
        ->name('shifts.update');
    Route::delete('shifts/{shift}', [ShiftController::class, 'destroy'])
        ->middleware('permission:shifts.delete')
        ->name('shifts.destroy');

    Route::get('cash', [CashController::class, 'index'])
        ->middleware('permission:cash.view')
        ->name('cash.index');
    Route::get('cash/datatable', [CashController::class, 'datatable'])
        ->middleware('permission:cash.view')
        ->name('cash.datatable');
    Route::post('cash', [CashController::class, 'store'])
        ->middleware('permission:cash.create')
        ->name('cash.store');
    Route::get('cash/{cashSession}', [CashController::class, 'show'])
        ->middleware('permission:cash.view')
        ->name('cash.show');
    Route::post('cash/{cashSession}/close', [CashController::class, 'close'])
        ->middleware('permission:cash.edit')
        ->name('cash.close');
    Route::post('cash/{cashSession}/approve', [CashController::class, 'approve'])
        ->middleware('permission:cash.approve')
        ->name('cash.approve');
    Route::post('cash/{cashSession}/reject', [CashController::class, 'reject'])
        ->middleware('permission:cash.approve')
        ->name('cash.reject');

    Route::get('stocks', [StockController::class, 'index'])
        ->middleware('permission:stocks.view')
        ->name('stocks.index');
    Route::get('stocks/datatable', [StockController::class, 'datatable'])
        ->middleware('permission:stocks.view')
        ->name('stocks.datatable');
    Route::get('stocks/movements/datatable', [StockController::class, 'movementsDatatable'])
        ->middleware('permission:stocks.view')
        ->name('stocks.movements.datatable');
    Route::post('stocks/adjustments', [StockController::class, 'storeAdjustment'])
        ->middleware('permission:stocks.edit')
        ->name('stocks.adjustments.store');
    Route::post('stocks/opnames', [StockController::class, 'storeOpname'])
        ->middleware('permission:stocks.edit')
        ->name('stocks.opnames.store');
    Route::get('stocks/{stock}', [StockController::class, 'show'])
        ->middleware('permission:stocks.view')
        ->name('stocks.show');

    Route::get('patients', [PatientController::class, 'index'])
        ->middleware('permission:patients.view')
        ->name('patients.index');
    Route::get('patients/datatable', [PatientController::class, 'datatable'])
        ->middleware('permission:patients.view')
        ->name('patients.datatable');
    Route::get('patients/visits/datatable', [PatientController::class, 'visitsDatatable'])
        ->middleware('permission:patients.view')
        ->name('patients.visits.datatable');
    Route::post('patients', [PatientController::class, 'store'])
        ->middleware('permission:patients.create')
        ->name('patients.store');
    Route::post('patients/visits', [PatientController::class, 'storeVisit'])
        ->middleware('permission:patients.create')
        ->name('patients.visits.store');
    Route::get('patients/visits/{visit}', [PatientController::class, 'showVisit'])
        ->middleware('permission:patients.view')
        ->name('patients.visits.show');
    Route::get('patients/{patient}', [PatientController::class, 'show'])
        ->middleware('permission:patients.view')
        ->name('patients.show');
    Route::put('patients/{patient}', [PatientController::class, 'update'])
        ->middleware('permission:patients.edit')
        ->name('patients.update');
    Route::delete('patients/{patient}', [PatientController::class, 'destroy'])
        ->middleware('permission:patients.delete')
        ->name('patients.destroy');

    Route::get('purchases', [PurchaseController::class, 'index'])
        ->middleware('permission:purchases.view')
        ->name('purchases.index');
    Route::get('purchases/datatable', [PurchaseController::class, 'datatable'])
        ->middleware('permission:purchases.view')
        ->name('purchases.datatable');
    Route::post('purchases', [PurchaseController::class, 'store'])
        ->middleware('permission:purchases.create')
        ->name('purchases.store');
    Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])
        ->middleware('permission:purchases.view')
        ->name('purchases.show');
    Route::put('purchases/{purchase}', [PurchaseController::class, 'update'])
        ->middleware('permission:purchases.edit')
        ->name('purchases.update');
    Route::post('purchases/{purchase}/receive', [PurchaseController::class, 'receive'])
        ->middleware('permission:purchases.edit')
        ->name('purchases.receive');
    Route::delete('purchases/{purchase}', [PurchaseController::class, 'destroy'])
        ->middleware('permission:purchases.delete')
        ->name('purchases.destroy');

    Route::get('prescriptions', [PrescriptionController::class, 'index'])
        ->middleware('permission:prescriptions.view')
        ->name('prescriptions.index');
    Route::get('prescriptions/datatable', [PrescriptionController::class, 'datatable'])
        ->middleware('permission:prescriptions.view')
        ->name('prescriptions.datatable');
    Route::post('prescriptions', [PrescriptionController::class, 'store'])
        ->middleware('permission:prescriptions.create')
        ->name('prescriptions.store');
    Route::get('prescriptions/{prescription}', [PrescriptionController::class, 'show'])
        ->middleware('permission:prescriptions.view')
        ->name('prescriptions.show');
    Route::put('prescriptions/{prescription}', [PrescriptionController::class, 'update'])
        ->middleware('permission:prescriptions.edit')
        ->name('prescriptions.update');
    Route::post('prescriptions/{prescription}/verify', [PrescriptionController::class, 'verify'])
        ->middleware('permission:prescriptions.approve')
        ->name('prescriptions.verify');
    Route::delete('prescriptions/{prescription}', [PrescriptionController::class, 'destroy'])
        ->middleware('permission:prescriptions.delete')
        ->name('prescriptions.destroy');

    Route::get('sales', [SaleController::class, 'index'])
        ->middleware('permission:sales.view')
        ->name('sales.index');
    Route::get('sales/datatable', [SaleController::class, 'datatable'])
        ->middleware('permission:sales.view')
        ->name('sales.datatable');
    Route::post('sales', [SaleController::class, 'store'])
        ->middleware('permission:sales.create')
        ->name('sales.store');
    Route::get('sales/{sale}', [SaleController::class, 'show'])
        ->middleware('permission:sales.view')
        ->name('sales.show');
    Route::delete('sales/{sale}', [SaleController::class, 'destroy'])
        ->middleware('permission:sales.delete')
        ->name('sales.destroy');

    Route::get('reports', [ReportController::class, 'index'])
        ->middleware('permission:reports.view')
        ->name('reports.index');
    Route::get('reports/summary', [ReportController::class, 'summary'])
        ->middleware('permission:reports.view')
        ->name('reports.summary');
    Route::get('reports/sales/datatable', [ReportController::class, 'salesDatatable'])
        ->middleware('permission:reports.view')
        ->name('reports.sales.datatable');
    Route::get('reports/stocks/low/datatable', [ReportController::class, 'lowStocksDatatable'])
        ->middleware('permission:reports.view')
        ->name('reports.stocks.low.datatable');
    Route::get('reports/stocks/near-expiry/datatable', [ReportController::class, 'nearExpiryDatatable'])
        ->middleware('permission:reports.view')
        ->name('reports.stocks.near-expiry.datatable');
    Route::get('reports/sales/export', [ReportController::class, 'exportSales'])
        ->middleware('permission:reports.export')
        ->name('reports.sales.export');
});
