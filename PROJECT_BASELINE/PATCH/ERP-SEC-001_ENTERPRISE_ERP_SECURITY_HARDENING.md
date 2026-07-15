# ERP-SEC-001 - Enterprise ERP Security Hardening

## Document Control

| Item | Value |
| --- | --- |
| Patch | ERP-SEC-001 |
| Patch Version | 1.0 |
| Project Baseline | v1.8.1 security remediation candidate |
| Date | 2026-07-14 |
| Classification | Final Security Remediation |
| Source Finding | ERP-CERT-001 / CERT-SEC-001 / CERT-SEC-002 |
| Final Patch Decision | PASS |
| Production Decision | READY FOR ERP-CERT-001 RECERTIFICATION; production remains HOLD |

## Post-Remediation Recertification Outcome

ERP-CERT-001 V2 subsequently verified CERT-SEC-001 and CERT-SEC-002 as CLOSED and
PASS. Enterprise ERP v2.0.0 is now Production Baseline Approved with Accepted
Deviation for target environment post-deployment validation. The document-control
decision above remains the historical state at patch closure.

## 1. Executive Summary

ERP-SEC-001 menutup dua blocker sertifikasi dan temuan tambahan hasil exploratory
security review pada lapisan API, model scope, policy, controller, service, approval,
attachment, dan direct service call.

Hardening bersifat additive terhadap arsitektur bisnis. Tidak ada perubahan business
rule, workflow, formula financial, inventory rule, procurement rule, database
structure, migration, atau schema endpoint API. Perubahan functional behavior hanya
berupa penolakan akses yang sebelumnya tidak sah.

Hasil akhir dalam scope aplikasi yang diaudit:

| Quality Gate | Result |
| --- | --- |
| Critical Security open | 0 |
| High Security open | 0 |
| Broken Access Control open | 0 |
| Horizontal Privilege Escalation open | 0 |
| Vertical Privilege Escalation open | 0 |
| IDOR open | 0 |
| Unauthorized PII Exposure open | 0 |
| Cross-branch Mutation open | 0 |
| Unauthorized API Access open | 0 |
| Full Regression | PASS: 408 tests, 3116 assertions |

## 2. Security Executive Summary

Authorization kini menggunakan defense in depth:

1. Route dan middleware memvalidasi sesi/token, permission, ability, dan input cabang.
2. Controller melakukan authorization terhadap resource konkret.
3. Policy memvalidasi permission dan ownership cabang.
4. Service mutasi menerima actor dan mengulang permission/ownership guard.
5. Model scope membatasi query, child resource, dan derived resource.
6. Export, print, dashboard, API, dan attachment memakai query ownership yang sama.
7. Resource sensitif disimpan pada private disk dan hanya dikirim melalui route
   terotorisasi.

API token sekarang finite, ability-specific, dapat direvoke, mematuhi force password
change, dan mencatat API login/logout melalui Login History serta Audit Trail existing.

## 3. Security Bug Register

| ID | Severity | Security Bug | Source | Resolution | Status |
| --- | --- | --- | --- | --- | --- |
| SEC-ERP-001 | High | Branch ownership tidak konsisten pada query dan resource non-procurement | CERT-SEC-001 | Shared branch scopes, policy, middleware, dan service guard | CLOSED |
| SEC-ERP-002 | High | API dapat membaca resource cabang lain melalui list, ID, atau branch filter | CERT-SEC-001 | API query scope, explicit Gate, dan branch input rejection | CLOSED |
| SEC-ERP-003 | High | Direct service call dapat melewati controller/policy dan membuat side effect lintas cabang | Exploratory | Actor wajib, permission check, dan branch ownership check pada service | CLOSED |
| SEC-ERP-004 | High | Ability token dan permission user belum dikomposisikan pada seluruh API | CERT-SEC-002 | RequireApiAbility plus user permission mapping | CLOSED |
| SEC-ERP-005 | High | Token wildcard, non-expiring, expired, atau revoked belum ditolak secara seragam | CERT-SEC-002 | Strict token validation dan finite expiry | CLOSED |
| SEC-ERP-006 | High | Force password change dan audit login belum berlaku pada API | CERT-SEC-002 | API login lifecycle diselaraskan dengan web lifecycle | CLOSED |
| SEC-ERP-007 | High | Derived clinical, audit, loyalty, dan child records tidak selalu mewarisi ownership parent | Exploratory | Through-parent and optional-parent branch scopes | CLOSED |
| SEC-ERP-008 | High | Global master service dan administrasi user/role dapat menjadi vertical escalation path | Exploratory | Explicit permission/actor guard dan protected role boundary | CLOSED |
| SEC-ERP-009 | High | Approval request dapat diproses tanpa branch context yang sah | Exploratory | ApprovalEngine actor, branch context, dan approvable ownership guard | CLOSED |
| SEC-ERP-010 | High | Attachment medis, penerimaan, dan return tersimpan pada public disk | Exploratory | Private local storage dan controlled migration command | CLOSED |
| SEC-ERP-011 | High | Nested attachment ID dapat dimanipulasi untuk download/preview/delete resource asing | Exploratory | Parent-child match, unscoped fetch, Gate, dan HTTP 403 | CLOSED |
| SEC-ERP-012 | High | Foreign key atau branch parameter dapat menyisipkan ownership cabang lain | Exploratory | EnsureAccessibleBranchInput, validated relation ownership, dan service guard | CLOSED |
| SEC-ERP-013 | Medium | Upload validation dapat dilewati melalui direct service call | Exploratory | Validation pada service boundary untuk type, size, dan count | CLOSED |
| SEC-ERP-014 | Medium | API login/recovery rate limit dan inactive branch pivot belum cukup ketat | Exploratory | Endpoint throttling dan active-pivot-only branch scope | CLOSED |

Tidak ada finding Critical atau High yang masih terbuka dalam scope audit aplikasi
ERP-SEC-001.

## 4. Root Cause

Root cause utama bukan satu endpoint tunggal, melainkan ownership enforcement yang
sebelumnya tersebar dan bergantung pada entry point:

- Sebagian query hanya mengandalkan filter UI atau controller.
- Policy tidak otomatis melindungi direct service call dan child query.
- Model tanpa branch_id langsung belum selalu menurunkan ownership dari parent.
- API token authentication belum dikombinasikan dengan permission user dan scoped
  ability.
- Global master dan administration service belum selalu meminta actor.
- File sensitif memakai public storage sehingga authorization route dapat dilewati.
- Nested resource belum selalu membuktikan hubungan parent-child sebelum operasi.
- Branchless user dan inactive branch pivot belum memakai default-deny secara
  konsisten.

## 5. Affected Module

Audit dan hardening mencakup:

- Authentication, user, role, permission, branch, attendance, dan approval.
- Patient, queue, visit, prescription, medical examination, medical record, doctor,
  pharmacist, membership, loyalty, dan receivable.
- Medicine, stock, stock movement, stock opname, opening stock, reservation,
  warehouse, transfer, dan inventory.
- Supplier, Purchase Request, Purchase Order, Goods Receiving, Supplier Invoice,
  Supplier Payment, Supplier Return, Credit Note, dan supplier debt.
- Sale, payment, cash session, financial record, shift, promotion, dan pricing.
- Dashboard, analytics, report, export, print, document registry, template,
  signature, attachment, audit, settings, dan backup.
- REST API v1.

## 6. Affected Endpoint

Endpoint web yang diperkuat adalah route family untuk list, detail, datatable,
autocomplete, lookup, create, update, delete, approve, reject, verify, cancel,
receive, print, preview, export, download, upload, dashboard, analytics, dan history
pada seluruh module di atas.

Endpoint sensitif dengan explicit parent/resource authorization mencakup:

- medical-records/attachments/{attachment}/download
- purchases/{purchase}/receipts/{receipt}/attachments/{attachment}
- returns/{returnOrder}/attachments/{kind}/{attachment}
- purchase-requests/{purchaseRequest}/attachments/{attachment}/download
- supplier-invoices/{supplierInvoice}/attachments/{attachment}/preview
- supplier-invoices/{supplierInvoice}/attachments/{attachment}/download
- supplier-payments/{supplierPayment}/attachments/{attachment}/preview
- supplier-payments/{supplierPayment}/attachments/{attachment}/download
- supplier-payments/{supplierPayment}/attachments/{attachment}
- pharmacists/{pharmacist}/documents/{document}/download

Resource asing yang diketahui ada tetapi berada di luar branch actor menghasilkan
403, bukan payload resource.

## 7. Affected API

| API | Security Control |
| --- | --- |
| POST /api/v1/auth/login | Throttle 10/min, active user, force-password guard, finite token, login history, audit |
| POST /api/v1/auth/logout | Authentication, auth.logout ability, revoke token, login history, audit |
| GET /api/v1/auth/me | profile.view ability dan permission user |
| GET /api/v1/docs | docs.view ability dan permission user |
| GET /api/v1/patients, /patients/{id} | patients.view plus patient/branch ownership; PII denied before serialization |
| GET /api/v1/medicines, /medicines/{id} | medicines.view dan global-reference permission boundary |
| GET /api/v1/doctors, /doctors/{id} | doctors.view dan schedule-derived branch ownership |
| GET /api/v1/sales, /sales/{id} | sales.view, query scope, resource Gate, foreign filter rejection |
| GET /api/v1/stocks, /stocks/{id} | stocks.view, branch scope, resource Gate |

Route name, HTTP method, payload schema, dan response schema existing tidak diubah.
Unauthorized behavior diperketat menjadi 401/403 sesuai lifecycle.

## 8. Affected Service

Service hardening mencakup:

- AuthenticationService, ApprovalEngine, InventoryEngine, FinancialRecordingService,
  PolicyEngine, CodeGeneratorService, dan DocumentNumberService.
- RoleService, PermissionService, UserService, BranchService, AttendanceService,
  AuditTrailService, dan SystemSettingService.
- SaleService, StockService, CashService, ShiftService, OpeningStockService,
  WarehouseService, WarehouseTransferService, dan PromotionService.
- PatientService, PatientQueueService, PatientReceivableService, PrescriptionService,
  MedicalExaminationService, MedicalRecordService, DoctorService, PharmacistService,
  MembershipService, dan LoyaltyPointService.
- PurchaseService, PurchaseRequestService, SupplierService, SupplierDebtService,
  SupplierInvoiceService, SupplierPaymentService, ReturnOrderService,
  CreditNoteService, ProcurementLetterService, dan ProcurementDashboardService.
- MedicineService, MedicineSupportService, AnalyticsService, ReportService,
  ImportExportService, DocumentRegistryService, DocumentTemplateService,
  DocumentSignatureService, ReceiptService, dan DatabaseBackupService.

Service mutation yang relevan sekarang meminta actor atau memakai actor autentikasi
existing, lalu memvalidasi permission dan ownership sebelum transaction/side effect.

## 9. Affected Policy

Policy yang diperkuat meliputi Branch, User, Role, Permission, Attendance,
CashSession, Sale, MedicineStock, PurchaseOrder, PurchaseRequest, SupplierInvoice,
SupplierPayment, ReturnOrder, CreditNote, SupplierDebt, Warehouse, WarehouseMapping,
WarehouseTransfer, Patient, PatientQueue, PatientReceivable, Prescription,
MedicalExamination, MedicalRecordAttachment, Doctor, Pharmacist, Promotion,
DocumentRegistry, dan DocumentSignature.

Policy tetap memakai permission existing. Tidak ada role atau permission bisnis baru.

## 10. Affected Resource

Ownership pattern yang digunakan:

| Resource Type | Ownership Source |
| --- | --- |
| Direct branch resource | branch_id |
| Child transaction resource | branch milik parent transaction |
| Optional-parent resource | parent branch bila parent ada; default-deny bila tidak dapat dibuktikan |
| Patient/PII | aktivitas branch yang sah dan audit creator existing |
| Doctor | active/known branch schedule |
| Pharmacist | linked user active branch membership |
| Warehouse transfer | source dan destination branch harus dapat diakses |
| Audit/history/ledger | auditable atau parent resource |
| Global reference master | permission-gated, bukan dipaksa menjadi branch-owned |

## 11. Security Regression Summary

| Verification | Result |
| --- | --- |
| ERP-SEC-001 dedicated | 13 tests, 97 assertions, PASS |
| Focused affected regression before final formatting | 125 tests, 1187 assertions, PASS |
| Full application regression | 408 tests, 3116 assertions, 0 failure |
| Post-format affected regression | 118 tests, 697 assertions, PASS |
| PHP lint | 659 files, PASS |
| Laravel Pint | PASS |
| Vite production build | 88 modules, PASS |
| Composer audit | 0 advisory |
| npm audit at High threshold | 0 vulnerability |
| Composer validation | PASS |
| Sensitive attachment relocation dry run | 0 legacy file in current workspace |
| Sensitive attachment relocation execution | 0 file moved in current workspace |
| git diff --check | PASS |

Full regression dilakukan ulang setelah satu legacy API token fixture diselaraskan
dengan finite ability-specific token policy. Hasil final adalah 408/408 PASS.

## 12. Authorization Matrix

| Actor | Global Reference | Branch Resource | Foreign Branch | Administration |
| --- | --- | --- | --- | --- |
| Super Admin | Sesuai super-admin policy existing | Semua cabang | Allowed by existing super-admin policy | Allowed |
| Owner/Admin Pusat | Sesuai permission dan policy existing | Sesuai accessible branch policy existing | Default deny bila branch tidak accessible | Sesuai permission |
| Admin Cabang | Sesuai permission | Cabang aktif sendiri | 403 | Tidak dapat menaikkan role/permission |
| Purchasing | Sesuai permission procurement | Cabang aktif sendiri | 403 | Denied |
| Apoteker | Sesuai permission apotek/clinical | Cabang aktif sendiri | 403 | Denied |
| Kasir | Sesuai permission POS | Cabang aktif sendiri | 403 | Denied |
| Tanpa permission | Denied | Denied | 403 | Denied |
| Tanpa branch | Global reference hanya bila permission mengizinkan | Empty/default deny | 403 | Sesuai policy global yang eksplisit |

## 13. Authentication Matrix

| Condition | Result |
| --- | --- |
| Valid active user, valid password | Token finite dan scoped diterbitkan |
| Inactive user | Login ditolak |
| Force password change | API login 403, token tidak diterbitkan |
| Invalid credential | Ditolak dan dicatat |
| Expired token | 401 |
| Revoked token | 401 |
| Token tanpa expiry | 401 |
| Wildcard ability token | 401 |
| Missing required ability | 403 |
| User kehilangan required permission | 403 meskipun token memiliki ability |
| Logout | Token direvoke dan event dicatat |
| Refresh token | Tidak ditambahkan; API existing tidak mendukung refresh-token contract |

## 14. Branch Isolation Matrix

| Operation | Enforcement | Expected Foreign Result |
| --- | --- | --- |
| List/search/autocomplete/lookup | Model/service query scope | Tidak muncul |
| Detail/direct URL/API ID | Unscoped identification plus Gate/ownership | 403 |
| Create/update/delete | Input branch guard, policy, service actor guard | 403; no side effect |
| Approve/reject/verify/cancel | Approval and service branch context | 403; status tetap |
| Stock/financial mutation | Engine/service branch guard before transaction | 403; no ledger/stock mutation |
| Dashboard/analytics/report | Accessible branch scope | Foreign data excluded |
| Export/print | Same scoped query and policy | Foreign data excluded/403 |
| Upload/download/preview/delete | Parent-child ownership and private storage | 403 |
| Child/history/audit query | Inherited parent branch scope | Foreign row excluded |
| Foreign key/branch filter injection | EnsureAccessibleBranchInput plus relation validation | 403 |

## 15. PII Protection Summary

Identity number, NIK, alamat, nomor telepon, tanggal lahir, data pasien, resep,
medical examination, dan medical record tidak diserialisasi sebelum permission serta
ownership lolos. Patient dan derived clinical resource mengikuti branch activity atau
parent yang dapat dibuktikan. Attachment medis berada pada private storage dan hanya
dapat diakses melalui route terotorisasi.

Negative test membuktikan API tanpa permission, token tanpa ability, dan actor cabang
asing menerima 403 tanpa nama atau nomor telepon pasien pada response body.

## 16. Open Issue Register

| Item | Severity | Type | Status |
| --- | --- | --- | --- |
| Critical application security finding | Critical | Finding | 0 OPEN |
| High application security finding | High | Finding | 0 OPEN |
| ERP-CERT-001 recertification | Gate | Certification action | OPEN / REQUIRED |
| Production environment validation | Gate | Operational evidence | OPEN / REQUIRED |
| External independent penetration test | Advisory | Additional assurance | Recommended, not an ERP-SEC-001 blocker |

Tidak ada open issue aplikasi dengan severity Critical atau High. Certification dan
environment action tetap terbuka karena patch tidak boleh mengesahkan dirinya sendiri
sebagai production go-live approval.

## 17. Risk Register

Risk register rinci berada pada
../SECURITY/ERP-SEC-001_RISK_REGISTER.md.

Residual risk utama adalah file legacy di environment lain yang belum dipindahkan,
recertification yang belum dijalankan, serta validasi konfigurasi production. Semua
memiliki deployment control dan tidak merepresentasikan finding aplikasi High yang
masih terbuka pada source yang telah diuji.

## 18. Architecture Decision

Keputusan arsitektur rinci berada pada
../SECURITY/ERP-SEC-001_ARCHITECTURE_DECISION.md.

Keputusan utama:

- Reuse Laravel authentication, Gate, policy, middleware, validation, model scope,
  filesystem, rate limiter, Login History, dan Audit Trail existing.
- Tiga reusable model concerns dipakai untuk ownership langsung, melalui parent, dan
  optional parent.
- Tidak dibuat SecurityEngine, AuthorizationEngine, BranchEngine, ApiEngine, atau
  business engine baru.
- Global reference masters tetap global tetapi permission-gated.
- Default untuk ownership yang tidak dapat dibuktikan adalah deny.

## 19. Production Readiness

| Dimension | Status |
| --- | --- |
| Security remediation source | PASS |
| Critical/High application finding | 0 OPEN |
| Business regression | PASS |
| Financial regression | PASS |
| Inventory regression | PASS |
| Business simulation baseline | ERP-BS-001 v1.1 remains PASS |
| Database/migration | No ERP-SEC-001 change |
| API contract | Compatible |
| Documentation | COMPLETE |
| Formal production certification | NOT YET REPEATED |
| Production traffic | HOLD until ERP-CERT-001 recertification and environment validation |

Deployment wajib menjalankan private attachment relocation command pada setiap
environment sebelum traffic:

    php artisan security:private-attachments --dry-run
    php artisan security:private-attachments

Kemudian jalankan regression smoke, route/cache deployment procedure, dan verifikasi
storage local tidak dapat diakses langsung dari public web root.

## 20. Final Recommendation

**PASS**

Seluruh finding High yang ditemukan dalam scope ERP-SEC-001 telah ditutup dan diuji.
ERP siap mengulang ERP-CERT-001. Production go-live belum disetujui oleh dokumen ini;
keputusan tersebut harus berasal dari recertification dan validasi environment.

## Files Changed By Security Scope

Perubahan source dikelompokkan sebagai berikut:

- Middleware/bootstrap/routes: API token authentication, API ability, branch input,
  protected attachment routes, throttling, dan relocation command.
- Models/concerns: User, Branch, ApiToken, direct/derived branch-owned resources,
  child/history/audit resources.
- Policies: branch, administration, transaction, inventory, procurement, clinical,
  document, dan warehouse resources.
- Services: authentication, foundation engines existing, access management, master,
  transaction, clinical, procurement, report/export/print, system setting, dan backup.
- Controllers/API: explicit resource authorization and foreign resource 403 handling.
- Tests: ERP-SEC-001 negative matrix plus compatible fixture updates.
- Documentation: Security Register, Risk Register, ADR, Security Matrix, status,
  changelog, release note, README, dan patch closure.

## Backward Compatibility

- Business rule: unchanged.
- Workflow and approval semantics: unchanged.
- Financial and inventory formulas: unchanged.
- Procurement lifecycle: unchanged.
- Database schema and migration: unchanged by ERP-SEC-001.
- API route, method, request schema, and response schema: unchanged.
- Authorized user behavior: compatible.
- Unauthorized or cross-branch behavior: intentionally denied.
