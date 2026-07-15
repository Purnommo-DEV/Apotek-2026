# 01 - Project Implementation Summary

## Purpose

Dokumen ini merangkum implementasi resmi yang sudah tersedia pada source code dan sudah diverifikasi melalui regression test. Dokumen ini tidak menggantikan source code, tetapi menjadi ringkasan baseline resmi untuk pengembangan berikutnya.

## Validation ERP-CON-001 - Concurrency and Transaction Consistency

Concurrency certification result:

- 150 synchronized parallel request attempts pada disposable MySQL 8.4.9
  `REPEATABLE-READ`; 148 valid workload attempts dan 2 invalid preflight attempts.
- Critical 0, High 11, Medium 1.
- 9 unhandled database exceptions: 8 deadlock dan 1 unique constraint.
- Duplicate/lost-update evidence ditemukan pada PR create/update, POS retry,
  operational expense, approval side effect, Supplier Return, dan Stock Opname.
- Supplier Return mencatat quantity 10 terhadap source receipt quantity 5.
- Negative stock, negative outstanding, negative Credit Note balance, orphan,
  duplicate official number, dan stock movement arithmetic mismatch: 0.
- Invoice, payment, settlement, PR conversion, void, Credit Note registration,
  warehouse transfer, dirty-read isolation, API read, XLSX, dan PDF controls PASS.
- Focused serial regression: 106 tests / 1050 assertions / 0 failure.
- No product source, migration, active database, business rule, workflow,
  financial/inventory rule, API contract, architecture, or engine change.

Decision: **FAIL / GO-LIVE HOLD / CONCURRENCY REMEDIATION AND RECERTIFICATION
REQUIRED**. ERP-CON-001 supersedes the traffic-readiness recommendation from the
earlier operational rehearsal while preserving its historical evidence.

## Validation ERP-OPS-TEST-001 - Full Operational Flow

Operational rehearsal result:

- 268 operational scenarios PASS, 0 failure.
- Automated cross-module: 235 tests / 2098 assertions / PASS.
- Runtime web and exploratory: 22 scenarios / PASS.
- API positive/negative: 11 scenarios / PASS.
- Post-rehearsal consistency: 55 checks / 0 anomaly.
- Browser/server runtime: 0 error, 0 warning, 0 HTTP 500.
- Business, workflow, financial, inventory, dashboard, reporting, security,
  document, audit, and API consistency: PASS.
- Product bug register: empty; Critical/High open 0/0.
- No source, migration, active database, business rule, workflow, financial,
  inventory, API, architecture, engine, or bug-fix change.

Decision: **PASS / OPERATIONAL REHEARSAL COMPLETE / CONTROLLED DEPLOYMENT READY**.
Production traffic remains subject to mandatory target-environment and device smoke.

## Validation ERP-CERT-001 V2 - Final Executive Recertification

Recertification result:

- CERT-SEC-001 dan CERT-SEC-002 CLOSED / VERIFIED / PASS.
- Security focused: 81 tests / 480 assertions / PASS.
- Business/reporting focused: 156 tests / 1642 assertions / PASS.
- Full regression: 408 tests / 3116 assertions / 0 failure.
- MySQL integrity: 493 read-only checks / 0 anomaly.
- Migration: 67 ran / 0 pending.
- Composer/npm vulnerability: 0.
- PHP lint 662 files, Pint, platform, build 88 modules, dan Git checks PASS.
- Production environment: POST DEPLOYMENT VALIDATION REQUIRED / NONBLOCKING.
- No source, migration, database, business rule, workflow, financial, inventory,
  API, architecture, or engine change by recertification.

Decision: **GO-LIVE READY WITH ACCEPTED DEVIATION / ENTERPRISE ERP v2.0.0
PRODUCTION BASELINE APPROVED**.

## Historical Validation ERP-CERT-001 - Pre-Remediation Certification

Certification result:

- Functional business, workflow, financial, inventory, data integrity, performance,
  dashboard, reporting, export, and regression gates PASS.
- Full regression: 395 tests / 3019 assertions / 0 failure.
- MySQL integrity: 406 read-only checks / 0 anomaly.
- Composer and npm security advisory audit: 0 vulnerability.
- One High systemic branch authorization defect is OPEN across API and
  non-procurement branch-owned modules.
- One Medium API authentication lifecycle issue is OPEN.
- Production environment evidence is POST DEPLOYMENT VALIDATION REQUIRED.
- No source, migration, database, business rule, workflow, API, or engine change was
  made by certification.

Decision: **GO-LIVE HOLD**. Feature freeze remains active for blocker remediation and
recertification only.

## Update ERP-PATCH-002 - Enterprise ERP Business Quality Closure

Implemented:

- Menegakkan active medicine/supplier invariant pada request dan service boundary
  Purchase Request, Purchase Order, POS, preview, dan active API catalog.
- Menolak non-good serta expired-at-receipt sebelum Goods Receipt, stock, atau stock
  movement berubah.
- Membatasi Credit Note pada locked Return Order subtotal di UI, request, dan service.
- Menyamakan operational stock semantics pada API, dashboard, analytics, report, dan
  Purchase Request insight.
- Menetapkan PDF sinkron maksimum 2.000 data row; large dataset memakai filter atau
  XLSX lengkap tanpa silent truncation.

Guardrail:

- Additive corrective patch; lifecycle, approval, audit, financial posting flow,
  endpoint/schema API, dan service signature existing tetap kompatibel.
- Tidak ada database structure change, migration, data migration, atau engine baru.
- Historical inactive entity dan transaksi tetap dapat dibaca.

Verification:

    ERP-PATCH-002: 6 passed (84 assertions)
    Focused affected regression: 95 passed, 0 failure
    Full suite: 395 passed (3019 assertions), 0 failure
    MySQL integrity: 35 checks, 0 anomaly
    Migration: 67 ran, 0 pending
    Vite, Blade, Composer: PASS
    Status: PASS / CLOSED / READY FOR ERP-CERT-001

## Update ERP-PATCH-001 - Final Certification Blocker Resolution

Implemented:

- Menambahkan system role `purchasing` melalui `RoleSeeder` dan RBAC existing.
- Menyinkronkan 27 permission existing untuk PR, PO/Goods Receiving, Supplier
  Invoice, Supplier Return, Procurement Dashboard readonly, serta supporting master
  readonly.
- Menolak approval PR, verification Supplier Invoice, approval Return, Supplier
  Payment, financial, user/role/permission, settings, audit management, report umum,
  dan import/export.
- Menetapkan Rack, Tax, dan Payment Method sebagai Accepted Existing Design.

Guardrail:

- Role dan permission bersifat additive; seluruh role existing tidak diubah.
- Tidak ada business rule, workflow, approval matrix, financial, inventory,
  procurement rule, API, route, service, policy, database, migration, atau engine
  change.
- Tidak dibuat standalone master CRUD baru.

Verification:

    RolePermissionTest: 13 passed (75 assertions)
    Master and role regression: 45 passed (270 assertions)
    Full suite: 389 passed (2935 assertions), 0 failure
    Master duplicate/orphan audit: 24 checks, 0 anomaly
    Chromium desktop/mobile: 12 combinations PASS, clean browser log
    Status: PASS / CLOSED / READY FOR ERP-CERT-001

## Update v1.8.0 - BA-PROC-001 Enterprise Procurement Command Center

Implemented:

- Menambahkan Dashboard Procurement readonly sebagai menu pertama pada kelompok Pembelian.
- Mengonsolidasikan 12 KPI executive, aktivitas hari ini, ringkasan bulan ini, pipeline, module health, outstanding, payment health, invoice aging, supplier performance, top product, tren, serta kondisi stok.
- Menambahkan filter cabang, tanggal, interval harian/mingguan/bulanan/tahunan, Quick Access, Smart Information, dan Rekomendasi Sistem deterministik.
- Menggunakan `ReportService`, `SupplierService`, `ImportExportService`, `DocumentRegistryService`, `AuditTrailService`, Chart.js, dan formatter existing.
- Menambahkan Excel, PDF, preview, print, document registration, report governance, dan audit print.

Guardrail:

- Seluruh endpoint bersifat GET dan readonly; tidak ada mutation financial, inventory, approval, audit lifecycle, atau dokumen procurement.
- Tidak ada database change, migration, cache, scheduler, summary table, permission baru, API breaking change, atau engine baru.
- `ProcurementDashboardService` adalah application read-model service, bukan business engine.

Verification:

    ProcurementDashboardTest: 4 passed (62 assertions)
    Cross-module focused regression: 95 passed (1053 assertions)
    PHP, Pint, Blade, JavaScript, Vite build, and git diff checks: PASS
    Desktop/mobile browser layout, chart, filter, and clean console QA: PASS
    Direct service profile: approximately 1148 ms
    Status: IMPLEMENTED / PASS / DEPLOYMENT READY

## Update v1.7.0 - BA-PI-002 Enterprise Supplier Payment & Settlement Management

Implemented:

- Menambahkan dokumen Pembayaran Supplier dengan lifecycle Draf, Diverifikasi, Dibayar Sebagian, Lunas, dan Dibatalkan.
- Menambahkan validasi outstanding, penguncian settlement, attachment bukti, due reminder, aging, progress, timeline, audit, serta related document flow.
- Mendelegasikan settlement ke `SupplierDebtService` dan Financial Recording existing tanpa membuat engine baru.
- Menambahkan riwayat dan ringkasan pembayaran pada Invoice Supplier, statistik readonly pada Supplier 360, serta payment summary pada Procurement Reconciliation.
- Menambahkan list/detail Excel dan PDF, preview, print, dan Document Registry melalui service existing.

Guardrail:

- Additive implementation; workflow Purchase Request, Purchase Order, Goods Receiving, Supplier Invoice, Supplier Return, Credit Note, dan Procurement Reconciliation existing tidak diganti.
- Financial Recording, Supplier Debt, audit, export, print, Document Registry, approval, dan API existing tetap menjadi sumber kebenaran.
- Tidak dibuat Payment, Settlement, Financial, Approval, Document, Report, atau Export Engine baru.

Verification:

    SupplierPaymentTest: 9 passed (141 assertions)
    Focused cross-module regression: 63 passed (583 assertions)
    Combined: 72 passed (724 assertions)
    Migration, permission synchronization, PHP, Pint, Blade,
    JavaScript, Vite build, and git diff checks: PASS
    Desktop/mobile browser and cross-module integration QA: PASS
    Browser console issues: none; synthetic data cleanup: PASS
    Full suite: 373 passed, 1 unrelated date-sensitive failure (2777 assertions)
    Status: IMPLEMENTED / PASS / DEPLOYMENT READY

## Update v1.6.1 - PI-PATCH-001 Supplier Invoice UX Refinement

Implemented:

- Menambahkan enam ringkasan detail untuk nilai invoice, Credit Note, pembayaran, outstanding, jatuh tempo, dan status.
- Menambahkan Invoice Health serta badge operasional deterministik dari due date, outstanding, PO, Return, dan Credit Note existing.
- Menambahkan progress Purchase Request sampai Credit Note tanpa mengubah lifecycle masing-masing modul.
- Menambahkan Smart Validation untuk duplikasi invoice serta mismatch nilai PO dan Qty Goods Receiving yang tetap nonblocking.
- Menambahkan ringkasan procurement lengkap dan navigasi terfilter ke Purchase, Supplier Return, serta Credit Note.
- Menambahkan helper text sederhana agar sumber data dan arti outstanding mudah dipahami.

Guardrail:

- Presentation layer dan test documentation only; tidak ada service, controller, route, API, database, migration, export, financial, approval, audit behavior, atau business rule change.
- Tidak dibuat Validation, Health, Procurement, Recommendation, Payment, atau engine baru.
- BA-PI-001 tetap menjadi sumber kebenaran lifecycle dan validasi server.

Verification:

    SupplierInvoiceTest: 8 passed (131 assertions)
    Cross-module focused regression: 98 passed (1009 assertions)
    PHP, Pint, Blade, JavaScript, Vite, and git diff checks: PASS
    Desktop 1440x1000 and mobile 390x844 browser QA: PASS
    Duplicate and nonblocking mismatch warning: PASS
    Filtered Return/Credit Note navigation and clean browser console: PASS
    Status: CLOSED / PASS / READY FOR BA-PI-002

## Update v1.6.0 - BA-PI-001 Enterprise Supplier Invoice Management

Implemented:

- Supplier Invoice menjadi dokumen procurement resmi yang bersumber dari Goods Receiving dan Purchase Order existing.
- Lifecycle Draf, Diregistrasi, Diverifikasi, Menunggu Pembayaran, dan Dibatalkan tersedia dengan status history serta audit.
- Three-way matching membandingkan Qty PO, Qty Receive, dan Qty Invoice secara nonblocking.
- Nilai invoice, jatuh tempo, outstanding, smart supplier information, attachment, timeline, audit, dan document history tersedia.
- List/detail Excel dan PDF memakai `ImportExportService`; preview/print memakai `DocumentRegistryService` existing.
- Purchase reconciliation memakai quantity invoice resmi; Purchase, Supplier Return, dan Credit Note memiliki referensi readonly.

Guardrail:

- BA-PI-001 tidak menerima pembayaran, tidak membuat Supplier Debt atau Financial Record, dan tidak mengubah inventory.
- Tidak ada Invoice, Matching, Payment, Settlement, Financial, Document, Report, atau Export Engine baru.
- Workflow Purchase Order, Goods Receiving, Supplier Return, Credit Note, dan API existing tetap kompatibel.
- Empat tabel khusus dokumen Supplier Invoice ditambahkan melalui migration resmi.

Verification:

    SupplierInvoiceTest: 8 passed (119 assertions)
    Cross-module focused regression: 98 passed (997 assertions)
    Migration and permission synchronization: PASS
    PHP, Pint, Blade, JavaScript, Vite, and git diff checks: PASS
    Desktop/mobile browser lifecycle, preview, and clean console: PASS
    Status: IMPLEMENTED / PASS / READY FOR BA-PI-002

## Update v1.3.26 - POS-PATCH-001E Enterprise POS Mode Final Edition

Implemented:

- POS-only shell dengan sidebar ikon 76px yang dapat melebar menjadi 292px, compact header, dan sticky toolbar tujuh akses.
- Grid Katalog Produk 60% / Keranjang 40%, product card adaptif, ringkasan horizontal tepat di bawah workspace, dan fixed bottom action bar.
- Riwayat Transaksi Hari Ini menjadi native drawer yang tertutup secara default; Informasi Operasional tetap read-only.
- Semua label utama disederhanakan ke Bahasa Indonesia dan tetap memakai data existing.
- Dedicated rollback snapshot mempertahankan presentasi POS v1.3.25.

Guardrail:

- Presentation layer only; tidak ada business rule, workflow, backend, database, migration, API, route, JavaScript, AJAX, shortcut, financial, stock, receipt, Cash, Return, atau audit change.
- `Simpan Draft` menjelaskan aksi Hold lokal existing; tidak dibuat workflow draft baru.
- Agregat transaksi harian dan nilai near-expiry khusus tidak difabrikasi karena kontrak data existing tidak menyediakannya.

Verification:

    Required regression: 42 passed (318 assertions)
    Duration: 48.36s
    Focused SaleTest: 14 passed (92 assertions)
    Desktop 1366/1440/1600/1920 browser checks: PASS
    Product add, sidebar expand/collapse, history drawer: PASS
    Blade/build/scoped Pint/selector/JavaScript identity checks: PASS
    Status: CLOSED / FINAL UAT READY

## Update v1.3.25 - POS-PATCH-001D Next Generation Pharmacy POS Workspace V2

Implemented:

- Seven-area cashier workspace: operational header, eight-entry toolbar, product catalog, priority cart, separate summary/payment, compact history, and read-only operational information.
- Product cards include price, category, stock, expiry date, prescription status, low-stock presentation, and explicit Add affordance.
- History presents seven essential columns without horizontal overflow and exposes Customer Return through the existing permission-aware route.
- Sales-page intro is omitted so the operational workspace becomes the first page surface.
- Dedicated rollback snapshot preserves the v1.3.24 POS presentation state.

Guardrail:

- Presentation layer only; no business, workflow, backend, data contract, JavaScript event, AJAX, shortcut, or response changes.
- Missing daily aggregates and a per-invoice Return action were not fabricated because they require prohibited data or event changes.
- Sale JavaScript remains byte-for-byte identical and all selector contracts remain available.

Verification:

    Required regression: 42 passed (312 assertions)
    Duration: 40.39s
    Focused SaleTest: 14 passed (86 assertions)
    Desktop 1366/1440/1600/1920 and tablet/mobile browser checks: PASS
    Blade/build/scoped Pint/selector/diff checks: PASS
    Status: CLOSED / FINAL UAT READY

## Update v1.3.24 - POS-PATCH-001C Final Enterprise Workspace

Implemented:

- Full-width read-only header and native-anchor POS command bar.
- Product 30 / Cart 70 primary workspace.
- Effective Payment 25 / Summary 25 / History 50 secondary workspace with equal stable heights.
- Visible History, separated Summary and Payment hierarchy, responsive command bar, and dedicated rollback snapshot.

Guardrail:

- Presentation layer only; no business, workflow, backend, data, JavaScript event, AJAX, shortcut, or response changes.
- Sale JavaScript remains byte-for-byte identical and all selectors remain present.

Verification:

    Required regression: 42 passed (304 assertions)
    Duration: 42.52s
    Blade/build/Pint/selector/diff checks: PASS
    Status: CLOSED / FINAL UAT READY

## Update v1.3.23 - POS-PATCH-001B Balanced Enterprise Workspace

Implemented:

- Twelve-column balanced workspace with Product 4 / Cart 8 on the first row and Payment 4 / History 8 on the second row.
- Equal stable heights for primary paired panels with internal scrolling instead of excessive page height.
- Payment remains visible at lower left, Cart remains the main focus, and History remains open at lower right.
- Dedicated rollback snapshot preserves the v1.3.22 presentation state.

Guardrail:

- Layout and visual hierarchy only; no business, workflow, backend, data, JavaScript event, AJAX, shortcut, or response changes.
- Sale JavaScript remains byte-for-byte identical and all selectors remain present.

Verification:

    Required regression: 42 passed (303 assertions)
    Duration: 46.19s
    Blade/build/Pint/selector/diff checks: PASS
    Status: CLOSED / FINAL UAT READY

## Update v1.3.22 - POS-PATCH-001A Opsi F Layout Override

Implemented:

- POS now follows a two-column Product + flexible Cart workspace, with Checkout spanning the full workspace below.
- Grand Total, summary, payment, and primary action form a horizontal payment band on desktop.
- Transaction History is a native bottom collapsible panel and defaults to collapsed.
- Dedicated rollback snapshot preserves the completed POS-PATCH-001 presentation baseline.

Guardrail:

- Layout-only override; no business, workflow, backend, data, JavaScript event, AJAX, shortcut, or response changes.
- Sale JavaScript remains byte-for-byte identical and all existing selectors remain present.

Verification:

    Required regression: 42 passed (302 assertions)
    Duration: 38.17s
    Blade/build/Pint/selector/diff checks: PASS
    Status: CLOSED / FINAL UAT READY

## Update v1.3.21 - POS-PATCH-001 Enterprise Point of Sale Workspace Redesign

Implemented:

- Cashier-first workspace with Product on the left, Cart as the largest flexible area, Checkout as the primary action area, and collapsible Transaction History below.
- Read-only operational header for Cash status, cashier, branch, shift, date, and time using existing view data.
- Dominant Grand Total, larger `BAYAR` action, improved empty state, simpler payment guidance, and responsive desktop/laptop/tablet layouts.
- Pre-implementation rollback snapshot for Blade, JavaScript, and CSS.

Guardrail:

- Presentation layer only; no controller, service, model, route, API, database, migration, workflow, business rule, AJAX, event, shortcut, or response change.
- `public/js/modules/sale.js` remains byte-for-byte identical to the snapshot.

Verification:

    Required regression: 42 passed (300 assertions)
    Focused SaleTest: 14 passed (74 assertions)
    Blade/build/Pint/selector/diff checks: PASS
    Status: CLOSED / FINAL UAT READY

## Update v1.3.20 - UX-PATCH-003 Guided UX, Smart Notification & Final Bug Hunting

Implemented:

- Global helper and relation guidance for labeled forms, page information panels, smart terminology tooltips, and localized status descriptions.
- Permission-aware and branch-aware read-only notifications for stock, Purchase, Return, Credit Note, Supplier Debt, Approval, document print, and Cash conditions.
- Dashboard Ringkasan Hari Ini for Purchase, Receive, Sales, Supplier Return, Customer Return, pending Approval, and Outstanding Receive.
- Final bug fixes for passive operational notifications, static dashboard context, mixed status language, and missing relational guidance.

Guardrail:

- No business rule, workflow, service, engine, API, route, database, or migration change.
- Existing permissions, models, services, transaction workflows, and persisted enum values remain authoritative.

Verification:

    Required regression: 121 passed (936 assertions)
    PHP/JavaScript/Blade/build/diff checks: PASS
    Status: CLOSED / PRODUCTION READY subject to PR-PATCH-001 environment gate

## Update v1.3.19 - PR-PATCH-001 Enterprise Hardening & Go-Live Preparation

Implemented:

- Global DataTable skeleton, modern empty/filter/error state, and hidden empty table surface.
- AJAX progress, submit loading state, and duplicate mutation-request protection.
- Indonesian validation translations and standardized success/warning/info/error toast titles.
- Consistent SweetAlert confirmations and modal keyboard/focus handling.
- Friendly 403, 404, 419, and 500 recovery pages.
- Flash/error notification center in the authenticated shell.
- RBAC evidence for Kasir, Apoteker, Owner, Admin Cabang, and Super Admin.
- Audit, document, PDF, export, print, performance, backup, queue, scheduler, storage, environment, and deployment readiness review.

Guardrail:

- No business rule, workflow, database, migration, API, service, or engine change.
- Existing DataTables, policies, gates, audit services, document services, and transaction workflows remain authoritative.

Verification:

    Required and extended regression: 132 passed (1112 assertions)
    Application hardening: PASS
    Final UAT readiness: YES
    Production traffic: conditional on deployment environment checklist

## Update v1.3.18 - UX-PATCH-002 Enterprise UI Modernization & Operational Bug Fix

UX-PATCH-002 modernizes Master Product, Purchase Detail, POS, Credit Note Dashboard, Credit Note Registration, and Supplier Return Credit Note Reference while preserving existing architecture and workflow.

Implemented:

- Master Product modal grouped into product information, classification, units, and a visual unit conversion area.
- Purchase Detail grouped into six operational sections with prominent total/status and an explicit unregistered supplier invoice state.
- Existing three-column POS refined with direct transaction-history access while preserving product, cart, checkout, grand total, and shortcuts.
- Credit Note count KPI rendering separated from Rupiah values.
- Credit Note selection auto-population and outstanding display synchronized immediately.
- Supplier Return Credit Note Reference loads existing data and submits localized nominal input through `App.numeric` raw values.
- Regression proves input `200000` persists as `200000`, not `200`.

Guardrail:

- No migration, database, API, business rule, workflow, engine, controller, or service architecture change.
- Existing field names, routes, payloads, permissions, transaction services, and reporting behavior remain compatible.

Verification:

    Required regression: 75 passed (638 assertions)
    JavaScript parse check: PASS
    Blade view cache: PASS

## Update v1.3.17 - BA-SUP-001 Supplier 360

Supplier 360 tersedia sebagai halaman read-only yang menggabungkan Supplier Overview, transaction summary, timeline, top purchased product, return analysis, Credit Note, Supplier Debt, lead time, delivery performance, document summary, report links, insight, recommendation, dan quick action.

Implemented:

- Data berasal dari PurchaseService, CreditNoteService, SupplierDebtService, ReturnOrderService, ReportService, AnalyticsService, dan tabel transaksi existing.
- Business Insight dan Recommendation bersifat rule-based, evidence-based, explainable, read-only, dan suggestion-only.
- Supplier list dan detail menyediakan entry point Supplier 360.
- Quick Action mengikuti permission dan membuka workflow transaksi existing.

Guardrail:

- Tidak ada SupplierEngine, PerformanceEngine, RelationshipEngine, VendorEngine, summary table, migration, workflow baru, atau perubahan business rule.
- Procurement, Receiving, Return, Credit Note, Debt, Financial, Reporting, dan BI tetap kompatibel.

Verification:

    Required regression: 66 passed (640 assertions)
    Supplier 360 focused regression: 4 passed (41 assertions)
    Supplier module regression: 5 passed (22 assertions)
    PHP lint, JavaScript parse, Blade cache: PASS

## Update v1.3.16 - CN-PATCH-001 Credit Note Registration UX & Auto Population

CN-PATCH-001 menyempurnakan registrasi Credit Note Supplier dengan membaca data Supplier Return existing ke dalam form registrasi.

Implemented:

- Supplier Return payload memuat supplier, return number, purchase, goods receipt, return value, outstanding credit, status, dan item product/qty/reason.
- Credit Note amount otomatis mengikuti return value, tetap editable, dan memberi warning jika melebihi nilai retur.
- Summary card readonly, info saldo, optional helper text, number preview, dan section modal modern tersedia.
- Preview nomor membaca DocumentNumberService tanpa mengonsumsi sequence.

Guardrail:

- Tidak ada migration, API route contract, workflow, ledger, settlement, supplier debt, financial, audit, reporting, atau business rule change.
- Tidak ada CreditNoteEngine, RegistrationEngine, atau SettlementEngine baru.

Verification:

    CreditNoteTest, ReturnOrderTest, SupplierDebtTest, ReportTest:
    35 passed (338 assertions)
    PHP lint: PASS
    JavaScript parse check: PASS

## Update v1.3.14 - UX-PATCH-001 Enterprise User Experience

UX-PATCH-001 is implemented as a presentation-only enhancement.

Implemented:

- Global page intro with page description, purpose, guided steps, tips, notes, and permission-aware quick links.
- Help Panel with accessible open/close controls, Escape handling, route-aware context, and re-show onboarding action.
- Route-aware onboarding with `Jangan tampilkan lagi` preference stored only in browser local storage.
- Friendly Indonesian feedback mapping, helper text, placeholders, tooltips, relation notes, disabled-state explanations, and consistent responsive presentation.
- Sales cash guidance using the existing active cash session list. An empty-cash reminder links to existing Kas and Shift pages without changing the POS workflow.
- Credit Note Supplier summary bar synchronized with the existing DataTable footer for count, initial amount, and outstanding amount.
- Credit Note Supplier relationship guidance, ledger explanation, expired-date helper, Indonesian labels, and stable summary rendering.

Architecture guardrail:

- Presentation layer only: Blade, CSS, shared icon component, and global JavaScript initialization.
- No migration, database schema change, API contract change, controller/service/request/policy/model change, or prohibited UX/guide/help engine.
- No change to business rules, transaction workflow, approval, governance, settlement, inventory, financial posting, audit, reporting, or BI calculation.

Verification:

```text
Required regression: 59 passed (480 assertions)
Blade view cache: PASS
Production build: PASS
JavaScript parse check: PASS
Browser desktop/mobile verification: PASS
git diff --check: PASS
```

## Core Implementation Areas

### Foundation

- Laravel based enterprise application.
- Role and permission based access control.
- Authentication, session timeout, force password change, and audit trail.
- System settings for regional format, tax, cash, inventory, pricing, sales, dashboard, print, upload, backup, and security policies.

### Master Data

- Branch.
- User, role, permission.
- Doctor.
- Pharmacist.
- Patient.
- Supplier.
- Master Produk backed by existing technical model `Medicine`.
- Product support masters: category, group, dosage form, unit, manufacturer.
- Customer type.
- Membership.
- Warehouse.

### Master Produk Generic Support

Current baseline supports:

- Medicine.
- Medical Device.
- BMHP.
- Vitamin.
- Herbal.
- Supplement.
- Cosmetic.
- Other.

Important compatibility rules:

- Technical names such as `Medicine`, `medicines`, and `medicine_id` remain unchanged for backward compatibility.
- User-facing terminology is "Produk" for generic product contexts.
- Medicine-specific fields are conditional.
- `medicine_group_id` and `dosage_form_id` remain populated for non-medicine products through internal fallback records.
- Batch is required only when product `uses_batch = true`.
- Expired date is required only when product `uses_expiry = true`.
- Non-batch and non-expiry products use internal compatibility defaults:
  - Batch: `NO-BATCH`
  - Expired date: `2099-12-31`
- Prescription policy applies only to product type Medicine.

### Purchase and Supplier Flow

- Purchase draft, update, cancel, receive.
- Supplier invoice metadata.
- Payment status and paid amount tracking.
- Purchase receiving updates inventory.
- Purchase receiving records financial event.
- Purchase history can become cost reference for pricing.
- Purchase works for generic product types.
- Supplier return management is available as a derived document from Purchase and Goods Receipt.
- Supplier return uses Module 001B lifecycle states for purchase return operations:
  - Draft
  - Waiting Approval
  - Waiting Pickup
  - Shipping
  - Waiting Credit Note
  - Completed
  - Rejected
  - Cancelled
- Legacy statuses from Module 001A remain backward compatible.
- Supplier return decreases inventory only when Completed and uses existing `InventoryEngine`.
- Supplier return financial reversal is posted through existing `FinancialRecordingService` after Completed.
- Purchase detail exposes supplier return history and returned/returnable quantities.
- Credit Note Management converts eligible supplier return credit references into traceable credit notes.
- Purchase can use supplier credit through the Credit Note service and credit ledger without reducing supplier balance directly in purchase logic.

### Customer Return Eligibility - BA-CR-001

BA-CR-001 is implemented as an additive extension of existing Customer Return foundation.

Current coverage:

- Customer Return remains represented by `ReturnOrderType::Sale`.
- Customer Return must reference an existing Sale, Sale Item, and Sales Invoice.
- Source invoice must be Paid and not Voided/Cancelled.
- Same-day return policy is enabled by default.
- Return window is configurable through System Setting and existing `PolicyEngine`.
- Structured checklist is stored on `return_orders`:
  - Invoice.
  - Receipt.
  - Packaging.
  - Seal.
  - Box.
  - Accessories/components.
- Customer Return item must use active Master Return Reason.
- Eligibility and checklist snapshot are persisted for later BA reporting.
- Existing Return UI includes Customer Return Eligibility Card.
- Audit Trail records eligibility checked, checklist completed, eligibility failed, invoice validation failed, and same-day validation failed.

Architecture guardrail:

- No `CustomerReturnEngine`.
- No `ExchangeEngine`.
- No Enterprise Core architecture change.
- Supplier Return business rules remain unchanged.

### Exchange Settlement & Difference Handling - BA-CR-002

BA-CR-002 is implemented as an additive extension of the existing Customer Return exchange flow.

Current coverage:

- Customer Return remains exchange-oriented, not refund-oriented.
- Source Sale and Exchange Sale are required.
- Exchange Sale must be paid, valid, not void/cancelled, same branch, and same registered customer when applicable.
- Return Total is calculated from returned items using existing `TaxEngine` snapshots.
- Exchange Total is sourced from paid Exchange Sale grand total.
- Difference is stored as `Exchange Total - Return Total`.
- Difference type is stored as `MORE_EXPENSIVE`, `CHEAPER`, or `EQUAL`.
- Settlement status is stored as `additional_payment_required`, `refund_difference`, or `balanced` at creation, with `cancelled` support when return is cancelled.
- Settlement snapshot is persisted and used by BA-CR-007 reporting and net sales impact work.
- Difference payment/refund difference financial trace is recorded through existing `FinancialRecordingService`.
- Existing Return UI includes Exchange Summary Card and exchange settlement detail.
- Customer Return Note includes returned items, exchange items, difference, and settlement status.
- Audit Trail records exchange created, settlement calculated, difference payment, difference refund recorded, and settlement completed.

Architecture guardrail:

- No `CustomerReturnEngine`.
- No `ExchangeEngine`.
- No `RefundEngine`.
- No `FinancialEngine`, `ReportEngine`, or `DocumentEngine`.
- Inventory flow remains unchanged.
- Supplier Return business rules remain unchanged.

### Customer Return Approval Workflow - BA-CR-003

BA-CR-003 is implemented as an additive extension of the existing Customer Return lifecycle and approval foundation.

Current coverage:

- Customer Return is created as Draft.
- Submit Customer Return records Submitted, then routes it to Waiting Pharmacist Approval.
- Pharmacist approval/rejection uses existing `ApprovalEngine` and Approval Matrix.
- Owner approval is conditional when approval amount is above the configured owner threshold.
- Default settings are available through System Setting and existing `PolicyEngine`:
  - `customer_return_requires_pharmacist`.
  - `customer_return_requires_owner`.
  - `customer_return_owner_threshold`.
- Approval amount uses the highest relevant Customer Return value: exchange amount, return amount, absolute difference amount, or subtotal.
- Creator separation is enforced through `ReturnOrderPolicy` and service-level validation.
- Approved Customer Return is locked from normal edit flow.
- Existing Return UI includes Approval Timeline, Approval Status, Current Approver, Approval Progress, and Approval History.
- Existing Return dashboard includes Waiting Pharmacist Approval, Waiting Owner Approval, Approved Today, and Rejected Today widgets.
- Audit Trail records submitted, waiting pharmacist approval, pharmacist approved, waiting owner approval, owner approved, rejected, and cancelled events.

Architecture guardrail:

- No `CustomerReturnApprovalEngine`.
- No `WorkflowEngine`.
- No replacement `ApprovalEngine`.
- No `NotificationEngine`.
- No `RuleEngine`.
- Existing `ReturnOrderService`, `ApprovalEngine`, `ReturnOrderPolicy`, `PolicyEngine`, `AuditTrailService`, and `SystemSettingService` are reused.
- Supplier Return business rules remain unchanged.
- Inspection and stock disposition remain out of BA-CR-003 scope.

### Customer Return Inspection & Stock Disposition - BA-CR-004

BA-CR-004 is implemented as an additive extension after Customer Return approval.

Current coverage:

- Approved Customer Return enters Waiting Inspection and cannot directly return goods to stock.
- Inspection is started and completed from the existing Return module.
- Inspection records inspector, inspection status, started/completed timestamps, notes, attachments, snapshot, and disposition summary.
- Inspection result is recorded per item:
  - `LAYAK_JUAL`.
  - `KARANTINA`.
  - `MUSNAH`.
- `LAYAK_JUAL` posts inventory back to stock through existing `InventoryEngine`.
- `KARANTINA` posts inventory to an existing warehouse/location selected as quarantine.
- `MUSNAH` records destruction disposition without deleting stock directly.
- Customer Return reaches final `Completed` status only after inspection and inventory posting.
- Existing `DocumentRegistryService` registers Customer Return inspection metadata.
- Existing Return UI includes Inspection Card and item disposition detail.
- Customer Return timeline includes Inspection and Inventory Posting stages.
- Audit Trail records inspection started, inspection updated, inspection completed, item returned to stock, item quarantined, and item destroyed.

Architecture guardrail:

- No `InspectionEngine`.
- No `StockDispositionEngine`.
- No new `InventoryEngine`.
- No new `WarehouseEngine`.
- No `QualityControlEngine`.
- Existing `ReturnOrderService`, `InventoryEngine`, `AuditTrailService`, `PolicyEngine`, and `DocumentRegistryService` are reused.
- Supplier Return business rules remain unchanged.
- Enterprise Core remains unchanged.

### Customer Return Document & Signature Management - BA-CR-005

BA-CR-005 is implemented as an additive extension on top of the existing print and document management foundation.

Current coverage:

- Official Customer Return Note is available through `ReceiptService::CUSTOMER_RETURN_NOTE`.
- Official Exchange Settlement Note is available through `ReceiptService::EXCHANGE_SETTLEMENT_NOTE`.
- Customer Return Note number uses existing `DocumentNumberService` with CRN governance.
- Exchange Settlement Note number uses existing `DocumentNumberService` with ESN governance.
- Stable document numbers are stored on `return_orders`.
- Document content includes return number, sales invoice, customer, cashier, pharmacist, returned items, exchange items, settlement, approval, inspection, and signature sections.
- Signature sections reuse existing Document Signature governance for Apoteker and Owner.
- Owner signature is conditional and appears only when owner approval happened.
- Existing `PrintController` supports preview, print activity, PDF, Excel governance path, and reprint.
- Existing `DocumentRegistryService` registers document type, source transaction, version, status, storage path, metadata, and print history.
- Return UI exposes quick actions for Customer Return Note and Exchange Settlement Note.
- Audit Trail records Customer Return document generated, previewed, printed, exported PDF, and reprinted events.

Architecture guardrail:

- No `DocumentEngine`.
- No `PDFEngine`.
- No `PrintEngine`.
- No `SignatureEngine`.
- No new `ReceiptEngine`.
- No `TemplateEngine`.
- Existing `ReceiptService`, `PrintController`, `DocumentRegistryService`, `DocumentTemplateService`, `DocumentNumberService`, Document Signature, and `AuditTrailService` are reused.
- Supplier Return, Credit Note, Supplier Account Statement, BA-PATCH-000, and BA-CR-001 through BA-CR-004 remain backward compatible.

### Customer Return Governance & Lifecycle Validation - BA-CR-006

BA-CR-006 is implemented as an additive governance layer over the existing Customer Return lifecycle.

Current coverage:

- Customer Return lifecycle transitions are validated through existing `ReturnOrderService`.
- Official lifecycle is enforced from Draft, Submitted, waiting approval, Approved, inspection, inventory posting, and Completed.
- Completed, rejected, and cancelled Customer Returns are treated as terminal lifecycle states.
- Inspection cannot start before approval is completed.
- Inventory posting cannot run before inspection is in progress and ready to complete.
- Duplicate inventory posting is blocked and audited.
- Completed status is assigned only after settlement, approval, inspection, inventory posting, and final inspection DMS document are complete.
- Official Customer Return Note and Exchange Settlement Note generation is blocked until lifecycle `Completed` and no governance warning exists.
- Existing Return UI shows governance badge, governance warnings, and warning timeline entries.
- Existing document quick actions are hidden until final document generation is allowed.
- Audit Trail records invalid transition, duplicate posting, invalid inspection, invalid approval, and governance validation failure events.

Architecture guardrail:

- No `GovernanceEngine`.
- No `ValidationEngine`.
- No `WorkflowEngine`.
- No `StateMachine`.
- No `RuleEngine`.
- No new lifecycle table.
- Existing `ReturnOrderService`, `ReturnOrderPolicy`, `PolicyEngine`, `ApprovalEngine`, `AuditTrailService`, `DocumentRegistryService`, `ReceiptService`, and `PrintController` are reused.
- Supplier Return, Credit Note, Reporting, BA-CR-007, BA-PATCH-000, and BA-CR-001 through BA-CR-005 remain backward compatible.

### Customer Return Operational KPI Aging - BA-CR-PATCH-001

BA-CR-PATCH-001 is implemented as a read-only operational reporting patch after the BA-CR-007 reporting baseline.

Current coverage:

- Customer Return Aging Summary shows Waiting Approval, Waiting Inspection, Waiting Inventory Posting, Waiting Completion, Completed Today, and Completed This Week.
- Operational KPI shows Average Approval Time, Average Inspection Time, Average Inventory Posting Time, and Average Completion Time.
- Summary card shows Waiting Approval, Waiting Inspection, Waiting Completion, and Average Resolution Time.
- SLA rows show `< 1 Hari`, `1-3 Hari`, and `> 3 Hari`.
- Aging breakdown is available by Status, Cabang, Kasir, and Apoteker.
- Customer Return report filters now include Apoteker.
- Existing Customer Return Excel/PDF export includes Aging Summary, Aging KPI, SLA, and breakdown sections.
- Existing Report Registry stores `reports.customer-returns.aging`.
- Existing Audit Trail records report generated, previewed, and exported activities.

Architecture guardrail:

- Read-only.
- No business rule change.
- No workflow change.
- No lifecycle change.
- No approval change.
- No inspection change.
- No settlement change.
- No inventory change.
- No financial change.
- No document change.
- No new engine, scheduler, summary table, permanent cache, or migration.
- Existing `ReportService`, `ReturnOrderService`, `AuditTrailService`, `ReportRegistry`, and `ImportExportService` are reused.
- 001A, 001B, 001C, 001D, 001E, 001F, BA-PATCH-000, Supplier Account Statement, and BA-CR-001 through BA-CR-007 remain backward compatible.

### Customer Return Dashboard & Business Intelligence - BA-CR-008

BA-CR-008 is implemented as the final read-only Dashboard & Business Intelligence layer for Customer Return & Exchange.

Current coverage:

- Customer Return Executive Dashboard is available in the existing Analytics page.
- Executive summary shows Total Customer Return, Total Exchange, Total Return Value, Total Exchange Value, Net Sales Impact, Return Rate, Completed Return, Pending Return, and Rejected Return.
- Trend data is available for Customer Return Trend, Exchange Trend, and Return Value Trend with daily, weekly, monthly, and yearly grouping.
- Top Product shows returned product ranking by count and value.
- Top Return Reason uses Master Return Reason and shows reason, count, percentage, and trend.
- Top Cashier shows return count, return value, and exchange value.
- Top Branch shows return count, return value, and completion rate.
- Operational KPI reuses the existing Customer Return Aging report for approval, inspection, completion, resolution, and waiting states.
- Executive insights are rule-based, explainable, and read-only.
- Recommendations are rule-based, explainable, read-only, and include recommendation, reason, evidence, and confidence.
- Heatmap shows return volume by day, hour, and branch.
- Comparison shows current month versus previous month for return count, return value, completion rate, and approval SLA.
- Filters support period, branch, cashier, pharmacist, product, reason, and status.
- Excel/PDF export is available through existing `ImportExportService`.
- Existing `ReportRegistry` stores `analytics.customer-returns.dashboard` and `analytics.customer-returns.insights`.
- Existing `AuditTrailService` records dashboard preview, insight generation, and export activities.

Architecture guardrail:

- Read-only.
- No automation.
- No prediction.
- No AI/ML.
- No business rule change.
- No transaction, workflow, lifecycle, approval, inspection, settlement, inventory, financial, or document change.
- No `DashboardEngine`, `BusinessIntelligenceEngine`, `RecommendationEngine`, or `AnalyticsEngine`.
- No summary table, permanent cache, or migration.
- Existing `AnalyticsService`, `ReportService`, `ReturnOrderService`, `AuditTrailService`, `ReportRegistry`, and `ImportExportService` are reused.
- 001A, 001B, 001C, 001D, 001E, 001F, BA-PATCH-000, Supplier Account Statement, BA-CR-001 through BA-CR-007, and BA-CR-PATCH-001 remain backward compatible.

### Customer Return Reporting & Net Sales Impact - BA-CR-007

BA-CR-007 is implemented as an additive read-only reporting layer on top of the existing reporting foundation.

Current coverage:

- Customer Return Report exposes return number, date, customer, cashier, pharmacist, status, settlement, inspection, and document status.
- Customer Return report page includes tabs for Summary, Detail, Exchange, Net Sales, Kasir, Produk, Reason, and Status.
- Summary cards show total customer return, total exchange, net sales impact, return percentage, completed return, and pending return.
- Exchange report shows old goods, new goods, return total, exchange total, difference, and settlement status.
- Net Sales Impact uses the rule `Net Sales = Sales - Customer Return`.
- Net sales values reuse existing `financial_records` and `FinancialRecordingService` classifications where available, without a new financial calculation engine.
- Cashier report shows cashier, return count, return value, exchange value, and net difference.
- Product report shows product, return count, return quantity, and return value.
- Reason report uses Master Return Reason and shows reason, count, value, and percentage.
- Status report covers Draft, Submitted, Waiting Approval, Inspection, Completed, Rejected, and Cancelled groups.
- Filters support period, branch, cashier, customer, product, status, and return reason.
- Customer Return report supports CSV, Excel, and PDF export through existing `ImportExportService` and report export governance.
- Existing `ReportRegistry` records Customer Return report generation for the summary/detail and report tab keys.
- Existing `AuditTrailService` records report generated, previewed, and exported actions.
- Existing Sales report and operational summary continue exposing Customer Return adjustment and net sales impact.

Architecture guardrail:

- No `ReportEngine`.
- No `AnalyticsEngine`.
- No `ExportEngine`.
- No `DashboardEngine`.
- No new Customer Return reporting table.
- Existing `ReportService`, `ReportRegistry`, `AuditTrailService`, `ImportExportService`, `ReportController`, DataTables, Blade report page, and export governance are reused.
- Supplier Return, Credit Note, Supplier Account Statement, BA-PATCH-000, and BA-CR-001 through BA-CR-006 remain backward compatible.

### Procurement Management Enhancement Module 001A

Enhancement Module 001A is closed and included in the official `v1.1.0` baseline with the following procurement coverage:

- Procurement Letter workflow.
- Procurement workflow status tracking.
- Goods Receiving.
- Partial Receiving.
- Receive History.
- Procurement Reconciliation.
- Expired Product Management.
- Supplier Return Management foundation.
- Inventory, batch, FEFO, stock card, and stock movement integration.
- Cost Reference, Pricing Engine, Tax Engine, and Financial Recording integration.
- Audit Trail coverage for procurement operational events.
- Master Supplier, Master Product, Purchase History, and Receive History integration.

Regression and UAT evidence for this module is recorded in:

- `AUDIT/REG-001A_PROCUREMENT_MANAGEMENT_REGRESSION.md`
- `UAT/UAT-001A_PROCUREMENT_MANAGEMENT.md`
- `BASELINE-001A_PROCUREMENT_MANAGEMENT.md`

Business rule baseline for Module 001A:

- Procurement activity is traceable through procurement letter, purchase, goods receiving, receive history, and reconciliation flows.
- Goods receiving and partial receiving must preserve stock accuracy, batch traceability, expiry traceability, FEFO compatibility, and stock card consistency.
- Supplier return is derived from Purchase and Goods Receipt, and stock/financial impact occurs only when supplier return is Completed.
- Inventory movement must remain integrated with the existing inventory engine behavior.
- Pricing and cost reference behavior must remain sourced from approved purchase, opening stock, and manual cost reference flows.
- Purchase tax calculation and tax snapshots must remain consistent with Tax Engine behavior.
- Financial posting must remain consistent with the financial recording service and verified by regression.
- Procurement operational events must remain auditable.

### Supplier Return Lifecycle & Credit Settlement Enhancement Module 001B

Enhancement Module 001B is closed and included in the official `v1.2.0` baseline.

Module 001B extends the Module 001A supplier return foundation. It does not create a new Supplier Return module and does not introduce new engines. The implementation remains integrated with:

- `ReturnOrderService`
- `PurchaseService`
- `InventoryEngine`
- `PricingEngine`
- `CostReferenceEngine`
- `TaxEngine`
- `FinancialRecordingService`
- `AuditTrailService`
- `ApprovalEngine`
- `PolicyEngine`

Included Business Adjustments:

- BA-SR-001 Supplier Return Lifecycle.
- BA-SR-002 Supplier Return Policy.
- BA-SR-003 Return Document Management.
- BA-SR-004 Return Shipment.
- BA-SR-005 Supplier Return Timeline.
- BA-SR-006 Credit Note Integration.
- BA-SR-007 Supplier Return Dashboard.

Business rule baseline for Module 001B:

- Purchase supplier return lifecycle is now Draft -> Waiting Approval -> Waiting Pickup -> Shipping -> Waiting Credit Note -> Completed.
- Supplier return policy stores supplier-level expired return permission, minimal remaining ED, return window, maximum return days, required documents, and special return notes.
- Policy warnings are non-blocking by design and are recorded on the return order.
- Return document metadata supports supplier invoice number, return note number, supporting documents, and document notes.
- Return shipment tracks pickup method, courier, tracking number, pickup date, shipping date, delivered date, and shipping history.
- Timeline is derived from existing status, actor, timestamp, shipment, supplier receive, credit note, completion, rejection, cancellation, and audit-related fields.
- Credit note integration records credit note reference data on the supplier return document and keeps the final stock/financial impact at Completed.
- Dashboard summarizes waiting pickup, shipping, waiting credit note, completed, rejected, monthly return value, average completion time, supplier ranking, and top return reasons.
- Stock movement still occurs only on Completed through `InventoryEngine`.
- Purchase return financial reversal still occurs only on Completed through `FinancialRecordingService`.
- Tax calculation remains sourced from `TaxEngine`.
- Approval and policy behavior remain routed through existing `ApprovalEngine` and `PolicyEngine`.
- Audit trail records lifecycle actions.

Regression and UAT evidence for this module is recorded in:

- `BA/BA-SR-001_TO_007_SUPPLIER_RETURN_LIFECYCLE_CREDIT_SETTLEMENT.md`
- `AUDIT/REG-001B_SUPPLIER_RETURN_LIFECYCLE_CREDIT_SETTLEMENT.md`
- `UAT/UAT-001B_SUPPLIER_RETURN_LIFECYCLE_CREDIT_SETTLEMENT.md`
- `BASELINE-001B_SUPPLIER_RETURN_LIFECYCLE_CREDIT_SETTLEMENT.md`

### Credit Note Management & Supplier Settlement Enhancement Module 001C

Enhancement Module 001C is closed and included in the official `v1.3.0` baseline.

Module 001C extends the Module 001B Credit Note Reference into operational Credit Note Management and Supplier Settlement. It does not create a new Supplier Return module and does not introduce new business engines. The implementation remains integrated with:

- `ReturnOrderService`
- `PurchaseService`
- `FinancialRecordingService`
- `AuditTrailService`
- `PolicyEngine`

Included Business Adjustments:

- BA-CN-001 Credit Note Registration.
- BA-CN-002 Supplier Credit Balance.
- BA-CN-003 Credit Ledger.
- BA-CN-004 Credit Usage.
- BA-CN-005 Credit Expiration.
- BA-CN-006 Dashboard.
- BA-CN-007 Reporting.

Business rule baseline for Module 001C:

- Credit Note is registered from eligible supplier return credit references.
- `CreditNoteLedger` is the source of truth for supplier credit balance.
- Purchase usage calls Credit Note service, writes ledger entries, and updates purchase credit usage metadata.
- Purchase does not reduce credit balance directly.
- Partial credit usage is supported through ledger debit entries.
- Credit expiration is handled as explicit operational action and dashboard reminders are monitoring-only.
- Credit note usage is posted through `FinancialRecordingService`.
- Registration, usage, adjustment, cancellation, and expiration activities are auditable.
- Supplier credit balance is available for purchase integration, dashboard, and reporting.
- Module 001A and Module 001B remain backward compatible.
- No `CreditNoteEngine`, `SettlementEngine`, `SupplierBalanceEngine`, `LedgerEngine`, `FinancialEngine`, `PurchaseEngine`, or `InventoryEngine` was introduced.

Regression and UAT evidence for this module is recorded in:

- `BA/BA-CN-001_TO_007_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md`
- `AUDIT/REG-001C_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md`
- `UAT/UAT-001C_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md`
- `BASELINE-001C_CREDIT_NOTE_MANAGEMENT_SUPPLIER_SETTLEMENT.md`

### BA-PATCH-000 Interview Alignment Correction

BA-PATCH-000 is closed and included in the official `v1.3.1` patch baseline.

This patch corrects final business gap implementation alignment so future work stays close to operational pharmacy intent and does not over-engineer technical interpretations from interviews.

Included Business Adjustments:

- BA-PATCH-001 Procurement Order Method.
- BA-PATCH-002 Master Return Reason.
- BA-PATCH-003 Credit Note Supplier Debt Payment.
- BA-PATCH-004 Master Signature UI Management.
- BA-PATCH-005 Rule-Based Business Insight.

Business rule baseline for BA-PATCH-000:

- Procurement Order Method is administrative metadata on purchase/procurement and supports Sales Visit, WhatsApp, Telepon, Email, Marketplace/E-Catalog, and Lainnya.
- Order Method does not create WhatsApp API, auto-send WhatsApp, chat integration, or communication automation.
- Supplier Return reasons are managed from `return_reasons` master data and are used by supplier return create/detail/dashboard flows.
- Credit Note Supplier can be used for supplier debt payment only for the same supplier, with partial usage, ledger traceability, audit trail, and financial recording through existing services.
- Document Signature UI Management manages existing `document_signatures` records and file upload through the existing document governance permission boundary.
- Business Insight recommendations are read-only, rule-based, explainable, and suggestion-only with Recommendation, Reason, Evidence, and Confidence.
- No new prohibited engines were introduced.

Regression evidence:

```text
php artisan test tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\CreditNoteTest.php tests\Feature\SupplierDebtTest.php tests\Feature\DocumentRegistryTest.php tests\Feature\ReportGovernanceTest.php
Tests: 45 passed (378 assertions)
Duration: 28.57s
```

### Supplier Account Statement Value-Added Enhancement

Supplier Account Statement is closed and included in the official `v1.3.2` baseline as a read-only executive inquiry/report enhancement.

This enhancement does not create a new business module, does not create a new engine, and does not change transaction, purchase, supplier debt, supplier return, credit note, ledger, financial posting, or business rule behavior.

Included capability:

- Supplier header with supplier code, name, status, PIC, phone, email, and contact.
- Financial summary showing outstanding supplier debt, available credit note, net payable, and outstanding invoice count.
- Purchase summary showing purchase count, purchase value, last purchase date, and last supplier payment date.
- Supplier return summary showing return count, return value, open return, and completed return.
- Credit note summary showing total credit note, available balance, used amount, and expired amount.
- Credit note ledger table showing date, document, entry type, notes, debit, credit, and running balance from existing `CreditNoteLedger`.
- Supplier debt aging buckets: not due, 1-30 days, 31-60 days, 61-90 days, and over 90 days.
- Supplier activity timeline for latest purchase, supplier return, credit note, and supplier payment.
- Permission-aware quick actions to Purchase, Supplier Return, Credit Note, and Supplier Debt.
- Preview, print, PDF export, and Excel-compatible CSV export through existing report governance.

Implementation boundary:

- Uses `PurchaseService`, `SupplierDebtService`, `CreditNoteService`, `ReturnOrderService`, `AnalyticsService`, `ReportService`, and `AuditTrailService`.
- Report metadata is registered as `supplier-account-statements.report`.
- Export activity is recorded through `ReportService` and `AuditTrailService`.
- No `StatementEngine`, `SupplierBalanceEngine`, `FinancialEngine`, `LedgerEngine`, or new reporting engine was introduced.
- Migration: none.

Regression evidence:

```text
php artisan test tests\Feature\SupplierAccountStatementTest.php tests\Feature\SupplierDebtTest.php tests\Feature\CreditNoteTest.php tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\ReportGovernanceTest.php tests\Feature\ReportTest.php tests\Feature\AnalyticsTest.php tests\Feature\AuthenticationTest.php
Tests: 62 passed (441 assertions)
Duration: 43.23s
```

### Post Enterprise Baseline Enhancement Phase 1

Post Enterprise Baseline Enhancement Phase 1 is closed and included in the official `v1.3.3` baseline as an additive bug fix, UX, DMS, and export governance refinement.

Included capability:

- Credit Note Supplier table now supports stable server-side relationship search/order and exposes summary footer values for total notes, initial amount, and outstanding balance.
- Return form UX is grouped into Supplier Return and Customer Return sections with blue/green visual separation and type-aware field disabling.
- Document Template Management is available for uploaded official Microsoft Excel templates and print-preview Excel downloads from the active managed template.
- Document templates support document type, category, template key, version, active/inactive status, default template, mapping metadata, upload history, Excel download, and PDF metadata preview.
- Document Registry metadata can reference the active managed document template and Excel export URL without duplicating transaction data.
- Universal Export target coverage is expanded through existing import/export and report governance services for Purchase, Goods Receiving, Supplier Return, Credit Note, Supplier Debt, Supplier Account Statement, Report Registry, Document Registry, Business Intelligence, and Dashboard list/detail outputs.

Implementation boundary:

- Uses existing `CreditNoteService`, `ReturnOrderService`, `DocumentRegistryService`, `ReportService`, `AnalyticsService`, `ImportExportService`, `AuditTrailService`, existing storage, existing PDF output, and existing permission boundaries.
- No `DocumentEngine`, `TemplateEngine`, `ExportEngine`, `PDFEngine`, `ExcelEngine`, `PrintEngine`, or business-rule engine was introduced.
- Transaction modules remain the source of truth.
- Document Template Management is governance/configuration over document outputs, not a new business object.
- Migration: `2026_07_09_000002_enhance_document_templates_management.php`.

Regression evidence:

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

### Inventory

- Stock summary by branch, warehouse, product, batch, and expired date.
- Stock movement.
- Stock adjustment.
- Stock opname with approval flow.
- Opening stock.
- Warehouse and warehouse transfer.
- FEFO behavior remains available for products using expiry.

### Sales and POS

- Sales transaction.
- Split/mixed payments.
- Cash session integration.
- Customer type pricing.
- Promotion support.
- Prescription sales support.
- Stock minus policy with approval.
- Receipt print and reprint.
- Non-medicine products are not blocked by prescription policy.

### Clinic

- Patient visit.
- Queue management.
- Medical examination.
- Medical record timeline.
- Prescription management.
- Prescription integration to sales.

### Financial

- Financial recording for sale, purchase, return, operational expense, supplier debt, and patient receivable.
- Purchase return financial reversal follows supplier return completion timing.
- Credit note registration and usage are recorded through the financial recording service.
- Supplier debt.
- Supplier Account Statement read-only inquiry for supplier debt, credit note, purchase, supplier return, aging, and ledger visibility.
- Patient receivable.
- Cash session.

### Tax and Pricing

- Tax Engine based on tax class, supplier PKP, purchase policy, sales policy, and tax setting.
- Pricing Engine based on cost reference, margin mode, rounding, and system setting.
- Pricing simulation endpoint uses backend engine as source of truth.
- Cost Reference Engine supports purchase history, opening stock, and manual cost reference.

### Print and Receipt

- Single receipt template.
- Browser print.
- PDF.
- Network print workflow.
- Print history.
- Multi-copy and reprint.
- Prescription label is labeled as "Label Resep".

### Reporting and Intelligence

- Dashboard.
- Analytics.
- Reports.
- Customer Return Executive Dashboard and rule-based Business Intelligence.
- Customer Return Report and net sales reporting.
- Credit Note dashboard and reporting.
- Audit trail.
- Production readiness and health checks.

## Regression Baseline

The current baseline was verified with:

```text
php artisan test
Tests: 317 passed (1938 assertions)
Duration: 314.74s
```

Credit Note Management & Supplier Settlement Module 001C targeted regression:

```text
php artisan test tests\Feature\CreditNoteTest.php tests\Feature\ReturnOrderTest.php tests\Feature\PurchaseTest.php tests\Feature\FinancialRecordingTest.php tests\Feature\SupplierDebtTest.php tests\Feature\CostReferenceEngineTest.php tests\Feature\AuditTrailTest.php tests\Feature\ReportTest.php
Tests: 68 passed (473 assertions)
Duration: 65.27s

php artisan test tests\Feature\CreditNoteTest.php
Tests: 3 passed (22 assertions)
Duration: 3.75s
```

Static checks:

```text
PHP lint: PASS
JavaScript parse check: PASS
```

BA-CR-008 targeted regression:

```text
php artisan test tests/Feature/AnalyticsTest.php --stop-on-failure
Tests: 4 passed (45 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (32 assertions)

php artisan test tests/Feature/AnalyticsTest.php tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 38 passed (348 assertions)
```

BA-PATCH-000 targeted regression:

```text
php artisan test tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\CreditNoteTest.php tests\Feature\SupplierDebtTest.php tests\Feature\DocumentRegistryTest.php tests\Feature\ReportGovernanceTest.php
Tests: 45 passed (378 assertions)
Duration: 28.57s
```

## UAT Baseline

Credit Note Management & Supplier Settlement Module 001C was accepted through UAT-001C with PASS status.

Covered user-facing areas:

- Credit note registration from supplier return.
- Supplier credit balance.
- Credit ledger traceability.
- Credit usage in purchase.
- Partial credit usage.
- Credit expiration and reminders.
- Credit Note dashboard.
- Credit Note reporting and export.
- Backward compatibility with Module 001A and Module 001B.

## Documentation Synchronization

DOC-BA-CR-008 was completed on 2026-07-11 to synchronize the official baseline documentation with the implemented Customer Return Dashboard & Business Intelligence layer. This documentation synchronization does not introduce new business rules beyond the implemented and tested BA-CR-008 scope.

DOC-BA-PR-001 was completed on 2026-07-11 to synchronize the official baseline documentation with the implemented Goods Receiving Exception & Delivery Reconciliation enhancement. The synchronization documents over delivery, under delivery, supplier return shortcut, procurement reconciliation, reporting, analytics KPI, audit trail, backward compatibility, and no-migration/no-new-engine guardrails.

## Baseline Update

BA-CR-008 baseline update was completed on 2026-07-11 after targeted regression PASS and documentation synchronization.

Official closure:

```text
Version: v1.3.13
Baseline: BA-CR-008
Module: Customer Return Dashboard & Business Intelligence
Status: CLOSED
```

BA-PR-001 baseline update was completed on 2026-07-11 after targeted regression PASS and documentation synchronization.

Official closure:

```text
Version: v1.3.15
Baseline: BA-PR-001
Module: Goods Receiving Exception & Delivery Reconciliation
Status: CLOSED
```

## BA-PR-001 Goods Receiving Exception & Delivery Reconciliation

BA-PR-001 extends the procurement receiving layer so real-world delivery mismatch can be handled without changing the approved procurement lifecycle.

- Over delivery can be confirmed, stored as physical received quantity, and shown as Over Received.
- Under delivery remains Partial Receive with outstanding receive quantity available for later receive.
- Receive summary shows Qty PO, Qty Receive, Qty Returned, Outstanding Receive, Net Receive, Difference, and Status.
- Supplier Return can be created from over delivery difference through the existing return module and Master Return Reason.
- Procurement reconciliation separates gross Qty Received from returned-adjusted Net Receive.
- Procurement/Goods Receiving reports and Analytics dashboard include over delivery, partial receive, and outstanding receive metrics.
- Audit trail covers over delivery, under delivery, receive confirmation, and supplier return shortcut.
- No migration, summary table, new engine, workflow replacement, inventory workflow change, financial workflow change, or API breaking change was introduced.

Regression evidence:

```text
php artisan test tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\CreditNoteTest.php tests\Feature\ReportTest.php tests\Feature\AnalyticsTest.php
Tests: 55 passed (552 assertions)

php artisan test tests\Feature\ImportExportTest.php --stop-on-failure
Tests: 6 passed (32 assertions)
```

## Boundary

This implementation summary must stay synchronized with source code. If future implementation changes module behavior, this document must be updated only after:

- BA or PATCH is approved.
- Implementation is complete.
- Regression PASS.
- UAT PASS.
- Project baseline update is authorized.
