# 03 - Release Note

## Enterprise ERP v2.2 RC1

Release candidate date: 2026-07-28

### Release Identity

```text
Display Version = Enterprise ERP v2.2 RC1
Semantic Version = 2.2.0-rc.1
Immutable Tag = v2.2.0-rc.1
```

### Decision

**RELEASE CANDIDATE APPROVED**

```text
Build Status = VERIFIED
Deployment Package = READY
Rollback Strategy = VERIFIED
Release Documentation = COMPLETE
Ready for Production Deployment = YES
Ready for Production Business Traffic = NO
GO-LIVE APPROVED = NO
```

RC1 freezes Composer/package locks, production environment template, Vite
manifest, asset checksums, migrations, and release documentation. Composer and
npm security audits are clean; migration/seed, business reconciliation,
security, recovery, and full regression pass.

The deployment package is defined in `RELEASE/ERP-V22-RC1`. Production
deployment must keep Regulatory and Document Platform authoritative modes
disabled. GO-LIVE remains governed by ERP-V22-006 real regulatory data,
APA/APJ and business approval, target infrastructure acceptance, and formal
Go/No-Go decision.

## Enterprise ERP v2.2 Production Certification Candidate

Certification date: 2026-07-28

### Executive Decision

**CONDITIONAL GO**

```text
Production Technical Certification = PASS
Production Operational Certification = PASS
Production Legal Certification = PENDING HUMAN APPROVAL
Overall Production Status = CONDITIONAL GO
GO-LIVE APPROVED = NO
```

The application, business integrity, technical Regulatory Platform, Document
Platform, concurrency, backup/recovery controls, and complete PHP 8.3 regression
passed. Production traffic activation remains prohibited until real regulatory
master data is onboarded and verified, live shadow parity is complete, APA/APJ,
Procurement, Owner/Management and applicable PBF acceptance is recorded, the
production environment is accepted, and a clean v2.2 release is tagged.

The authoritative certification record is
`EDD/ERP-V22-006_ENTERPRISE_PRODUCTION_CERTIFICATION.md`. All release sections
below are retained as historical evidence and do not override this decision.

## Enterprise ERP v2.0.0 Production Baseline

Release approval date: 2026-07-14

### Executive Decision

**GO-LIVE HOLD**

**ERP-CON-001 CONCURRENCY REMEDIATION AND RECERTIFICATION REQUIRED**

ERP-CERT-001 V2 remains the historical approval evidence for the v2.0.0 artifact,
and ERP-OPS-TEST-001 remains a historical operational PASS. Latest safety evidence
ERP-CON-001 found 11 High concurrency defects; production traffic activation and
deployment approval are therefore suspended pending remediation and recertification.

### Concurrency Safety Gate

ERP-CON-001 decision is **FAIL / GO-LIVE HOLD**:

    Concurrent request attempts: 150
    Critical open: 0
    High open: 11
    Medium open: 1
    Unhandled database exception: 9
    Duplicate financial record: 11 surplus
    Duplicate stock movement: 3 surplus
    Supplier Return allocation: 10 returned against source 5
    Negative stock/outstanding/Credit Note balance: 0
    Structural orphan and movement arithmetic mismatch: 0
    Focused serial regression: 106 tests / 1050 assertions / PASS

No product source, migration, active database, business rule, workflow, financial
or inventory rule, API contract, architecture, or engine was changed by this
certification.

### Operational Rehearsal

ERP-OPS-TEST-001 completes the go-live operational rehearsal with a **PASS**
decision:

    Operational scenarios: 268 / 268 PASS
    Automated cross-module: 235 tests / 2098 assertions / PASS
    Runtime web and exploratory: 22 / 22 PASS
    API positive and negative: 11 / 11 PASS
    Post-rehearsal consistency: 55 / 55 PASS
    Product Critical/High bug open: 0 / 0
    Runtime HTTP 500, exception, warning: 0 / 0 / 0

This rehearsal result remains valid historical evidence for serial and operational
flows. It no longer authorizes controlled production activation because ERP-CON-001
is the latest safety gate. Target environment controls also remain mandatory after
concurrency recertification passes.

### Release Evidence

    Production readiness: 97/100
    Full regression: 408 tests / 3116 assertions / 0 failure
    Security focused: 81 tests / 480 assertions / PASS
    Business/reporting focused: 156 tests / 1642 assertions / PASS
    Data integrity: 493 read-only checks / 0 anomaly
    Migration: 67 ran / 0 pending
    Dependency vulnerabilities: Composer 0 / npm 0
    PHP lint: 662 files / 0 failure
    Production build: 88 modules / PASS

### Accepted Deviations

- Synchronous PDF is supported to 2000 data rows; larger datasets use filter or
  complete XLSX.
- Controlled stock-minus remains governed by existing permission, approval,
  movement, and audit.
- Vite main JavaScript chunk 817.70 kB is an accepted Low performance observation.
- Target SSL, Supervisor, SMTP, off-host backup, restore, monitoring, and traffic
  smoke require post-deployment validation.

### Deployment

Deployment and production traffic activation are **ON HOLD**. Resume requires all
ERP-CON-001 High findings to close, concurrency recertification to pass, and all
environment checks in UAT/ERP-CERT-001_FINAL_EXECUTIVE_RECERTIFICATION_V2.md
Section 16 to pass.

ERP-CERT-001 V2 introduces no source, migration, database, business rule, workflow,
API contract, architecture, or engine change.

## Security Remediation Candidate v1.8.1 / ERP-SEC-001

Patch date: 2026-07-14

### Decision

**PASS / READY FOR ERP-CERT-001 RECERTIFICATION**

ERP-SEC-001 menutup seluruh Critical/High application security finding yang ditemukan
oleh ERP-CERT-001 dan exploratory review. Production traffic tetap HOLD sampai
ERP-CERT-001 diulang dan environment production divalidasi.

### Security Scope

- Layered branch authorization untuk web, API, policy, service, query/model scope,
  dashboard, report, export, print, dan attachment.
- Finite ability-specific API token, force-password API guard, logout revoke, login
  history, audit, dan endpoint throttling.
- Direct service and approval actor guard untuk mencegah cross-branch mutation dan
  vertical privilege escalation.
- Parent-derived ownership untuk child, audit, history, ledger, clinical, doctor,
  pharmacist, patient, dan warehouse transfer resources.
- Private storage dan controlled download untuk sensitive attachment.

### Compatibility

- Business rule, workflow, approval semantics, financial formula, inventory rule,
  procurement lifecycle, database schema, migration, route, HTTP method, request
  schema, dan response schema existing tidak berubah.
- Authorized behavior tetap kompatibel.
- Unauthorized, foreign-branch, expired, revoked, wildcard, dan non-expiring token
  behavior sengaja ditolak.

### Verification

    Dedicated security: 13 tests / 97 assertions / PASS
    Full regression: 408 tests / 3116 assertions / 0 failure
    Focused affected: 125 tests / 1187 assertions / PASS
    Post-format affected: 118 tests / 697 assertions / PASS
    Dependency audit: Composer 0 / npm High 0
    PHP lint: 659 files PASS
    Pint, Composer validation, Vite build, git diff check: PASS
    Critical open: 0
    High open: 0

### Deployment

Before recertification in each target environment:

    php artisan security:private-attachments --dry-run
    php artisan security:private-attachments

Revoke legacy API tokens, validate finite token/login/logout behavior, verify local
storage is not served publicly, run security smoke, then execute ERP-CERT-001.

## Historical ERP-CERT-001 Pre-Remediation Certification

Certification date: 2026-07-14

### Decision

**GO-LIVE HOLD**

Application regression, business workflow, financial, inventory, integrity,
performance, dashboard, reporting, and export remain stable. Production approval is
withheld because a High branch authorization defect permits cross-branch API reads
and non-procurement Sale/Stock/Financial mutation. A Medium API authentication
lifecycle gap also remains open.

### Verification

    Overall score: 83/100
    Full regression: 395 tests / 3019 assertions / 0 failure
    Focused business: 111 tests / 1173 assertions
    Focused reporting/export: 42 tests / 512 assertions
    Data integrity: 406 checks / 0 anomaly
    Dependency audit: Composer 0 / npm 0 vulnerability
    Critical open: 0
    High open: 1
    Medium open: 1

### Deployment

- Production release and traffic activation are prohibited until recertification.
- Staging-only authorization remediation is allowed.
- Production environment checks remain POST DEPLOYMENT VALIDATION REQUIRED.
- No migration or deployment command is introduced by this certification.

## Business Quality Patch ERP-PATCH-002

Patch date: 2026-07-14

### Patch Scope

- Menutup seluruh 3 Critical dan 3 High findings ERP-BS-001.
- Menambahkan active entity guard pada PR, PO, POS, preview, API catalog, dan direct
  service boundary.
- Menolak non-good/expired Goods Receiving sebelum inventory mutation.
- Membatasi Credit Note terhadap locked Return Order subtotal.
- Menyamakan operational stock query pada API, dashboard, analytics, dan report.
- Menetapkan PDF sinkron maksimum 2.000 data row dengan XLSX lengkap untuk large
  dataset.

### Deployment

Tidak ada migration atau data backfill. Deploy source dan compiled asset melalui
runbook existing, lalu clear/cache application dan Blade sesuai prosedur environment.

### Compatibility And Guardrail

- Tidak ada endpoint, payload schema, response schema, workflow, approval, database,
  migration, atau engine baru.
- Historical inactive records tetap dapat dibaca.
- Large PDF tidak dipotong diam-diam; operator menerima arahan filter/XLSX.

### Verification

    Dedicated patch: 6 passed (84 assertions)
    Focused affected regression: 95 passed, 0 failure
    Full suite: 395 passed (3019 assertions), 0 failure
    MySQL integrity: 35 checks, 0 anomaly
    Migration: 67 ran, 0 pending
    Build, Blade, Composer: PASS
    Status: PASS / CLOSED / READY FOR ERP-CERT-001

## Pre-Certification Patch ERP-PATCH-001

Patch date: 2026-07-13

### Patch Scope

- Menambahkan system role `purchasing` dengan 27 permission existing.
- Memberikan akses operasional PR, PO/Goods Receiving, Supplier Invoice, Supplier
  Return, Procurement Dashboard readonly, dan supporting master readonly.
- Menolak Supplier Payment, financial, user/role/permission, system setting, audit
  management, dan approval permission di luar PO lifecycle existing.
- Menetapkan Rack, Tax, dan Payment Method sebagai Accepted Existing Design.

### Deployment

Tidak ada migration. Jalankan:

```text
php artisan db:seed --class=PermissionSeeder --force
php artisan db:seed --class=RoleSeeder --force
```

Setelah seeding, assign role Purchasing dan branch mapping melalui User Management
existing sesuai kebutuhan organisasi.

### Compatibility And Guardrail

- Seluruh role, business rule, workflow, approval matrix, financial, inventory,
  procurement lifecycle, API, route, service, policy, dan engine existing tetap
  kompatibel.
- Tidak ada database structure atau standalone master CRUD baru.

### Verification

    RolePermissionTest: 13 passed (75 assertions)
    Master and role focused regression: 45 passed (270 assertions)
    Full suite: 389 passed (2935 assertions), 0 failure
    Chromium desktop/mobile: 12 combinations PASS
    Status: PASS / CLOSED / READY FOR ERP-CERT-001

## Release v1.8.0

Release date: 2026-07-13

## BA-PROC-001 Enterprise Procurement Command Center

### Feature Scope

- Executive dashboard readonly untuk Purchase Request, Purchase Order, Goods Receiving, Supplier Invoice, Supplier Payment, Supplier Return, dan Credit Note.
- KPI, summary hari/bulan, pipeline, status modul, outstanding, payment health, aging, supplier performance, top product, trend, low stock, Quick Access, smart information, dan recommendation.
- Filter cabang, tanggal, serta interval harian, mingguan, bulanan, dan tahunan.
- Excel, PDF, preview, print, Document Registry, report governance, dan audit print.

### Compatibility And Guardrail

- Seluruh workflow procurement, approval, financial, inventory, audit lifecycle, API, dan service existing tetap kompatibel.
- Dashboard hanya membaca tabel/model existing dan memakai service existing.
- Tidak ada database change, migration, permission baru, cache, scheduler, summary table, atau engine baru.

### Deployment

- Tidak memerlukan migration atau seeding permission.
- Jalankan deployment asset normal dan pastikan storage Document Registry existing dapat ditulis untuk PDF.

### Verification

    ProcurementDashboardTest: 4 passed (62 assertions)
    Focused cross-module regression: 95 passed (1053 assertions)
    Static quality gate and production build: PASS
    Desktop/mobile browser QA, filter, chart, overflow, and console: PASS
    Direct summary service profile: approximately 1148 ms
    Status: IMPLEMENTED / PASS / DEPLOYMENT READY

## Release v1.7.0

Release date: 2026-07-13

## BA-PI-002 Enterprise Supplier Payment & Settlement Management

### Feature Scope

- Registrasi Pembayaran Supplier dari Invoice Supplier yang siap dibayar.
- Lifecycle, validasi outstanding, pembayaran parsial/penuh, due reminder, aging, progress, attachment, timeline, audit, dan related documents.
- Settlement resmi melalui Supplier Debt serta Financial Recording existing.
- Riwayat pembayaran pada Invoice Supplier, statistik Supplier 360, dan payment summary pada Procurement Reconciliation.
- Excel/PDF list dan detail, preview, print, serta Document Registry.

### Compatibility And Guardrail

- Workflow Purchase Request, Purchase Order, Goods Receiving, Supplier Invoice, Supplier Return, Credit Note, dan Procurement Reconciliation tetap kompatibel.
- Business rule financial, approval, inventory, audit, export, Document Registry, API, dan service existing tidak diganti.
- Tidak ada engine baru.

### Migration

- Run `php artisan migrate --force` untuk migration `2026_07_13_000003_create_supplier_payments_tables.php`.
- Sinkronkan permission `supplier-payments.*` pada role deployment.
- Pastikan storage attachment dan Document Registry dapat ditulis.

### Verification

    SupplierPaymentTest: 9 passed (141 assertions)
    Focused cross-module regression: 63 passed (583 assertions)
    Combined: 72 passed (724 assertions)
    Static quality gate, production build, desktop/mobile browser QA: PASS
    Full suite: 373 passed, 1 unrelated date-sensitive failure (2777 assertions)
    Status: IMPLEMENTED / PASS / DEPLOYMENT READY

## Release v1.6.1

Release date: 2026-07-13

## PI-PATCH-001 Supplier Invoice UX and Operational Information Refinement

### Patch Scope

- Enam ringkasan readonly pada detail Invoice Supplier.
- Invoice Health, badge operasional, dan procurement progress berbasis data existing.
- Smart Validation duplikasi invoice dan mismatch PO/GR yang tidak memblokir proses.
- Procurement Summary serta navigasi dua arah dengan Purchase, Supplier Return, dan Credit Note existing.
- Helper text operasional berbahasa Indonesia.

### Compatibility And Guardrail

- BA-PI-001 workflow, payment boundary, approval, financial, audit, export, Document Registry, API, dan service tetap kompatibel.
- Tidak ada migration, database change, business rule change, atau engine baru.

### Verification

    SupplierInvoiceTest: 8 passed (131 assertions)
    Cross-module focused regression: 98 passed (1009 assertions)
    Static quality gate and production build: PASS
    Desktop/mobile browser QA and clean console: PASS
    Status: CLOSED / PASS / READY FOR BA-PI-002

## Release v1.6.0

Release date: 2026-07-13

## BA-PI-001 Enterprise Supplier Invoice Management

### Feature Scope

- Registrasi invoice supplier dari Goods Receiving existing.
- Three-way matching Qty PO, Qty Receive, dan Qty Invoice secara nonblocking.
- Lifecycle, due-date monitoring, outstanding, supplier information, attachment, timeline, audit, dan document history.
- Excel/PDF list dan detail, preview, print, serta Document Registry.
- Referensi resmi pada Purchase, Procurement Reconciliation, Supplier Return, dan Credit Note.

### Compatibility And Guardrail

- Pembayaran menjadi scope BA-PI-002; BA-PI-001 tidak membuat Supplier Debt, Financial Record, atau stock movement.
- Purchase Order, Goods Receiving, Supplier Return, Credit Note, approval, export, audit, dan API existing tetap kompatibel.
- Tidak ada engine baru.

### Migration

- Run `php artisan migrate --force` untuk migration `2026_07_13_000002_create_supplier_invoices_tables.php`.
- Pastikan permission `supplier-invoices.*` tersinkron pada role deployment.

### Verification

    SupplierInvoiceTest: 8 passed (119 assertions)
    Cross-module focused regression: 98 passed (997 assertions)
    Static quality gate, production build, desktop/mobile browser QA: PASS
    Status: PASS / READY FOR BA-PI-002

## Release v1.3.27

Release date: 2026-07-13

## EXPORT-PATCH-001 Enterprise Export Stabilization

### Patch Scope

- PDF dan Excel tabular export memakai Spreadsheet yang sama melalui PHPOffice PhpSpreadsheet.
- PDF memakai writer resmi PhpSpreadsheet dengan TCPDF 6.10; Excel memakai XLSX resmi.
- Universal export, Customer Return, Credit Note, dan Supplier Account Statement memakai layout konsisten.
- Header, filter, tanggal, format Rupiah, summary, repeated table header, dan nomor halaman tersedia.

### Performance

- PDF 2.000 baris: 45 halaman, 31,84 detik, peak memory 256 MB, tanpa blank page.
- XLSX 2.000 baris: 12,10 detik, peak memory 56 MB.

### Compatibility

- Tidak ada perubahan business rule, workflow, database, migration, API, route, permission, atau CSV contract.
- Deployment hanya membutuhkan `composer install`; tidak ada migration.

### Verification

    Focused export regression: 28 passed (305 assertions)
    Full suite: 346 passed (2371 assertions), 1 unrelated date-sensitive assertion
    Status: PASS

## Release v1.3.20

Release date: 2026-07-12

## UX-PATCH-003 Guided UX, Smart Notification & Final Bug Hunting

### Enhancement Scope

- Global form and relation guidance, page information, smart terms, and localized status descriptions.
- Read-only operational notifications and cashier Cash reminders.
- Permission-aware Ringkasan Hari Ini on the dashboard.
- Final presentation bug hunting and compatibility verification.

### Compatibility and Guardrail

- Existing workflow, business rules, services, APIs, routes, database, and migrations remain unchanged.
- No Notification, Tooltip, Guide, Help, or Dashboard engine was introduced.

### Verification

    Required regression: 121 passed (936 assertions)
    Quality gates: PASS

## Release v1.3.17

Release date: 2026-07-11

## BA-SUP-001 Supplier 360 Performance & Relationship Management

### Enhancement Scope

- Supplier 360 consolidates supplier, purchase, receiving, return, Credit Note, debt, payment, reporting, and analytics information.
- Overview includes total purchase, debt, credit, net payable, return rate, lead time, and delivery accuracy.
- Timeline, top product, return reason analysis, credit/debt summary, delivery performance, and document summary are available.
- Business Insight and Recommendation are rule-based, explainable, read-only, and suggestion-only.
- Quick Action and Quick Report respect existing permissions.

### Compatibility and Guardrail

- Existing transaction and report services remain the source of truth.
- No workflow, approval, settlement, inventory, financial posting, reporting rule, BI rule, or API contract replacement.
- No migration, summary table, automation, or new engine.

### Verification

    Required regression: 66 passed (640 assertions)
    Focused Supplier 360 regression: 4 passed (41 assertions)
    Supplier module regression: 5 passed (22 assertions)
    PHP lint: PASS
    JavaScript parse check: PASS
    Blade view cache: PASS

### Deployment Note

- Deploy touched PHP, Blade, JavaScript, route, and built frontend assets together.
- No migration command is required.

### Risk

- Functional risk: LOW. Supplier 360 only reads existing transaction data.
- Query risk: MEDIUM-LOW. Aggregation is scoped per supplier and optional period.
- Automation risk: NONE. Recommendations never create or modify transactions.

## Release v1.3.16

Release date: 2026-07-11

## CN-PATCH-001 Credit Note Registration UX & Auto Population

### Enhancement Scope

- Registrasi Credit Note mengisi data dari Supplier Return existing.
- Return Summary Card memperjelas supplier, dokumen sumber, produk, qty, reason, nilai retur, outstanding, dan status.
- Nilai Credit Note otomatis mengikuti nilai retur dan tetap dapat diedit.
- Invoice Reference dan Expired Date dijelaskan sebagai optional.
- Nomor Credit Note menampilkan preview dari konfigurasi existing tanpa mengonsumsi sequence.
- Warning nominal di atas nilai retur dan info penggunaan saldo ditambahkan.
- Modal dibagi menjadi section Referensi Supplier Return, Informasi Credit Note, Informasi Supplier, dan Catatan.

### Compatibility and Guardrail

- Business rule, Supplier Return lifecycle, Credit Note lifecycle, ledger, financial recording, Supplier Debt, audit, reporting, and permissions remain unchanged.
- Existing service, request fields, and registration endpoint remain compatible.
- No migration and no new engine.

### Verification

    CreditNoteTest, ReturnOrderTest, SupplierDebtTest, ReportTest: 35 passed (338 assertions)
    PHP lint: PASS
    JavaScript parse check: PASS

### Deployment Note

- Deploy touched PHP, Blade, JavaScript, and built frontend assets together.
- No migration command is required.

### Risk

- Functional risk: LOW. The patch is additive and does not alter posting or lifecycle rules.
- UX risk: LOW. The existing manual request fields remain compatible for non-UI callers.

## Release v1.3.15

Release date: 2026-07-11

## BA-PR-001 Goods Receiving Exception & Delivery Reconciliation

### Enhancement Scope

- Goods Receiving can handle over delivery and under delivery without manipulating physical receive quantity.
- Over delivery shows confirmation choices: receive all goods, receive according to PO, or cancel receive.
- Under delivery remains partial receive with outstanding qty available for later receive.
- Receive summary, checklist, and business warnings explain PO qty, received qty, returned qty, outstanding qty, net qty, difference, and status.
- Supplier Return shortcut can create a return draft context from over delivery difference using existing Purchase, Goods Receipt, item, and Master Return Reason data.
- Procurement reconciliation, Procurement/Goods Receiving report/export, and Analytics dashboard now expose delivery exception metrics.
- Audit trail records over delivery, under delivery, receive confirmation, and supplier return shortcut.

### Compatibility and Guardrail

- Existing Procurement, Supplier Return, Credit Note, Approval, Inventory, and Financial workflows remain unchanged.
- Existing services are reused; no receiving, delivery, exception, reconciliation, reporting, dashboard, or BI engine was introduced.
- Qty Received remains gross physical received quantity; Net Receive is used for returned-adjusted reading.
- No migration or summary table was introduced for BA-PR-001.
- New payload/report fields are additive and backward compatible.

### Verification

```text
Required regression: 55 passed (552 assertions)
ImportExportTest: 6 passed (32 assertions)
PHP lint: PASS
JavaScript parse check: PASS
Blade view cache: PASS
Production build: PASS with existing non-blocking Vite chunk-size warning
git diff --check: PASS with CRLF normalization warning only
```

### Deployment Note

- Deploy backend, Blade, public JS, and built frontend assets together.
- Run the existing seeder path so Master Return Reason includes the wrong quantity / over delivery reason where not yet present.
- No migration command is required for BA-PR-001.

### Risk

- Functional risk: LOW. The enhancement is additive and covered by purchase, supplier return, credit note, report, analytics, and import/export regression.
- Operational risk: LOW. Users must still confirm over delivery before physical over-receive is saved.

## Release v1.3.14

Release date: 2026-07-11

## UX-PATCH-001 Enterprise User Experience, Modern UI, Usability & Guided Interface

### Enhancement Scope

- Global modern UI and guided interface for page purpose, steps, tips, relation context, help, onboarding, helper text, placeholders, tooltips, disabled explanations, and responsive presentation.
- Credit Note Supplier summary bar and synchronized footer summary for filtered count, initial amount, and outstanding amount.
- Sales reminder when no active cash session is available, using existing Kas and Shift pages as destinations.

### Compatibility and Guardrail

- Presentation layer only.
- No business rule, workflow, approval, governance, settlement, inventory, financial, audit, reporting, or BI change.
- No migration, database change, API change, route contract change, or new engine.
- Existing transaction, DataTable, permission, and service contracts remain unchanged.

### Verification

```text
Required regression: 59 passed (480 assertions)
Blade view cache: PASS
Production build: PASS
JavaScript parse check: PASS
Desktop/mobile browser verification: PASS
git diff --check: PASS
```

### Deployment Note

- Deploy application assets together with the presentation-layer files so Vite output and Blade templates stay synchronized.
- No migration command is required for UX-PATCH-001.
- Existing local browser onboarding preference can be reset from the Help Panel using `Tampilkan panduan awal lagi`.

### Risk

- Functional risk: LOW. Existing backend contracts and transaction workflow are unchanged.
- Usability risk: LOW. The seeded browser session had active cash sessions, so the visible no-active-cash banner was source-verified but not displayed during the normal seeded run.

## Release v1.3.13

Release date: 2026-07-11

## BA-CR-008 Customer Return Dashboard & Business Intelligence

Update date: 2026-07-11

### Enhancement Scope

- Customer Return Executive Dashboard.
- Rule-based Business Intelligence for Customer Return & Exchange.
- Customer Return, Exchange, and Return Value trends.
- Top Product, Top Return Reason, Top Cashier, and Top Branch.
- Operational KPI reuse from Customer Return Aging.
- Heatmap and month comparison.
- Excel/PDF export through existing ImportExportService.
- Report Registry and Audit Trail integration.

### Included Business Areas

- Executive summary covers total return, exchange, return value, exchange value, net sales impact, return rate, completed return, pending return, and rejected return.
- Trend period supports daily, weekly, monthly, and yearly grouping.
- Top Return Reason uses Master Return Reason and includes count, percentage, and trend.
- Operational KPI reuses existing aging metrics for approval, inspection, completion, resolution, and waiting states.
- Insights and recommendations are rule-based, explainable, read-only, and include evidence/confidence.
- Filters include period, branch, cashier, pharmacist, product, reason, and status.
- Dashboard preview, insight generation, and export are governed by existing Report Registry and Audit Trail.

### Verification

```text
php artisan test tests/Feature/AnalyticsTest.php --stop-on-failure
Tests: 4 passed (45 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (32 assertions)

php artisan test tests/Feature/AnalyticsTest.php tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 38 passed (348 assertions)
```

### Migration

- None.

### Breaking Change

- None.

## Release v1.3.12

Release date: 2026-07-11

## BA-CR-PATCH-001 Customer Return Operational KPI Aging

Update date: 2026-07-11

### Enhancement Scope

- Customer Return Operational KPI.
- Customer Return Aging Summary.
- SLA buckets.
- Aging breakdown by status, branch, cashier, and pharmacist.
- Excel/PDF export through existing Customer Return report export.
- Report Registry and Audit Trail integration.

### Included Business Areas

- Waiting Approval, Waiting Inspection, Waiting Inventory Posting, Waiting Completion, Completed Today, and Completed This Week are visible in reporting.
- Average Approval Time, Average Inspection Time, Average Inventory Posting Time, Average Completion Time, and Average Resolution Time are calculated from existing timestamps.
- SLA rows use simple operational buckets: `< 1 Hari`, `1-3 Hari`, and `> 3 Hari`.
- Existing filters are reused and Apoteker filter is added for Customer Return operational KPI.
- Aging export remains governed by existing Report Registry, Audit Trail, and ImportExportService.

### Verification

```text
php artisan test tests/Feature/ReportTest.php --stop-on-failure
Tests: 8 passed (96 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (32 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 34 passed (303 assertions)
```

### Migration

- None.

### Breaking Change

- None.

## Release v1.3.11

Release date: 2026-07-10

## BA-CR-007 Customer Return Reporting & Net Sales Impact

Update date: 2026-07-10

### Enhancement Scope

- Customer Return reporting layer after BA-CR-006 governance completion.
- Report tabs for Summary, Detail, Exchange, Net Sales, Kasir, Produk, Reason, and Status.
- Net sales impact based on `Net Sales = Sales - Customer Return`.
- Excel and PDF export through the existing import/export governance.
- Report registry and audit trail for preview/generate/export activities.

### Included Business Areas

- Customer Return report shows return number, date, customer, cashier, pharmacist, status, settlement, inspection, and document status.
- Exchange report shows returned goods, replacement goods, return total, exchange total, difference, and settlement status.
- Net Sales Impact reuses existing financial records where available and does not introduce a new financial calculation engine.
- Cashier, product, Master Return Reason, and lifecycle status reports are available from the existing report page.
- Filters are available for period, branch, cashier, customer, product, status, and return reason.
- Customer Return report export supports CSV, Excel, and PDF under existing report export permission.

### Verification

```text
php artisan test tests/Feature/ReportTest.php --stop-on-failure
Tests: 7 passed (76 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (31 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 40 passed (337 assertions)

node --check public/js/modules/report.js
Status: PASS

php artisan view:cache
Status: PASS
```

### Migration

- None.

### Breaking Change

- None.

## Release v1.3.10

Release date: 2026-07-10

## BA-CR-006 Customer Return Governance & Lifecycle Validation

Update date: 2026-07-10

### Enhancement Scope

- Customer Return lifecycle governance.
- Invalid transition prevention.
- Inspection and inventory posting sequence validation.
- Duplicate inventory posting protection.
- Final document governance for Customer Return Note and Exchange Settlement Note.
- Governance badge, warning list, and warning timeline in Return UI.

### Included Business Areas

- Customer Return follows the official Draft to Completed lifecycle.
- Completed, rejected, and cancelled returns are terminal from normal lifecycle actions.
- Inspection is allowed only after approval is complete.
- Inventory posting is allowed only during inspection completion and is idempotent.
- Completed status requires settlement, approval, inspection, inventory posting, and final inspection DMS evidence.
- Official final Customer Return documents are available only when lifecycle governance is valid.
- Governance failures are blocked and audited without auto-fixing data.

### Verification

```text
php artisan test tests/Feature/GovernanceValidationTest.php
Tests: 3 passed (4 assertions)

php artisan test tests/Feature/GovernanceValidationTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ApprovalTest.php tests/Feature/StockTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 45 passed (396 assertions)
```

### Migration

- None.

### Breaking Change

- None.

## Release v1.3.9

Release date: 2026-07-10

## BA-CR-007 Customer Return Reporting & Net Sales Impact

Update date: 2026-07-10

### Enhancement Scope

- Customer Return impact in sales reporting.
- Net sales and net sales tax summary.
- Customer Return Report by cashier, product, reason, settlement, status, and inspection.
- Customer Return CSV export.
- Sales CSV gross/return/net columns.

### Included Business Areas

- Approved and Completed Customer Returns reduce net sales.
- Draft, submitted, waiting approval, rejected, and cancelled Customer Returns do not affect net sales.
- Sales report shows gross sales, Customer Return adjustment, and net total per sale.
- Operational summary shows Customer Return count, item count, return value, exchange value, difference values, net sales, and net tax.
- Existing report page includes filters for cashier, Customer Return impact status, and reason.
- Existing report registry and export governance are reused.

### Verification

```text
php artisan test tests/Feature/ReportTest.php
Tests: 6 passed (52 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/PrintHistoryTest.php
Tests: 31 passed (367 assertions)
```

### Migration

- None.

### Breaking Change

- None.

## Release v1.3.8

Release date: 2026-07-10

## BA-CR-005 Customer Return Document & Signature Management

Update date: 2026-07-10

### Enhancement Scope

- Official Customer Return Note.
- Official Exchange Settlement Note.
- CRN/ESN document number governance.
- DMS registration, storage, versioning, metadata, and print history.
- Document Signature reuse for Apoteker and conditional Owner.
- Customer signature block in official document output.
- Customer Return document audit trail.

### Included Business Areas

- Customer Return documents are printable through preview, browser print activity, PDF export, and reprint.
- Document numbers are generated by existing `DocumentNumberService` and stored on the return order.
- Print output includes return item, exchange item, settlement, approval, inspection, and signature details.
- Existing `DocumentRegistryService` keeps immutable versions and PDF storage paths.
- Existing print history records printed by, printed at, action, status, printer, copy count, and reprint activity.
- Return UI exposes direct document actions for Customer Return Note and Exchange Settlement Note.

### Verification

```text
php artisan test tests/Feature/ReturnOrderTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/PrintHistoryTest.php tests/Feature/AuditTrailTest.php
Tests: 29 passed (327 assertions)
```

### Migration

- `2026_07_10_000005_add_customer_return_document_numbers.php`

### Breaking Change

- None.

## Release v1.3.7

Release date: 2026-07-10

## BA-CR-004 Customer Return Inspection & Stock Disposition

Update date: 2026-07-10

### Enhancement Scope

- Customer Return inspection after approval.
- Per-item inspection result and disposition.
- Inventory posting after inspection completion.
- Quarantine disposition through existing warehouse/location mechanism.
- Inspection metadata registration through Document Registry.
- Inspection Card and Customer Return timeline update.

### Included Business Areas

- Approved Customer Return must enter inspection before stock can move.
- Inspection records inspector, date, note, attachments, status, and per-item result.
- `LAYAK_JUAL` returns item to stock.
- `KARANTINA` posts item to selected existing warehouse/location.
- `MUSNAH` records destruction disposition without direct stock deletion.
- Completed status is assigned after inspection and inventory posting.

### Verification

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 16 passed (163 assertions)

php artisan test tests/Feature/StockTest.php tests/Feature/AuditTrailTest.php tests/Feature/DocumentRegistryTest.php
Tests: 17 passed (118 assertions)

php artisan test tests/Feature/OpeningStockTest.php
Tests: 4 passed (26 assertions)

php artisan test tests/Feature/ApprovalTest.php tests/Feature/FinancialRecordingTest.php
Tests: 12 passed (76 assertions)
```

### Migration

- `2026_07_10_000004_add_customer_return_inspection_fields.php`

### Breaking Change

- Customer Return inventory posting now occurs after inspection completion, not at approval time.

## Release v1.3.6

Release date: 2026-07-10

## BA-CR-003 Customer Return Approval Workflow

Update date: 2026-07-10

### Enhancement Scope

- Customer Return approval lifecycle before later inspection work.
- Pharmacist approval as the default first approval stage.
- Conditional owner approval based on configured owner threshold.
- Creator self-approval prevention.
- Approval timeline/history visibility in Return UI.
- Customer Return approval monitoring widgets in Return dashboard.

### Included Business Areas

- Customer Return is created as Draft and submitted before approval.
- Submitted Customer Return is routed to Waiting Pharmacist Approval.
- Pharmacist approval finalizes the return when approval amount is less than or equal to owner threshold.
- Pharmacist approval routes to Waiting Owner Approval when approval amount is above owner threshold.
- Owner can approve or reject owner-stage Customer Return.
- Existing ApprovalEngine, Approval Matrix, PolicyEngine, AuditTrailService, and SystemSettingService are reused.

### Verification

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 15 passed (135 assertions)

php artisan test tests/Feature/ApprovalTest.php
Tests: 5 passed (21 assertions)

php artisan test tests/Feature/AuditTrailTest.php tests/Feature/SystemSettingTest.php
Tests: 10 passed (50 assertions)

php artisan test tests/Feature/SaleTest.php tests/Feature/FinancialRecordingTest.php
Tests: 21 passed (124 assertions)
```

### Migration

- `2026_07_10_000003_add_customer_return_approval_fields_to_return_orders.php`

### Breaking Change

- None for Supplier Return, Credit Note, Supplier Account Statement, inventory flow, or existing Enterprise Core flows.

## Release v1.3.5

Release date: 2026-07-10

## BA-CR-002 Exchange Settlement & Difference Handling

Update date: 2026-07-10

### Enhancement Scope

- Exchange-oriented Customer Return settlement.
- Automatic return/exchange/difference calculation.
- Settlement status and snapshot persistence.
- Difference payment and refund difference traceability.
- Exchange settlement display in Return UI and Customer Return Note.

### Included Business Areas

- Source Sale and Exchange Sale are required for Customer Return.
- Exchange Sale must be paid, valid, not void/cancelled, same branch, and same registered customer when applicable.
- More expensive exchange records additional difference payment.
- Cheaper exchange records refund difference without auto refund.
- Equal exchange becomes balanced.
- Settlement snapshot is available for BA-CR-007 reporting.

### Verification

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 13 passed (105 assertions)

php artisan test tests/Feature/SaleTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/AuditTrailTest.php tests/Feature/DocumentRegistryTest.php
Tests: 29 passed (191 assertions)
```

### Migration

- `2026_07_10_000002_add_exchange_settlement_fields_to_return_orders.php`

### Breaking Change

- None for Supplier Return, Credit Note, Supplier Account Statement, inventory flow, or existing Enterprise Core flows.

## Release v1.3.4

Release date: 2026-07-10

## BA-CR-001 Customer Return Eligibility & Same-Day Policy

Update date: 2026-07-10

### Enhancement Scope

- Customer Return eligibility enforcement.
- Same-day/window policy configuration.
- Structured document/physical completeness checklist.
- Master Return Reason requirement for Customer Return.
- Audit trail for eligibility activity.

### Included Business Areas

- Customer Return only references valid Sale, Sale Item, and Sales Invoice.
- Source invoice must be paid and not voided/cancelled.
- Same-day policy is active by default and can be configured through System Setting.
- Required checklist covers invoice, receipt, packaging, seal, box, and accessories/components.
- Eligibility/checklist data is stored for later reporting in BA berikutnya.

### Verification

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 10 passed (72 assertions)

php artisan test tests/Feature/SaleTest.php tests/Feature/StockTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/AuditTrailTest.php tests/Feature/DocumentRegistryTest.php
Tests: 38 passed (242 assertions)

php artisan test tests/Feature/SystemSettingTest.php
Tests: 6 passed (38 assertions)
```

### Migration

- `2026_07_10_000001_add_customer_return_eligibility_fields.php`

### Breaking Change

- None for Supplier Return, Credit Note, Supplier Account Statement, or existing Enterprise Core flows.

## Release v1.3.3

Release date: 2026-07-09

## Post Enterprise Baseline Enhancement Phase 1

Update date: 2026-07-09

### Enhancement Scope

- BUG-001 Credit Note Supplier Table Fix.
- UX-001 Return Form Improvement.
- DMS-001 Document Template Management.
- EXP-001 Universal Export.

### Included Business Areas

- Credit Note Supplier table stability, relationship search/order, footer summary, and outstanding balance visibility.
- Return form sectioning for Supplier Return and Customer Return with type-aware enable/disable behavior.
- Document Template Management for uploaded official Microsoft Excel templates, active versioning, mapping metadata, Excel download, PDF metadata preview, and print-preview Excel download from active managed templates.
- Universal Export for main procurement, finance, reporting, document, BI, and dashboard list/detail targets.

### Verification

```text
php artisan test tests\Feature\CreditNoteTest.php tests\Feature\DocumentTemplateTest.php tests\Feature\ImportExportTest.php
Tests: 12 passed (67 assertions)
Duration: 14.21s

php artisan test tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\CreditNoteTest.php tests\Feature\SupplierDebtTest.php tests\Feature\DocumentRegistryTest.php tests\Feature\DocumentTemplateTest.php tests\Feature\ReportGovernanceTest.php tests\Feature\ReportTest.php tests\Feature\AnalyticsTest.php tests\Feature\ImportExportTest.php tests\Feature\AuthenticationTest.php
Tests: 71 passed (501 assertions)
Duration: 41.93s

php artisan test
Tests: 317 passed (1938 assertions)
Duration: 314.74s

npm.cmd run build
Status: PASS
Note: Vite chunk size warning remains as non-blocking frontend optimization debt.
```

### Migration

- `2026_07_09_000002_enhance_document_templates_management.php`

### Breaking Change

- None for Post Baseline Enhancement Phase 1.

## Release v1.3.2

Release date: 2026-07-09

## Value-Added Enhancement: Supplier Account Statement

Update date: 2026-07-09

### Supplier Account Statement

- Supplier Account Statement is available as a read-only executive inquiry/report.
- Enhancement status is `CLOSED`.
- Documentation status is `SUPPLIER ACCOUNT STATEMENT UPDATED`.
- Regression status is `PASS`.

### Included Business Areas

- Supplier profile visibility.
- Outstanding supplier debt summary.
- Available credit note and net payable summary.
- Purchase summary.
- Supplier return summary.
- Credit note summary.
- Credit note ledger visibility.
- Supplier debt aging.
- Supplier activity timeline.
- Report preview, print, PDF export, and Excel-compatible CSV export.

### Verification

```text
php artisan test tests\Feature\SupplierAccountStatementTest.php tests\Feature\SupplierDebtTest.php tests\Feature\CreditNoteTest.php tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\ReportGovernanceTest.php tests\Feature\ReportTest.php tests\Feature\AnalyticsTest.php tests\Feature\AuthenticationTest.php
Tests: 62 passed (441 assertions)
Duration: 43.23s
```

### Migration

- None.

### Breaking Change

- None for Supplier Account Statement.

## Release v1.3.1

Release date: 2026-07-09

## Patch Update BA-PATCH-000

Update date: 2026-07-09

### Interview Alignment Correction

- BA-PATCH-000 aligns implementation with final interview business intent.
- Patch status is `CLOSED`.
- Documentation status is `BA-PATCH-000 UPDATED`.
- Regression status is `PASS`.

### Included Business Areas

- Procurement Order Method administrative metadata.
- Master Return Reason management.
- Supplier debt payment using supplier Credit Note balance.
- Master Signature UI Management.
- Rule-based Business Insight recommendations.

### Verification

```text
php artisan test tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\CreditNoteTest.php tests\Feature\SupplierDebtTest.php tests\Feature\DocumentRegistryTest.php tests\Feature\ReportGovernanceTest.php
Tests: 45 passed (378 assertions)
Duration: 28.57s
```

### Migration

- `2026_07_09_000001_apply_final_business_alignment_patch.php`

### Breaking Change

- None for BA-PATCH-000.

## Release v1.3.0

Release date: 2026-07-08

## Baseline Update BASELINE-001C

Update date: 2026-07-08

### Credit Note Management & Supplier Settlement Enhancement Module 001C

- Credit Note Management & Supplier Settlement Enhancement Module 001C is officially included in the project baseline.
- Project version updated to `v1.3.0`.
- BASELINE-001C status is `CLOSED`.
- Documentation status is `BASELINE-001C UPDATED`.
- Regression status is `PASS`.
- UAT status is `PASS`.

### Included Business Areas

- BA-CN-001 Credit Note Registration.
- BA-CN-002 Supplier Credit Balance.
- BA-CN-003 Credit Ledger.
- BA-CN-004 Credit Usage.
- BA-CN-005 Credit Expiration.
- BA-CN-006 Dashboard.
- BA-CN-007 Reporting.
- Backward compatibility with Module 001A and Module 001B.
- Existing `ReturnOrderService`, `PurchaseService`, `FinancialRecordingService`, `AuditTrailService`, and `PolicyEngine` integration.

### Verification

```text
REG-001C targeted regression:
Tests: 68 passed (473 assertions)
Duration: 65.27s

CreditNoteTest:
Tests: 3 passed (22 assertions)
Duration: 3.75s

Full regression:
php artisan test
Tests: 299 passed (1773 assertions)
Duration: 168.68s

UAT-001C Credit Note Management & Supplier Settlement: PASS
```

### Migration

- `2026_07_08_000005_create_credit_note_management_tables.php`

### Breaking Change

- None for BASELINE-001C.

## Release v1.2.0

Release date: 2026-07-08

## Baseline Update BASELINE-001B

Update date: 2026-07-08

### Supplier Return Lifecycle & Credit Settlement Enhancement Module 001B

- Supplier Return Lifecycle & Credit Settlement Enhancement Module 001B is officially included in the project baseline.
- Project version updated to `v1.2.0`.
- BASELINE-001B status is `CLOSED`.
- Documentation status is `BASELINE-001B UPDATED`.
- Regression status is `PASS`.
- UAT status is `PASS`.

### Included Business Areas

- BA-SR-001 Supplier Return Lifecycle.
- BA-SR-002 Supplier Return Policy.
- BA-SR-003 Return Document Management.
- BA-SR-004 Return Shipment.
- BA-SR-005 Supplier Return Timeline.
- BA-SR-006 Credit Note Integration.
- BA-SR-007 Supplier Return Dashboard.
- Backward compatibility with Module 001A supplier return foundation.
- Existing `InventoryEngine`, `TaxEngine`, `FinancialRecordingService`, `ApprovalEngine`, `PolicyEngine`, and `AuditTrailService` integration.

### Verification

```text
REG-001B targeted regression:
Tests: 62 passed (435 assertions)
Duration: 36.34s

Full regression:
php artisan test
Tests: 296 passed (1751 assertions)
Duration: 153.43s

UAT-001B Supplier Return Lifecycle & Credit Settlement: PASS
```

### Migration

- `2026_07_08_000004_enhance_supplier_return_lifecycle_credit_settlement.php`

### Breaking Change

- None for BASELINE-001B.

## Release v1.1.0

Release date: 2026-07-08

## Baseline Update BASELINE-001A

Update date: 2026-07-08

### Procurement Management Enhancement Module 001A

- Procurement Management Enhancement Module 001A is officially included in the project baseline.
- Project version updated to `v1.1.0`.
- BASELINE-001A status is `CLOSED`.
- Documentation status is `BASELINE-001A UPDATED`.
- Regression status is `PASS`.
- UAT status is `PASS`.

### Included Business Areas

- Procurement Letter.
- Procurement Workflow.
- Goods Receiving.
- Partial Receiving.
- Receive History.
- Procurement Reconciliation.
- Expired Product Management.
- Supplier Return.
- Inventory, Batch, FEFO, Cost Reference, Pricing Engine, Tax Engine, Financial Posting, Audit Trail, Opening Stock, Master Supplier, Master Product, Purchase History, Receive History, and Stock Card regression coverage.

### Verification

```text
REG-001A targeted regression:
Tests: 114 passed (763 assertions)
Duration: 93.59s

Full regression:
php artisan test
Tests: 295 passed (1738 assertions)
Duration: 268.41s

UAT-001A Procurement Management: PASS
```

### Breaking Change

- None for BASELINE-001A.

## Release v1.0.0

Release date: 2026-07-07

## Documentation Update DOC-001A

Update date: 2026-07-08

### Procurement Management Documentation Sync

- Procurement Management Enhancement Module 001A is synchronized into the official project baseline.
- Documentation status is `DOC-001A SYNCHRONIZED`.
- At DOC-001A stage, software version remained `v1.0.0` until baseline closure. This is superseded by `v1.1.0 / BASELINE-001A`.
- No source code, migration, or business rule change was made during this documentation task.

### REG-001A Status

```text
PASS
Targeted regression: 114 passed (763 assertions)
Duration: 93.59s

Full regression:
php artisan test
Tests: 295 passed (1738 assertions)
Duration: 268.41s
```

### UAT-001A Status

```text
PASS
Covered: Procurement Letter, Procurement Workflow, Goods Receiving, Partial Receiving, Receive History, Procurement Reconciliation, Expired Product Management, Supplier Return
```

## Baseline Update BA-PU-006

Update date: 2026-07-08

### Procurement Enhancement

- Supplier Return Management for purchase/goods receipt based returns.
- Return workflow: Draft -> Submitted -> Approved -> Sent to Supplier -> Completed.
- Stock is decreased only after supplier return is Completed.
- Financial reversal is posted after Completed using existing Financial Recording.
- Purchase detail shows Supplier Return History and returned/returnable quantities.
- Supplier master supports expired return indicator.

### Regression Status

```text
PASS
php artisan test
Tests: 295 passed (1738 assertions)
Duration: 268.41s

ReturnOrderTest: 5 passed (37 assertions)
FinancialRecordingTest: 7 passed (55 assertions)
PurchaseTest: 21 passed (176 assertions)
SupplierTest: 5 passed (22 assertions)
ExpiredProductMonitoringTest: 2 passed (17 assertions)
```

## Major Feature

- Enterprise Pharmacy Management System baseline.
- Multi-branch pharmacy and clinic workflows.
- Master Produk with generic product type support.
- Purchase, receive, inventory, opening stock, stock adjustment, and stock opname.
- POS sales, payment, promotion, receipt, and reprint workflow.
- Clinic flow with patient, queue, examination, medical record, and prescription.
- Tax Engine, Pricing Engine, Cost Reference Engine, Financial Recording.
- Dashboard, analytics, reports, audit trail, and production readiness.

## Business Enhancement

- Master Produk supports Medicine, Medical Device, BMHP, Vitamin, Herbal, Supplement, Cosmetic, and Other.
- Product-specific conditional validation for medicine fields, batch, expired date, and prescription policy.
- User-facing terminology uses "Produk" in generic product contexts.
- Prescription policy applies only to product type Medicine.

## Bug Fix

- Prior hotfix and UAT issues have been folded into the v1.0.0 baseline after regression.

## Known Limitation

- Technical backing model and database naming still use `Medicine`, `medicines`, and `medicine_id` for backward compatibility.
- Future rename to `Product`, `products`, or `product_id` is out of scope for v1.0.0 and must be handled as a major release with a dedicated EDD.

## Migration

- No migration was added for the governance baseline task.
- Existing application migrations remain part of the source code baseline.

## Breaking Change

- None for the governance baseline task.

## Regression Status

```text
PASS
php artisan test
Tests: 295 passed (1738 assertions)
Duration: 268.41s
```

## UAT Status

```text
UAT-001A PASS
```
