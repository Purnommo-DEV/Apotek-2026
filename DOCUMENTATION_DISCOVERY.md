# ENTERPRISE ERP v2.0.0 - DOCUMENTATION DISCOVERY

| Metadata | Nilai |
|---|---|
| Dokumen | DOCUMENTATION_DISCOVERY.md |
| Prompt | PROMPT-01 Enterprise Documentation Discovery |
| Versi discovery | 1.0 |
| Tanggal baseline | 15 Juli 2026 |
| Status | COMPLETE - inventory baseline untuk PROMPT-02 |
| Sifat pekerjaan | Discovery dan inventarisasi implementasi aktual |
| Perubahan aplikasi | Tidak ada; dokumen ini tidak mendefinisikan fitur atau business rule baru |

## 1. Executive Summary

Discovery dilakukan langsung terhadap route Laravel, controller, service, model, enum, FormRequest, policy, middleware, seeder, Blade, JavaScript, scheduler, konfigurasi, migration, dan test yang ada pada workspace. Dokumen ini merupakan katalog implementasi, bukan User Manual, SOP, FAQ, diagram, atau hasil screenshot.

### 1.1 Baseline terukur

| Artefak aktual | Jumlah | Catatan |
|---|---:|---|
| Route terdaftar | 442 | 440 named route dan 2 route tanpa nama |
| Kelompok URL | 68 | 61 kelompok web dan 7 kelompok API |
| File controller | 65 | 62 controller digunakan oleh route; sisanya base/support controller |
| File service | 60 | Foundation, access, auth, master, printing, system |
| Model konkret | 97 | Ditambah 3 concern model, total 100 file pada app/Models |
| Enum | 52 | 47 enum memiliki backed status/value; sisanya helper enum/value object |
| FormRequest | 96 | Validasi HTTP terstruktur |
| Policy | 41 | Otorisasi model dan tindakan domain |
| Custom middleware | 9 | Web, API, branch, token, ability, session, security |
| Permission seed | 328 | 41 module x 8 action |
| Permission dipakai route | 156 | Nama permission unik yang benar-benar muncul pada middleware route |
| Role sistem | 9 | Super Admin, Admin Pusat, Admin Cabang, Dokter, Apoteker, Kasir, Purchasing, Supervisor, Owner |
| Blade | 75 | 67 rendered surfaces dan 8 layout/component partial |
| Workspace index master | 45 | Halaman operasi utama |
| JavaScript module | 50 | Modul UI per workspace |
| Report registry definition | 30 | Definisi faktual dari ReportService |
| Universal export target | 15 | CSV, Excel, PDF sesuai target |
| Tipe print generik | 14 | Termasuk receipt, invoice, return, cash, prescription, opname, report |
| System setting | 140 | 17 kelompok setting |
| Migration | 69 | Hanya diinventarisasi, tidak dijalankan atau diubah |
| Test file dengan test method | 64 | 441 test method dan 1.201 assertion eksplisit |

### 1.2 Kesimpulan discovery

1. Aplikasi adalah ERP apotek-klinik multi-cabang dengan domain procurement, farmasi/POS, inventory, klinik, keuangan, reporting, document governance, access control, serta backup/recovery.
2. Navigasi utama memiliki 8 grup dan 54 item visual. Sebagian fungsi adalah tab atau workspace bersama, bukan menu terpisah.
3. Business rule utama berada di service/foundation engine yang sudah ada, sedangkan FormRequest menangani bentuk input dan policy/middleware menangani akses.
4. Lifecycle transaksi menggunakan enum, status history, audit log, approval request, transaction lock, idempotency key, dan branch ownership.
5. Tidak ditemukan Notification class, queue job, atau wizard engine khusus. Notifikasi dihitung saat render, proses UI memakai form/modal/section, dan scheduler didefinisikan melalui routes/console.php.
6. Istilah scope seperti kategori, satuan, rak, pajak, diskon, bank, income, dan maintenance sebagian besar merupakan field, tab, setting, metode pembayaran, atau proses sistem; bukan seluruhnya menu mandiri.

### 1.3 Hierarki bukti

Urutan bukti discovery adalah: route dan middleware -> controller -> FormRequest/policy -> service/foundation engine -> model/enum -> Blade/JavaScript -> seeder/config/scheduler -> test. Dokumen baseline lama hanya dipakai sebagai pembanding istilah, bukan sebagai sumber kebenaran utama.

## 2. Application Inventory

### 2.1 Prinsip arsitektur aktual

| Lapisan | Implementasi |
|---|---|
| Presentation | Blade, DataTables, Select2, SweetAlert2, toastr, Chart.js, AutoNumeric, module JavaScript |
| HTTP | Route web/API, controller, FormRequest, response JSON/view/file |
| Authorization | Permission middleware, Gate "permission", policy, API token ability, branch scope |
| Business | Service domain dan foundation engine |
| Foundation | ApprovalEngine, InventoryEngine, TaxEngine, PricingEngine, CostReferenceEngine, PolicyEngine, FinancialRecordingService, DocumentNumberService, AttachmentLifecycleService, IdempotencyService |
| Persistence | Eloquent model, enum cast, status history, audit log, document registry, private/public storage |
| Operations | Health check, scheduler, backup/recovery, maintenance mode, recovery journal |

### 2.2 Matriks implementasi modul

Singkatan method CRUD berarti index/datatable/store/show/update/destroy sesuai route aktual. URL yang ditulis dengan "{id}" mewakili route model binding aktual.

| ID | Modul/menu dan URL utama | Route/controller method | Service utama | Model utama | Validation | Permission/authorization |
|---|---|---|---|---|---|---|
| APP-01 | Root dan health: "/", "/up", "/health", "/health/ready" | HomeController; HealthCheckController.live/ready; closure | Runtime dependency checks | - | Inline/runtime | Public; security headers |
| APP-02 | Login/logout/password: "/login", "/logout", "/forgot-password", "/reset-password/{token}", "/force-password-change" | AuthenticatedSessionController; PasswordResetLinkController; NewPasswordController; ForcePasswordChangeController | AuthenticationService | User, LoginHistory | LoginRequest, ForgotPasswordRequest, ResetPasswordRequest, ForcePasswordChangeRequest | Guest/auth, throttle, active user, forced password |
| APP-03 | REST API: "/api/v1/auth", docs, patients, medicines, doctors, sales, stocks | AuthController; ApiDocumentationController; five read-only resource controllers | AuthenticationService, AuditTrailService, domain query services | ApiToken dan resource model | Request validation pada controller | api.token, api.ability, branch.access, user permission, throttle |
| APP-04 | Dashboard: "/dashboard" | DashboardController.__invoke | ReportService | PurchaseOrder, GoodsReceipt, Sale, ReturnOrder, ApprovalRequest | - | dashboard.view dan branch scope |
| APP-05 | Role: "/roles" | RoleController CRUD | RoleService, PermissionService | Role, Permission | StoreRoleRequest, UpdateRoleRequest | roles.view/create/edit/delete + RolePolicy |
| APP-06 | Permission: "/permissions" | PermissionController CRUD | PermissionService | Permission | StorePermissionRequest, UpdatePermissionRequest | permissions.view/create/edit/delete + PermissionPolicy |
| APP-07 | User: "/users" | UserController CRUD, resetPassword, activate, deactivate, loginHistories | UserService, AuthenticationService | User, Role, Branch, LoginHistory | StoreUserRequest, UpdateUserRequest, ResetUserPasswordRequest | users.* + UserPolicy + anti privilege escalation |
| APP-08 | Cabang: "/branches" | BranchController CRUD | BranchService | Branch, BranchOperatingHour, User | StoreBranchRequest, UpdateBranchRequest | branches.* + BranchPolicy |
| APP-09 | Dokter: "/doctors" | DoctorController CRUD | DoctorService | Doctor, DoctorSchedule, User, Branch | StoreDoctorRequest, UpdateDoctorRequest | doctors.* + DoctorPolicy |
| APP-10 | Apoteker: "/pharmacists" | PharmacistController CRUD, downloadDocument | PharmacistService, AttachmentLifecycleService | Pharmacist, PharmacistDocument, PharmacistSipHistory | StorePharmacistRequest, UpdatePharmacistRequest | pharmacists.* + PharmacistPolicy + branch/attachment ownership |
| APP-11 | Supplier dan Supplier 360: "/suppliers", "/suppliers/{id}/360" | SupplierController CRUD; SupplierAccountStatementController.supplier360 | SupplierService, PurchaseService, SupplierDebtService, CreditNoteService, ReturnOrderService, AnalyticsService | Supplier dan seluruh relasi procurement | StoreSupplierRequest, UpdateSupplierRequest; inline period filter | suppliers.* + SupplierPolicy |
| APP-12 | Procurement Letter: "/procurement-letters" | ProcurementLetterController CRUD | ProcurementLetterService, DocumentNumberService | ProcurementLetter, ProcurementLetterProductType | Store/UpdateProcurementLetterRequest | procurement-letters.* |
| APP-13 | Alasan Retur: "/return-reasons" | ReturnReasonController CRUD | ReturnReasonService | ReturnReason | Store/UpdateReturnReasonRequest | return-reasons.* |
| APP-14 | Master Produk: "/products"; alias "/medicines" | MedicineController CRUD, purchaseHistory, simulatePricing | MedicineService, CostReferenceEngine, PricingEngine, PolicyEngine, TaxEngine, ProductUnitConversionService | Medicine, ProductPrice, ProductPriceHistory, ProductSupplier, support models | Store/UpdateMedicineRequest, SimulateMedicinePricingRequest | medicines.* + MedicinePolicy |
| APP-15 | Master pendukung produk: "/product-supports"; alias "/medicine-supports" | MedicineSupportController CRUD/options | MedicineSupportService | MedicineCategory, MedicineGroup, MedicineManufacturer, MedicineUnit, DosageForm | Store/UpdateMedicineSupportRequest | medicines.* |
| APP-16 | Customer Type: "/customer-types" | CustomerTypeController CRUD | Controller/Eloquent | CustomerType | Store/UpdateCustomerTypeRequest | settings.* |
| APP-17 | Pasien dan kunjungan: "/patients" | PatientController CRUD, visitsDatatable/storeVisit/showVisit | PatientService, DocumentNumberService | Patient, PatientVisit, Doctor, Branch | Store/UpdatePatientRequest, StorePatientVisitRequest | patients.* + PatientPolicy |
| APP-18 | Membership: "/memberships" | MembershipController member/level CRUD, history | MembershipService | PatientMembership, MembershipLevel, MembershipHistory | Store/UpdateMembershipLevelRequest, Store/UpdatePatientMembershipRequest | memberships.* + level/member policies |
| APP-19 | Loyalty Point: "/loyalty-points" | LoyaltyPointController index/datatable/store/expire | LoyaltyPointService | LoyaltyPointTransaction, PatientMembership | StoreLoyaltyPointTransactionRequest | loyalty-points.* |
| APP-20 | Promo: "/promotions" | PromotionController CRUD | PromotionService | Promotion, Medicine, Category, Supplier, Branch | Store/UpdatePromotionRequest | promotions.* + PromotionPolicy |
| APP-21 | Gudang dan mapping: "/warehouses" | WarehouseController warehouse/mapping CRUD | WarehouseService | Warehouse, WarehouseMapping, Branch | Store/UpdateWarehouseRequest, Store/UpdateWarehouseMappingRequest | warehouses.* + Warehouse/MappingPolicy |
| APP-22 | Shift: "/shifts" | ShiftController CRUD, open/close session | ShiftService | Shift, ShiftSession, User, Pharmacist | Store/UpdateShiftRequest, Open/CloseShiftSessionRequest | shifts.* + ShiftPolicy |
| APP-23 | Dashboard Procurement: "/procurement-dashboard" | ProcurementDashboardController index/summary/export/preview/print | ProcurementDashboardService, ReportService, ImportExportService, DocumentRegistryService | Seluruh model procurement dan stock | Query filter period/branch | dashboard.view; reports.export |
| APP-24 | Permintaan Pembelian: "/purchase-requests" | PurchaseRequestController 16 method: CRUD, submit, approve, reject, cancel, insight, export, preview, print, attachment | PurchaseRequestService, ApprovalEngine, CostReferenceEngine, IdempotencyService, AttachmentLifecycleService | PurchaseRequest, item, attachment, status history, ApprovalRequest | Store/Update PurchaseRequest module | purchase-requests.* + PurchaseRequestPolicy |
| APP-25 | Purchase Order/Goods Receiving/Reconciliation: "/purchases" | PurchaseController 17 method: CRUD, submit, approve, order, receive, close, compare, preview tax, reconcile, shortcut return | PurchaseService dan foundation engines | PurchaseOrder, item, status history, GoodsReceipt, GoodsReceiptItem | Store/Update/ReceivePurchaseRequest | purchases.* + PurchaseOrderPolicy; returns.create untuk shortcut |
| APP-26 | Invoice Supplier: "/supplier-invoices" | SupplierInvoiceController 17 method: CRUD, lookup/context, register, verify, awaitingPayment, cancel, attachment, export, preview, print | SupplierInvoiceService, ImportExportService, DocumentRegistryService | SupplierInvoice, item, attachment, history, GoodsReceipt | Store/UpdateSupplierInvoiceRequest | supplier-invoices.* + SupplierInvoicePolicy |
| APP-27 | Pembayaran Supplier: "/supplier-payments" | SupplierPaymentController 19 method: CRUD, context/summary, verify, settle, cancel, attachment, export, preview, print | SupplierPaymentService, SupplierDebtService, FinancialRecordingService | SupplierPayment, attachment, history, SupplierInvoice, SupplierDebt/Payment | Store/UpdateSupplierPaymentRequest | supplier-payments.* + SupplierPaymentPolicy |
| APP-28 | Supplier Return/Customer Return: "/returns" | ReturnOrderController 16 method: CRUD, dashboard, submit, approve/reject, send/receive, creditNote, complete, inspection, attachment | ReturnOrderService, ApprovalEngine, InventoryEngine, FinancialRecordingService, CreditNoteService | ReturnOrder, item, ReturnReason, ApprovalRequest, Sale, PurchaseOrder, GoodsReceipt | StoreReturnOrderRequest, ApproveReturnOrderRequest + service governance | returns.* + ReturnOrderPolicy |
| APP-29 | Credit Note Supplier: "/credit-notes" | CreditNoteController 11 method: register, list/detail, ledger, balance, dashboard, expire, cancel, export | CreditNoteService, ImportExportService, ReportService | CreditNote, CreditNoteLedger, ReturnOrder, Supplier | Controller validation + domain guard | credit-notes.* + CreditNotePolicy |
| APP-30 | Hutang Supplier: "/supplier-debts" | SupplierDebtController CRUD, pay, payment history | SupplierDebtService, CreditNoteService, FinancialRecordingService | SupplierDebt, SupplierDebtPayment | Store/UpdateSupplierDebtRequest, StoreSupplierDebtPaymentRequest | supplier-debts.* + SupplierDebtPolicy |
| APP-31 | Supplier Statement: "/supplier-account-statements" | SupplierAccountStatementController index/summary/preview/print/export | PurchaseService, SupplierDebtService, CreditNoteService, ReturnOrderService, AnalyticsService, ReportService | Supplier dan agregat procurement/finance | Inline date/supplier filter | reports.view/export |
| APP-32 | Approval center: "/approvals" | ApprovalController index/datatable/show/approve/reject | ApprovalEngine, PurchaseRequestService, ReturnOrderService, SaleService, StockService | ApprovalRequest dan polymorphic approvable | Inline notes/reason | Salah satu stocks.approve, sales.approve, returns.approve, purchase-requests.approve |
| APP-33 | POS/Penjualan: "/sales" | SaleController index/datatable/taxPreview/store/approvePendingSale/show/destroy | SaleService, PricingEngine, TaxEngine, InventoryEngine, FinancialRecordingService | Sale, SaleItem, SalePayment, CashSession, PatientReceivable | StoreSaleRequest, VoidSaleRequest | sales.view/create/delete; sales/stocks approve |
| APP-34 | Resep: "/prescriptions" | PrescriptionController CRUD, verify, generateFromExamination, saleDraft | PrescriptionService, InventoryEngine | Prescription, PrescriptionItem, Examination, Patient, Doctor, Pharmacist | Store/Update/Verify/GeneratePrescription requests | prescriptions.* + PrescriptionPolicy; sales.create untuk sale draft |
| APP-35 | Persediaan, adjustment, opname, movement: "/stocks" | StockController index/datatable/show, movements, adjustment, approve, opname | StockService, InventoryEngine, ApprovalEngine | MedicineStock, StockMovement, StockOpname, StockOpnameItem, ApprovalRequest | StoreStockAdjustmentRequest, StoreStockOpnameRequest | stocks.view/edit/approve + MedicineStockPolicy |
| APP-36 | Opening Stock: "/opening-stocks" | OpeningStockController index/datatable/store | OpeningStockService, InventoryEngine, CostReferenceEngine | OpeningStock, MedicineStock, StockMovement | StoreOpeningStockRequest | stocks.view/edit |
| APP-37 | Monitoring ED: "/expired-products" | ExpiredProductController index/summary/datatable | ReportService/query | MedicineStock, Medicine, Supplier, Warehouse | Query filters | stocks.view |
| APP-38 | Transfer Gudang: "/warehouse-transfers" | WarehouseTransferController index/datatable/store/show/approve/reject/ship/receive | WarehouseTransferService, InventoryEngine | WarehouseTransfer, item, MedicineStock, StockMovement | Store/RejectWarehouseTransferRequest | warehouse-transfers.* + WarehouseTransferPolicy |
| APP-39 | Kas: "/cash" | CashController index/datatable/store/show/close/approve/reject | CashService | CashSession, ShiftSession | Open/Close/ApproveCashSessionRequest | cash.* + CashSessionPolicy |
| APP-40 | Pencatatan Keuangan: "/financial-records" | FinancialRecordController index/datatable/storeOperationalExpense | FinancialRecordingService | FinancialRecord | StoreOperationalExpenseRequest | financial-records.view/create |
| APP-41 | Piutang Pasien: "/patient-receivables" | PatientReceivableController CRUD, pay, history | PatientReceivableService, FinancialRecordingService | PatientReceivable, PatientReceivablePayment, Sale | Store/UpdateReceivable, StorePayment requests | patient-receivables.* + PatientReceivablePolicy |
| APP-42 | Antrian Klinik: "/queues" | PatientQueueController 11 method: list, summary, create, call, recall, serve, skip, finish, cancel | PatientQueueService | PatientQueue, PatientVisit, Doctor, ShiftSession | StorePatientQueueRequest, PatientQueueActionRequest | queues.* + PatientQueuePolicy |
| APP-43 | Pemeriksaan: "/examinations" | MedicalExaminationController CRUD, complete/cancel; PrescriptionController generate | MedicalExaminationService, PrescriptionService | MedicalExamination, PatientQueue, PatientVisit | Store/UpdateMedicalExaminationRequest, GeneratePrescriptionFromExaminationRequest | examinations.* + MedicalExaminationPolicy |
| APP-44 | Rekam Medis: "/medical-records" | MedicalRecordController index, summary, timeline, attachment CRUD/archive/download, audit | MedicalRecordService, MedicalRecordAuditService, AttachmentLifecycleService | MedicalRecordAttachment, MedicalRecordAudit dan relasi klinis | Store/Update/ArchiveMedicalRecordAttachmentRequest | medical-records.* + AttachmentPolicy |
| APP-45 | Absensi: "/attendance" | AttendanceController record/request list, check-in, break, checkout, request, approve/reject | AttendanceService | AttendanceRecord, AttendanceRequest, Shift | Attendance request classes | attendance.view/create/approve + two policies |
| APP-46 | Analitik: "/analytics" | AnalyticsController index/summary | AnalyticsService, ReportService | Sale, ReturnOrder, Examination, Patient, stock | Query filter validation | analytics.view |
| APP-47 | Laporan: "/reports" | ReportController 11 method: summary, five datatable, customer-return variants, exports | ReportService, ImportExportService | ReportRegistry dan model sumber | Query filter validation | reports.view/export |
| APP-48 | Import Export: "/import-export" | ImportExportController index/import/export/exportDetail | ImportExportService, ReportService | 15 model/aggregate target | ImportMasterDataRequest + format/target validation | import-export.view/import/export |
| APP-49 | Document Registry: "/documents" | DocumentRegistryController index/datatable/show/download/archive/dashboard/printHistory | DocumentRegistryService, ReportService | DocumentRegistry, DocumentPrintHistory | Query/action validation | documents.view/delete + DocumentRegistryPolicy |
| APP-50 | Document Templates: "/document-templates" | DocumentTemplateController CRUD-like upload/show/download/pdf | DocumentTemplateService, AttachmentLifecycleService | DocumentTemplate, DocumentType | Controller upload validation | documents.view/create/edit + DocumentTemplatePolicy |
| APP-51 | Master Signature: "/document-signatures" | DocumentSignatureController CRUD/deactivate | DocumentSignatureService, AttachmentLifecycleService | DocumentSignature | Store/UpdateDocumentSignatureRequest | documents.* + DocumentSignaturePolicy |
| APP-52 | Print service: "/prints/{type}/{id}/..." | PrintController config/status/preview/html/pdf/excel/reprint/activity/network | ReceiptService, DocumentRegistryService, DocumentTemplateService | Source model, registry, print history | Runtime type/options | Auth/branch; source model policy melalui Gate |
| APP-53 | Audit Trail: "/audit-trails" | AuditTrailController index/datatable | AuditTrailService, ReportService | AuditLog | Query filters | audit-trails.view + AuditLogPolicy |
| APP-54 | System Setting/Backup/Restore: "/settings" | SystemSettingController index/update/backup/restore/download | SystemSettingService, DatabaseBackupService | SystemSetting, DatabaseBackup | UpdateSystemSettingRequest, RestoreDatabaseBackupRequest | settings.view/edit/export/import + SystemSettingPolicy |
| APP-55 | Private storage route: "/storage/{path}" | Authenticated closure GET/PUT | Storage facade, AttachmentLifecycleService | Source attachment model | Normalized path and ownership | Auth, branch, signed/source ownership |

### 2.3 Dependency lintas modul

| Sumber | Ketergantungan langsung | Output lintas modul |
|---|---|---|
| Produk | unit, kategori, supplier, pajak, pricing, policy | PO, PR, POS, stock, report |
| PR | branch, warehouse, product insight, approval | PO source dan status history |
| PO | PR, supplier, procurement letter, tax, pricing | receipt, stock, invoice, payable, report |
| Goods Receiving | PO item, batch, expiry, verification | stock movement, supplier invoice source, return shortcut |
| Supplier Invoice | receipt, PO, supplier | payment eligibility, reconciliation, document registry |
| Supplier Payment | invoice, supplier debt | debt payment, financial record, invoice settlement |
| Supplier Return | receipt/PO/source stock | stock decrease, credit note, financial reversal |
| Credit Note | supplier return | purchase/debt payment offset dan ledger |
| POS | product, stock, pricing, tax, prescription, promotion | cash, loyalty, receivable, financial, receipt |
| Customer Return | paid sale, exchange sale, approval, inspection | stock disposition, settlement, financial reversal, DMS/report/BI |
| Klinik | patient, visit, queue, doctor, examination | prescription, medical record, POS draft |
| Document/Report | seluruh source model | registry, immutable version, export/print history, audit |
| Backup/Recovery | database dan local/public storage | verified recovery set, maintenance mode, journal reconciliation |

### 2.4 Registry class dan data bootstrap

Registry ini membuat coverage class eksplisit. Matriks 2.2 tetap menjadi sumber pemetaan fungsi, sedangkan daftar berikut memastikan class pendukung, item/history, concern, API controller, dan enum tidak hilang dari inventaris.

#### Controller (65)

| Kelompok | Class aktual |
|---|---|
| Core | `Controller`, `DashboardController`, `HomeController` |
| Access | `PermissionController`, `RoleController` |
| Auth | `AuthenticatedSessionController`, `ForcePasswordChangeController`, `NewPasswordController`, `PasswordResetLinkController` |
| API v1 | `ApiDocumentationController`, `AuthController`, `DoctorApiController`, `MedicineApiController`, `PatientApiController`, `SaleApiController`, `StockApiController` |
| Master A-D | `AnalyticsController`, `ApprovalController`, `AttendanceController`, `AuditTrailController`, `BranchController`, `CashController`, `CreditNoteController`, `CustomerTypeController`, `DoctorController`, `DocumentRegistryController`, `DocumentSignatureController`, `DocumentTemplateController` |
| Master E-P | `ExpiredProductController`, `FinancialRecordController`, `ImportExportController`, `LoyaltyPointController`, `MedicalExaminationController`, `MedicalRecordController`, `MedicineController`, `MedicineSupportController`, `MembershipController`, `OpeningStockController`, `PatientController`, `PatientQueueController`, `PatientReceivableController`, `PharmacistController`, `PrescriptionController`, `ProcurementDashboardController`, `ProcurementLetterController`, `PromotionController`, `PurchaseController`, `PurchaseRequestController` |
| Master R-W | `ReportController`, `ReturnOrderController`, `ReturnReasonController`, `SaleController`, `ShiftController`, `StockController`, `SupplierAccountStatementController`, `SupplierController`, `SupplierDebtController`, `SupplierInvoiceController`, `SupplierPaymentController`, `UserController`, `WarehouseController`, `WarehouseTransferController` |
| Printing/System | `PrintController`, `HealthCheckController`, `SystemSettingController` |

#### Service (60)

| Kelompok | Class aktual |
|---|---|
| Access/Auth | `PermissionService`, `RoleService`, `AuthenticationService` |
| Foundation | `ApprovalEngine`, `AttachmentLifecycleService`, `CodeGeneratorService`, `CostReferenceEngine`, `DocumentNumberService`, `FinancialRecordingService`, `IdempotencyService`, `InventoryEngine`, `PolicyEngine`, `PricingEngine`, `ProductUnitConversionService`, `TaxEngine` |
| Master A-M | `AnalyticsService`, `AttendanceService`, `AuditTrailService`, `BranchService`, `CashService`, `CreditNoteService`, `DoctorService`, `DocumentRegistryService`, `DocumentSignatureService`, `DocumentTemplateService`, `ImportExportService`, `LoyaltyPointService`, `MedicalExaminationService`, `MedicalRecordAuditService`, `MedicalRecordService`, `MedicineService`, `MedicineSupportService`, `MembershipService` |
| Master O-R | `OpeningStockService`, `PatientQueueService`, `PatientReceivableService`, `PatientService`, `PharmacistService`, `PrescriptionService`, `ProcurementDashboardService`, `ProcurementLetterService`, `PromotionService`, `PurchaseRequestService`, `PurchaseService`, `ReportService`, `ReturnOrderService`, `ReturnReasonService` |
| Master S-W | `SaleService`, `ShiftService`, `StockService`, `SupplierDebtService`, `SupplierInvoiceService`, `SupplierPaymentService`, `SupplierService`, `UserService`, `WarehouseService`, `WarehouseTransferService` |
| Printing/System | `ReceiptService`, `DatabaseBackupService`, `SystemSettingService` |

#### Model dan concern (100 file)

| Kelompok | Class/concern aktual |
|---|---|
| Access/governance/system | `ApiToken`, `ApprovalMatrix`, `ApprovalRequest`, `AuditLog`, `DatabaseBackup`, `DocumentNumberSequence`, `DocumentNumberSetting`, `DocumentPrintHistory`, `DocumentRegistry`, `DocumentSignature`, `DocumentTemplate`, `DocumentType`, `LoginHistory`, `Permission`, `ReportRegistry`, `Role`, `SystemSetting`, `TransactionIdempotency`, `User` |
| Organization/workforce | `AttendanceRecord`, `AttendanceRequest`, `Branch`, `BranchOperatingHour`, `CashSession`, `Doctor`, `DoctorSchedule`, `Pharmacist`, `PharmacistDocument`, `PharmacistSipHistory`, `Shift`, `ShiftSession` |
| Product/inventory | `DosageForm`, `Medicine`, `MedicineCategory`, `MedicineGroup`, `MedicineManufacturer`, `MedicineStock`, `MedicineUnit`, `MedicineUnitConversion`, `OpeningStock`, `ProductPrice`, `ProductPriceHistory`, `ProductSupplier`, `StockMovement`, `StockOpname`, `StockOpnameItem`, `StockReservation`, `Warehouse`, `WarehouseMapping`, `WarehouseTransfer`, `WarehouseTransferItem` |
| Customer/clinic | `CustomerType`, `LoyaltyPointTransaction`, `MedicalExamination`, `MedicalRecordAttachment`, `MedicalRecordAudit`, `MembershipHistory`, `MembershipLevel`, `Patient`, `PatientMembership`, `PatientQueue`, `PatientReceivable`, `PatientReceivablePayment`, `PatientVisit`, `Prescription`, `PrescriptionItem`, `Promotion` |
| Procurement | `GoodsReceipt`, `GoodsReceiptItem`, `ProcurementLetter`, `ProcurementLetterProductType`, `PurchaseOrder`, `PurchaseOrderItem`, `PurchaseOrderStatusHistory`, `PurchaseRequest`, `PurchaseRequestAttachment`, `PurchaseRequestItem`, `PurchaseRequestStatusHistory`, `Supplier`, `SupplierDebt`, `SupplierDebtPayment`, `SupplierInvoice`, `SupplierInvoiceAttachment`, `SupplierInvoiceItem`, `SupplierInvoiceStatusHistory`, `SupplierPayment`, `SupplierPaymentAttachment`, `SupplierPaymentStatusHistory` |
| Sales/return/finance | `CreditNote`, `CreditNoteLedger`, `FinancialRecord`, `ReturnOrder`, `ReturnOrderItem`, `ReturnReason`, `Sale`, `SaleItem`, `SalePayment` |
| Branch-scope concern | `BelongsToAccessibleBranch`, `BelongsToAccessibleBranchThrough`, `BelongsToAccessibleBranchThroughOptional` |

#### Enum (52)

| Kelompok | Enum aktual |
|---|---|
| Access/master | `BranchStatus`, `DoctorStatus`, `MedicineStatus`, `PatientGender`, `PatientStatus`, `PharmacistStatus`, `ProductType`, `PromotionType`, `SupplierStatus`, `UserStatus`, `WarehouseStatus`, `WarehouseType` |
| Workforce/clinic | `AttendanceRecordStatus`, `AttendanceRequestStatus`, `AttendanceRequestType`, `MedicalExaminationStatus`, `MedicalRecordAttachmentCategory`, `MembershipStatus`, `PatientQueueStatus`, `PatientVisitStatus`, `PrescriptionStatus`, `ShiftSessionStatus`, `ShiftStatus` |
| Procurement/inventory | `CostReferenceSource`, `OpeningStockSource`, `PurchaseRequestPriority`, `PurchaseRequestStatus`, `PurchaseStatus`, `StockMovementType`, `StockOpnameStatus`, `SupplierInvoiceStatus`, `SupplierPaymentStatus`, `SupplierReturnReason`, `WarehouseTransferStatus` |
| Sales/return/customer finance | `CreditNoteLedgerType`, `CreditNoteStatus`, `LoyaltyPointTransactionType`, `PatientReceivableStatus`, `ReturnOrderStatus`, `ReturnOrderType`, `SalePaymentMethod`, `SaleStatus`, `SupplierDebtStatus` |
| Financial/governance | `CashSessionStatus`, `DocumentRegistryStatus`, `FinancialAccountType`, `FinancialPaymentStatus`, `FinancialRecordDirection`, `FinancialRecordStatus`, `FinancialRecordType`, `OperationalExpenseCategory`, `TaxClass` |

#### Seeder (22)

`AttendanceSeeder`, `AuditTrailSeeder`, `BranchSeeder`, `BusinessAdjustmentSeeder`, `DatabaseSeeder`, `DoctorSeeder`, `DocumentNumberSettingSeeder`, `MedicalExaminationSeeder`, `MedicalRecordSeeder`, `MedicineSeeder`, `PatientQueueSeeder`, `PatientSeeder`, `PermissionSeeder`, `PharmacistSeeder`, `PrescriptionSeeder`, `PurchaseSeeder`, `RoleSeeder`, `SaleSeeder`, `ShiftSeeder`, `StockSeeder`, `SupplierSeeder`, dan `SystemSettingSeeder`.

## 3. Menu Inventory

Navigasi di resources/views/layouts/app.blade.php membentuk 8 grup dan 54 item. Item hanya ditampilkan bila route tersedia dan user memiliki permission.

| No | Grup | Menu/submenu visual | Route | Permission | Workspace/catatan |
|---:|---|---|---|---|---|
| 1 | Dashboard | Dashboard | dashboard | dashboard.view melalui group route | Ringkasan operasional |
| 2 | Master Data | Cabang | branches.index | branches.view | CRUD cabang/jam/mapping user |
| 3 | Master Data | User | users.index | users.view | User, role, branch, login history |
| 4 | Master Data | Dokter | doctors.index | doctors.view | Dokter dan jadwal |
| 5 | Master Data | Apoteker | pharmacists.index | pharmacists.view | Apoteker, SIP, dokumen |
| 6 | Master Data | Supplier | suppliers.index | suppliers.view | Master supplier; Supplier 360 dari action |
| 7 | Master Data | Procurement Letter | procurement-letters.index | procurement-letters.view | Template/numbering procurement |
| 8 | Master Data | Alasan Retur | return-reasons.index | return-reasons.view | Master alasan retur |
| 9 | Master Data | Pasien | patients.index | patients.view | Pasien dan kunjungan |
| 10 | Master Data | Master Produk | products.index | medicines.view | Produk dan master pendukung |
| 11 | Master Data | Membership | memberships.index | memberships.view | Level, member, histori |
| 12 | Master Data | Loyalty Point | loyalty-points.index | loyalty-points.view | Mutasi dan expiry poin |
| 13 | Master Data | Promo | promotions.index | promotions.view | Percent, nominal, buy X get Y |
| 14 | Pembelian | Dashboard Procurement | procurement-dashboard.index | dashboard.view | Command center read-only |
| 15 | Pembelian | Permintaan Pembelian | purchase-requests.index | purchase-requests.view | PR + KPI + recommendation |
| 16 | Pembelian | Purchase Order | purchases.index | purchases.view | Workspace PO |
| 17 | Pembelian | Goods Receiving | purchases.index | purchases.view | Fungsi receive dalam workspace PO; bukan URL/index terpisah |
| 18 | Pembelian | Invoice Supplier | supplier-invoices.index | supplier-invoices.view | Workspace invoice |
| 19 | Pembelian | Pembayaran Supplier | supplier-payments.index | supplier-payments.view | Workspace settlement |
| 20 | Pembelian | Supplier Return | returns.index | returns.view | Workspace retur dengan type purchase |
| 21 | Pembelian | Credit Note Supplier | credit-notes.index | credit-notes.view | Registry dan ledger |
| 22 | Pembelian | Procurement Reconciliation | purchases.index | purchases.view | Panel/detail reconciliation pada PO |
| 23 | Pembelian | Laporan Pembelian | reports.index | reports.view | Tab/registry laporan |
| 24 | Farmasi | Penjualan | sales.index | sales.view | POS dan riwayat penjualan |
| 25 | Farmasi | Approval | approvals.index | salah satu permission approve | Approval center lintas domain |
| 26 | Farmasi | Resep | prescriptions.index | prescriptions.view | Resep dan verifikasi |
| 27 | Farmasi | Persediaan | stocks.index | stocks.view | Saldo, movement, adjustment, opname |
| 28 | Farmasi | Monitoring ED | expired-products.index | stocks.view | Monitoring expiry |
| 29 | Farmasi | Opening Stock | opening-stocks.index | stocks.view | Saldo awal |
| 30 | Farmasi | Gudang | warehouses.index | warehouses.view | Gudang dan mapping |
| 31 | Farmasi | Transfer Gudang | warehouse-transfers.index | warehouse-transfers.view | Transfer lifecycle |
| 32 | Farmasi | Retur | returns.index | returns.view | Customer dan supplier return |
| 33 | Klinik | Antrian | queues.index | queues.view | Queue dashboard/workflow |
| 34 | Klinik | Pemeriksaan | examinations.index | examinations.view | SOAP/vital/assessment |
| 35 | Klinik | Rekam Medis | medical-records.index | medical-records.view | Timeline, attachment, audit |
| 36 | Klinik | Master Shift | shifts.index | shifts.view | Shift dan sesi harian |
| 37 | Klinik | Absensi | attendance.index | attendance.view | Record dan request |
| 38 | Keuangan | Kas | cash.index | cash.view | Open/close/approval kas |
| 39 | Keuangan | Pencatatan Keuangan | financial-records.index | financial-records.view | Ledger dan operational expense |
| 40 | Keuangan | Hutang Supplier | supplier-debts.index | supplier-debts.view | Hutang dan pembayaran |
| 41 | Keuangan | Credit Note Supplier | credit-notes.index | credit-notes.view | Tautan kedua ke workspace yang sama |
| 42 | Keuangan | Piutang Pasien | patient-receivables.index | patient-receivables.view | Piutang dan pembayaran |
| 43 | Laporan | Analitik | analytics.index | analytics.view | Operational analytics dan customer-return BI |
| 44 | Laporan | Document Registry | documents.index | documents.view | Dokumen dan print history |
| 45 | Laporan | Document Templates | document-templates.index | documents.view | Template versioning |
| 46 | Laporan | Master Signature | document-signatures.index | documents.view | Penandatangan aktif |
| 47 | Laporan | Supplier Statement | supplier-account-statements.index | reports.view | Statement dan Supplier 360 |
| 48 | Laporan | Laporan | reports.index | reports.view | Report registry/tabs |
| 49 | Laporan | Import Export | import-export.index | import-export.view | Universal import/export |
| 50 | Pengaturan | Role | roles.index | roles.view | RBAC role |
| 51 | Pengaturan | Permission | permissions.index | permissions.view | RBAC permission |
| 52 | Pengaturan | System Setting | settings.index | settings.view | 140 setting + backup/restore |
| 53 | Pengaturan | Customer Type | customer-types.index | settings.view | Tipe pelanggan dan diskon default |
| 54 | Pengaturan | Audit Trail | audit-trails.index | audit-trails.view | Viewer audit |

Tidak ada third-level navigation permanen. Subfungsi tampil sebagai tab, section, action button, drawer/detail, atau modal dalam workspace induk.

## 4. Workflow Inventory

### 4.1 Katalog lifecycle/status aktual

| Domain | Nilai status/type aktual |
|---|---|
| Attendance record | checked_in, on_break, checked_out |
| Attendance request | pending, approved, rejected; type leave, permit, overtime |
| Branch/user/doctor/pharmacist/supplier/medicine/warehouse/shift | active, inactive |
| Cash | open, pending_approval, approved, rejected |
| Credit Note | active, partial, used, expired, cancelled |
| Credit Note ledger | registration, usage, adjustment, expired, cancelled, opening_balance |
| Document Registry | generated, published, archived, superseded, voided |
| Medical examination | draft, completed, cancelled |
| Membership | active, inactive, suspended, expired |
| Patient queue | waiting, called, serving, finished, skipped, cancelled |
| Patient receivable | unpaid, installment, paid, overdue |
| Patient visit | registered, completed, cancelled |
| Prescription | draft, pending_verification, verified, cancelled |
| Purchase Request | draft, submitted, waiting_approval, approved, rejected, cancelled, converted_to_purchase_order, completed |
| Purchase Order | draft, submitted, approved, ordered, partially_received, fully_received, closed, received (legacy compatibility), cancelled |
| Supplier Invoice | draft, registered, verified, awaiting_payment, partially_paid, paid, cancelled |
| Supplier Payment | draft, verified, partially_paid, paid, cancelled |
| Return order | draft, waiting_approval, submitted, waiting_pharmacist_approval, waiting_owner_approval, pending, approved, waiting_pickup, shipping, sent_to_supplier, received_by_supplier, waiting_credit_note, completed, rejected, cancelled |
| Sale | paid, voided |
| Shift session | open, closed |
| Stock opname | pending_approval, completed, cancelled |
| Stock movement | initial, opening_stock, adjustment_in, adjustment_out, correction, opname, purchase, purchase_return, sale, sale_return, sale_void, transfer_in, transfer_out |
| Supplier debt | unpaid, partial, paid, overdue |
| Warehouse transfer | requested, approved, rejected, shipped, received, cancelled |
| Financial record | posted, voided; direction income, expense, payable, receivable, reversal |
| Financial payment | unpaid, partial, paid, cancelled |

### 4.2 Proses bisnis dan transisi

| ID | Proses | Alur aktual | Guard/output utama |
|---|---|---|---|
| WF-01 | Authentication web | login -> active check -> optional forced password change -> dashboard/POS -> timeout/logout | LoginHistory dan audit auth; kasir diarahkan ke POS |
| WF-02 | API token | login -> finite token -> ability + permission + branch check -> resource read -> logout/revoke | TTL 1-365 hari; wildcard/non-expiring/revoked/expired ditolak |
| WF-03 | User onboarding | create user -> assign role -> map branches -> set primary -> optional force password -> activate/deactivate | Primary branch wajib termasuk mapping; branch admin tidak boleh privilege escalation |
| WF-04 | PR | draft -> submitted -> waiting_approval atau approved otomatis -> approved/rejected/cancelled -> converted_to_purchase_order | Minimal satu item; hanya draft editable/delete; optimistic lock; history/audit |
| WF-05 | PO | draft -> submitted -> approved -> ordered -> partially_received -> fully_received -> closed | Transition linear; compatibility receive dapat memajukan draft/submitted/approved otomatis |
| WF-06 | Goods Receiving | pilih PO -> verifikasi item/batch/expiry/condition -> confirm over-delivery bila ada -> post stock -> receipt/history -> partial/full | Minimal satu qty; non-good/expired ditolak; idempotent; financial dicatat saat fully received |
| WF-07 | Procurement reconciliation | PO + receipts + supplier returns + official invoice + payments/CN -> compute mismatch -> verify | Read-only calculation; verification diaudit; invoice quantity resmi setelah invoice tersedia |
| WF-08 | Supplier Invoice | draft -> registered -> verified -> awaiting_payment -> partially_paid -> paid; cancel dari status aktif pra-settlement | Satu Goods Receipt/satu identity invoice; three-way mismatch informatif dan nonblocking |
| WF-09 | Supplier Payment | draft -> verified -> partially_paid atau paid; cancel hanya draft/verified | Invoice harus awaiting/partial, outstanding > 0, satu open payment, amount <= outstanding |
| WF-10 | Supplier payable | invoice settlement -> reuse/create SupplierDebt -> SupplierDebtPayment -> FinancialRecord -> update outstanding invoice | Debt identity supplier/PO/invoice harus konsisten; tidak boleh double debt |
| WF-11 | Supplier Return | draft -> waiting_approval -> waiting_pickup -> shipping -> waiting_credit_note -> completed | Stock berkurang hanya saat complete; source receipt wajib; qty tidak melebihi sisa returnable |
| WF-12 | Supplier Credit Note | return diterima supplier -> register CN -> active/partial -> used/expired/cancelled | Nilai > 0 dan <= return; ledger adalah sumber saldo; dapat offset purchase/debt |
| WF-13 | POS normal | pilih branch/cash/customer/type -> items -> pricing/tax/promo -> payment -> paid | FEFO stock decrease, cash expected, loyalty, financial record, receipt |
| WF-14 | POS prescription | examination/prescription -> pharmacist verification -> sale draft -> POS paid | Resep harus verified, branch/patient sama, item restricted mengikuti policy |
| WF-15 | POS approval | prescription restricted atau stock shortage -> ApprovalRequest pending -> approval center -> create sale dalam approval context | Approver harus sesuai matrix/permission dan branch |
| WF-16 | POS credit/mixed | credit -> patient receivable; mixed -> split payment rows | Credit wajib pasien; non-credit paid >= total; mixed tidak menerima credit/mixed sebagai child method |
| WF-17 | Sale void | paid -> voided | Restore stock, reverse expected cash/loyalty, buat financial reversal; butuh sales.delete |
| WF-18 | Customer Return | paid invoice + checklist + window + reason + exchange sale -> draft -> submitted -> pharmacist -> optional owner -> approved | Creator tidak boleh self-approve; owner bila amount di atas threshold |
| WF-19 | Customer Return inspection | approved -> waiting_inspection -> in_progress -> per-item sellable/quarantine/destroy -> inventory post -> final document -> completed | Semua item wajib hasil/catatan; duplicate posting ditolak; quarantine wajib warehouse cabang |
| WF-20 | Exchange settlement | return amount vs exchange total -> more_expensive/additional_payment_required, cheaper/refund_difference, equal/balanced | Cheaper tidak auto-refund; snapshot dan financial record dibuat |
| WF-21 | Stock adjustment | adjustment request -> langsung post oleh approver atau ApprovalRequest -> approve/reject | Negative stock diblok sesuai policy; stock identity dikunci |
| WF-22 | Stock opname | counted qty -> pending_approval -> approval -> correction movement/completed | Selisih belum mengubah stock sebelum approval |
| WF-23 | Warehouse transfer | requested -> approved/rejected -> shipped -> received | Source/destination berbeda; ship transfer_out, receive transfer_in |
| WF-24 | Opening stock | input saldo awal -> stock increase + opening movement -> cost reference | Tidak membuat purchase history atau last purchase price |
| WF-25 | Clinic queue | waiting -> called -> serving -> finished; skipped dapat recalled; cancel terminal | Nomor per branch/doctor/shift/date; invalid transition ditolak |
| WF-26 | Examination | draft -> completed/cancelled | Completed menyelesaikan queue; completed tidak editable/cancellable |
| WF-27 | Prescription | draft/pending_verification -> verified atau cancelled | Minimal satu item; stock policy divalidasi; verified immutable |
| WF-28 | Medical record | visit/exam/prescription timeline -> upload attachment -> update -> archive | Record tidak hard-delete; attachment privat dan audit per perubahan |
| WF-29 | Attendance | check_in -> break start/end -> check_out; request pending -> approved/rejected | Duplicate check-in ditolak; overtime approval memperbarui record |
| WF-30 | Shift/cash | open shift -> open cash -> transact -> close cash -> pending approval -> approved/rejected -> close shift | Satu sesi terbuka per branch/shift/date; cash tidak boleh dibuka pada shift closed |
| WF-31 | Receivable | create/manual atau dari credit sale -> installment -> paid/overdue | Payment tidak melebihi remaining; financial record disinkronkan, tidak diduplikasi |
| WF-32 | Report | filter -> generate/query -> registry mark -> preview/export -> audit | Tidak memutasi transaksi; metadata report dan filters disimpan |
| WF-33 | Document | generate -> publish -> new immutable version bila output berubah -> print/reprint -> archive/supersede | PDF storage, checksum/version, print count/history |
| WF-34 | Import | upload CSV -> parse row -> per-row validation/result | Hanya patients, medicines, suppliers; success/failed/error per row |
| WF-35 | Backup | permission/system schedule -> recovery lock -> reconcile attachment -> snapshot DB/storage -> signed manifest -> verified archive -> metadata | Publication journal mencegah recovery point parsial |
| WF-36 | Restore | validate archive/manifest/signature/schema/capacity -> maintenance -> stage -> DB/storage commit -> identity sync -> verify -> cleanup/reconcile | Rollback/journal dipertahankan bila interrupted; concurrent recovery diblok |

### 4.3 Aliran lintas modul dalam bentuk teks

- Procurement: Product/Supplier/Letter -> PR -> Approval -> PO -> Goods Receiving -> Stock/Price History -> Supplier Invoice -> Supplier Payment -> Supplier Debt Payment -> Financial Record -> Report/Document/Audit.
- Supplier exception: Goods Receiving over/under -> Reconciliation -> Supplier Return -> Supplier Receive -> Credit Note -> Ledger -> Purchase/Debt offset -> Financial Record.
- Sales: Patient/Customer Type/Prescription/Promotion -> POS -> Pricing/Tax -> Stock Movement -> Cash/Receivable -> Loyalty -> Financial Record -> Receipt/Registry/Audit.
- Customer return: Paid Sale -> Eligibility/Checklist -> Exchange Sale -> Approval -> Financial reversal/settlement -> Inspection -> Stock disposition -> Final document -> Report/BI/Audit.
- Clinic: Patient -> Visit -> Queue -> Examination -> Prescription -> Pharmacist verification -> POS -> Medical Record timeline.
- Inventory: Opening/Purchase/Return/Adjustment/Opname/Transfer/Sale/Void -> InventoryEngine -> MedicineStock -> StockMovement -> ED/low-stock analytics.
- Governance: Transaction -> AuditLog + status history -> ReportRegistry/DocumentRegistry -> Export/PrintHistory -> Dashboard/notification.
- Operations: System Setting -> policy/tax/pricing/print/backup behavior -> Scheduler -> Backup/Prune/Reconcile -> Recovery.

## 5. Business Rule Inventory

### 5.1 Security, ownership, dan transaksi

| ID | Aturan aktual | Bukti implementasi |
|---|---|---|
| BR-SEC-001 | Semua route bisnis web memakai auth, user.active, session.timeout, password.changed, dan branch.access. | routes/master.php, routes/web.php |
| BR-SEC-002 | Query model branch-aware membatasi data ke cabang user; user tanpa cabang mendapat data kosong, kecuali Super Admin/global role. | User, model concerns, ErpSecurityHardeningTest |
| BR-SEC-003 | Input foreign branch/object ditolak di middleware, policy, dan service, termasuk child relation dan attachment. | EnsureAccessibleBranchInput, policies, authorizeBranch |
| BR-SEC-004 | Permission route tidak menggantikan policy; operasi source model tetap melalui Gate/policy. | AppServiceProvider, controllers, PrintController |
| BR-SEC-005 | Role/permission sistem tidak boleh dihapus; admin cabang tidak boleh menaikkan role/permission di atas kewenangannya. | RoleService, PermissionService, UserService |
| BR-SEC-006 | User tidak boleh menghapus akun sendiri; inactive user tidak dapat login. | UserService, AuthenticationService |
| BR-SEC-007 | API memerlukan token ability dan user permission sekaligus; PII tetap branch-scoped. | AuthenticateApiToken, RequireApiAbility, API controllers |
| BR-SEC-008 | API token wajib finite, 1-365 hari, dan wildcard/non-expiring/revoked/expired ditolak. | AuthenticationService, ApiToken |
| BR-SEC-009 | Mutasi berisiko memakai DB transaction, row lock, TransactionRetry, idempotency, atau optimistic lock sesuai domain. | IdempotencyService, TransactionRetry, PR/Purchase/Sale/Return services |
| BR-SEC-010 | Idempotency key yang sama dengan payload berbeda ditolak; hasil transaksi pertama dikembalikan untuk replay identik. | IdempotencyService, ConcurrencyHardeningTest |
| BR-SEC-011 | File sensitif disimpan privat dan akses download/preview harus membuktikan branch/source ownership. | AttachmentLifecycleService, attachment controllers |

### 5.2 Master data dan konfigurasi

| ID | Aturan aktual | Bukti implementasi |
|---|---|---|
| BR-MST-001 | Kode identitas master yang ditetapkan unique tidak boleh duplikat; soft delete dipakai pada master tertentu. | FormRequest/Service Branch, Supplier, Medicine, Patient, Doctor, Pharmacist |
| BR-MST-002 | Primary user cabang wajib termasuk user mapping cabang. | BranchService/requests |
| BR-MST-003 | Primary branch user wajib termasuk branch_ids user. | UserService/requests |
| BR-MST-004 | Jam tutup harus setelah jam buka, kecuali shift/cabang mendukung cross-day atau hari ditutup. | Branch/Shift requests dan services |
| BR-MST-005 | Doctor schedule end time harus setelah start time; quota dan fee non-negatif. | Doctor requests/service |
| BR-MST-006 | Hanya satu Customer Type dapat menjadi default; default tidak boleh dihapus. | CustomerTypeController/model |
| BR-MST-007 | Produk inactive tidak boleh masuk PR, PO, POS, atau import transaksi baru. | PurchaseRequestService, PurchaseService, SaleService, ImportExportService |
| BR-MST-008 | Supplier inactive tidak boleh dipakai untuk PO baru. | PurchaseService.activeSupplierForTransaction |
| BR-MST-009 | Non-medicine dapat melewati field obat-spesifik; prescription policy hanya berlaku pada ProductType medicine. | Medicine request, SaleService |
| BR-MST-010 | Produk tanpa fraction sale hanya menerima quantity integer dan unit penjualan yang ditetapkan. | SaleService |
| BR-MST-011 | Cost reference priority adalah valid purchase history -> opening stock -> manual -> none. Cancelled purchase diabaikan. | CostReferenceEngine |
| BR-MST-012 | Manual pricing tidak ditimpa pembelian; recommendation memperbarui rekomendasi; automatic memperbarui selling price. | PricingEngine |
| BR-MST-013 | Tax dihitung TaxEngine dari setting, tax class, dan supplier PKP; snapshot line dipertahankan. | TaxEngine, PurchaseService, SaleService |
| BR-MST-014 | Promotion dibatasi jenis, periode, target, minimum purchase, usage limit, dan branch. | PromotionService/requests |
| BR-MST-015 | Membership registration dan perubahan menghasilkan history; loyalty earn dari sale aktif, dapat redeem/adjust/expire, dan dibalik saat void. | MembershipService, LoyaltyPointService |

### 5.3 Procurement dan finance supplier

| ID | Aturan aktual | Bukti implementasi |
|---|---|---|
| BR-PRC-001 | PR hanya editable/delete saat draft dan harus memiliki minimal satu produk untuk submit. | PurchaseRequest model/service |
| BR-PRC-002 | Update PR memakai lock_version; stale draft ditolak untuk mencegah lost update. | PurchaseRequestService.update |
| BR-PRC-003 | Gudang PR harus terhubung dengan cabang melalui ownership atau mapping. | PurchaseRequestService.validateWarehouse |
| BR-PRC-004 | Approval PR mengikuti setting/matrix; bila tidak wajib, PR auto-approved. | PurchaseRequestService.submit |
| BR-PRC-005 | PR approved hanya boleh dikonversi sekali ke PO dan cabang keduanya harus dapat diakses. | PurchaseRequestService.convertToPurchaseOrder |
| BR-PRC-006 | Product insight PR mengabaikan stock expired dan menghitung current, reserved, available, active PO, sales 90 hari, stockout, supplier, lead time. | PurchaseRequestService.productInsight |
| BR-PRC-007 | PO transition resmi linear; invalid transition ditolak dan setiap perubahan memiliki status history/audit. | PurchaseService.canTransition |
| BR-PRC-008 | Receive compatibility dapat memajukan draft/submitted/approved ke ordered, tetapi tidak menerima fully received/closed/cancelled. | PurchaseService.advanceToOrderedForReceive |
| BR-PRC-009 | Receive minimal satu qty > 0; batch/expiry wajib bila dibutuhkan; item condition selain good tidak diposting. | PurchaseService.receiptItemPayload |
| BR-PRC-010 | Item yang sudah expired pada receipt date tidak boleh diposting ke stock operasional. | PurchaseService.receiptItemPayload |
| BR-PRC-011 | Over delivery memerlukan action accept_full; under/over dicatat sebagai exception dan audit. | PurchaseService.deliveryExceptionSummary |
| BR-PRC-012 | Partial/multi receive menambah cumulative received dan hanya fully_received bila seluruh item mencapai ordered qty. | PurchaseService.receive |
| BR-PRC-013 | Purchase financial record dibuat setelah fully received, bukan saat draft/submit. | FinancialRecordingService |
| BR-PRC-014 | Harga pembelian valid memperbarui price history/cost reference satu kali per item. | PurchaseService.recordPurchasePriceOnce |
| BR-PRC-015 | Paid amount PO tidak boleh melebihi grand total; cash/bank allocation membentuk payment status unpaid/partial/paid. | PurchaseService.paymentAllocation |
| BR-PRC-016 | Edit non-payment tidak menghapus payment existing ketika browser mengirim field payment kosong. | PurchaseService.shouldPreserveExistingPayment |
| BR-PRC-017 | Invoice Supplier hanya dapat dibuat dari Goods Receipt yang belum terikat invoice lain; nomor legacy/source harus konsisten. | SupplierInvoiceService |
| BR-PRC-018 | Three-way mismatch ditampilkan sebagai informasi dan tidak memblokir verify. | SupplierInvoiceService.lineSnapshot/verify |
| BR-PRC-019 | Invoice lifecycle adalah draft -> registered -> verified -> awaiting_payment; create/register/verify tidak membuat payment atau financial record. | SupplierInvoiceService |
| BR-PRC-020 | Invoice dapat cancel sebelum paid; paid/outstanding state dikendalikan settlement payment. | SupplierInvoice model/service |
| BR-PRC-021 | Payment hanya untuk invoice awaiting_payment/partially_paid dengan outstanding > 0 dan tidak cancelled/paid. | SupplierPaymentService.assertInvoiceCanReceivePayment |
| BR-PRC-022 | Satu invoice hanya boleh memiliki satu payment draft/verified yang terbuka. | SupplierPaymentService.assertNoOpenPayment |
| BR-PRC-023 | Amount payment harus > 0 dan <= outstanding invoice. | SupplierPaymentService.validatedAmount |
| BR-PRC-024 | Settlement hanya dari verified, menggunakan/reuse SupplierDebt, dan remaining debt harus sama dengan outstanding invoice. | SupplierPaymentService.settle |
| BR-PRC-025 | Partial settlement mengubah invoice/payment ke partial; settlement terakhir ke paid tanpa debt duplikat. | SupplierPaymentService.settle |
| BR-PRC-026 | Payment settled tidak dapat dibatalkan dari modul operasional. | SupplierPayment model/service |
| BR-PRC-027 | Supplier return wajib source Goods Receipt dan qty tidak boleh melebihi sisa source yang belum diretur. | ReturnOrderService.create |
| BR-PRC-028 | Supplier return hanya mengurangi stock pada complete, setelah alur approval/shipping/supplier receive. | ReturnOrderService.complete/applyInventory |
| BR-PRC-029 | Supplier return policy mengenai dokumen, expired, remaining ED, dan window menghasilkan warning, bukan rule engine baru. | ReturnOrderService.supplierReturnPolicyWarnings |
| BR-PRC-030 | Credit Note value harus > 0 dan tidak lebih dari return value; ledger menentukan balance. | ReturnOrderService, CreditNoteService |
| BR-PRC-031 | Credit Note aktif/partial dapat digunakan untuk PO atau hutang; cancel purchase me-release usage. | CreditNoteService, PurchaseService |
| BR-PRC-032 | Payment hutang/piutang tidak boleh melebihi remaining; financial record existing disinkronkan, tidak diduplikasi. | SupplierDebtService, PatientReceivableService |

### 5.4 Sales, return pelanggan, inventory, dan klinik

| ID | Aturan aktual | Bukti implementasi |
|---|---|---|
| BR-SAL-001 | POS membutuhkan branch yang dapat diakses; cash session opsional tetapi bila dipilih harus open dan satu cabang. | SaleService.cashSession |
| BR-SAL-002 | Unit price kosong memakai PricingEngine/customer type; discount manual mengikuti enable_sales_discount. | SaleService.createItems |
| BR-SAL-003 | FEFO memilih batch non-expired lebih dahulu; expired stock tidak dihitung sebagai stok jual. | SaleService, InventoryEngine |
| BR-SAL-004 | Stock shortage mengikuti policy deny/approval/allow; approval context hanya dapat dipakai approver sah. | SaleService |
| BR-SAL-005 | Produk wajib resep ditentukan requires_prescription/klasifikasi; policy reject/warning/approval. | SaleService.requiresPrescriptionPolicy |
| BR-SAL-006 | Prescription sale hanya memakai prescription verified dengan patient/branch sama; non-prescription tidak boleh membawa reference prescription. | SaleService.prescription/validateTransactionType |
| BR-SAL-007 | Non-credit payment harus menutup grand total; credit wajib patient dan membuat receivable sebesar sisa. | SaleService.create |
| BR-SAL-008 | Mixed payment hanya cash/QRIS/transfer/debit/credit card/e-wallet dan jumlah row menjadi paid amount. | SaleService.paymentRows |
| BR-SAL-009 | Sale paid langsung mengurangi stock, menambah expected cash, loyalty, dan financial income. | SaleService.create |
| BR-SAL-010 | Void hanya untuk sale paid, mengembalikan stock, expected cash, loyalty, dan mencatat reversal. | SaleService.void |
| BR-RET-001 | Customer Return source wajib invoice paid dan bukan void; foreign invoice diperlakukan tidak ditemukan. | ReturnOrderService.customerReturnSale |
| BR-RET-002 | Return date tidak boleh sebelum sale date dan harus di dalam configurable window; default same day. | ReturnOrderService.customerReturnEligibility |
| BR-RET-003 | Checklist wajib mengikuti setting invoice, receipt, packaging, seal, box, accessories. | PolicyEngine, ReturnOrderService.customerReturnChecklist |
| BR-RET-004 | Semua item customer return wajib alasan aktif dan qty <= remaining returnable. | ReturnOrderService |
| BR-RET-005 | Exchange sale wajib paid, berbeda dari source, satu branch, dan patient sama bila source memiliki patient. | ReturnOrderService.exchangeSale |
| BR-RET-006 | Settlement: exchange lebih mahal menghasilkan additional payment required; lebih murah mencatat refund difference tanpa auto refund; sama balanced. | ReturnOrderService.exchangeSettlement |
| BR-RET-007 | Creator customer return tidak boleh menyetujui transaksi sendiri. | ReturnOrderService.ensureCustomerReturnApprover |
| BR-RET-008 | Pharmacist approval mengikuti setting; owner approval diperlukan bila max nilai settlement/return/subtotal > threshold. | ReturnOrderService |
| BR-RET-009 | Inspection tidak boleh dimulai sebelum approval final dan catatan inspection wajib. | ReturnOrderService.startInspection |
| BR-RET-010 | Semua item wajib disposition sellable/quarantine/destroy dan catatan; quarantine wajib warehouse cabang. | ReturnOrderService.applyCustomerInspectionItem |
| BR-RET-011 | Sellable kembali ke source warehouse; quarantine menambah stock lokasi quarantine; destroy tidak menambah/menghapus stock langsung. | ReturnOrderService |
| BR-RET-012 | Inventory posting customer return hanya sekali; duplicate posting diblok dan diaudit. | ReturnOrderService.assertCustomerReturnInventoryCanPost |
| BR-RET-013 | Completed memerlukan settlement, approval lock, inspection, inventory posting, dan final document registry. | ReturnOrderService.assertCustomerReturnCompletionReady |
| BR-INV-001 | Stock adjustment out tidak boleh negatif kecuali policy/approval mengizinkan stock minus. | StockService, InventoryEngine |
| BR-INV-002 | Stock correction menyimpan final quantity, bukan delta input. | StockService |
| BR-INV-003 | Opname tidak mengubah stock sebelum approval; approval membuat movement correction. | StockService |
| BR-INV-004 | Opening stock menambah inventory/cost reference tetapi tidak membuat purchase history. | OpeningStockService |
| BR-INV-005 | Warehouse transfer source/destination harus valid dan berbeda; inventory dipindah pada ship/receive. | WarehouseTransferService |
| BR-CLI-001 | Queue number unik per branch, doctor, shift, dan date; invalid transition ditolak. | PatientQueueService |
| BR-CLI-002 | Examination completion menyelesaikan linked queue dan completed record immutable. | MedicalExaminationService |
| BR-CLI-003 | Examination memerlukan subjective complaint dan assessment; vital signs memiliki batas numeric. | Examination FormRequest |
| BR-CLI-004 | Prescription minimal satu item; pending dapat diverifikasi pharmacist; verified immutable. | PrescriptionService |
| BR-CLI-005 | Medical record timeline menggabungkan visit, examination, prescription, attachment; archive tidak hard-delete. | MedicalRecordService |
| BR-CLI-006 | Duplicate attendance check-in ditolak; break harus berada di antara check-in/out; approved overtime memperbarui record. | AttendanceService |

### 5.5 Governance, report, document, dan recovery

| ID | Aturan aktual | Bukti implementasi |
|---|---|---|
| BR-GOV-001 | Model create/update/delete oleh authenticated user dicatat global; lifecycle penting mencatat event domain eksplisit. | AppServiceProvider, AuditTrailService |
| BR-GOV-002 | Report generation/export hanya menambah metadata registry/audit dan tidak mengubah transaksi. | ReportService |
| BR-GOV-003 | Document output immutable; perubahan source/output membuat version baru dan versi lama dapat superseded. | DocumentRegistryService |
| BR-GOV-004 | Print attempt/success/failed/reprint dicatat pada audit dan DocumentPrintHistory. | ReceiptService, PrintController |
| BR-GOV-005 | Final customer-return document hanya boleh dibuat setelah completed dan tanpa governance warning. | ReturnOrderService.validateCustomerReturnDocumentGeneration |
| BR-GOV-006 | Import CSV memproses per row dan melaporkan success/failed/error; product/supplier inactive tidak boleh menghasilkan transaksi parsial. | ImportExportService |
| BR-GOV-007 | Export besar tidak boleh silent truncate; Excel mempertahankan semua row, PDF besar ditolak eksplisit bila melewati guard. | ImportExportService/tests |
| BR-REC-001 | Backup/restore serialized oleh recovery lock dan menunggu attachment reconciliation. | DatabaseBackupService |
| BR-REC-002 | Recovery set memuat database dan storage terkonfigurasi, signed manifest, per-entry checksum, archive checksum, schema fingerprint, identity plan. | DatabaseBackupService |
| BR-REC-003 | Tampered/unknown-signature/incomplete/incompatible recovery set ditolak sebelum mutasi. | DatabaseBackupService.verifyManifest |
| BR-REC-004 | Restore berjalan dalam maintenance, staging, transaction/journal, post-restore validation, identity synchronization. | DatabaseBackupService.restoreRecoverySet |
| BR-REC-005 | Interruption pre-commit di-rollback; interruption post-commit dipertahankan untuk reconciliation; maintenance dapat tetap aktif sampai identity konsisten. | RecoveryHardeningTest |
| BR-REC-006 | Retention backup mengikuti setting; scheduled backup/prune tidak overlap dan on one server. | routes/console.php |

## 6. Permission Inventory

### 6.1 Model permission

Permission dibentuk oleh `PermissionSeeder` sebagai produk silang 41 modul dan 8 tindakan. Total seed adalah 328 permission. Route memakai 156 nama permission unik; permission lain tetap tersedia untuk policy, UI action, dan perluasan operasional. Keberadaan permission dalam seed tidak dengan sendirinya berarti route untuk seluruh tindakan tersebut tersedia.

| Dimensi | Nilai aktual |
|---|---|
| Modul (41) | dashboard, users, roles, permissions, branches, doctors, pharmacists, suppliers, procurement-letters, return-reasons, medicines, stocks, warehouses, warehouse-transfers, purchases, purchase-requests, supplier-invoices, supplier-payments, supplier-debts, credit-notes, documents, sales, patient-receivables, cash, financial-records, shifts, queues, examinations, medical-records, attendance, analytics, import-export, returns, memberships, loyalty-points, promotions, patients, prescriptions, reports, settings, audit-trails |
| Tindakan (8) | view, create, edit, delete, approve, print, export, report |
| Format nama | `{module}.{action}` |
| Enforcement web | Route middleware `permission:*`, Gate `permission`, policy, dan branch scope |
| Enforcement API | API token, ability, permission user, throttle, dan branch scope |

### 6.2 Permission menurut area kerja

| Area | Permission route/aksi yang ditemukan | Batas akses penting |
|---|---|---|
| Dashboard | dashboard.view | Query dibatasi cabang yang dapat diakses user |
| Access control | users.*, roles.*, permissions.* | Anti privilege escalation; role/permission delete dilindungi policy |
| Master organisasi | branches.*, doctors.*, pharmacists.*, suppliers.* | Branch mapping dan ownership attachment diterapkan |
| Master procurement | procurement-letters.*, return-reasons.* | CRUD mengikuti permission tindakan |
| Produk dan persediaan | medicines.*, stocks.*, warehouses.*, warehouse-transfers.* | Adjustment/opname/approve dan transfer approve memiliki policy khusus |
| Procurement | purchases.*, purchase-requests.*, supplier-invoices.*, supplier-payments.*, supplier-debts.*, credit-notes.* | Approval, receive, verify, settle, cancel, export, report diperiksa per route/service |
| Penjualan | sales.*, cash.*, patient-receivables.* | POS, void, cash session, dan receivable mengikuti branch dan status |
| Retur | returns.* | Policy memisahkan submit, approve, reject, inspection, send/receive, credit note, complete |
| Klinik | patients.*, queues.*, examinations.*, medical-records.*, prescriptions.* | Doctor/pharmacist role dibatasi pada fungsi klinis terkait |
| Workforce | shifts.*, attendance.* | Open/close session dan approval attendance request terpisah |
| Customer engagement | memberships.*, loyalty-points.*, promotions.* | CRUD/transaksi point dikendalikan policy |
| Keuangan | financial-records.*, supplier-debts.*, patient-receivables.*, credit-notes.* | Posting domain dilakukan service; input manual hanya operational expense |
| Governance | documents.*, reports.*, audit-trails.*, settings.* | Download/print/export/backup/restore memiliki guard tambahan |
| Data exchange/BI | import-export.*, analytics.*, reports.* | Target/format, branch filter, report definition, dan audit diperiksa |

### 6.3 Role sistem

| Role | Cakupan aktual dari seeder |
|---|---|
| Super Admin | Seluruh 328 permission |
| Owner | Seluruh permission `view`, `report`, dan `export`, ditambah `returns.approve` |
| Admin Pusat | Seluruh permission kecuali `roles.delete` dan `permissions.delete` |
| Admin Cabang | Seluruh tindakan untuk modul operasional yang disediakan seeder: dashboard, user, dokter, apoteker, supplier, procurement letter, return reason, medicine, stock, warehouse, warehouse transfer, purchase, PR, supplier invoice/payment/debt, credit note, document, sale, patient receivable, cash, financial record, shift, queue, examination, medical record, attendance, analytics, import-export, return, membership, loyalty, promotion, patient, prescription, report |
| Purchasing | dashboard.view; supplier/procurement-letter/return-reason/medicine/stock/warehouse view; purchase, PR, supplier invoice, dan return view/create/edit/delete/export |
| Dokter | dashboard; patient view/create/edit; membership/loyalty/promotion view; queue view/edit; examination view/create/edit; medical-record view/create/edit; attendance view/create; prescription view/create/edit |
| Apoteker | dashboard; medicine/stock/return/medical-record/attendance/prescription view; returns.approve; attendance.create; prescriptions.edit dan prescriptions.approve |
| Kasir | dashboard; sales view/create; prescription/queue view; cash view/create/edit; shift view |
| Supervisor | Seluruh modul dengan tindakan view, approve, report, dan export |

Role menentukan permission awal; keputusan akhir tetap melalui middleware, Gate/policy, branch ownership, lifecycle guard, dan business rule service. Super Admin bukan bypass untuk validasi status, integritas transaksi, atau branch input yang tidak sah.

### 6.4 Policy inventory

| Policy | Method aktual |
|---|---|
| AttendanceRecordPolicy | viewAny, view, create, update, delete |
| AttendanceRequestPolicy | viewAny, view, create, update, approve |
| AuditLogPolicy | viewAny, view |
| BranchPolicy | viewAny, view, create, update, delete |
| CashSessionPolicy | viewAny, view, open, close, approve |
| CreditNotePolicy | viewAny, view, create, update, delete, export |
| DoctorPolicy | viewAny, view, create, update, delete |
| DocumentRegistryPolicy | viewAny, view, create, update, delete, export |
| DocumentSignaturePolicy | viewAny, view, create, update, delete |
| DocumentTemplatePolicy | viewAny, view, create, update, delete, export |
| LoyaltyPointTransactionPolicy | viewAny, view, create, update, delete |
| MedicalExaminationPolicy | viewAny, view, create, update, delete |
| MedicalRecordAttachmentPolicy | viewAny, view, create, update, delete |
| MedicinePolicy | viewAny, view, create, update, delete |
| MedicineStockPolicy | viewAny, view, adjust, opname |
| MembershipLevelPolicy | viewAny, view, create, update, delete |
| PatientMembershipPolicy | viewAny, view, create, update, delete |
| PatientPolicy | viewAny, view, create, update, delete |
| PatientQueuePolicy | viewAny, view, create, update, delete |
| PatientReceivablePolicy | viewAny, view, create, update, delete |
| PermissionPolicy | viewAny, view, create, update, delete |
| PharmacistPolicy | viewAny, view, create, update, delete |
| PrescriptionPolicy | viewAny, view, create, update, verify, delete |
| ProcurementLetterPolicy | viewAny, view, create, update, delete |
| PromotionPolicy | viewAny, view, create, update, delete |
| PurchaseOrderPolicy | viewAny, view, create, update, receive, delete |
| PurchaseRequestPolicy | viewAny, view, create, update, approve, delete, export |
| ReturnOrderPolicy | viewAny, view, create, update, submit, approve, reject, send, receive, creditNote, complete, startInspection, completeInspection, delete |
| ReturnReasonPolicy | viewAny, view, create, update, delete |
| RolePolicy | viewAny, view, create, update, delete |
| SalePolicy | viewAny, view, create, delete |
| ShiftPolicy | viewAny, view, create, update, delete |
| SupplierDebtPolicy | viewAny, view, create, update, delete |
| SupplierInvoicePolicy | viewAny, view, create, update, verify, cancel, export |
| SupplierPaymentPolicy | viewAny, view, create, update, verify, settle, cancel, export |
| SupplierPolicy | viewAny, view, create, update, delete |
| SystemSettingPolicy | viewAny, update, createBackup, restoreBackup |
| UserPolicy | viewAny, view, create, update, resetPassword, setStatus, delete |
| WarehouseMappingPolicy | viewAny, view, create, update, delete |
| WarehousePolicy | viewAny, view, create, update, delete |
| WarehouseTransferPolicy | viewAny, view, create, update, delete, approve |

### 6.5 Middleware dan guard

| Komponen | Scope | Tanggung jawab aktual |
|---|---|---|
| AuthenticateApiToken | API | Verifikasi token hash, expiry, revocation, user aktif, dan last-used metadata |
| RequireApiAbility | API | Memastikan ability token sesuai resource/action |
| ForceJsonResponse | API | Menormalkan response/error API menjadi JSON |
| CheckPermission | Web/API | Memeriksa permission user dan mendukung alternatif permission pada route |
| EnsureAccessibleBranchInput | Web/API | Menolak `branch_id`/input cabang di luar mapping user |
| EnsureUserIsActive | Web | Menolak sesi user nonaktif |
| EnsurePasswordIsChanged | Web | Memaksa pergantian password awal bila flag aktif |
| SessionTimeout | Web | Mengakhiri sesi idle sesuai konfigurasi |
| SecurityHeaders | Global | Menambahkan header keamanan HTTP pada response |
| Gate `permission` | Aplikasi | Jembatan pemeriksaan permission dari Blade/controller/service |
| Policy registration | Aplikasi | Memetakan 41 model/domain ke policy yang sesuai |

### 6.6 Branch dan ownership matrix

| Objek/input | Aturan akses aktual |
|---|---|
| Query list/dashboard/report | Dibatasi daftar cabang user kecuali scope pusat yang sah |
| Route model binding transaksi | Record cabang asing diperlakukan tidak ditemukan atau forbidden sesuai controller/policy |
| Input `branch_id` | Wajib termasuk cabang yang dapat diakses user |
| Primary branch user | Wajib merupakan salah satu branch mapping user |
| Warehouse | Wajib berada pada cabang transaksi untuk posting lokal |
| Attachment | Download/delete memeriksa domain owner, branch, dan permission source |
| API resource | Ability token tidak menggantikan permission user atau branch ownership |
| Cross-branch exchange/return | Ditolak oleh service walaupun ID sumber valid |

## 7. Validation Inventory

### 7.1 FormRequest registry

Seluruh 96 FormRequest berikut ditemukan pada `app/Http/Requests`. Kolom fokus merangkum kontrak input; detail transisi dan rule lintas-record tetap berada di service sebagaimana dicatat pada bagian 4 dan 5.

| Namespace (jumlah) | FormRequest aktual | Fokus input/validasi |
|---|---|---|
| Attendance (4) | ApproveAttendanceRequestRequest; CheckInAttendanceRequest; CheckOutAttendanceRequest; StoreAttendanceRequestRequest | Action approve/reject, catatan; branch/shift/waktu check-in; break/check-out; type leave/permit/overtime, rentang tanggal, alasan |
| Auth (4) | ForcePasswordChangeRequest; ForgotPasswordRequest; LoginRequest; ResetPasswordRequest | Password confirmation/strength; email; credential login; token reset dan password baru |
| Branch (2) | StoreBranchRequest; UpdateBranchRequest | Kode/nama/alamat/kontak/status, operating hours; uniqueness mengabaikan record saat update |
| Cash (3) | ApproveCashSessionRequest; CloseCashSessionRequest; OpenCashSessionRequest | Approve/reject dan note; saldo aktual/closing note; branch, shift session, opening balance |
| CustomerType (2) | StoreCustomerTypeRequest; UpdateCustomerTypeRequest | Nama/kode, discount, credit eligibility/limit, status; unique update-aware |
| Doctor (2) | StoreDoctorRequest; UpdateDoctorRequest | Identitas, SIP, specialization, contact, branch, schedule, user mapping, status |
| DocumentSignature (2) | StoreDocumentSignatureRequest; UpdateDocumentSignatureRequest | Signer/name/title, branch/module/type, image signature, status, validity |
| Examination (2) | StoreMedicalExaminationRequest; UpdateMedicalExaminationRequest | Queue/patient/doctor, complaint, assessment, diagnosis, vital signs, notes, status/action |
| Financial (1) | StoreOperationalExpenseRequest | Branch, expense category, amount, payment/account type, date, reference, note |
| ImportExport (1) | ImportMasterDataRequest | Target whitelist patients/medicines/suppliers dan file CSV dengan batas MIME/size |
| LoyaltyPoint (1) | StoreLoyaltyPointTransactionRequest | Patient/membership, earn/redeem/adjustment, points, reference, expiry/note |
| MedicalRecord (3) | ArchiveMedicalRecordAttachmentRequest; StoreMedicalRecordAttachmentRequest; UpdateMedicalRecordAttachmentRequest | Archive reason; patient/visit/category/title/file/date/note; metadata attachment |
| Medicine (5) | SimulateMedicinePricingRequest; StoreMedicineRequest; StoreMedicineSupportRequest; UpdateMedicineRequest; UpdateMedicineSupportRequest | Cost/markup/tax simulation; identity/product type/category/group/manufacturer/unit/barcode/rack/batch policy/prices/suppliers/status; support type dan option; uniqueness/update-aware |
| Membership (4) | StoreMembershipLevelRequest; StorePatientMembershipRequest; UpdateMembershipLevelRequest; UpdatePatientMembershipRequest | Level benefit/discount/point thresholds/status; patient, level, number, start/end/status; update-aware |
| Patient (3) | StorePatientRequest; StorePatientVisitRequest; UpdatePatientRequest | Identity, gender, birth/contact/address, branch/customer type; visit doctor/branch/date/complaint; unique medical record/contact update-aware |
| PatientReceivable (3) | StorePatientReceivablePaymentRequest; StorePatientReceivableRequest; UpdatePatientReceivableRequest | Receivable, amount/method/date/reference; patient/sale/branch/amount/due/status; update status/due/note |
| Permission (2) | StorePermissionRequest; UpdatePermissionRequest | Name/module/action/description; canonical uniqueness dan update-aware protection |
| Pharmacist (2) | StorePharmacistRequest; UpdatePharmacistRequest | Identity/SIPA/SIPTTK, user/branch, contact, validity, status, document uploads |
| Prescription (4) | GeneratePrescriptionFromExaminationRequest; StorePrescriptionRequest; UpdatePrescriptionRequest; VerifyPrescriptionRequest | Examination source; patient/doctor/branch/items/dose/frequency/duration/instruction; item update; pharmacist verification/note |
| ProcurementLetter (2) | StoreProcurementLetterRequest; UpdateProcurementLetterRequest | Letter number/title/type, supplier/branch, date/validity, product types, status |
| Promotion (2) | StorePromotionRequest; UpdatePromotionRequest | Code/name/type percent/nominal/buy-X-get-Y, value, period, product/customer scope, min transaction, quota, status |
| Purchase (3) | ReceivePurchaseRequest; StorePurchaseRequest; UpdatePurchaseRequest | Receipt identity/date/items qty/batch/expiry/condition/accept-full/attachments/idempotency; supplier/branch/order date/items/cost/tax/status; update-aware |
| PurchaseRequest (2) | StorePurchaseRequest; UpdatePurchaseRequest | Branch/warehouse/priority/needed date/reason/items qty/unit/cost/notes/attachments/idempotency; `lock_version` untuk update |
| Queue (2) | PatientQueueActionRequest; StorePatientQueueRequest | Action call/serve/finish/skip/recall/cancel dan reason; patient/doctor/branch/shift/date/visit data |
| ReturnOrder (2) | ApproveReturnOrderRequest; StoreReturnOrderRequest | Approval decision/note; type sale/purchase, source, reason, item qty/condition, exchange, settlement, checklist, support attachment |
| ReturnReason (2) | StoreReturnReasonRequest; UpdateReturnReasonRequest | Code/name/type/category, evidence/approval flags, status, description |
| Role (2) | StoreRoleRequest; UpdateRoleRequest | Name/description/permission IDs; unique role dan escalation guard |
| Sale (2) | StoreSaleRequest; VoidSaleRequest | Branch/patient/customer type/prescription/items/unit/fraction/discount/tax/payment split/idempotency; void reason |
| Shift (4) | CloseShiftSessionRequest; OpenShiftSessionRequest; StoreShiftRequest; UpdateShiftRequest | Closing data/note; shift/branch/opening data; master shift code/name/time/tolerance/status; update-aware |
| Stock (3) | StoreOpeningStockRequest; StoreStockAdjustmentRequest; StoreStockOpnameRequest | Branch/warehouse/product/batch/expiry/qty/cost/source; adjustment direction/qty/reason; opname counted rows and note |
| Supplier (2) | StoreSupplierRequest; UpdateSupplierRequest | Code/name/contact/address/tax/PKP/payment term/bank metadata/status; unique update-aware |
| SupplierDebt (3) | StoreSupplierDebtPaymentRequest; StoreSupplierDebtRequest; UpdateSupplierDebtRequest | Debt/amount/method/date/reference; supplier/invoice/branch/amount/due; status/due/note |
| SupplierInvoice (2) | StoreSupplierInvoiceRequest; UpdateSupplierInvoiceRequest | Goods receipt/supplier/branch/invoice number/date/due/subtotal/tax/discount/total/items/attachments/idempotency; draft update |
| SupplierPayment (2) | StoreSupplierPaymentRequest; UpdateSupplierPaymentRequest | Invoice/branch/amount/method/account/date/reference/attachments/idempotency; draft/verified update |
| System (2) | RestoreDatabaseBackupRequest; UpdateSystemSettingRequest | Recovery-set path/confirmation; typed settings, upload files, group-specific enum/range rules |
| User (3) | ResetUserPasswordRequest; StoreUserRequest; UpdateUserRequest | Password/confirmation/force-change; identity/email/username/role/branches/primary branch/status; unique update-aware |
| Warehouse (4) | StoreWarehouseMappingRequest; StoreWarehouseRequest; UpdateWarehouseMappingRequest; UpdateWarehouseRequest | Product/warehouse mapping and defaults; warehouse code/name/type/branch/status; uniqueness and same-branch relation |
| WarehouseTransfer (2) | RejectWarehouseTransferRequest; StoreWarehouseTransferRequest | Reject reason; source/destination warehouse, branch context, items qty/batch/note |

### 7.2 Pola validasi lintas modul

| Pola | Implementasi aktual |
|---|---|
| Required/nullable/type | Laravel rules untuk string, integer, numeric, boolean, date, array, file, email, URL |
| Referential integrity | `exists`/query scope untuk ID model; service memverifikasi active state dan branch ownership |
| Uniqueness | `unique` untuk code/email/username/document number/barcode dengan pengecualian record pada update |
| Nested rows | `items.*`, schedules, branches, permissions, product types, payments, attachments |
| Enum whitelist | Nilai status/type/method/action dibandingkan enum atau whitelist konfigurasi |
| Numeric boundary | Qty/amount/discount/tax/point > atau >= 0, percent dibatasi, pembayaran tidak melebihi outstanding |
| Date relationship | Expiry setelah tanggal transaksi, period end >= start, due date dan validity konsisten |
| Conditional required | Batch/expiry, patient, prescription, payment children, approval note, rejection reason, settlement field mengikuti konteks |
| Array distinct | Product, permission, branch, item, payment, dan relation ID duplikat ditolak bila relevan |
| Branch accessibility | Middleware memeriksa input; policy/service mengulang guard terhadap source dan target record |
| Lifecycle | Aksi hanya valid dari status tertentu; dilakukan service dalam transaction/lock |
| Idempotency | Sale, receipt, PR, invoice/payment, dan operasi penting memakai idempotency key atau duplicate identity guard |
| Concurrency | PR memakai `lock_version`; posting persediaan/settlement memakai transaction dan row lock |

### 7.3 Attachment validation

| Domain | Batas aktual | Tipe utama | Lifecycle |
|---|---:|---|---|
| Purchase Request | Maks. 10 file, masing-masing 10 MB | PDF, dokumen Office, image | stage -> bind -> publish/discard |
| Goods Receiving | Maks. 5 file, masing-masing 5 MB | JPG, PNG, WEBP, PDF | stage -> bind receipt -> private storage |
| Return | Maks. 5 file, masing-masing 20 MB | Image, PDF, video untuk bukti/inspection | domain ownership + reconciliation |
| Supplier Invoice | Maks. 10 file, masing-masing 10 MB | PDF dan image | private attachment lifecycle |
| Supplier Payment | Maks. 10 file, masing-masing 10 MB | PDF dan image | private attachment lifecycle |
| Medical Record | Maks. 5 MB per file | PDF, image, DOC, DOCX | create/update/archive; tidak hard-delete dari timeline |
| Pharmacist | Maks. 5 MB per dokumen | Dokumen izin/identity yang diizinkan | version/history dan owner check |
| Document Signature | Maks. 2 MB | Image signature | module/branch/type scoped |
| Document Template | Sesuai request template | File template yang didukung | versioned template storage |
| System branding | Sesuai group setting | Logo, favicon, receipt logo | validated setting upload |
| Generated document | Output PDF registry | PDF | immutable registry/version/publication |

### 7.4 Validasi yang sengaja berada di service

| Kategori | Contoh aktual |
|---|---|
| Active master data | Supplier, product, branch, warehouse, patient, pharmacist harus aktif sesuai transaksi |
| Ownership | Sale/PO/receipt/return/exchange/warehouse harus berasal dari cabang yang sama atau cabang yang diizinkan |
| Remaining quantity | Receive, return, debt, credit note, dan payment tidak boleh melebihi saldo/qty tersisa |
| Inventory eligibility | FEFO nonexpired, reserved/available stock, minus-stock policy, batch/expiry, sellable/quarantine/destroy |
| Approval matrix | Nilai, jenis transaksi, role approver, creator segregation, threshold owner/pharmacist |
| Financial integrity | Total/payment/outstanding, source reference, duplicate posting, reversal, account direction |
| Immutable state | Verified prescription, completed examination, published document, settled payment, posted inspection |
| Cross-document identity | Satu invoice per Goods Receipt, unique transaction key, document number sequence, source registry |
| Recovery integrity | Signature, checksum, schema fingerprint, capacity, archive contents, lock, maintenance state |

Validasi dokumentasi pada PROMPT-02 harus menjelaskan dua lapis tersebut: kesalahan bentuk input dari FormRequest dan penolakan proses bisnis dari service. Keduanya tidak boleh disederhanakan menjadi satu daftar field wajib.

## 8. Dashboard Inventory

| ID | Dashboard/surface | Filter/input | KPI, chart, tabel, dan output aktual | Sifat |
|---|---|---|---|---|
| DB-01 | Enterprise Dashboard (`/dashboard`) | Branch scope dari user | Purchase, receipt, sale, supplier return, customer return hari ini; pending approval; outstanding receiving; kartu user/system | Read-only, link ke workspace terkait |
| DB-02 | Procurement Command Center (`/procurement-dashboard`) | from, to, period daily/weekly/monthly/yearly, branch | 12 executive metric; 7 metrik hari ini; 5 metrik bulan; pipeline PR/PO/GR/invoice/payment/return/CN; module health; invoice outstanding/aging; payment health; supplier performance; top product; trend; stock health; insight/recommendation | Read-only, ekspor/print tersedia sesuai permission |
| DB-03 | Analytics Operasional (`/analytics`) | from, to, branch | Sales, revenue, examination, patient, low stock, expired, over-delivery, partial receiving, outstanding; 4 chart; top medicine/doctor/stock; rekomendasi berbasis rule | Read-only BI |
| DB-04 | Customer Return BI | date/period, branch, cashier, pharmacist, medicine, reason, status | Total return/exchange/value/net-sales impact/rate; completed/pending/rejected; trend daily-weekly-monthly-yearly; top product/reason/cashier/branch; aging; heatmap/comparison; insight/recommendation | Read-only BI, Excel/PDF |
| DB-05 | Purchase Request KPI | Branch/user scope | PR hari ini, menunggu persetujuan, disetujui, ditolak, siap dibuat PO; helper text; smart warning/recommendation; status timeline | Read-only KPI di workspace PR |
| DB-06 | Return Dashboard | Type/status/date/branch sesuai endpoint | Jumlah per lifecycle, aging, approval/inspection/settlement warning, customer-return governance | Read-only summary dengan drill-down |
| DB-07 | Supplier Invoice Summary | Date/branch/supplier/status | Total invoice, draft/registered/verified/awaiting/partial/paid/cancelled, mismatch dan outstanding | Read-only summary |
| DB-08 | Supplier Payment KPI | Date/branch/supplier/status | Draft, verified, partial, settled/paid, amount/outstanding dan health | Read-only summary |
| DB-09 | Credit Note Dashboard | Supplier/branch/status/expiry | Active/partial/used/expired/cancelled, balance, expiry reminder, ledger | Read-only dashboard dan ledger |
| DB-10 | Document Dashboard | Module/type/status/branch/date | Registry status, publication/version, print history, failed print indicator | Read-only governance |
| DB-11 | Queue Summary | Branch/doctor/shift/date | Waiting/called/serving/finished/skipped/cancelled dan nomor antrian | Read-only operational summary |
| DB-12 | Expired Product Summary | Supplier/category/product/status ED/branch/warehouse/date | Expired/near-expiry inventory, batch, qty, exposure | Read-only stock surveillance |
| DB-13 | Report Summary | Category/module/permission | Registry/available report, latest generation/export metadata | Read-only governance |
| DB-14 | Medical Timeline | Patient/visit/date/category | Visit, examination, prescription, attachment, audit chronology | Read-only longitudinal view dengan aksi attachment yang diizinkan |
| DB-15 | Supplier 360 dan Statement | Supplier, date range, branch | PO, receipt, invoice, payment, return, debt, credit note, opening/closing/running balance | Read-only account view; export/print tersedia |

Tidak ada AI model atau Recommendation Engine. Insight/rekomendasi pada dashboard dibentuk dari query dan rule service yang dapat ditelusuri. Semua angka mengikuti branch visibility dan permission user.

## 9. Report Inventory

### 9.1 Definisi report terdaftar

Legenda filter: `df/dt` = date from/to; `br` = branch; `sup` = supplier; `med` = medicine; `ct` = customer type. Format `-` berarti definisi tersebut tidak mendeklarasikan format export langsung pada `ReportService`, bukan berarti datanya tidak dapat dilihat.

| No. | Key dan judul | Category/module | Filter aktual | Format/permission |
|---:|---|---|---|---|
| 1 | `reports.operational-summary` - Ringkasan Operasional | operational/reports | df, dt, br, ct, med, product_type, category_id, brand, manufacturer_id, unit_id, batch_number, expired_to | -; reports.view |
| 2 | `reports.sales` - Laporan Penjualan | sales/sales | df, dt, br, ct | CSV; reports.view |
| 3 | `reports.customer-returns` - Customer Return | returns/returns | df, dt, br, ct, patient_id, cashier_id, pharmacist_id, med, return_status, reason | CSV, Excel, PDF; reports.view |
| 4 | `reports.customer-returns.exchange` - Exchange Settlement | returns/returns | Filter customer return | Excel, PDF; reports.view |
| 5 | `reports.customer-returns.net-sales` - Net Sales Impact | sales/reports | df, dt, br, ct | Excel, PDF; reports.view |
| 6 | `reports.customer-returns.cashier` - Cashier Performance | returns/returns | Filter return tanpa medicine | Excel, PDF; reports.view |
| 7 | `reports.customer-returns.product` - Product Return | returns/returns | Filter return termasuk med | Excel, PDF; reports.view |
| 8 | `reports.customer-returns.reason` - Return Reason | returns/returns | Filter return | Excel, PDF; reports.view |
| 9 | `reports.customer-returns.status` - Return Status | returns/returns | Filter return | Excel, PDF; reports.view |
| 10 | `reports.customer-returns.aging` - Return Aging | returns/returns | df, dt, br, cashier_id, pharmacist_id, return_status | Excel, PDF; reports.view |
| 11 | `reports.low-stocks` - Stok Minimum | inventory/stocks | br, med, product dimensions, batch, expiry | -; reports.view |
| 12 | `reports.near-expiry` - Mendekati Kedaluwarsa | inventory/stocks | br, med, product dimensions, batch, expiry | -; reports.view |
| 13 | `expired-products.report` - Monitoring ED | inventory/expired-products | sup, category, product, status_ed, br, warehouse_id, expired date range | -; stocks.view |
| 14 | `procurement.operational` - Operasional Procurement | procurement/purchases | status, br, sup, order_method | CSV, Excel, PDF; purchases.view |
| 15 | `goods-receiving.report` - Goods Receiving | procurement/goods-receipts | br, sup, receipt dates, invoice | CSV, Excel, PDF; purchases.view |
| 16 | `supplier-returns.report` - Supplier Return | returns/returns | type, status, br | CSV, Excel, PDF; returns.view |
| 17 | `credit-notes.report` - Credit Note | finance/credit-notes | sup, br, status, expired range | CSV, Excel, PDF; credit-notes.view |
| 18 | `credit-notes.ledger` - Credit Note Ledger | finance/credit-notes | sup, credit_note_id, entry_type, date range | -; credit-notes.view |
| 19 | `supplier-debts.report` - Hutang Supplier | finance/debts | sup, br, status, due range | CSV, Excel, PDF; supplier-debts.view |
| 20 | `supplier-account-statements.report` - Supplier Statement | finance/suppliers | sup, date range | CSV, Excel, PDF; suppliers.view |
| 21 | `analytics.dashboard` - Analytics Dashboard | dashboard/analytics | from, to, br | CSV, Excel, PDF; analytics.view |
| 22 | `analytics.customer-returns.dashboard` - Customer Return Dashboard | dashboard/analytics | from, to, br, cashier, pharmacist, med, reason, status | Excel, PDF; analytics.view |
| 23 | `analytics.customer-returns.insights` - Customer Return Insights | business-intelligence/analytics | Filter customer-return BI | Excel, PDF; analytics.view |
| 24 | `dashboard.enterprise` - Enterprise Dashboard | dashboard/dashboard | br | CSV, Excel, PDF; dashboard.view |
| 25 | `audit.viewer` - Audit Viewer | audit/audit-trails | event, module, user, from, to | -; audit-trails.view |
| 26 | `documents.registry` - Document Registry | governance/documents | document_type, module, status, br, from, to | CSV, Excel, PDF; documents.view |
| 27 | `reports.registry` - Report Registry | governance/reports | category, module | CSV, Excel, PDF; reports.view |
| 28 | `master-data.patients` - Master Pasien | master-data/patients | target, format | CSV, Excel, PDF; patients.view/import-export.export |
| 29 | `master-data.medicines` - Master Produk | master-data/medicines | target, format | CSV, Excel, PDF; medicines.view/import-export.export |
| 30 | `master-data.suppliers` - Master Supplier | master-data/suppliers | target, format | CSV, Excel, PDF; suppliers.view/import-export.export |

### 9.2 Alur report

`ReportController/AnalyticsController/domain controller -> ReportService definition -> query domain/AnalyticsService -> filter + branch scope -> preview/summary -> ReportRegistry/AuditTrail -> optional ImportExportService atau dedicated exporter -> CSV/Excel/PDF`.

| Tahap | Guard/output |
|---|---|
| Discovery | Hanya report definition yang terdaftar atau fallback yang eksplisit dapat diminta |
| Filter | Tipe/rentang tanggal, relation, status, product dimension, dan cabang divalidasi |
| Query | Query read-only dan mengikuti cabang yang dapat diakses |
| Summary | Count, amount, status breakdown, running balance, KPI atau trend sesuai report |
| Registry | Generation/export metadata dicatat pada ReportRegistry |
| Audit | Preview/generate/export menghasilkan audit event; tidak memutasi transaksi sumber |
| Output | Tabel HTML, CSV, Excel, atau PDF sesuai definition/route |

## 10. Print Inventory

### 10.1 Tipe print generik

| No. | Document type | Sumber data | Keluaran utama |
|---:|---|---|---|
| 1 | `sales.receipt` | Sale, items, payment, branch/customer | Struk penjualan thermal/A4/PDF |
| 2 | `sales.invoice` | Sale dan relasi invoice | Invoice penjualan A4/PDF |
| 3 | `purchases.order` | PurchaseOrder, items, supplier, branch | Purchase Order A4/PDF |
| 4 | `purchases.receipt` | GoodsReceipt, PO, items, batch/expiry | Bukti penerimaan A4/PDF |
| 5 | `returns.receipt` | ReturnOrder type sale/purchase | Bukti retur umum |
| 6 | `returns.customer-return-note` | Customer return, sale source, inspection | Nota retur pelanggan final |
| 7 | `returns.exchange-settlement-note` | Customer return + exchange sale/settlement | Nota penyelesaian tukar barang |
| 8 | `cash.session` | CashSession, shift, expected/actual | Ringkasan sesi kas |
| 9 | `cash.in` | Financial/cash source income | Bukti kas masuk |
| 10 | `cash.out` | Operational expense/cash source | Bukti kas keluar |
| 11 | `prescriptions.receipt` | Prescription, patient, doctor, pharmacist, items | Salinan resep |
| 12 | `prescriptions.label` | Prescription item/dosage/instruction | Label obat thermal |
| 13 | `stocks.opname` | StockOpname dan counted items | Dokumen stok opname |
| 14 | `reports.summary` | Report definition, filter, rows/summary | Ringkasan report A4/PDF |

### 10.2 Template, driver, dan route print

| Komponen | Nilai aktual |
|---|---|
| Template dasar | `thermal-58`, `thermal-80`, `A4` |
| Driver | browser, pdf, thermal58, thermal80, A4, network |
| Generic endpoint | config, status, preview, HTML, PDF, Excel, reprint, activity/history, network print |
| Paper/setting | paper size, margin, copy count, auto-print, preview, QR/barcode, header/footer, logo, network host |
| Authorization | Gate/policy dari source document, permission print/view, branch ownership |
| Governance | DocumentRegistry untuk output yang diregistrasi; DocumentPrintHistory untuk attempt/status |
| Audit event | print attempt, success, failed, dan reprint |
| Failure behavior | Error ditampilkan dan dicatat; failed print dapat muncul sebagai notifikasi operasional |

### 10.3 Dedicated print/output

| Surface | Output aktual | Catatan |
|---|---|---|
| Procurement Dashboard | Print/PDF ringkasan command center | Menggunakan filter dashboard aktif |
| Purchase Request | Print detail PR dan timeline/status | Status memakai label Bahasa Indonesia di view/output |
| Supplier Invoice | Print/PDF detail invoice dan mismatch/summary | Source tetap invoice resmi |
| Supplier Payment | Print/PDF voucher/detail pembayaran | Settlement status ditampilkan |
| Supplier Statement | Print/PDF account statement | Opening, debit, credit, running/closing balance |
| Credit Note | PDF/detail/ledger | Balance dan expiry metadata |
| Document Template | Preview/PDF document | Version/template/signature/registry governed |
| Document Registry | Download/print output tersimpan | Immutable version dan branch/source guard |

### 10.4 Print flow

`PrintController atau dedicated controller -> resolve document type/source -> authorize source + branch -> ReceiptService/template service -> render preview/HTML/PDF/Excel/network -> record attempt/result -> optional registry/publication -> audit`.

Nomor dokumen berasal dari `DocumentNumberService`/sequence, bukan dari print attempt. Reprint tidak membuat transaksi baru dan harus mempertahankan sumber, version, filter, serta identitas dokumen yang dicetak.

## 11. Export Inventory

### 11.1 Universal export target

| No. | Target | Sumber utama | Mode/filter | Format |
|---:|---|---|---|---|
| 1 | `patients` | Patient, branch, customer type/membership | List; search/status/branch/customer type | CSV, Excel, PDF |
| 2 | `medicines` | Medicine, category/group/manufacturer/unit/pricing | List; product dimension/status/search | CSV, Excel, PDF |
| 3 | `suppliers` | Supplier | List; status/search | CSV, Excel, PDF |
| 4 | `purchases` | PurchaseOrder, items, supplier, receipt summary | List/detail; status/date/branch/supplier | CSV, Excel, PDF |
| 5 | `purchase-requests` | PurchaseRequest, items, history | List/detail; status/priority/date/branch | CSV, Excel, PDF |
| 6 | `receives` | GoodsReceipt, items, PO | List/detail; date/branch/supplier/invoice | CSV, Excel, PDF |
| 7 | `supplier-returns` | ReturnOrder type purchase | List/detail; status/date/branch/supplier | CSV, Excel, PDF |
| 8 | `credit-notes` | CreditNote dan balance | List/detail; supplier/branch/status/expiry | CSV, Excel, PDF |
| 9 | `supplier-debts` | SupplierDebt dan payment | List/detail; supplier/branch/status/due date | CSV, Excel, PDF |
| 10 | `supplier-account-statements` | Supplier transaction ledger | Detail; supplier/date range | CSV, Excel, PDF |
| 11 | `customer-return-reports` | ReturnOrder type sale dan analytics | Report/detail; full customer-return filter | CSV, Excel, PDF sesuai definition |
| 12 | `reports` | ReportService/ReportRegistry | List/detail; report key dan definition filter | CSV, Excel, PDF sesuai definition |
| 13 | `document-registry` | DocumentRegistry | List/detail; module/type/status/branch/date | CSV, Excel, PDF |
| 14 | `business-intelligence` | AnalyticsService/customer-return BI | Dashboard/report filter | CSV/Excel/PDF sesuai endpoint |
| 15 | `dashboard` | Enterprise/procurement dashboard query | Branch/date/period filter | CSV, Excel, PDF |

Target dengan detail resolver aktual adalah purchases, purchase-requests, receives, supplier-returns, credit-notes, supplier-debts, supplier-account-statements, reports, document-registry, dan output BI terkait. Target lain terutama menghasilkan dataset list/summary.

### 11.2 Dedicated export route

| Modul | Export tambahan |
|---|---|
| Purchase Request | Export list/detail sesuai permission `purchase-requests.export` |
| Procurement Dashboard | Export KPI/pipeline/trend berdasarkan filter aktif |
| Supplier Invoice | Export daftar/detail invoice dan summary |
| Supplier Payment | Export daftar/detail pembayaran dan KPI |
| Supplier Statement | Export ledger supplier terpilih |
| Credit Note | Export daftar/detail/aging dan report |
| Reports | Preview/generate/export definition terpilih |
| Analytics | Export dashboard operasional dan customer-return BI |

### 11.3 Format dan layout

| Aspek | Implementasi aktual |
|---|---|
| Dasar spreadsheet | PHPOffice PhpSpreadsheet |
| CSV | Header konsisten dan row sesuai filter; format untuk pertukaran data |
| Excel | Judul/metadata/filter, heading tebal, border/alignment, width, auto-filter/freeze header, numeric/date/currency format |
| PDF | Spreadsheet dirender melalui writer PDF yang terintegrasi; orientation/paper disesuaikan jumlah/lebar kolom |
| Angka | Cell numeric dipertahankan sebagai angka; amount/currency memakai format Rupiah Indonesia pada output presentasi |
| Tanggal | Format tanggal Indonesia pada output presentasi; source filter tetap nilai tanggal terstruktur |
| Summary/footer | Ditambahkan bila dataset/report menyediakan summary; metadata export dan pagination mengikuti template output |
| Dataset besar | Excel mempertahankan seluruh row; PDF memiliki guard ukuran eksplisit agar tidak timeout/blank/silent truncate |
| Authorization | Target whitelist, target permission, source policy, filter dan branch scope |
| Governance | Export report/document penting dicatat pada registry/audit tanpa mengubah data transaksi |

### 11.4 Import yang ditemukan

| Target import | Format | Proses aktual |
|---|---|---|
| patients | CSV | Validasi header/row -> map field -> create/update sesuai aturan service -> hasil success/failed/error per row |
| medicines | CSV | Validasi master/relation/code/number -> proses per row -> laporan hasil |
| suppliers | CSV | Validasi identity/contact/status -> proses per row -> laporan hasil |

Tidak ditemukan import Excel/PDF atau import transaksi. Import bersifat terbatas pada tiga master data tersebut; kegagalan satu row dilaporkan dan tidak boleh disembunyikan sebagai keberhasilan penuh.

## 12. Screen Inventory

### 12.1 Workspace index (45)

Seluruh workspace berikut memakai layout aplikasi. Mayoritas list menggunakan DataTables/server-side pagination, search, filter, modal form/detail, badge status, confirmation, dan feedback toastr/SweetAlert. Kolom input mencatat kelompok data utama, bukan pengganti rules lengkap pada bagian 7.

| No. | Blade/workspace | Input utama | Filter/search/list | Output, relasi, dan aksi utama |
|---:|---|---|---|---|
| 1 | `master/analytics/index` | Date range, branch, period/filter BI | Filter tanggal/cabang; KPI dan tabel ranking | Operational/customer-return KPI, chart, insight, recommendation, export |
| 2 | `master/approvals/index` | Decision approve/reject, note | Status/type/module/requester/date | Approval queue/detail, source link, amount/threshold, approver trail |
| 3 | `master/attendance/index` | Check-in/break/check-out; leave/permit/overtime request; approval | Branch, shift, user, type, status, date | Attendance record, request timeline, approve/reject, session relationship |
| 4 | `master/audit-trails/index` | Read-only filter | Event, module, user, date range, free search | Actor, before/after/context/IP/time; detail audit; no mutation |
| 5 | `master/branches/index` | Code, name, contact, address, status, operating hours | Status dan search code/name/city | Branch list/detail, CRUD, user/warehouse relation indicator |
| 6 | `master/cash/index` | Open balance, closing actual, note, approve/reject | Branch, shift/session, cashier, status, date | Expected vs actual, variance, cash flow, lifecycle action, print |
| 7 | `master/credit-notes/index` | Register/adjust/use/cancel metadata sesuai action | Supplier, branch, status, expiry, date, search number | KPI, balance, ledger, expiry warning, dashboard, PDF/export |
| 8 | `master/customer-types/index` | Code/name, discount, credit eligibility/limit, status | Status dan search | Customer type CRUD, patient/sale pricing relation |
| 9 | `master/doctors/index` | Identity, SIP, specialization, contact, branch, user, schedule, status | Branch, specialization, status, search | Doctor CRUD/detail, schedule dan queue/examination relation |
| 10 | `master/documents/index` | Archive/publish/print action metadata | Type, module, status, branch, date, search number | Registry list, version/status, source link, download, print history, archive, export |
| 11 | `master/document-signatures/index` | Signer, title, type/module, branch, validity, signature image, status | Module, branch, status, validity, search | Signature master CRUD/preview; template/document relation |
| 12 | `master/document-templates/index` | Name/code, document type/module, branch, template file/content, version/status | Type, module, branch, status, search | Template CRUD, preview/PDF, signature relation, version metadata |
| 13 | `master/examinations/index` | Queue/patient/doctor, complaint, assessment, diagnosis, vital signs, notes | Branch, doctor, patient, status, date, search | Draft/detail/complete/cancel; prescription generation; medical timeline relation |
| 14 | `master/expired-products/index` | Read-only filters/action link | Supplier, category, product, ED status, branch, warehouse, expiry range | Batch/expiry/qty/value summary, dashboard/report, stock drill-down |
| 15 | `master/financial-records/index` | Operational expense category/amount/account/method/date/reference/note | Direction/type/status/branch/date/search | Posted/voided financial ledger, source link, summary; manual expense entry only |
| 16 | `master/import-export/index` | Import target/file CSV; export target/format/mode/record/filter | Target, format, detail ID, report parameters | Template/download, import row result, export file, progress/error summary |
| 17 | `master/loyalty-points/index` | Patient/membership, transaction type, points, reference, expiry, note | Patient, type, date, expiry, search | Point balance/history, earn/redeem/adjust, source relation |
| 18 | `master/medical-records/index` | Patient/visit/category/title/date/file/note; archive reason | Patient, visit, category, date, status/search | Longitudinal timeline, attachment preview/download/archive, examination/prescription/audit relation |
| 19 | `master/medicines/index` | Product identity/type/category/group/manufacturer/unit/barcode/rack, batch/expiry policy, tax/pricing, supplier, status | Product dimension, status, supplier, low stock, search code/name/barcode | Product CRUD/detail, price simulation/history, purchase history, support-master tabs |
| 20 | `master/memberships/index` | Level benefit/discount/points/status; patient enrollment/number/period/status | Level, member status, patient, expiry, search | Level and patient membership tabs, history, loyalty/customer-type relation |
| 21 | `master/opening-stocks/index` | Branch, warehouse, product, batch, expiry, qty, cost, source, reference/note | Branch, warehouse, product, source, date/search | Opening stock rows, resulting stock movement/cost reference, no edit after posting |
| 22 | `master/patient-receivables/index` | Patient/sale/amount/due/status/note; payment amount/method/date/reference | Patient, branch, status, due/date, search | Outstanding/aging, installment/payment history, sale/source and financial relation |
| 23 | `master/patients/index` | Identity, medical record number, gender/birth/contact/address, branch/customer type; visit input | Branch, status, customer type, membership, search identity/contact | Patient CRUD/detail, visit, membership/loyalty/queue/medical record relation, export |
| 24 | `master/pharmacists/index` | Identity, SIPA/SIPTTK, contact, user, branch, validity/status, document files | Branch, status, permit validity, search | Pharmacist CRUD/detail, document download, permit history, return/prescription relation |
| 25 | `master/prescriptions/index` | Patient/doctor/branch/examination, medicine items, dose/frequency/duration/instruction; verification note | Branch, doctor, patient, pharmacist, status, date/search | Draft/edit/verify/cancel, item detail, label/receipt print, examination/sale relation |
| 26 | `master/procurement-dashboard/index` | From/to, period, branch | Filter dashboard; pipeline/status drill-down | Executive KPI, module health, trends, aging, supplier/product ranking, insight, print/export |
| 27 | `master/procurement-letters/index` | Number/title/type, branch/supplier, date/validity, product types, status | Branch, supplier, type, status, validity/search | Letter CRUD/detail, product-type relation, document number |
| 28 | `master/promotions/index` | Code/name/type/value, buy-X-get-Y, period, product/customer scope, minimum/quota/status | Type, status, active period, product/customer, search | Promotion CRUD/detail, eligibility summary, POS relation |
| 29 | `master/purchase-requests/index` | Branch/warehouse, priority, needed date, reason, item qty/unit/cost/note, attachments, lock version | Branch, status, priority, requester/date/search | KPI, list/detail, smart warning/recommendation, submit/approve/reject/cancel/convert, timeline, print/export |
| 30 | `master/purchases/index` | Supplier/branch/order date/items/cost/tax/note; receiving qty/batch/expiry/condition/attachment | Status, branch, supplier, order/receipt date, invoice/search | PO CRUD/status, receive partial/full/over-delivery, GR, reconciliation, supplier-return shortcut, print/export |
| 31 | `master/queues/index` | Patient/doctor/branch/shift/date/complaint; action reason | Branch, doctor, shift, status, date/search number/patient | Queue board/list, call/serve/finish/skip/recall/cancel, examination relation |
| 32 | `master/reports/index` | Report key, definition filters, output format | Category, module, available permission, search | Report catalog, preview/data/summary, generate/export, report registry metadata |
| 33 | `master/return-reasons/index` | Code/name, sale/purchase type, category, evidence/approval flags, status | Type, category, status, search | Reason CRUD/detail, use-policy metadata |
| 34 | `master/returns/index` | Type/source/reason/items/qty/condition, checklist, exchange/settlement, approval/inspection, attachments | Sale/purchase type, status, branch, patient/supplier, cashier/pharmacist, product/reason/date | List/detail/dashboard, submit/approve/reject, pickup/ship/receive/CN, inspection, settlement, complete, document/print/export/timeline |
| 35 | `master/sales/index` | Branch/patient/customer type/prescription, item unit/fraction/qty, discount/tax/promo, payment/split, idempotency | Transaction search, branch, date, patient/cashier/status | POS/cart, FEFO availability, totals/payment, receipt/invoice print, void/detail |
| 36 | `master/shifts/index` | Master shift code/name/time/tolerance/status; open/close session | Branch, shift, active/session status, date, search | Shift CRUD, session lifecycle, attendance/cash relation |
| 37 | `master/stocks/index` | Branch/warehouse/product/batch/expiry, adjustment qty/direction/reason; opname counted rows | Branch, warehouse, product/category, batch/expiry, low stock/search | Current/reserved/available qty, movement history, adjustment approval, opname, transfer/opening relation |
| 38 | `master/supplier-account-statements/index` | Supplier, from/to, branch | Supplier/date range/branch/search reference | Opening balance, debit, credit, running/closing balance, source drill-down, print/export |
| 39 | `master/supplier-debts/index` | Supplier/invoice/branch/amount/due/note; payment amount/method/date/reference | Supplier, branch, status, due/date, search | Outstanding/aging/payment history, invoice/financial relation, report/export |
| 40 | `master/supplier-invoices/index` | Goods receipt, supplier/branch, invoice number/date/due, amounts/tax/discount/items, attachments | Supplier, branch, status, date/due, mismatch/search | Summary, draft/register/verify/cancel, three-way comparison, payment/debt relation, print/export/timeline |
| 41 | `master/supplier-payments/index` | Invoice/branch, amount/method/account/date/reference, attachments | Supplier, invoice, branch, status, date/search | KPI, draft/verify/settle/cancel, debt/outstanding relation, print/export/timeline |
| 42 | `master/suppliers/index` | Code/name/contact/address, tax/PKP, payment term, bank metadata, status | Status, PKP, city/search | Supplier CRUD/detail, link Supplier 360, procurement/finance relation, export |
| 43 | `master/users/index` | Identity/email/username/password, role, branches, primary branch, status/force change | Role, branch, status, search | User CRUD/detail, reset password, activate/deactivate, login history, role/branch relation |
| 44 | `master/warehouses/index` | Warehouse code/name/type/branch/status; product mapping/default | Branch, type, status, mapping/search | Warehouse and mapping tabs, CRUD, stock/transfer relation |
| 45 | `master/warehouse-transfers/index` | Source/destination warehouse, items qty/batch/note; reject reason | Source/destination branch/warehouse, status, date/search | Requested/approve/reject/ship/receive/cancel, movement timeline dan stock posting |

### 12.2 Surface pendukung dan output (22)

| No. | Blade/surface | Input atau konteks | Output/aksi aktual |
|---:|---|---|---|
| 1 | `access/permissions/index` | Name, module, action, description; filter/search | Permission CRUD, grouping module/action, badge penggunaan |
| 2 | `access/roles/index` | Name, description, permission matrix; filter/search | Role CRUD, module-action checkbox, assigned-user context |
| 3 | `auth/login` | Username/email dan password | Session login, validation/error, redirect sesuai role/context |
| 4 | `auth/forgot-password` | Email | Permintaan reset link dengan response aman |
| 5 | `auth/reset-password` | Token, email, password, confirmation | Reset credential dan kembali ke login |
| 6 | `auth/force-password-change` | Password saat ini/baru/confirmation sesuai request | Menghapus forced-change flag dan melanjutkan sesi |
| 7 | `dashboard` | Branch/user context | Enterprise KPI/cards, notification summary, workspace links |
| 8 | `errors/403` | Error context | Akses ditolak, pesan ramah, navigation recovery |
| 9 | `errors/404` | Error context | Resource/halaman tidak ditemukan |
| 10 | `errors/419` | Session/CSRF context | Sesi kedaluwarsa dan arah kembali/login |
| 11 | `errors/500` | Server error context | Pesan aman tanpa menampilkan detail internal |
| 12 | `master/credit-notes/pdf` | Credit note/ledger context | Dokumen PDF credit note dengan balance/status/expiry |
| 13 | `master/document-templates/pdf` | Template, source data, signature, version | PDF hasil template yang siap registry/preview |
| 14 | `master/procurement-dashboard/print` | Dashboard filter dan snapshot | Print/PDF KPI, pipeline, trend, ranking, insight |
| 15 | `master/purchase-requests/print` | PR, items, status/history | Print PR detail dan timeline |
| 16 | `master/supplier-account-statements/print` | Supplier, period, ledger rows | Statement print dengan opening/running/closing balance |
| 17 | `master/supplier-invoices/print` | Invoice, GR/PO, items, mismatch, status | Invoice print/detail reconciliation |
| 18 | `master/supplier-payments/print` | Payment, invoice/debt, attachments metadata | Voucher/detail payment print |
| 19 | `master/suppliers/360` | Supplier dan period | Supplier profile, PO/GR/invoice/payment/return/debt/CN snapshot |
| 20 | `prints/preview` | Print type/source/template/driver/config | Preview generik, pilih output, print/reprint |
| 21 | `prints/receipt` | Normalized receipt document | Thermal 58/80 atau A4 receipt body |
| 22 | `system/settings/index` | 140 setting dalam 17 group; branding upload; backup/restore input | Tab settings, typed controls, backup list/create/restore/prune context, health/recovery metadata |

### 12.3 Partial internal yang bukan screen (8)

| Jenis | File |
|---|---|
| Layout | `layouts/app`, `layouts/guest` |
| Error layout | `errors/layout` |
| UI component | `components/ui/badge`, `components/ui/button`, `components/ui/card`, `components/ui/icon`, `components/ui/stat-card` |

Jumlah Blade terukur adalah 75: 67 surface yang dirender dan 8 partial internal. Endpoint JSON seperti DataTable, status action, option lookup, API, download, export, dan print tidak dihitung sebagai screen baru karena tidak memiliki surface mandiri.

### 12.4 Pola interaksi global

| Kapabilitas | Implementasi aktual |
|---|---|
| Navigation | Sidebar 8 grup, 54 item visual, active state, responsive collapse, global workspace search |
| Global search | `Ctrl/Cmd+K` membuka pencarian navigasi; search domain tetap berada di tiap DataTable/workspace |
| List | DataTables, server-side paging/sort/search bila endpoint menyediakan, empty/loading/error state |
| Selection | Select2 untuk relation lookup; option endpoint menghormati status/branch/context |
| Numeric | AutoNumeric dan server validation untuk amount/qty/percent |
| Confirmation | SweetAlert2 untuk delete, cancel, void, approve/reject, posting, restore, dan action berisiko |
| Feedback | toastr dan alert status/success/warning/info/error dari session atau JSON response |
| Chart | Chart.js pada procurement dashboard, analytics, return BI, dan summary terkait |
| Modal/detail | CRUD dan transaction detail banyak menggunakan modal/section; focus trap dan Escape ditangani global |
| Tooltip/help | Tooltip dan onboarding/helper text kontekstual; tidak ada wizard engine terpisah |
| Status | Badge enum dengan label ramah; PR secara konsisten memakai label Bahasa Indonesia |
| Timeline | Status history/audit/approval/inspection/payment/transfer/medical chronology sesuai domain |
| Attachment | Upload/preview/download/archive/delete hanya pada domain yang memiliki attachment relation |
| Accessibility | Focus management, keyboard navigation dasar, label/form feedback, responsive table/wrapper |

### 12.5 JavaScript module coverage

Terdapat 50 module JavaScript publik: analytics, approval, attendance, audit-trail, auth, branch, cash, credit-note, customer-type, doctor, document-registry, document-signature, document-template, examination, expired-product, financial-record, import-export, loyalty-point, medical-record, medicine, membership, opening-stock, patient, patient-receivable, permission, pharmacist, prescription, print-engine, procurement-dashboard, procurement-letter, promotion, purchase, purchase-request, queue, report, return, return-reason, role, sale, setting, shift, stock, supplier, supplier-account-statement, supplier-debt, supplier-invoice, supplier-payment, user, warehouse, dan warehouse-transfer.

Library UI bersama yang terlihat adalah jQuery, DataTables, Select2, SweetAlert2, toastr, Chart.js, dan AutoNumeric. Dokumentasi berikutnya harus menjelaskan perilaku layar, bukan mengajarkan detail internal library tersebut.

## 13. Diagram Requirement

Bagian ini adalah backlog diagram untuk PROMPT-02/penyusunan dokumentasi. Tidak ada diagram yang dibuat pada task discovery ini.

| ID | Diagram yang wajib dibuat | Jenis yang disarankan | Isi/batas faktual |
|---|---|---|---|
| DG-01 | System context ERP | Context diagram | User/role, browser, web/API, database, private/public storage, mail, printer/network printer, scheduler |
| DG-02 | Layer architecture | Component diagram | Blade/JS -> route/controller/FormRequest -> policy/middleware -> service/engine -> model/storage |
| DG-03 | Service dependency | Component/dependency | 60 service dan foundation engine utama; tunjukkan reuse Approval, Inventory, Tax, Pricing, Cost, Financial, Document, Attachment, Idempotency |
| DG-04 | Navigation map | Sitemap | 8 grup, 54 item, shared route, alias product/medicine, tab embedded |
| DG-05 | Authorization decision | Flowchart | Session/token -> active/password/timeout -> permission/ability -> policy -> branch -> lifecycle/business guard |
| DG-06 | Role-permission model | Matrix/relationship | 9 role, 41 module, 8 action, route subset, policy dan branch scope |
| DG-07 | Authentication web/API | Sequence | Login, token issuance/expiry/revoke, forced password, session timeout, login audit |
| DG-08 | Procurement end-to-end | Cross-functional flow | PR -> approval -> PO -> ordered -> receiving -> invoice -> payment/debt -> reconciliation |
| DG-09 | Purchase Request lifecycle | State diagram | draft/submitted/waiting approval/approved/rejected/cancelled/converted/completed |
| DG-10 | PO dan Goods Receiving | State + sequence | Linear PO lifecycle, partial/full receive, over-delivery confirmation, stock/financial posting |
| DG-11 | Supplier Invoice/Payment/Debt | State + data flow | GR identity, three-way information, invoice lifecycle, payment verification/settlement, debt balance |
| DG-12 | Supplier Return/Credit Note | State + sequence | Source receipt, return approval/shipping/credit note/completion, stock decrement, CN ledger/expiry/use |
| DG-13 | POS sale | Sequence | Product lookup/FEFO, pricing/tax/promo, prescription/customer, payment/cash, stock/finance/loyalty, void reversal |
| DG-14 | Customer Return/Exchange | State + sequence | Eligibility, checklist, approval segregation, inspection disposition, settlement, inventory posting, final document |
| DG-15 | Inventory movement | Data flow | Opening, adjustment, opname, purchase, sale, returns, void, transfer; batch/expiry/reserved/available |
| DG-16 | Warehouse Transfer | State diagram | requested/approved/rejected/shipped/received/cancelled dan transfer_out/transfer_in |
| DG-17 | Klinik end-to-end | Cross-functional flow | Patient -> queue -> examination -> prescription verification -> sale -> medical timeline |
| DG-18 | Attendance/Shift/Cash | Swimlane | Shift master/session, attendance record/request, cash open/close/approval |
| DG-19 | Financial posting | Data flow | Domain event -> FinancialRecordingService -> direction/account/payment/status -> source/reversal |
| DG-20 | Document governance | State + sequence | Template/signature -> generate -> registry -> publish/supersede/archive/void -> print history |
| DG-21 | Report/export | Data flow | Definition/filter/branch query -> preview/summary -> registry/audit -> CSV/Excel/PDF |
| DG-22 | Attachment lifecycle | State diagram | Stage -> bind -> publish atau discard -> private access -> delete/archive -> reconcile |
| DG-23 | Audit coverage | Event map | Global Eloquent event dan explicit domain events, actor/context/before-after/viewer |
| DG-24 | Backup/recovery | Sequence/state | Create/prune/restore, recovery lock, signed manifest/checksum, staging, maintenance, commit/rollback/reconcile |
| DG-25 | Scheduler dan notification | Timeline/data flow | Daily backup/prune, five-minute reconcile, render-time branch-scoped alerts |
| DG-26 | System setting influence | Dependency map | 17 group setting ke pricing/tax/stock/purchase/return/dashboard/print/upload/backup behavior |

Setiap diagram harus menyebut source class/route/enum yang menjadi bukti, membedakan proses read-only dan mutating, serta tidak menambahkan status atau engine yang tidak ada.

## 14. Screenshot Requirement

Bagian ini hanya menentukan cakupan pengambilan gambar. Tidak ada screenshot yang dibuat, dilampirkan, atau disimpan pada task ini.

### 14.1 Coverage surface

| ID | Set screenshot wajib | Surface yang harus dicakup |
|---|---|---|
| SS-01 | Authentication | login, forgot password, reset password, force password change |
| SS-02 | Global shell | Sidebar expanded/collapsed, 8 grup, global search, notifications, profile/session control |
| SS-03 | Enterprise dashboard | Dashboard normal, branch scope, KPI, pending/outstanding card |
| SS-04 | Access control | Role list/form/permission matrix/detail; Permission list/form/grouping |
| SS-05 | Organisasi dan user | branches, users, doctors, pharmacists, shifts, attendance |
| SS-06 | Supplier/master procurement | suppliers list/detail, Supplier 360, procurement letters, return reasons |
| SS-07 | Customer/master patient | customer types, patients, memberships, loyalty points, promotions |
| SS-08 | Produk | medicines/products list, product form sections, support-master tabs, pricing simulation/history |
| SS-09 | Inventory | stocks, opening stocks, warehouses/mapping, warehouse transfers, expired products |
| SS-10 | Procurement dashboard | Filter, executive KPI, pipeline, health, aging, trend, ranking, insights, print layout |
| SS-11 | Purchase Request | List/KPI, create/edit, product insight, warning/recommendation, detail, approval, timeline, print |
| SS-12 | Purchase/receiving | PO list/form/detail/status, receipt form, partial/full/over-delivery, reconciliation, print |
| SS-13 | Supplier financial flow | supplier invoices, payments, debts, credit notes, supplier statement; list/detail/timeline/print/PDF |
| SS-14 | POS/sales | Sale workspace/cart, product lookup, customer/prescription, payment/split, result receipt, void dialog |
| SS-15 | Customer/supplier return | Return list/create/detail, eligibility, approval, inspection, disposition, settlement, timeline, dashboard, final output |
| SS-16 | Cash/financial | Cash session open/close/approval/variance; financial ledger dan operational expense form |
| SS-17 | Klinik | Queue board/actions, examination form/detail/completion, prescription form/verification/label, medical timeline/attachment |
| SS-18 | Approval center | Pending list, detail, source context, approve/reject dialog dan trail |
| SS-19 | Analytics/report | Analytics KPI/charts/tables, customer-return BI, report catalog/filters/preview/summary/export |
| SS-20 | Governance | Audit viewer/detail, document registry/detail/history, templates preview/PDF, signatures, print preview/history |
| SS-21 | Import/export | Target/format selection, import upload, row result, export result/error/large-PDF guard |
| SS-22 | System settings/recovery | Seluruh 17 tab/group, branding upload, backup list/create, restore confirmation, recovery state |
| SS-23 | Generic print | Print preview, thermal-58, thermal-80, A4, PDF, reprint/activity/network status |
| SS-24 | Error surfaces | 403, 404, 419, 500 |

### 14.2 State matrix per interactive screen

| State | Ketentuan capture |
|---|---|
| Default | Layar setelah load dengan breadcrumb/title/action yang diizinkan |
| Populated list | Data realistis, pagination, sort, search, status badge dan action menu |
| Empty | Empty state tanpa data palsu/menyesatkan |
| Filtered | Filter aktif dan hasil/filter summary terlihat |
| Create/edit | Field group, relation lookup, helper text, required marker |
| Validation error | Pesan field dan global error yang aman; data sensitif dimasking |
| Detail | Relasi source, totals, status, attachment, timeline/audit bila tersedia |
| Lifecycle action | Dialog approve/reject/cancel/void/post/receive/settle/restore yang relevan |
| Permission variant | Action tersembunyi/disabled untuk role yang tidak berhak; 403 untuk direct access |
| Responsive | Minimal desktop dan mobile/tablet untuk shell serta transaksi kritis |
| Output | Print/PDF/Excel preview yang dapat dilihat; file biner tidak difoto sebagai layar kosong |

### 14.3 Capture standard

Screenshot fase berikutnya harus memakai data demo/nonpribadi, menyamarkan credential/token/nomor identitas/kontak sensitif, menunjukkan role dan branch konteks, memakai viewport konsisten, dan mencatat route, tanggal, serta state. Screenshot bukan bukti business rule tunggal; route/service/test tetap menjadi referensi faktual.

## 15. Case Study Requirement

Bagian ini menetapkan studi kasus yang perlu ditulis pada fase dokumentasi berikutnya. Task discovery ini tidak membuat narasi, langkah eksekusi, atau data kasus lengkap.

| ID | Studi kasus yang dibutuhkan | Persona utama | Cakupan hasil yang harus dibuktikan |
|---|---|---|---|
| CS-01 | Onboarding cabang dan user | Admin Pusat | Branch, operating hour, role, branch mapping, primary branch, forced password, login history |
| CS-02 | Penyusunan master produk | Admin/Purchasing | Product support, unit/conversion, supplier, cost, tax, markup, rounding, price simulation/history |
| CS-03 | PR dari kebutuhan stok rendah | Purchasing | Product insight, active PO warning, priority, attachment, submit, approval, conversion ke PO |
| CS-04 | Purchase Order sampai penerimaan penuh | Purchasing/Gudang | PO lifecycle, batch/expiry, receipt, stock movement, financial posting saat fully received |
| CS-05 | Penerimaan parsial dan over-delivery | Gudang/Purchasing | Partial state, explicit accept-full, outstanding qty, audit exception, reconciliation |
| CS-06 | Invoice supplier sampai lunas | Finance/Purchasing | GR identity, register/verify/awaiting payment, payment verify/settle, debt/outstanding, audit |
| CS-07 | Supplier return dan credit note | Purchasing/Finance | Remaining return qty, approval/shipping, stock decrement saat complete, CN registration/ledger/use |
| CS-08 | Penjualan tunai reguler | Kasir | Open cash session, FEFO, pricing/tax/promo, payment, stock, financial, loyalty, receipt |
| CS-09 | Penjualan resep | Dokter/Apoteker/Kasir | Examination, prescription draft/verify, restricted medicine policy, POS linkage, label/receipt |
| CS-10 | Penjualan kredit atau split payment | Kasir/Finance | Customer eligibility, patient receivable atau valid non-credit split, outstanding/payment history |
| CS-11 | Void penjualan | Supervisor/Kasir | Authorization, reason, stock restoration, cash/financial/loyalty reversal, audit |
| CS-12 | Customer return tanpa exchange | Kasir/Apoteker/Owner | Eligibility window/checklist, approval segregation, inspection, disposition, settlement, final note |
| CS-13 | Exchange lebih mahal, lebih murah, dan sama | Kasir/Apoteker/Owner | Additional payment/refund difference/balanced state, exchange sale, inventory dan net-sales impact |
| CS-14 | Stock adjustment dan opname | Gudang/Supervisor | Request/approval, counted vs system qty, movement posting, no pre-approval mutation |
| CS-15 | Transfer antar gudang | Gudang/Supervisor | Same-scope source/target, requested-to-received lifecycle, transfer out/in, batch balance |
| CS-16 | Kunjungan klinik end-to-end | Front Office/Dokter/Apoteker | Patient, queue, examination, prescription, sale, medical record timeline |
| CS-17 | Shift, attendance, dan cash closing | Staff/Supervisor | Shift session, check-in/break/out, cash open/close/variance/approval |
| CS-18 | Monitoring stok/ED dan rekomendasi | Apoteker/Owner | Low stock, near expiry, expired exclusion, branch filter, drill-down/report |
| CS-19 | Pelaporan dan export enterprise | Owner/Supervisor | Definition/filter, branch scope, preview, summary, Excel/PDF, registry/audit, large dataset behavior |
| CS-20 | Import master data parsial | Admin | Valid/invalid CSV rows, row-level success/failure, no silent full-success claim |
| CS-21 | Document generation dan reprint | Admin/Operator | Template/signature, registry/version/publication, preview/print/reprint/history/audit |
| CS-22 | Backup dan restore terkontrol | Super Admin | Recovery set, manifest/checksum, maintenance, restore journal, rollback/reconcile state |
| CS-23 | API read integration | Integrator | Token TTL/ability/permission/branch, resource response, revoke/expiry/error contract |
| CS-24 | Akses lintas cabang dan privilege denial | Admin Cabang/Staff | Hidden/forbidden foreign records, invalid branch input, direct URL, role action visibility |

Setiap studi kasus yang nanti ditulis wajib memiliki tujuan, persona/role, branch, prasyarat, data contoh nonpribadi, status awal, langkah, expected output, ledger/stock/document impact, audit evidence, exception path, dan cleanup. Expected output harus berasal dari implementasi aktual, bukan target proses hipotetis.

## 16. FAQ Requirement

Daftar berikut adalah pertanyaan yang wajib dijawab pada FAQ fase berikutnya. Jawaban sengaja tidak ditulis pada task discovery ini.

| Kategori | Pertanyaan yang harus dijawab |
|---|---|
| Login dan akses | Bagaimana login pertama kali dan mengganti password wajib?; Mengapa menu atau tombol tertentu tidak terlihat?; Mengapa akses cabang lain ditolak?; Kapan sesi berakhir otomatis?; Apa perbedaan role, permission, policy, dan branch scope? |
| User dan master | Bagaimana menentukan primary branch user?; Mengapa code/email/username ditolak sebagai duplikat?; Di mana mengelola kategori, satuan, manufacturer, dan dosage form?; Mengapa tidak ada menu Customer terpisah?; Apa arti status aktif/nonaktif pada master? |
| Produk dan stok | Bagaimana available stock berbeda dari current dan reserved stock?; Bagaimana FEFO memilih batch?; Mengapa produk kedaluwarsa tidak bisa dijual?; Kapan batch dan expiry wajib?; Bagaimana opening stock, adjustment, opname, dan transfer dibedakan?; Dari mana cost dan harga jual diperoleh? |
| Procurement | Kapan PR memerlukan approval?; Mengapa PR tidak dapat diedit/dihapus?; Apa arti rekomendasi sistem pada PR?; Bagaimana PR dikonversi menjadi PO?; Mengapa penerimaan ditolak atau meminta konfirmasi over-delivery?; Kapan PO dinyatakan fully received/closed?; Apa yang dibandingkan pada procurement reconciliation? |
| Invoice dan pembayaran | Mengapa invoice supplier hanya dapat dibuat dari Goods Receipt tertentu?; Apakah mismatch three-way memblokir proses?; Kapan supplier debt dibuat?; Mengapa pembayaran tidak dapat melebihi outstanding?; Mengapa pembayaran settled tidak dapat dibatalkan?; Bagaimana credit note mengurangi balance? |
| Penjualan | Mengapa cash session harus dibuka?; Bagaimana customer type, promo, tax, dan discount memengaruhi total?; Kapan patient wajib dipilih?; Bagaimana split payment bekerja?; Mengapa stok minus ditolak atau memerlukan approval?; Apa dampak void terhadap stok, kas, finance, dan loyalty? |
| Customer return/exchange | Berapa lama window customer return?; Dokumen/checklist apa yang diperlukan?; Kapan approval pharmacist dan owner diperlukan?; Mengapa pembuat retur tidak dapat menyetujui sendiri?; Apa perbedaan sellable, quarantine, dan destroy?; Bagaimana selisih exchange diselesaikan?; Kapan nota final dapat dicetak? |
| Klinik | Bagaimana alur queue sampai examination selesai?; Siapa yang dapat memverifikasi prescription?; Mengapa examination atau prescription completed/verified tidak dapat diedit?; Bagaimana attachment tampil pada medical timeline? |
| Laporan/export/print | Mengapa format export berbeda antar report?; Apa perbedaan CSV, Excel, PDF, dan print?; Mengapa PDF dataset besar ditolak?; Bagaimana filter dan branch scope dibawa ke export?; Di mana melihat print/export history?; Bagaimana reprint dibedakan dari transaksi baru? |
| Import | Target apa yang dapat diimport?; Mengapa hanya CSV yang diterima?; Bagaimana membaca hasil success/failed per row?; Apakah import dapat mengubah transaksi? |
| Settings dan recovery | Setting mana yang memengaruhi tax, pricing, stock, return, dan print?; Siapa yang dapat membuat atau restore backup?; Mengapa aplikasi dapat tetap maintenance setelah restore?; Apa arti reconciliation recovery? |
| Audit dan notifikasi | Aktivitas apa yang masuk audit trail?; Mengapa notifikasi berbeda antar user/cabang?; Apakah notifikasi memiliki inbox/read state?; Bagaimana melacak dokumen, report, dan print yang gagal? |
| API | Bagaimana token dan ability bekerja?; Mengapa token valid masih mendapat 403?; Apa yang terjadi saat token expired/revoked atau user nonaktif?; Bagaimana branch scope diterapkan pada API? |

FAQ final harus memakai istilah layar Bahasa Indonesia, menyebut permission/status bila relevan, dan mengarahkan pembaca ke prosedur atau troubleshooting yang sesuai tanpa membocorkan detail sensitif.

## 17. Troubleshooting Requirement

Bagian ini hanya menginventarisasi skenario troubleshooting dan bukti yang perlu tersedia. Tidak ada langkah perbaikan, runbook, query koreksi, atau solusi operasional yang dibuat pada task discovery ini.

| ID | Gejala/skenario yang wajib didokumentasikan | Konteks dan bukti yang harus dicatat | Area pemilik |
|---|---|---|---|
| TS-01 | Login ditolak walau credential dianggap benar | Timestamp, identifier nonrahasia, active flag, forced-password flag, throttle/session, LoginHistory/audit event | Auth/Access |
| TS-02 | User selalu diarahkan ke ganti password | Role, force flag, route asal/tujuan, session state | Auth/Access |
| TS-03 | Session tiba-tiba berakhir atau 419 | Idle duration, session timeout setting, CSRF/request method, browser time | Auth/System |
| TS-04 | Menu/tombol tidak terlihat atau 403 | User, role, effective permission, policy method, branch, route middleware | Access |
| TS-05 | Record ada tetapi tampil 404 | Model ID aman, source branch, accessible branches, route binding/policy context | Access/Domain |
| TS-06 | DataTable kosong, loading terus, atau error | Route XHR, filter payload, HTTP status, response shape, JS console, role/branch | UI/Controller |
| TS-07 | Form mengembalikan 422/validation error | Request class, field names tanpa secret, normalized payload, validation messages | FormRequest/Domain |
| TS-08 | Submit dianggap duplikat | Idempotency key/source identity, prior response/record, timestamp, audit reference | Transaction service |
| TS-09 | Update PR ditolak sebagai data usang | PR ID, submitted `lock_version`, current version, editor/time | Procurement |
| TS-10 | Tombol submit/approve/convert PR tidak tersedia | Status PR, item count, approval setting/request, creator/approver, permission | Procurement |
| TS-11 | PO tidak dapat berpindah status | Current/target status, transition map, pending receipt/outstanding data, actor | Procurement |
| TS-12 | Goods Receiving ditolak | PO/item remaining qty, requested qty, batch, expiry, condition, `accept_full`, idempotency | Procurement/Inventory |
| TS-13 | Stock tidak bertambah setelah receipt | PO/GR status, partial/full state, receipt item, stock movement/audit/transaction result | Procurement/Inventory |
| TS-14 | Supplier invoice dianggap duplikat atau tidak eligible | Goods Receipt, supplier/branch, invoice identity, existing invoice/status | Procurement Finance |
| TS-15 | Three-way mismatch muncul | PO qty/value, accepted receipt, supplier invoice item/value, return adjustment | Procurement Finance |
| TS-16 | Supplier payment ditolak/melebihi saldo | Invoice status, open payment, amount, outstanding, debt state, prior settlement | Finance |
| TS-17 | Settled payment tidak dapat dibatalkan | Payment/invoice/debt status, ledger/financial references, audit trail | Finance |
| TS-18 | Credit Note balance/status tidak sesuai ekspektasi | Registration/usage/adjustment/expiry/cancel ledger entries dan running balance | Finance |
| TS-19 | Produk tidak muncul di POS | Active status, branch warehouse stock, batch expiry, available/reserved qty, policy/product type | Sales/Inventory |
| TS-20 | Penjualan ditolak karena stok/kas/resep | Stock-minus policy, cash session/branch/shift, prescription status/branch/patient, restricted rule | Sales |
| TS-21 | Total POS berbeda dari perkiraan | Qty/unit conversion, cost/price policy, customer type, promo, discount, tax, rounding, payment | Sales/Pricing |
| TS-22 | Void tidak dapat dilakukan atau hasil reversal dipertanyakan | Sale status, actor permission, reason, stock/cash/finance/loyalty source dan reversal entries | Sales/Finance |
| TS-23 | Customer return tidak eligible | Sale paid/void, branch/patient, sale/return date, window setting, prior returned qty, checklist | Customer Return |
| TS-24 | Return menunggu approval tertentu | Return amount/exchange difference/subtotal, pharmacist/owner settings, threshold, creator identity | Return/Approval |
| TS-25 | Inspection atau completion return ditolak | Approval lock, inspection status/item results, settlement, inventory posted flag, final document guard | Return/Inventory |
| TS-26 | Supplier return/CN tidak selesai | Source receipt, remaining qty, lifecycle status, shipment/receipt/CN amount/status | Supplier Return |
| TS-27 | Stock/opname/transfer berbeda | Movement type/source, batch/warehouse, pending approval, shipped/received status, duplicate posting guard | Inventory |
| TS-28 | Queue/examination/prescription action ditolak | Current status, linked patient/doctor/branch/shift, role, immutable state | Clinic |
| TS-29 | Attendance/cash session tidak dapat dibuka/ditutup | Branch/shift/session overlap, prior check-in/open cash, current lifecycle, expected/actual data | Workforce/Cash |
| TS-30 | Attachment gagal upload/download | Domain, file size/MIME, staged/bound/published state, owner branch, storage/reconciliation status | Attachment/System |
| TS-31 | Preview/print kosong atau gagal | Print type/source, template, driver, paper setting, generated payload, attempt/history/audit, renderer status | Printing |
| TS-32 | Network printer tidak merespons | Driver, configured host, print status, attempt/error metadata; jangan mencatat credential | Printing/Infrastructure |
| TS-33 | PDF export ditolak atau tidak lengkap | Target, report key, filter, row/column count, size guard, orientation, writer/result metadata | Export/Reporting |
| TS-34 | Excel/CSV berbeda dari layar | Target/detail mode, filter, branch, report definition, generated-at, row count/summary | Export/Reporting |
| TS-35 | Import selesai parsial | Target, file/header, row number, per-row success/failed/error, resulting model IDs | Import/Master Data |
| TS-36 | Dashboard/report/chart tidak menampilkan angka | Role/branch, date/period/filter timezone, source record status, endpoint response | BI/Reporting |
| TS-37 | Notifikasi berbeda antar user | Role/permission, branch, render time, threshold/settings, source record status | Notification/Domain |
| TS-38 | Dokumen tidak dapat publish/archive/download | Registry status/version, source authorization, template/signature, storage path/checksum, warning | Document Governance |
| TS-39 | Backup gagal dibuat/prune tidak berjalan | Scheduler enabled/time, lock, capacity, configured storage, manifest/journal, command result | Recovery/Infrastructure |
| TS-40 | Restore ditolak sebelum mutasi | Recovery-set identity, signature/checksum/schema/capacity validation, lock/maintenance state | Recovery |
| TS-41 | Aplikasi tetap maintenance setelah restore | Restore journal phase, database/storage identity, reconciliation result, lock/status | Recovery |
| TS-42 | API mengembalikan 401/403/429 | Token age/revocation/ability, user active/permission, branch input, throttle headers; token wajib dimasking | API/Access |
| TS-43 | Scheduled reconciliation tertunda | Scheduler heartbeat, overlap lock, active server, recovery/attachment pending records | Operations |
| TS-44 | Error 500 | Correlation time/request, route/controller, sanitized log exception, user/role/branch, recent source record | Engineering |

Troubleshooting final harus membedakan validation error, authorization, not-found karena scope, lifecycle conflict, duplicate/idempotency, data integrity, renderer/export, dan infrastructure failure. Bukti tidak boleh memuat password, token utuh, data medis pribadi, atau file sensitif.

## 18. Gap Analysis

Gap di bawah membandingkan istilah/cakupan dokumentasi enterprise dengan implementasi yang ditemukan. Item `informational` bukan defect dan tidak meminta perubahan source pada task ini.

| ID | Level | Temuan aktual | Dampak terhadap dokumentasi/validasi berikutnya |
|---|---|---|---|
| GAP-01 | Informational | Tidak ada menu `Customer`; konsep customer diwujudkan sebagai Pasien, Customer Type, Membership, dan customer pada sale. | Gunakan istilah yang sesuai konteks dan jangan mendokumentasikan menu Customer fiktif. |
| GAP-02 | Informational | Category, group, manufacturer, dosage form, dan unit adalah tab/modal support pada Master Produk. | Dokumentasikan sebagai subfitur Master Produk, bukan menu sidebar mandiri. |
| GAP-03 | Informational | Rack adalah field produk; tax adalah setting/product/supplier + TaxEngine; discount ada pada customer type/promo/POS. | Hindari membuat Master Rack/Tax/Discount yang tidak ada. |
| GAP-04 | Informational | Bank adalah metadata/metode/account type; income umumnya hasil FinancialRecord domain. Manual screen hanya operational expense. | Jangan menjanjikan master bank atau form income manual terpisah. |
| GAP-05 | Informational | Goods Receiving, Supplier Return, Procurement Reconciliation, dan Laporan Pembelian berbagi workspace/parent route. | Sitemap dan screenshot harus menjelaskan shared workspace serta tab/action, bukan halaman terpisah. |
| GAP-06 | Informational | Credit Note tampil pada grup Pembelian dan Keuangan menuju route yang sama. | Dokumentasi navigasi perlu menyebut dua entry point, satu workspace. |
| GAP-07 | Informational | `products`/`medicines` dan `product-supports`/`medicine-supports` adalah alias legacy/compatibility. | Pilih istilah UI utama Master Produk dan catat alias hanya pada dokumentasi teknis. |
| GAP-08 | Informational | 442 route tidak setara dengan 442 layar; banyak route adalah DataTable, action, API, option, download, export, dan print. | Coverage screen memakai 67 rendered surfaces, sedangkan coverage endpoint memakai route/controller inventory. |
| GAP-09 | Informational | Tidak ditemukan Notification model/class, persistent inbox, atau read/unread state. Alert dihitung saat render layout. | FAQ/manual tidak boleh menyebut pusat notifikasi persisten; jelaskan sifat real-time/render-time. |
| GAP-10 | Informational | Tidak ditemukan wizard engine/component terpisah. Form kompleks memakai section/modal dan module JavaScript. | Gunakan istilah langkah/section layar hanya bila terlihat, bukan `Wizard Engine`. |
| GAP-11 | Informational | Attachment selalu domain-scoped; tidak ada attachment center mandiri. | Prosedur attachment ditempatkan pada PR, receipt, return, invoice, payment, medical record, pharmacist, template/signature. |
| GAP-12 | Informational | Scheduler, maintenance, health, dan recovery command tidak memiliki menu operasional mandiri; backup/restore tersedia di Settings. | Pisahkan panduan admin UI Settings dari runbook server/scheduler. |
| GAP-13 | Informational | API v1 hanya menyediakan auth/docs dan subset read resource patients, medicines, doctors, sales, stocks. | Jangan menyatakan seluruh modul memiliki API CRUD. |
| GAP-14 | Review | Key `procurement.purchase-requests` dipakai oleh ImportExportService tetapi tidak ditemukan sebagai definition eksplisit di ReportService; mekanisme fallback digunakan. | Dokumentasi teknis harus menandai fallback; verifikasi kontrak nama/metadata pada fase QA sebelum mempublikasikan katalog API/report. |
| GAP-15 | Review | Label tipe print `medical-records.summary` ada pada pemetaan label ReceiptService, tetapi tidak ditemukan pada dispatcher dokumen generik. | Jangan menjanjikan generic print medical-record summary sampai route/dispatcher diuji atau dikonfirmasi; catat sebagai kandidat gap implementasi. |
| GAP-16 | Informational | Beberapa report definition tidak mendeklarasikan format langsung: operational summary, low stock, near expiry, expired product, credit-note ledger, audit viewer. | Dokumentasi hanya menampilkan format yang tersedia dari route aktual; jangan mengasumsikan semua report bisa PDF/Excel. |
| GAP-17 | Informational | Seeder membuat 328 permission, route memakai 156 nama unik. | Permission matrix harus membedakan permission tersedia dan permission yang benar-benar mengendalikan endpoint. |
| GAP-18 | Informational | PO memiliki status `received` untuk compatibility selain `fully_received`. | Manual memakai label canonical dan dokumentasi teknis mencatat compatibility value. |
| GAP-19 | Informational | Tidak ditemukan queue job khusus untuk export/report/notification; operasi berjalan pada request atau scheduler service yang ada. | Jangan mendokumentasikan background job/progress queue yang tidak tersedia. |
| GAP-20 | Informational | Output PDF/print dan Supplier 360 adalah rendered surface tetapi bukan menu sidebar permanen. | Akses didokumentasikan dari tombol/detail source, bukan sebagai menu. |
| GAP-21 | Documentation | Belum ada diagram, screenshot set, User Manual, studi kasus lengkap, FAQ berjawab, atau troubleshooting runbook dari PROMPT-01. | Ini disengaja; artefak tersebut adalah input/backlog PROMPT-02 dan fase setelahnya. |
| GAP-22 | Documentation | Screenshot aktual membutuhkan runtime, role, branch, dan data demo yang representatif. | Jangan memakai gambar kosong atau data produksi; ikuti requirement bagian 14. |
| GAP-23 | Documentation | Label enum internal dan label UI Indonesia tidak selalu identik. | Dokumentasi pengguna memakai label UI; lampiran teknis menyertakan nilai enum untuk integrasi/audit. |
| GAP-24 | Documentation | Service guard lebih kaya daripada rule FormRequest. | Setiap prosedur harus mencatat prerequisite/status/branch, bukan hanya field form. |
| GAP-25 | Documentation | Worktree memiliki perubahan existing di luar dokumen discovery. | Baseline task ini harus diverifikasi secara path-scoped; jangan mengklaim repository global clean. |

Tidak ada gap di atas yang diperbaiki pada task ini karena scope hanya discovery. GAP-14 dan GAP-15 memerlukan validasi fungsional terpisah bila hendak diangkat menjadi patch implementasi.

## 19. Documentation Coverage

### 19.1 Coverage artefak implementasi

| Dimensi discovery | Ditemukan | Dipetakan | Coverage | Lokasi utama dalam dokumen |
|---|---:|---:|---:|---|
| Route | 442 | 442 | 100% | 1.1, 2.2, 6, 12 |
| Named/unnamed route | 440/2 | 440/2 | 100% | 1.1, 2.2 |
| Kelompok URL | 68 | 68 | 100% | 1.1, 2.2 |
| Controller file | 65 | 65 | 100% | 2.2; controller route aktif disebut per modul |
| Service | 60 | 60 | 100% | 2.2, 4, 5, 7.4, 9-11 |
| Model konkret + concern | 97 + 3 | 97 + 3 | 100% | 2.2, lifecycle/business relation |
| Enum | 52 | 52 | 100% | 4.1 dan rule terkait |
| FormRequest | 96 | 96 | 100% | 7.1 |
| Policy | 41 | 41 | 100% | 6.4 |
| Custom middleware | 9 | 9 | 100% | 6.5 |
| Permission seed | 328 | 328 | 100% | 6.1-6.3 |
| Permission unik pada route | 156 | 156 | 100% | 6.1-6.2 |
| Role sistem | 9 | 9 | 100% | 6.3 |
| Grup menu | 8 | 8 | 100% | 3 |
| Item menu visual | 54 | 54 | 100% | 3 |
| Rendered screen/surface | 67 | 67 | 100% | 12.1-12.2 |
| Layout/component partial | 8 | 8 | 100% | 12.3 |
| Blade total | 75 | 75 | 100% | 12 |
| JavaScript module | 50 | 50 | 100% | 12.5 |
| Dashboard/surface KPI | 15 | 15 | 100% | 8 |
| Report definition | 30 | 30 | 100% | 9.1 |
| Generic print type | 14 | 14 | 100% | 10.1 |
| Universal export target | 15 | 15 | 100% | 11.1 |
| Import target | 3 | 3 | 100% | 11.4 |
| System setting | 140 dalam 17 group | 140 dalam 17 group | 100% | 2.2, 12.2, diagram/settings references |
| Migration | 69 | 69 | 100% inventory | 1.1; tidak diubah/dijalankan |
| Seeder | 22 | 22 | 100% inventory | Role/permission/master evidence |
| Test file dengan method | 64 | 64 | 100% inventory | 441 method, 1.201 assertion dihitung |
| Console command | 6 | 6 | 100% | Business/recovery inventory |
| Scheduled operation | 3 | 3 | 100% | Backup harian, prune harian, reconcile tiap 5 menit |

### 19.2 Coverage requirement PROMPT-01

| Requirement | Status | Bukti section |
|---|---|---|
| Executive Summary | COMPLETE | 1 |
| Application Inventory | COMPLETE | 2 |
| Menu Inventory | COMPLETE | 3 |
| Workflow Inventory | COMPLETE | 4 |
| Business Rule Inventory | COMPLETE | 5 |
| Permission Inventory | COMPLETE | 6 |
| Validation Inventory | COMPLETE | 7 |
| Dashboard Inventory | COMPLETE | 8 |
| Report Inventory | COMPLETE | 9 |
| Print Inventory | COMPLETE | 10 |
| Export Inventory, termasuk import terkait | COMPLETE | 11 |
| Screen Inventory | COMPLETE | 12 |
| Diagram Requirement | COMPLETE - requirement only | 13 |
| Screenshot Requirement | COMPLETE - requirement only | 14 |
| Case Study Requirement | COMPLETE - requirement only | 15 |
| FAQ Requirement | COMPLETE - pertanyaan only | 16 |
| Troubleshooting Requirement | COMPLETE - scenario only | 17 |
| Gap Analysis | COMPLETE | 18 |
| Documentation Coverage | COMPLETE | 19 |

### 19.3 Backlog dokumentasi terukur

| Artefak fase berikutnya | Requirement tersedia | Artefak aktual dibuat pada PROMPT-01 |
|---|---:|---:|
| Diagram | 26 | 0 |
| Screenshot set | 24 + state matrix | 0 |
| Studi kasus | 24 | 0 |
| FAQ | 13 kategori pertanyaan | 0 jawaban |
| Troubleshooting | 44 skenario | 0 runbook/solusi |
| User Manual/SOP | Scope dapat diturunkan dari section 2-17 | 0 |

Nilai nol pada kolom terakhir adalah kepatuhan terhadap scope discovery, bukan pekerjaan yang gagal.

### 19.4 Batas coverage

1. Coverage 100% berarti seluruh artefak dan dimensi implementasi yang diminta telah masuk inventaris berdasarkan source workspace pada tanggal baseline.
2. Coverage tidak berarti setiap kombinasi input, permission, browser, printer, dataset produksi, atau failure infrastructure telah dieksekusi ulang.
3. Database produksi dan data pribadi tidak dibaca. Isi tabel/model disimpulkan dari migration, model, seeder, query, service, dan test.
4. Diagram, screenshot, User Manual, SOP, studi kasus lengkap, FAQ berjawab, dan runbook troubleshooting sengaja tidak dibuat.
5. Shared workspace, alias legacy, embedded master, read-only surface, action endpoint, dan output file tetap dihitung pada kategori yang tepat agar tidak menciptakan menu/screen fiktif.
6. GAP-14 dan GAP-15 tetap memerlukan verifikasi fungsional terpisah sebelum didokumentasikan sebagai kapabilitas final.

### 19.5 Final discovery status

| Gate | Status |
|---|---|
| Implementasi aktual diinventarisasi | PASS |
| Seluruh 19 section tersedia | PASS |
| Menu, screen, route/controller/service/model/request/policy dipetakan | PASS |
| Workflow, business rule, status, lifecycle, relation dan guard dipetakan | PASS |
| Dashboard, report, print, export, import, attachment, timeline dan audit dipetakan | PASS |
| Diagram/screenshot/case/FAQ/troubleshooting dibatasi sebagai requirement | PASS |
| Gap dan batas klaim didokumentasikan | PASS |
| Source code, migration, database, API, dan business rule diubah oleh task ini | NO |

**STATUS: PASS - DOCUMENTATION DISCOVERY COMPLETE AND READY AS BASELINE FOR PROMPT-02.**
