<?php

use App\Http\Controllers\Master\AnalyticsController;
use App\Http\Controllers\Master\ApprovalController;
use App\Http\Controllers\Master\AttendanceController;
use App\Http\Controllers\Master\AuditTrailController;
use App\Http\Controllers\Master\BranchController;
use App\Http\Controllers\Master\CashController;
use App\Http\Controllers\Master\CreditNoteController;
use App\Http\Controllers\Master\DoctorController;
use App\Http\Controllers\Master\DocumentPlatformController;
use App\Http\Controllers\Master\DocumentRegistryController;
use App\Http\Controllers\Master\DocumentSignatureController;
use App\Http\Controllers\Master\DocumentTemplateController;
use App\Http\Controllers\Master\ExpiredProductController;
use App\Http\Controllers\Master\FinancialRecordController;
use App\Http\Controllers\Master\ImportExportController;
use App\Http\Controllers\Master\LoyaltyPointController;
use App\Http\Controllers\Master\MedicalExaminationController;
use App\Http\Controllers\Master\MedicalRecordController;
use App\Http\Controllers\Master\MedicineController;
use App\Http\Controllers\Master\MedicineSupportController;
use App\Http\Controllers\Master\MembershipController;
use App\Http\Controllers\Master\OpeningStockController;
use App\Http\Controllers\Master\PatientController;
use App\Http\Controllers\Master\PatientQueueController;
use App\Http\Controllers\Master\PatientReceivableController;
use App\Http\Controllers\Master\PharmacistController;
use App\Http\Controllers\Master\PrescriptionController;
use App\Http\Controllers\Master\ProcurementDashboardController;
use App\Http\Controllers\Master\ProcurementLetterController;
use App\Http\Controllers\Master\PromotionController;
use App\Http\Controllers\Master\PurchaseController;
use App\Http\Controllers\Master\PurchaseRequestController;
use App\Http\Controllers\Master\RegulatoryAssignmentController;
use App\Http\Controllers\Master\ReportController;
use App\Http\Controllers\Master\ReturnOrderController;
use App\Http\Controllers\Master\ReturnReasonController;
use App\Http\Controllers\Master\SaleController;
use App\Http\Controllers\Master\ShiftController;
use App\Http\Controllers\Master\StockController;
use App\Http\Controllers\Master\SupplierAccountStatementController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\SupplierDebtController;
use App\Http\Controllers\Master\SupplierInvoiceController;
use App\Http\Controllers\Master\SupplierPaymentController;
use App\Http\Controllers\Master\UserController;
use App\Http\Controllers\Master\WarehouseController;
use App\Http\Controllers\Master\WarehouseTransferController;
use App\Http\Controllers\Printing\PrintController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'user.active', 'session.timeout', 'password.changed', 'branch.access'])->group(function (): void {
    Route::prefix('prints')->name('prints.')->group(function (): void {
        Route::get('config', [PrintController::class, 'config'])->name('config');
        Route::get('status', [PrintController::class, 'status'])->name('status');
        Route::get('{type}/{id}/preview', [PrintController::class, 'preview'])->name('preview');
        Route::get('{type}/{id}/html', [PrintController::class, 'html'])->name('html');
        Route::get('{type}/{id}/pdf', [PrintController::class, 'pdf'])->name('pdf');
        Route::get('{type}/{id}/excel', [PrintController::class, 'excel'])->name('excel');
        Route::post('{type}/{id}/activity', [PrintController::class, 'activity'])->name('activity');
        Route::post('{type}/{id}/network', [PrintController::class, 'network'])->name('network');
        Route::post('{type}/{id}/reprint', [PrintController::class, 'reprint'])->name('reprint');
    });

    Route::get('documents', [DocumentRegistryController::class, 'index'])
        ->middleware('permission:documents.view')
        ->name('documents.index');
    Route::get('documents/dashboard', [DocumentRegistryController::class, 'dashboard'])
        ->middleware('permission:documents.view')
        ->name('documents.dashboard');
    Route::get('documents/datatable', [DocumentRegistryController::class, 'datatable'])
        ->middleware('permission:documents.view')
        ->name('documents.datatable');
    Route::get('documents/print-history/datatable', [DocumentRegistryController::class, 'printHistoryDatatable'])
        ->middleware('permission:documents.view')
        ->name('documents.print-history.datatable');
    Route::get('documents/{documentRegistry}', [DocumentRegistryController::class, 'show'])
        ->middleware('permission:documents.view')
        ->name('documents.show');
    Route::get('documents/{documentRegistry}/download', [DocumentRegistryController::class, 'download'])
        ->middleware('permission:documents.view')
        ->name('documents.download');
    Route::post('documents/{documentRegistry}/archive', [DocumentRegistryController::class, 'archive'])
        ->middleware('permission:documents.delete')
        ->name('documents.archive');

    Route::prefix('regulatory-assignments')
        ->name('regulatory-assignments.')
        ->middleware('permission:regulatory.rules.manage')
        ->group(function (): void {
            Route::get('/', [RegulatoryAssignmentController::class, 'index'])->name('index');
            Route::post('/', [RegulatoryAssignmentController::class, 'store'])->name('store');
            Route::post('{regulatoryAssignment}/review', [RegulatoryAssignmentController::class, 'submitForReview'])
                ->name('review');
            Route::post('{regulatoryAssignment}/activate', [RegulatoryAssignmentController::class, 'activate'])
                ->name('activate');
            Route::post('{regulatoryAssignment}/suspend', [RegulatoryAssignmentController::class, 'suspend'])
                ->name('suspend');
        });

    Route::prefix('document-platform')->name('document-platform.')->group(function (): void {
        Route::get('/', [DocumentPlatformController::class, 'index'])
            ->middleware('permission:regulatory.view')
            ->name('index');
        Route::post('purchase-orders/{purchaseOrder}/prepare', [DocumentPlatformController::class, 'preparePurchaseOrder'])
            ->middleware('permission:regulatory.resolve')
            ->name('purchase-orders.prepare');
        Route::post('purchase-orders/{purchaseOrder}/generate', [DocumentPlatformController::class, 'generatePurchaseOrder'])
            ->middleware('permission:regulatory.generate')
            ->name('purchase-orders.generate');
        Route::post('bulk', [DocumentPlatformController::class, 'bulkGenerate'])
            ->middleware('permission:regulatory.generate')
            ->name('bulk');
        Route::get('bulk/{documentPlatformBatch}/download', [DocumentPlatformController::class, 'bulkDownload'])
            ->middleware('permission:regulatory.download')
            ->name('bulk.download');
        Route::get('{documentPlatformDocument}/preview', [DocumentPlatformController::class, 'preview'])
            ->middleware('permission:regulatory.resolve')
            ->name('preview');
        Route::get('{documentPlatformDocument}/download/{format}', [DocumentPlatformController::class, 'download'])
            ->middleware('permission:regulatory.download')
            ->name('download');
        Route::get('{documentPlatformDocument}/print', [DocumentPlatformController::class, 'print'])
            ->middleware('permission:regulatory.print')
            ->name('print');
        Route::post('{documentPlatformDocument}/review', [DocumentPlatformController::class, 'submitForReview'])
            ->middleware('permission:regulatory.generate')
            ->name('review');
        Route::post('{documentPlatformDocument}/approve', [DocumentPlatformController::class, 'approve'])
            ->middleware('permission:regulatory.issue')
            ->name('approve');
        Route::post('{documentPlatformDocument}/issue', [DocumentPlatformController::class, 'issue'])
            ->middleware('permission:regulatory.issue')
            ->name('issue');
        Route::post('{documentPlatformDocument}/archive', [DocumentPlatformController::class, 'archive'])
            ->middleware('permission:regulatory.archive')
            ->name('archive');
    });

    Route::get('document-templates', [DocumentTemplateController::class, 'index'])
        ->middleware('permission:documents.view')
        ->name('document-templates.index');
    Route::get('document-templates/datatable', [DocumentTemplateController::class, 'datatable'])
        ->middleware('permission:documents.view')
        ->name('document-templates.datatable');
    Route::post('document-templates', [DocumentTemplateController::class, 'store'])
        ->middleware('permission:documents.create')
        ->name('document-templates.store');
    Route::get('document-templates/{documentTemplate}', [DocumentTemplateController::class, 'show'])
        ->middleware('permission:documents.view')
        ->name('document-templates.show');
    Route::put('document-templates/{documentTemplate}', [DocumentTemplateController::class, 'update'])
        ->middleware('permission:documents.edit')
        ->name('document-templates.update');
    Route::get('document-templates/{documentTemplate}/download', [DocumentTemplateController::class, 'download'])
        ->middleware('permission:documents.view')
        ->name('document-templates.download');
    Route::get('document-templates/{documentTemplate}/pdf', [DocumentTemplateController::class, 'pdf'])
        ->middleware('permission:documents.view')
        ->name('document-templates.pdf');

    Route::get('document-signatures', [DocumentSignatureController::class, 'index'])
        ->middleware('permission:documents.view')
        ->name('document-signatures.index');
    Route::get('document-signatures/datatable', [DocumentSignatureController::class, 'datatable'])
        ->middleware('permission:documents.view')
        ->name('document-signatures.datatable');
    Route::post('document-signatures', [DocumentSignatureController::class, 'store'])
        ->middleware('permission:documents.create')
        ->name('document-signatures.store');
    Route::get('document-signatures/{documentSignature}', [DocumentSignatureController::class, 'show'])
        ->middleware('permission:documents.view')
        ->name('document-signatures.show');
    Route::put('document-signatures/{documentSignature}', [DocumentSignatureController::class, 'update'])
        ->middleware('permission:documents.edit')
        ->name('document-signatures.update');
    Route::delete('document-signatures/{documentSignature}', [DocumentSignatureController::class, 'destroy'])
        ->middleware('permission:documents.delete')
        ->name('document-signatures.destroy');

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
    Route::get('suppliers/{supplier}/360', [SupplierAccountStatementController::class, 'supplier360'])
        ->middleware('permission:suppliers.view')
        ->name('suppliers.360');
    Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])
        ->middleware('permission:suppliers.view')
        ->name('suppliers.show');
    Route::put('suppliers/{supplier}', [SupplierController::class, 'update'])
        ->middleware('permission:suppliers.edit')
        ->name('suppliers.update');
    Route::delete('suppliers/{supplier}', [SupplierController::class, 'destroy'])
        ->middleware('permission:suppliers.delete')
        ->name('suppliers.destroy');

    Route::get('procurement-letters', [ProcurementLetterController::class, 'index'])
        ->middleware('permission:procurement-letters.view')
        ->name('procurement-letters.index');
    Route::get('procurement-letters/datatable', [ProcurementLetterController::class, 'datatable'])
        ->middleware('permission:procurement-letters.view')
        ->name('procurement-letters.datatable');
    Route::post('procurement-letters', [ProcurementLetterController::class, 'store'])
        ->middleware('permission:procurement-letters.create')
        ->name('procurement-letters.store');
    Route::get('procurement-letters/{procurementLetter}', [ProcurementLetterController::class, 'show'])
        ->middleware('permission:procurement-letters.view')
        ->name('procurement-letters.show');
    Route::put('procurement-letters/{procurementLetter}', [ProcurementLetterController::class, 'update'])
        ->middleware('permission:procurement-letters.edit')
        ->name('procurement-letters.update');
    Route::delete('procurement-letters/{procurementLetter}', [ProcurementLetterController::class, 'destroy'])
        ->middleware('permission:procurement-letters.delete')
        ->name('procurement-letters.destroy');

    Route::get('return-reasons', [ReturnReasonController::class, 'index'])
        ->middleware('permission:return-reasons.view')
        ->name('return-reasons.index');
    Route::get('return-reasons/datatable', [ReturnReasonController::class, 'datatable'])
        ->middleware('permission:return-reasons.view')
        ->name('return-reasons.datatable');
    Route::post('return-reasons', [ReturnReasonController::class, 'store'])
        ->middleware('permission:return-reasons.create')
        ->name('return-reasons.store');
    Route::get('return-reasons/{returnReason}', [ReturnReasonController::class, 'show'])
        ->middleware('permission:return-reasons.view')
        ->name('return-reasons.show');
    Route::put('return-reasons/{returnReason}', [ReturnReasonController::class, 'update'])
        ->middleware('permission:return-reasons.edit')
        ->name('return-reasons.update');
    Route::delete('return-reasons/{returnReason}', [ReturnReasonController::class, 'destroy'])
        ->middleware('permission:return-reasons.delete')
        ->name('return-reasons.destroy');

    Route::get('supplier-debts', [SupplierDebtController::class, 'index'])
        ->middleware('permission:supplier-debts.view')
        ->name('supplier-debts.index');
    Route::get('supplier-debts/datatable', [SupplierDebtController::class, 'datatable'])
        ->middleware('permission:supplier-debts.view')
        ->name('supplier-debts.datatable');
    Route::get('supplier-debts/payments/datatable', [SupplierDebtController::class, 'paymentsDatatable'])
        ->middleware('permission:supplier-debts.view')
        ->name('supplier-debts.payments.datatable');
    Route::post('supplier-debts', [SupplierDebtController::class, 'store'])
        ->middleware('permission:supplier-debts.create')
        ->name('supplier-debts.store');
    Route::get('supplier-debts/{debt}', [SupplierDebtController::class, 'show'])
        ->middleware('permission:supplier-debts.view')
        ->name('supplier-debts.show');
    Route::put('supplier-debts/{debt}', [SupplierDebtController::class, 'update'])
        ->middleware('permission:supplier-debts.edit')
        ->name('supplier-debts.update');
    Route::delete('supplier-debts/{debt}', [SupplierDebtController::class, 'destroy'])
        ->middleware('permission:supplier-debts.delete')
        ->name('supplier-debts.destroy');
    Route::post('supplier-debts/{debt}/payments', [SupplierDebtController::class, 'pay'])
        ->middleware('permission:supplier-debts.edit')
        ->name('supplier-debts.payments.store');

    Route::get('credit-notes', [CreditNoteController::class, 'index'])
        ->middleware('permission:credit-notes.view')
        ->name('credit-notes.index');
    Route::get('credit-notes/dashboard', [CreditNoteController::class, 'dashboard'])
        ->middleware('permission:credit-notes.view')
        ->name('credit-notes.dashboard');
    Route::get('credit-notes/datatable', [CreditNoteController::class, 'datatable'])
        ->middleware('permission:credit-notes.view')
        ->name('credit-notes.datatable');
    Route::get('credit-notes/ledger/datatable', [CreditNoteController::class, 'ledgerDatatable'])
        ->middleware('permission:credit-notes.view')
        ->name('credit-notes.ledger.datatable');
    Route::get('credit-notes/export/excel', [CreditNoteController::class, 'exportExcel'])
        ->middleware('permission:credit-notes.export')
        ->name('credit-notes.export.excel');
    Route::get('credit-notes/export/pdf', [CreditNoteController::class, 'exportPdf'])
        ->middleware('permission:credit-notes.export')
        ->name('credit-notes.export.pdf');
    Route::get('credit-notes/suppliers/{supplier}/balance', [CreditNoteController::class, 'supplierBalance'])
        ->middleware('permission:credit-notes.view')
        ->name('credit-notes.suppliers.balance');
    Route::post('credit-notes', [CreditNoteController::class, 'store'])
        ->middleware('permission:credit-notes.create')
        ->name('credit-notes.store');
    Route::post('credit-notes/expire', [CreditNoteController::class, 'expire'])
        ->middleware('permission:credit-notes.edit')
        ->name('credit-notes.expire');
    Route::get('credit-notes/{creditNote}', [CreditNoteController::class, 'show'])
        ->middleware('permission:credit-notes.view')
        ->name('credit-notes.show');
    Route::post('credit-notes/{creditNote}/cancel', [CreditNoteController::class, 'cancel'])
        ->middleware('permission:credit-notes.delete')
        ->name('credit-notes.cancel');

    Route::get('products', [MedicineController::class, 'index'])
        ->middleware('permission:medicines.view')
        ->name('products.index');
    Route::get('products/datatable', [MedicineController::class, 'datatable'])
        ->middleware('permission:medicines.view')
        ->name('products.datatable');
    Route::post('products', [MedicineController::class, 'store'])
        ->middleware('permission:medicines.create')
        ->name('products.store');
    Route::post('products/pricing-simulation', [MedicineController::class, 'simulatePricing'])
        ->middleware('permission:medicines.view')
        ->name('products.pricing-simulation');
    Route::get('products/{medicine}/purchase-history', [MedicineController::class, 'purchaseHistory'])
        ->middleware('permission:medicines.view')
        ->name('products.purchase-history');
    Route::get('products/{medicine}', [MedicineController::class, 'show'])
        ->middleware('permission:medicines.view')
        ->name('products.show');
    Route::put('products/{medicine}', [MedicineController::class, 'update'])
        ->middleware('permission:medicines.edit')
        ->name('products.update');
    Route::delete('products/{medicine}', [MedicineController::class, 'destroy'])
        ->middleware('permission:medicines.delete')
        ->name('products.destroy');

    Route::get('medicines', [MedicineController::class, 'index'])
        ->middleware('permission:medicines.view')
        ->name('medicines.index');
    Route::get('medicines/datatable', [MedicineController::class, 'datatable'])
        ->middleware('permission:medicines.view')
        ->name('medicines.datatable');
    Route::post('medicines', [MedicineController::class, 'store'])
        ->middleware('permission:medicines.create')
        ->name('medicines.store');
    Route::post('medicines/pricing-simulation', [MedicineController::class, 'simulatePricing'])
        ->middleware('permission:medicines.view')
        ->name('medicines.pricing-simulation');
    Route::get('medicines/{medicine}/purchase-history', [MedicineController::class, 'purchaseHistory'])
        ->middleware('permission:medicines.view')
        ->name('medicines.purchase-history');
    Route::get('medicines/{medicine}', [MedicineController::class, 'show'])
        ->middleware('permission:medicines.view')
        ->name('medicines.show');
    Route::put('medicines/{medicine}', [MedicineController::class, 'update'])
        ->middleware('permission:medicines.edit')
        ->name('medicines.update');
    Route::delete('medicines/{medicine}', [MedicineController::class, 'destroy'])
        ->middleware('permission:medicines.delete')
        ->name('medicines.destroy');

    Route::get('product-supports/{type}/datatable', [MedicineSupportController::class, 'datatable'])
        ->middleware('permission:medicines.view')
        ->name('product-supports.datatable');
    Route::get('product-supports/{type}/options', [MedicineSupportController::class, 'options'])
        ->middleware('permission:medicines.view')
        ->name('product-supports.options');
    Route::post('product-supports/{type}', [MedicineSupportController::class, 'store'])
        ->middleware('permission:medicines.create')
        ->name('product-supports.store');
    Route::get('product-supports/{type}/{id}', [MedicineSupportController::class, 'show'])
        ->middleware('permission:medicines.view')
        ->name('product-supports.show');
    Route::put('product-supports/{type}/{id}', [MedicineSupportController::class, 'update'])
        ->middleware('permission:medicines.edit')
        ->name('product-supports.update');
    Route::delete('product-supports/{type}/{id}', [MedicineSupportController::class, 'destroy'])
        ->middleware('permission:medicines.delete')
        ->name('product-supports.destroy');

    Route::get('medicine-supports/{type}/datatable', [MedicineSupportController::class, 'datatable'])
        ->middleware('permission:medicines.view')
        ->name('medicine-supports.datatable');
    Route::get('medicine-supports/{type}/options', [MedicineSupportController::class, 'options'])
        ->middleware('permission:medicines.view')
        ->name('medicine-supports.options');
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

    Route::get('financial-records', [FinancialRecordController::class, 'index'])
        ->middleware('permission:financial-records.view')
        ->name('financial-records.index');
    Route::get('financial-records/datatable', [FinancialRecordController::class, 'datatable'])
        ->middleware('permission:financial-records.view')
        ->name('financial-records.datatable');
    Route::post('financial-records/operational-expenses', [FinancialRecordController::class, 'storeOperationalExpense'])
        ->middleware('permission:financial-records.create')
        ->name('financial-records.operational-expenses.store');

    Route::get('approvals', [ApprovalController::class, 'index'])
        ->middleware('permission:stocks.approve|sales.approve|returns.approve|purchase-requests.approve')
        ->name('approvals.index');
    Route::get('approvals/datatable', [ApprovalController::class, 'datatable'])
        ->middleware('permission:stocks.approve|sales.approve|returns.approve|purchase-requests.approve')
        ->name('approvals.datatable');
    Route::get('approvals/{approvalRequest}', [ApprovalController::class, 'show'])
        ->middleware('permission:stocks.approve|sales.approve|returns.approve|purchase-requests.approve')
        ->name('approvals.show');
    Route::post('approvals/{approvalRequest}/approve', [ApprovalController::class, 'approve'])
        ->middleware('permission:stocks.approve|sales.approve|returns.approve|purchase-requests.approve')
        ->name('approvals.approve');
    Route::post('approvals/{approvalRequest}/reject', [ApprovalController::class, 'reject'])
        ->middleware('permission:stocks.approve|sales.approve|returns.approve|purchase-requests.approve')
        ->name('approvals.reject');

    Route::get('stocks', [StockController::class, 'index'])
        ->middleware('permission:stocks.view')
        ->name('stocks.index');
    Route::get('stocks/datatable', [StockController::class, 'datatable'])
        ->middleware('permission:stocks.view')
        ->name('stocks.datatable');
    Route::get('stocks/movements/datatable', [StockController::class, 'movementsDatatable'])
        ->middleware('permission:stocks.view')
        ->name('stocks.movements.datatable');
    Route::get('expired-products', [ExpiredProductController::class, 'index'])
        ->middleware('permission:stocks.view')
        ->name('expired-products.index');
    Route::get('expired-products/summary', [ExpiredProductController::class, 'summary'])
        ->middleware('permission:stocks.view')
        ->name('expired-products.summary');
    Route::get('expired-products/datatable', [ExpiredProductController::class, 'datatable'])
        ->middleware('permission:stocks.view')
        ->name('expired-products.datatable');
    Route::get('opening-stocks', [OpeningStockController::class, 'index'])
        ->middleware('permission:stocks.view')
        ->name('opening-stocks.index');
    Route::get('opening-stocks/datatable', [OpeningStockController::class, 'datatable'])
        ->middleware('permission:stocks.view')
        ->name('opening-stocks.datatable');
    Route::post('opening-stocks', [OpeningStockController::class, 'store'])
        ->middleware('permission:stocks.edit')
        ->name('opening-stocks.store');
    Route::post('stocks/adjustments', [StockController::class, 'storeAdjustment'])
        ->middleware('permission:stocks.edit')
        ->name('stocks.adjustments.store');
    Route::post('stocks/adjustments/{approvalRequest}/approve', [StockController::class, 'approveAdjustment'])
        ->middleware('permission:stocks.approve')
        ->name('stocks.adjustments.approve');
    Route::post('stocks/opnames', [StockController::class, 'storeOpname'])
        ->middleware('permission:stocks.edit')
        ->name('stocks.opnames.store');
    Route::get('stocks/{stock}', [StockController::class, 'show'])
        ->middleware('permission:stocks.view')
        ->name('stocks.show');

    Route::get('warehouses', [WarehouseController::class, 'index'])
        ->middleware('permission:warehouses.view')
        ->name('warehouses.index');
    Route::get('warehouses/datatable', [WarehouseController::class, 'datatable'])
        ->middleware('permission:warehouses.view')
        ->name('warehouses.datatable');
    Route::get('warehouses/mappings/datatable', [WarehouseController::class, 'mappingsDatatable'])
        ->middleware('permission:warehouses.view')
        ->name('warehouses.mappings.datatable');
    Route::post('warehouses/mappings', [WarehouseController::class, 'storeMapping'])
        ->middleware('permission:warehouses.create')
        ->name('warehouses.mappings.store');
    Route::get('warehouses/mappings/{mapping}', [WarehouseController::class, 'showMapping'])
        ->middleware('permission:warehouses.view')
        ->name('warehouses.mappings.show');
    Route::put('warehouses/mappings/{mapping}', [WarehouseController::class, 'updateMapping'])
        ->middleware('permission:warehouses.edit')
        ->name('warehouses.mappings.update');
    Route::delete('warehouses/mappings/{mapping}', [WarehouseController::class, 'destroyMapping'])
        ->middleware('permission:warehouses.delete')
        ->name('warehouses.mappings.destroy');
    Route::post('warehouses', [WarehouseController::class, 'store'])
        ->middleware('permission:warehouses.create')
        ->name('warehouses.store');
    Route::get('warehouses/{warehouse}', [WarehouseController::class, 'show'])
        ->middleware('permission:warehouses.view')
        ->name('warehouses.show');
    Route::put('warehouses/{warehouse}', [WarehouseController::class, 'update'])
        ->middleware('permission:warehouses.edit')
        ->name('warehouses.update');
    Route::delete('warehouses/{warehouse}', [WarehouseController::class, 'destroy'])
        ->middleware('permission:warehouses.delete')
        ->name('warehouses.destroy');

    Route::get('warehouse-transfers', [WarehouseTransferController::class, 'index'])
        ->middleware('permission:warehouse-transfers.view')
        ->name('warehouse-transfers.index');
    Route::get('warehouse-transfers/datatable', [WarehouseTransferController::class, 'datatable'])
        ->middleware('permission:warehouse-transfers.view')
        ->name('warehouse-transfers.datatable');
    Route::post('warehouse-transfers', [WarehouseTransferController::class, 'store'])
        ->middleware('permission:warehouse-transfers.create')
        ->name('warehouse-transfers.store');
    Route::get('warehouse-transfers/{transfer}', [WarehouseTransferController::class, 'show'])
        ->middleware('permission:warehouse-transfers.view')
        ->name('warehouse-transfers.show');
    Route::post('warehouse-transfers/{transfer}/approve', [WarehouseTransferController::class, 'approve'])
        ->middleware('permission:warehouse-transfers.approve')
        ->name('warehouse-transfers.approve');
    Route::post('warehouse-transfers/{transfer}/reject', [WarehouseTransferController::class, 'reject'])
        ->middleware('permission:warehouse-transfers.approve')
        ->name('warehouse-transfers.reject');
    Route::post('warehouse-transfers/{transfer}/ship', [WarehouseTransferController::class, 'ship'])
        ->middleware('permission:warehouse-transfers.edit')
        ->name('warehouse-transfers.ship');
    Route::post('warehouse-transfers/{transfer}/receive', [WarehouseTransferController::class, 'receive'])
        ->middleware('permission:warehouse-transfers.edit')
        ->name('warehouse-transfers.receive');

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

    Route::get('memberships', [MembershipController::class, 'index'])
        ->middleware('permission:memberships.view')
        ->name('memberships.index');
    Route::get('memberships/levels/datatable', [MembershipController::class, 'levelsDatatable'])
        ->middleware('permission:memberships.view')
        ->name('memberships.levels.datatable');
    Route::post('memberships/levels', [MembershipController::class, 'storeLevel'])
        ->middleware('permission:memberships.create')
        ->name('memberships.levels.store');
    Route::get('memberships/levels/{level}', [MembershipController::class, 'showLevel'])
        ->middleware('permission:memberships.view')
        ->name('memberships.levels.show');
    Route::put('memberships/levels/{level}', [MembershipController::class, 'updateLevel'])
        ->middleware('permission:memberships.edit')
        ->name('memberships.levels.update');
    Route::delete('memberships/levels/{level}', [MembershipController::class, 'destroyLevel'])
        ->middleware('permission:memberships.delete')
        ->name('memberships.levels.destroy');
    Route::get('memberships/datatable', [MembershipController::class, 'datatable'])
        ->middleware('permission:memberships.view')
        ->name('memberships.datatable');
    Route::get('memberships/histories/datatable', [MembershipController::class, 'historiesDatatable'])
        ->middleware('permission:memberships.view')
        ->name('memberships.histories.datatable');
    Route::post('memberships', [MembershipController::class, 'store'])
        ->middleware('permission:memberships.create')
        ->name('memberships.store');
    Route::get('memberships/{membership}', [MembershipController::class, 'show'])
        ->middleware('permission:memberships.view')
        ->name('memberships.show');
    Route::put('memberships/{membership}', [MembershipController::class, 'update'])
        ->middleware('permission:memberships.edit')
        ->name('memberships.update');
    Route::delete('memberships/{membership}', [MembershipController::class, 'destroy'])
        ->middleware('permission:memberships.delete')
        ->name('memberships.destroy');

    Route::get('loyalty-points', [LoyaltyPointController::class, 'index'])
        ->middleware('permission:loyalty-points.view')
        ->name('loyalty-points.index');
    Route::get('loyalty-points/datatable', [LoyaltyPointController::class, 'datatable'])
        ->middleware('permission:loyalty-points.view')
        ->name('loyalty-points.datatable');
    Route::post('loyalty-points', [LoyaltyPointController::class, 'store'])
        ->middleware('permission:loyalty-points.create')
        ->name('loyalty-points.store');
    Route::post('loyalty-points/expire', [LoyaltyPointController::class, 'expire'])
        ->middleware('permission:loyalty-points.create')
        ->name('loyalty-points.expire');

    Route::get('promotions', [PromotionController::class, 'index'])
        ->middleware('permission:promotions.view')
        ->name('promotions.index');
    Route::get('promotions/datatable', [PromotionController::class, 'datatable'])
        ->middleware('permission:promotions.view')
        ->name('promotions.datatable');
    Route::post('promotions', [PromotionController::class, 'store'])
        ->middleware('permission:promotions.create')
        ->name('promotions.store');
    Route::get('promotions/{promotion}', [PromotionController::class, 'show'])
        ->middleware('permission:promotions.view')
        ->name('promotions.show');
    Route::put('promotions/{promotion}', [PromotionController::class, 'update'])
        ->middleware('permission:promotions.edit')
        ->name('promotions.update');
    Route::delete('promotions/{promotion}', [PromotionController::class, 'destroy'])
        ->middleware('permission:promotions.delete')
        ->name('promotions.destroy');

    Route::get('queues', [PatientQueueController::class, 'index'])
        ->middleware('permission:queues.view')
        ->name('queues.index');
    Route::get('queues/summary', [PatientQueueController::class, 'summary'])
        ->middleware('permission:queues.view')
        ->name('queues.summary');
    Route::get('queues/datatable', [PatientQueueController::class, 'datatable'])
        ->middleware('permission:queues.view')
        ->name('queues.datatable');
    Route::post('queues', [PatientQueueController::class, 'store'])
        ->middleware('permission:queues.create')
        ->name('queues.store');
    Route::get('queues/{queue}', [PatientQueueController::class, 'show'])
        ->middleware('permission:queues.view')
        ->name('queues.show');
    Route::post('queues/{queue}/call', [PatientQueueController::class, 'call'])
        ->middleware('permission:queues.edit')
        ->name('queues.call');
    Route::post('queues/{queue}/recall', [PatientQueueController::class, 'recall'])
        ->middleware('permission:queues.edit')
        ->name('queues.recall');
    Route::post('queues/{queue}/serve', [PatientQueueController::class, 'serve'])
        ->middleware('permission:queues.edit')
        ->name('queues.serve');
    Route::post('queues/{queue}/skip', [PatientQueueController::class, 'skip'])
        ->middleware('permission:queues.edit')
        ->name('queues.skip');
    Route::post('queues/{queue}/finish', [PatientQueueController::class, 'finish'])
        ->middleware('permission:queues.edit')
        ->name('queues.finish');
    Route::delete('queues/{queue}', [PatientQueueController::class, 'destroy'])
        ->middleware('permission:queues.delete')
        ->name('queues.destroy');

    Route::get('examinations', [MedicalExaminationController::class, 'index'])
        ->middleware('permission:examinations.view')
        ->name('examinations.index');
    Route::get('examinations/datatable', [MedicalExaminationController::class, 'datatable'])
        ->middleware('permission:examinations.view')
        ->name('examinations.datatable');
    Route::post('examinations', [MedicalExaminationController::class, 'store'])
        ->middleware('permission:examinations.create')
        ->name('examinations.store');
    Route::get('examinations/{examination}', [MedicalExaminationController::class, 'show'])
        ->middleware('permission:examinations.view')
        ->name('examinations.show');
    Route::put('examinations/{examination}', [MedicalExaminationController::class, 'update'])
        ->middleware('permission:examinations.edit')
        ->name('examinations.update');
    Route::post('examinations/{examination}/complete', [MedicalExaminationController::class, 'complete'])
        ->middleware('permission:examinations.edit')
        ->name('examinations.complete');
    Route::delete('examinations/{examination}', [MedicalExaminationController::class, 'destroy'])
        ->middleware('permission:examinations.delete')
        ->name('examinations.destroy');
    Route::post('examinations/{examination}/prescriptions', [PrescriptionController::class, 'generateFromExamination'])
        ->middleware('permission:prescriptions.create')
        ->name('examinations.prescriptions.store');

    Route::get('medical-records', [MedicalRecordController::class, 'index'])
        ->middleware('permission:medical-records.view')
        ->name('medical-records.index');
    Route::get('medical-records/patients/{patient}/summary', [MedicalRecordController::class, 'summary'])
        ->middleware('permission:medical-records.view')
        ->name('medical-records.summary');
    Route::get('medical-records/timeline', [MedicalRecordController::class, 'timeline'])
        ->middleware('permission:medical-records.view')
        ->name('medical-records.timeline');
    Route::get('medical-records/attachments/datatable', [MedicalRecordController::class, 'attachmentsDatatable'])
        ->middleware('permission:medical-records.view')
        ->name('medical-records.attachments.datatable');
    Route::get('medical-records/audits/datatable', [MedicalRecordController::class, 'auditsDatatable'])
        ->middleware('permission:medical-records.view')
        ->name('medical-records.audits.datatable');
    Route::post('medical-records/attachments', [MedicalRecordController::class, 'store'])
        ->middleware('permission:medical-records.create')
        ->name('medical-records.attachments.store');
    Route::get('medical-records/attachments/{attachment}', [MedicalRecordController::class, 'show'])
        ->middleware('permission:medical-records.view')
        ->name('medical-records.attachments.show');
    Route::put('medical-records/attachments/{attachment}', [MedicalRecordController::class, 'update'])
        ->middleware('permission:medical-records.edit')
        ->name('medical-records.attachments.update');
    Route::post('medical-records/attachments/{attachment}/archive', [MedicalRecordController::class, 'archive'])
        ->middleware('permission:medical-records.edit')
        ->name('medical-records.attachments.archive');
    Route::get('medical-records/attachments/{attachment}/download', [MedicalRecordController::class, 'download'])
        ->middleware('permission:medical-records.view')
        ->name('medical-records.attachments.download');

    Route::get('purchase-requests', [PurchaseRequestController::class, 'index'])
        ->middleware('permission:purchase-requests.view')
        ->name('purchase-requests.index');
    Route::get('purchase-requests/datatable', [PurchaseRequestController::class, 'datatable'])
        ->middleware('permission:purchase-requests.view')
        ->name('purchase-requests.datatable');
    Route::get('purchase-requests/products/{medicine}/insight', [PurchaseRequestController::class, 'productInsight'])
        ->middleware('permission:purchase-requests.view')
        ->name('purchase-requests.products.insight');
    Route::get('purchase-requests/export/{format}', [PurchaseRequestController::class, 'export'])
        ->middleware('permission:purchase-requests.export')
        ->name('purchase-requests.export');
    Route::post('purchase-requests', [PurchaseRequestController::class, 'store'])
        ->middleware('permission:purchase-requests.create')
        ->name('purchase-requests.store');
    Route::get('purchase-requests/{purchaseRequest}/preview', [PurchaseRequestController::class, 'preview'])
        ->middleware('permission:purchase-requests.view')
        ->name('purchase-requests.preview');
    Route::get('purchase-requests/{purchaseRequest}/print', [PurchaseRequestController::class, 'print'])
        ->middleware('permission:purchase-requests.export')
        ->name('purchase-requests.print');
    Route::get('purchase-requests/{purchaseRequest}/export/{format}', [PurchaseRequestController::class, 'exportDetail'])
        ->middleware('permission:purchase-requests.export')
        ->name('purchase-requests.export.detail');
    Route::get('purchase-requests/{purchaseRequest}/attachments/{attachment}/download', [PurchaseRequestController::class, 'downloadAttachment'])
        ->middleware('permission:purchase-requests.view')
        ->name('purchase-requests.attachments.download');
    Route::get('purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'show'])
        ->middleware('permission:purchase-requests.view')
        ->name('purchase-requests.show');
    Route::put('purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'update'])
        ->middleware('permission:purchase-requests.edit')
        ->name('purchase-requests.update');
    Route::post('purchase-requests/{purchaseRequest}/submit', [PurchaseRequestController::class, 'submit'])
        ->middleware('permission:purchase-requests.edit')
        ->name('purchase-requests.submit');
    Route::post('purchase-requests/{purchaseRequest}/approve', [PurchaseRequestController::class, 'approve'])
        ->middleware('permission:purchase-requests.approve')
        ->name('purchase-requests.approve');
    Route::post('purchase-requests/{purchaseRequest}/reject', [PurchaseRequestController::class, 'reject'])
        ->middleware('permission:purchase-requests.approve')
        ->name('purchase-requests.reject');
    Route::post('purchase-requests/{purchaseRequest}/cancel', [PurchaseRequestController::class, 'cancel'])
        ->middleware('permission:purchase-requests.edit')
        ->name('purchase-requests.cancel');
    Route::delete('purchase-requests/{purchaseRequest}', [PurchaseRequestController::class, 'destroy'])
        ->middleware('permission:purchase-requests.delete')
        ->name('purchase-requests.destroy');

    Route::get('supplier-invoices', [SupplierInvoiceController::class, 'index'])
        ->middleware('permission:supplier-invoices.view')
        ->name('supplier-invoices.index');
    Route::get('supplier-invoices/datatable', [SupplierInvoiceController::class, 'datatable'])
        ->middleware('permission:supplier-invoices.view')
        ->name('supplier-invoices.datatable');
    Route::get('supplier-invoices/lookup', [SupplierInvoiceController::class, 'lookup'])
        ->middleware('permission:supplier-invoices.view')
        ->name('supplier-invoices.lookup');
    Route::get('supplier-invoices/goods-receipts/{goodsReceipt}/context', [SupplierInvoiceController::class, 'goodsReceiptContext'])
        ->middleware('permission:supplier-invoices.view')
        ->name('supplier-invoices.goods-receipts.context');
    Route::get('supplier-invoices/export/{format}', [SupplierInvoiceController::class, 'export'])
        ->middleware('permission:supplier-invoices.export')
        ->name('supplier-invoices.export');
    Route::post('supplier-invoices', [SupplierInvoiceController::class, 'store'])
        ->middleware('permission:supplier-invoices.create')
        ->name('supplier-invoices.store');
    Route::get('supplier-invoices/{supplierInvoice}/preview', [SupplierInvoiceController::class, 'preview'])
        ->middleware('permission:supplier-invoices.view')
        ->name('supplier-invoices.preview');
    Route::get('supplier-invoices/{supplierInvoice}/print', [SupplierInvoiceController::class, 'print'])
        ->middleware('permission:supplier-invoices.export')
        ->name('supplier-invoices.print');
    Route::get('supplier-invoices/{supplierInvoice}/export/{format}', [SupplierInvoiceController::class, 'exportDetail'])
        ->middleware('permission:supplier-invoices.export')
        ->name('supplier-invoices.export.detail');
    Route::get('supplier-invoices/{supplierInvoice}/attachments/{attachment}/preview', [SupplierInvoiceController::class, 'previewAttachment'])
        ->middleware('permission:supplier-invoices.view')
        ->name('supplier-invoices.attachments.preview');
    Route::get('supplier-invoices/{supplierInvoice}/attachments/{attachment}/download', [SupplierInvoiceController::class, 'downloadAttachment'])
        ->middleware('permission:supplier-invoices.view')
        ->name('supplier-invoices.attachments.download');
    Route::get('supplier-invoices/{supplierInvoice}', [SupplierInvoiceController::class, 'show'])
        ->middleware('permission:supplier-invoices.view')
        ->name('supplier-invoices.show');
    Route::put('supplier-invoices/{supplierInvoice}', [SupplierInvoiceController::class, 'update'])
        ->middleware('permission:supplier-invoices.edit')
        ->name('supplier-invoices.update');
    Route::post('supplier-invoices/{supplierInvoice}/register', [SupplierInvoiceController::class, 'register'])
        ->middleware('permission:supplier-invoices.edit')
        ->name('supplier-invoices.register');
    Route::post('supplier-invoices/{supplierInvoice}/verify', [SupplierInvoiceController::class, 'verify'])
        ->middleware('permission:supplier-invoices.approve')
        ->name('supplier-invoices.verify');
    Route::post('supplier-invoices/{supplierInvoice}/awaiting-payment', [SupplierInvoiceController::class, 'awaitingPayment'])
        ->middleware('permission:supplier-invoices.approve')
        ->name('supplier-invoices.awaiting-payment');
    Route::post('supplier-invoices/{supplierInvoice}/cancel', [SupplierInvoiceController::class, 'cancel'])
        ->middleware('permission:supplier-invoices.delete')
        ->name('supplier-invoices.cancel');

    Route::get('supplier-payments', [SupplierPaymentController::class, 'index'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.index');
    Route::get('supplier-payments/datatable', [SupplierPaymentController::class, 'datatable'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.datatable');
    Route::get('supplier-payments/invoices/{supplierInvoice}/context', [SupplierPaymentController::class, 'invoiceContext'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.invoices.context');
    Route::get('supplier-payments/invoices/{supplierInvoice}/summary', [SupplierPaymentController::class, 'invoiceSummary'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.invoices.summary');
    Route::get('supplier-payments/suppliers/{supplier}/summary', [SupplierPaymentController::class, 'supplierSummary'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.suppliers.summary');
    Route::get('supplier-payments/purchases/{purchase}/summary', [SupplierPaymentController::class, 'purchaseSummary'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.purchases.summary');
    Route::get('supplier-payments/export/{format}', [SupplierPaymentController::class, 'export'])
        ->middleware('permission:supplier-payments.export')
        ->name('supplier-payments.export');
    Route::post('supplier-payments', [SupplierPaymentController::class, 'store'])
        ->middleware('permission:supplier-payments.create')
        ->name('supplier-payments.store');
    Route::get('supplier-payments/{supplierPayment}/preview', [SupplierPaymentController::class, 'preview'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.preview');
    Route::get('supplier-payments/{supplierPayment}/print', [SupplierPaymentController::class, 'print'])
        ->middleware('permission:supplier-payments.export')
        ->name('supplier-payments.print');
    Route::get('supplier-payments/{supplierPayment}/export/{format}', [SupplierPaymentController::class, 'exportDetail'])
        ->middleware('permission:supplier-payments.export')
        ->name('supplier-payments.export.detail');
    Route::get('supplier-payments/{supplierPayment}/attachments/{attachment}/preview', [SupplierPaymentController::class, 'previewAttachment'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.attachments.preview');
    Route::get('supplier-payments/{supplierPayment}/attachments/{attachment}/download', [SupplierPaymentController::class, 'downloadAttachment'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.attachments.download');
    Route::delete('supplier-payments/{supplierPayment}/attachments/{attachment}', [SupplierPaymentController::class, 'destroyAttachment'])
        ->middleware('permission:supplier-payments.edit')
        ->name('supplier-payments.attachments.destroy');
    Route::get('supplier-payments/{supplierPayment}', [SupplierPaymentController::class, 'show'])
        ->middleware('permission:supplier-payments.view')
        ->name('supplier-payments.show');
    Route::put('supplier-payments/{supplierPayment}', [SupplierPaymentController::class, 'update'])
        ->middleware('permission:supplier-payments.edit')
        ->name('supplier-payments.update');
    Route::post('supplier-payments/{supplierPayment}/verify', [SupplierPaymentController::class, 'verify'])
        ->middleware('permission:supplier-payments.approve')
        ->name('supplier-payments.verify');
    Route::post('supplier-payments/{supplierPayment}/settle', [SupplierPaymentController::class, 'settle'])
        ->middleware('permission:supplier-payments.approve')
        ->name('supplier-payments.settle');
    Route::post('supplier-payments/{supplierPayment}/cancel', [SupplierPaymentController::class, 'cancel'])
        ->middleware('permission:supplier-payments.delete')
        ->name('supplier-payments.cancel');

    Route::get('procurement-dashboard', [ProcurementDashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')
        ->name('procurement-dashboard.index');
    Route::get('procurement-dashboard/summary', [ProcurementDashboardController::class, 'summary'])
        ->middleware('permission:dashboard.view')
        ->name('procurement-dashboard.summary');
    Route::get('procurement-dashboard/export/{format}', [ProcurementDashboardController::class, 'export'])
        ->middleware('permission:reports.export')
        ->name('procurement-dashboard.export');
    Route::get('procurement-dashboard/preview', [ProcurementDashboardController::class, 'preview'])
        ->middleware('permission:dashboard.view')
        ->name('procurement-dashboard.preview');
    Route::get('procurement-dashboard/print', [ProcurementDashboardController::class, 'print'])
        ->middleware('permission:reports.export')
        ->name('procurement-dashboard.print');

    Route::get('purchases', [PurchaseController::class, 'index'])
        ->middleware('permission:purchases.view')
        ->name('purchases.index');
    Route::get('purchases/datatable', [PurchaseController::class, 'datatable'])
        ->middleware('permission:purchases.view')
        ->name('purchases.datatable');
    Route::get('purchases/products/{medicine}/supplier-comparison', [PurchaseController::class, 'supplierComparison'])
        ->middleware('permission:purchases.view')
        ->name('purchases.products.supplier-comparison');
    Route::get('purchases/products/{medicine}/price-history', [PurchaseController::class, 'priceHistory'])
        ->middleware('permission:purchases.view')
        ->name('purchases.products.price-history');
    Route::post('purchases/tax-preview', [PurchaseController::class, 'taxPreview'])
        ->middleware('permission:purchases.view')
        ->name('purchases.tax-preview');
    Route::post('purchases', [PurchaseController::class, 'store'])
        ->middleware('permission:purchases.create')
        ->name('purchases.store');
    Route::post('purchases/{purchase}/submit', [PurchaseController::class, 'submit'])
        ->middleware('permission:purchases.edit')
        ->name('purchases.submit');
    Route::post('purchases/{purchase}/approve', [PurchaseController::class, 'approve'])
        ->middleware('permission:purchases.approve')
        ->name('purchases.approve');
    Route::post('purchases/{purchase}/order', [PurchaseController::class, 'markOrdered'])
        ->middleware('permission:purchases.edit')
        ->name('purchases.order');
    Route::post('purchases/{purchase}/close', [PurchaseController::class, 'close'])
        ->middleware('permission:purchases.edit')
        ->name('purchases.close');
    Route::post('purchases/{purchase}/reconciliation/verify', [PurchaseController::class, 'verifyReconciliation'])
        ->middleware('permission:purchases.view')
        ->name('purchases.reconciliation.verify');
    Route::post('purchases/{purchase}/supplier-return-shortcut', [PurchaseController::class, 'supplierReturnShortcut'])
        ->middleware('permission:returns.create')
        ->name('purchases.supplier-return-shortcut');
    Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])
        ->middleware('permission:purchases.view')
        ->name('purchases.show');
    Route::get('purchases/{purchase}/receipts/{receipt}/attachments/{attachment}', [PurchaseController::class, 'downloadReceiptAttachment'])
        ->whereNumber('attachment')
        ->middleware('permission:purchases.view')
        ->name('purchases.receipts.attachments.download');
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
    Route::get('prescriptions/{prescription}/sale-draft', [PrescriptionController::class, 'saleDraft'])
        ->middleware('permission:sales.create')
        ->name('prescriptions.sale-draft');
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
    Route::post('sales/tax-preview', [SaleController::class, 'taxPreview'])
        ->middleware('permission:sales.view')
        ->name('sales.tax-preview');
    Route::post('sales', [SaleController::class, 'store'])
        ->middleware('permission:sales.create')
        ->name('sales.store');
    Route::post('sales/approvals/{approvalRequest}/approve', [SaleController::class, 'approvePendingSale'])
        ->middleware('permission:stocks.approve|sales.approve')
        ->name('sales.approvals.approve');
    Route::get('sales/{sale}', [SaleController::class, 'show'])
        ->middleware('permission:sales.view')
        ->name('sales.show');
    Route::delete('sales/{sale}', [SaleController::class, 'destroy'])
        ->middleware('permission:sales.delete')
        ->name('sales.destroy');

    Route::get('patient-receivables', [PatientReceivableController::class, 'index'])
        ->middleware('permission:patient-receivables.view')
        ->name('patient-receivables.index');
    Route::get('patient-receivables/datatable', [PatientReceivableController::class, 'datatable'])
        ->middleware('permission:patient-receivables.view')
        ->name('patient-receivables.datatable');
    Route::get('patient-receivables/payments/datatable', [PatientReceivableController::class, 'paymentsDatatable'])
        ->middleware('permission:patient-receivables.view')
        ->name('patient-receivables.payments.datatable');
    Route::post('patient-receivables', [PatientReceivableController::class, 'store'])
        ->middleware('permission:patient-receivables.create')
        ->name('patient-receivables.store');
    Route::get('patient-receivables/{receivable}', [PatientReceivableController::class, 'show'])
        ->middleware('permission:patient-receivables.view')
        ->name('patient-receivables.show');
    Route::put('patient-receivables/{receivable}', [PatientReceivableController::class, 'update'])
        ->middleware('permission:patient-receivables.edit')
        ->name('patient-receivables.update');
    Route::delete('patient-receivables/{receivable}', [PatientReceivableController::class, 'destroy'])
        ->middleware('permission:patient-receivables.delete')
        ->name('patient-receivables.destroy');
    Route::post('patient-receivables/{receivable}/payments', [PatientReceivableController::class, 'pay'])
        ->middleware('permission:patient-receivables.edit')
        ->name('patient-receivables.payments.store');

    Route::get('analytics', [AnalyticsController::class, 'index'])
        ->middleware('permission:analytics.view')
        ->name('analytics.index');
    Route::get('analytics/summary', [AnalyticsController::class, 'summary'])
        ->middleware('permission:analytics.view')
        ->name('analytics.summary');

    Route::get('supplier-account-statements', [SupplierAccountStatementController::class, 'index'])
        ->middleware('permission:reports.view')
        ->name('supplier-account-statements.index');
    Route::get('supplier-account-statements/summary', [SupplierAccountStatementController::class, 'summary'])
        ->middleware('permission:reports.view')
        ->name('supplier-account-statements.summary');
    Route::get('supplier-account-statements/preview', [SupplierAccountStatementController::class, 'preview'])
        ->middleware('permission:reports.view')
        ->name('supplier-account-statements.preview');
    Route::get('supplier-account-statements/print', [SupplierAccountStatementController::class, 'print'])
        ->middleware('permission:reports.view')
        ->name('supplier-account-statements.print');
    Route::get('supplier-account-statements/export/excel', [SupplierAccountStatementController::class, 'exportExcel'])
        ->middleware('permission:reports.export')
        ->name('supplier-account-statements.export.excel');
    Route::get('supplier-account-statements/export/pdf', [SupplierAccountStatementController::class, 'exportPdf'])
        ->middleware('permission:reports.export')
        ->name('supplier-account-statements.export.pdf');

    Route::get('reports', [ReportController::class, 'index'])
        ->middleware('permission:reports.view')
        ->name('reports.index');
    Route::get('reports/summary', [ReportController::class, 'summary'])
        ->middleware('permission:reports.view')
        ->name('reports.summary');
    Route::get('reports/customer-returns/summary', [ReportController::class, 'customerReturnSummary'])
        ->middleware('permission:reports.view')
        ->name('reports.customer-returns.summary');
    Route::get('reports/registry/datatable', [ReportController::class, 'registryDatatable'])
        ->middleware('permission:reports.view')
        ->name('reports.registry.datatable');
    Route::get('reports/sales/datatable', [ReportController::class, 'salesDatatable'])
        ->middleware('permission:reports.view')
        ->name('reports.sales.datatable');
    Route::get('reports/customer-returns/datatable', [ReportController::class, 'customerReturnsDatatable'])
        ->middleware('permission:reports.view')
        ->name('reports.customer-returns.datatable');
    Route::get('reports/stocks/low/datatable', [ReportController::class, 'lowStocksDatatable'])
        ->middleware('permission:reports.view')
        ->name('reports.stocks.low.datatable');
    Route::get('reports/stocks/near-expiry/datatable', [ReportController::class, 'nearExpiryDatatable'])
        ->middleware('permission:reports.view')
        ->name('reports.stocks.near-expiry.datatable');
    Route::get('reports/sales/export', [ReportController::class, 'exportSales'])
        ->middleware('permission:reports.export')
        ->name('reports.sales.export');
    Route::get('reports/customer-returns/export', [ReportController::class, 'exportCustomerReturns'])
        ->middleware('permission:reports.export')
        ->name('reports.customer-returns.export');
    Route::get('reports/customer-returns/export/{format}', [ReportController::class, 'exportCustomerReturnsFormat'])
        ->middleware('permission:reports.export')
        ->name('reports.customer-returns.export.format');

    Route::get('attendance', [AttendanceController::class, 'index'])
        ->middleware('permission:attendance.view')
        ->name('attendance.index');
    Route::get('attendance/records/datatable', [AttendanceController::class, 'recordsDatatable'])
        ->middleware('permission:attendance.view')
        ->name('attendance.records.datatable');
    Route::get('attendance/requests/datatable', [AttendanceController::class, 'requestsDatatable'])
        ->middleware('permission:attendance.view')
        ->name('attendance.requests.datatable');
    Route::post('attendance/check-in', [AttendanceController::class, 'checkIn'])
        ->middleware('permission:attendance.create')
        ->name('attendance.check-in');
    Route::post('attendance/records/{record}/break/start', [AttendanceController::class, 'startBreak'])
        ->middleware('permission:attendance.create')
        ->name('attendance.records.break.start');
    Route::post('attendance/records/{record}/break/end', [AttendanceController::class, 'endBreak'])
        ->middleware('permission:attendance.create')
        ->name('attendance.records.break.end');
    Route::post('attendance/records/{record}/check-out', [AttendanceController::class, 'checkOut'])
        ->middleware('permission:attendance.create')
        ->name('attendance.records.check-out');
    Route::post('attendance/requests', [AttendanceController::class, 'storeRequest'])
        ->middleware('permission:attendance.create')
        ->name('attendance.requests.store');
    Route::post('attendance/requests/{attendanceRequest}/approve', [AttendanceController::class, 'approve'])
        ->middleware('permission:attendance.approve')
        ->name('attendance.requests.approve');
    Route::post('attendance/requests/{attendanceRequest}/reject', [AttendanceController::class, 'reject'])
        ->middleware('permission:attendance.approve')
        ->name('attendance.requests.reject');

    Route::get('audit-trails', [AuditTrailController::class, 'index'])
        ->middleware('permission:audit-trails.view')
        ->name('audit-trails.index');
    Route::get('audit-trails/datatable', [AuditTrailController::class, 'datatable'])
        ->middleware('permission:audit-trails.view')
        ->name('audit-trails.datatable');

    Route::get('import-export', [ImportExportController::class, 'index'])
        ->middleware('permission:import-export.view')
        ->name('import-export.index');
    Route::post('import-export/import', [ImportExportController::class, 'import'])
        ->middleware('permission:import-export.import')
        ->name('import-export.import');
    Route::get('import-export/export/{target}/{id}/{format}', [ImportExportController::class, 'exportDetail'])
        ->middleware('permission:import-export.export')
        ->name('import-export.export.detail');
    Route::get('import-export/export/{target}/{format}', [ImportExportController::class, 'export'])
        ->middleware('permission:import-export.export')
        ->name('import-export.export');

    Route::get('returns', [ReturnOrderController::class, 'index'])
        ->middleware('permission:returns.view')
        ->name('returns.index');
    Route::get('returns/datatable', [ReturnOrderController::class, 'datatable'])
        ->middleware('permission:returns.view')
        ->name('returns.datatable');
    Route::get('returns/dashboard', [ReturnOrderController::class, 'dashboard'])
        ->middleware('permission:returns.view')
        ->name('returns.dashboard');
    Route::get('returns/source-items', [ReturnOrderController::class, 'sourceItems'])
        ->middleware('permission:returns.view')
        ->name('returns.source-items');
    Route::post('returns', [ReturnOrderController::class, 'store'])
        ->middleware('permission:returns.create')
        ->name('returns.store');
    Route::post('returns/{returnOrder}/submit', [ReturnOrderController::class, 'submit'])
        ->middleware('permission:returns.edit')
        ->name('returns.submit');
    Route::get('returns/{returnOrder}', [ReturnOrderController::class, 'show'])
        ->middleware('permission:returns.view')
        ->name('returns.show');
    Route::get('returns/{returnOrder}/attachments/{kind}/{attachment}', [ReturnOrderController::class, 'downloadAttachment'])
        ->whereIn('kind', ['general', 'inspection'])
        ->whereNumber('attachment')
        ->middleware('permission:returns.view')
        ->name('returns.attachments.download');
    Route::post('returns/{returnOrder}/approve', [ReturnOrderController::class, 'approve'])
        ->middleware('permission:returns.approve')
        ->name('returns.approve');
    Route::post('returns/{returnOrder}/reject', [ReturnOrderController::class, 'reject'])
        ->middleware('permission:returns.approve')
        ->name('returns.reject');
    Route::post('returns/{returnOrder}/send', [ReturnOrderController::class, 'send'])
        ->middleware('permission:returns.approve')
        ->name('returns.send');
    Route::post('returns/{returnOrder}/receive', [ReturnOrderController::class, 'receive'])
        ->middleware('permission:returns.approve')
        ->name('returns.receive');
    Route::post('returns/{returnOrder}/credit-note', [ReturnOrderController::class, 'creditNote'])
        ->middleware('permission:returns.approve')
        ->name('returns.credit-note');
    Route::post('returns/{returnOrder}/complete', [ReturnOrderController::class, 'complete'])
        ->middleware('permission:returns.approve')
        ->name('returns.complete');
    Route::post('returns/{returnOrder}/inspection/start', [ReturnOrderController::class, 'startInspection'])
        ->middleware('permission:returns.approve')
        ->name('returns.inspection.start');
    Route::post('returns/{returnOrder}/inspection/complete', [ReturnOrderController::class, 'completeInspection'])
        ->middleware('permission:returns.approve')
        ->name('returns.inspection.complete');
    Route::delete('returns/{returnOrder}', [ReturnOrderController::class, 'destroy'])
        ->middleware('permission:returns.delete')
        ->name('returns.destroy');
});
