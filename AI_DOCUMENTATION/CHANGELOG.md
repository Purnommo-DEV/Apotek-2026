# Changelog

Dokumen ini merangkum perubahan proyek dari awal sampai revisi terakhir.

## Daftar Isi

- [Phase 1 MVP](#phase-1-mvp)
- [Bug Fix Phase 1](#bug-fix-phase-1)
- [Phase 2](#phase-2)
- [Phase 3](#phase-3)
- [Phase 3.3 Business Adjustment](#phase-33-business-adjustment)
- [Phase 3.3 Final Business Audit](#phase-33-final-business-audit)
- [UI/UX Refinement](#uiux-refinement)
- [Phase 3.5 Product Refinement](#phase-35-product-refinement)
- [Numeric Formatting](#numeric-formatting)
- [Phase 1 Revision 1 Foundation Enhancement](#phase-1-revision-1-foundation-enhancement)
- [POS UI/UX Refinement](#pos-uiux-refinement)
- [Receipt Engine](#receipt-engine)
- [Receipt Revisions](#receipt-revisions)
- [Documentation Recap](#documentation-recap)
- [Phase 3.9 Production Readiness](#phase-39-production-readiness)

## ERP-CON-001 Concurrency Certification

Validated:

- 150 synchronized parallel request attempts on disposable MySQL 8.4.9.
- Procurement, POS, inventory, financial, approval, return, API read, and export.
- Atomic rollback, dirty-read isolation, negative balance, orphan, uniqueness, and
  stock movement arithmetic.

Decision:

    Critical open: 0
    High open: 11
    Medium open: 1
    Unhandled exception: 9
    Focused serial regression: 106 tests / 1050 assertions PASS
    GO-LIVE HOLD
    Documentation-only certification, no implementation change

## ERP-CERT-001 Final Production Certification

Validated:

- 395 tests / 3019 assertions full regression PASS.
- 406 read-only MySQL checks / 0 anomaly.
- Composer and npm dependency audits / 0 vulnerability.
- PDF boundary and complete Excel large-dataset operating model PASS.

Found:

- High systemic branch authorization defect across API and non-procurement
  transactional resources.
- Medium API authentication lifecycle inconsistency.

Decision:

    Overall score: 83/100
    Critical open: 0
    High open: 1
    Medium open: 1
    GO-LIVE HOLD
    Documentation-only certification, no implementation change

## ERP-PATCH-002 Enterprise ERP Business Quality Closure

Fixed:

- Closed inactive medicine and supplier transaction bypasses.
- Closed non-good and expired receiving paths before inventory mutation.
- Closed over-value Credit Note registration at UI, request, and service boundaries.
- Aligned expired-stock exclusion across API, dashboard, analytics, report, and PR
  insight.
- Closed large synchronous PDF risk through an explicit 2,000-row operating limit
  with complete XLSX fallback and no silent truncation.

Verification:

    Dedicated patch: 6 tests / 84 assertions PASS
    Focused affected: 95 tests / 0 failure PASS
    Full suite: 395 tests / 3019 assertions PASS
    MySQL integrity: 35 checks / 0 anomaly
    Migration: 67 ran / 0 pending
    Critical open: 0; High open: 0
    ERP-BS-001 v1.1: PASS; ready for ERP-CERT-001

## ERP-PATCH-001 Final Certification Blocker Resolution

Implemented:

- Added protected system role `purchasing` with 27 existing permissions.
- Granted PR, PO/Goods Receiving, Supplier Invoice, Supplier Return, readonly
  Procurement Dashboard, and readonly supporting master access.
- Denied PR/Invoice/Return approval permissions, Supplier Payment, financial,
  user/role/permission, settings, audit management, general reports, and import/export.
- Accepted existing Rack field, Tax policy/configuration, and Payment Method controlled
  options as the final master-data architecture.

Verification:

    RolePermissionTest: 13 tests / 75 assertions PASS
    Master and role regression: 45 tests / 270 assertions PASS
    Full suite: 389 tests / 2935 assertions PASS
    Master duplicate/orphan audit: 24 checks / 0 anomaly
    Chromium desktop/mobile: 12 combinations PASS / 0 browser logs
    No business, workflow, financial, inventory, API, service, policy,
    database, migration, or engine change

## EXPORT-PATCH-001 Enterprise Export Stabilization

Implemented:

- PHPOffice PhpSpreadsheet menjadi basis tunggal XLSX dan PDF tabular export.
- Writer XLSX menggantikan HTML/CSV berlabel Excel; writer PDF resmi dengan TCPDF 6.10 menggantikan PDF manual/Dompdf tabular path.
- Header, filter, tabel, summary, format tanggal/Rupiah Indonesia, repeated header, footer, dan nomor halaman distandardisasi.
- Universal export, Credit Note, Supplier Account Statement, dan Customer Return export menggunakan mekanisme existing yang sama.
- Guard dataset besar menaikkan memory/time limit sementara dan mengembalikannya setelah render.

Verification:

    Focused regression: 28 tests / 305 assertions PASS
    Full suite: 346 tests PASS / 2371 assertions; 1 unrelated date-sensitive failure
    PDF 2,000 rows: 45 pages, no blank page, first/last row and summary verified
    XLSX 2,000 rows: complete rows, 56 MB peak
    No business rule, workflow, database, migration, API, route, or permission change

## POS-PATCH-001E Enterprise POS Mode Final Edition

Implemented:

- POS-only collapsed sidebar, compact header, sticky seven-entry toolbar, Product 60 / Cart 40 workspace, and fixed bottom action bar.
- Horizontal Shopping Summary, collapsed Transaction History drawer, read-only Operational Information, adaptive Product Cards, and compact Cart controls.
- Indonesian primary labels and dedicated pre-final-edition rollback snapshot.

Verification:

    42 tests / 318 assertions PASS
    Focused SaleTest: 14 tests / 92 assertions PASS
    Four target desktop viewports and browser interactions PASS
    No business, workflow, backend, database, migration, API, JavaScript, AJAX, shortcut, financial, stock, receipt, Cash, Return, or audit change

## POS-PATCH-001D Next Generation Pharmacy POS Workspace V2

Implemented:

- Seven-area enterprise cashier workspace with modern Product Catalog, priority Cart, separate Summary and Payment, compact History, and Operational Information.
- Eight-entry native-anchor toolbar, responsive desktop proportions, tablet stacking, mobile history cards, and POS-only overflow control.
- Customer Return access through the existing route and a dedicated pre-redesign rollback snapshot.

Verification:

    42 tests / 312 assertions PASS
    Focused SaleTest: 14 tests / 86 assertions PASS
    Desktop, tablet, and mobile browser checks PASS
    No business, workflow, backend, database, API, JavaScript event, AJAX, shortcut, or response change

## POS-PATCH-001C Final Enterprise Workspace

Implemented:

- Command bar, Product 30 / Cart 70, and Payment 25 / Summary 25 / History 50 final layout.
- Equal lower-card heights, visible History, separated Summary/Payment, responsive behavior, and rollback snapshot.

Verification:

    42 tests / 304 assertions PASS
    No business, workflow, backend, database, API, JavaScript event, AJAX, shortcut, or response change

## POS-PATCH-001B Balanced Enterprise Workspace

Implemented:

- Balanced 4:8 Product/Cart and Payment/History workspace.
- Equal panel heights, visible Payment and History, responsive stacking, and rollback snapshot.

Verification:

    42 tests / 303 assertions PASS
    No business, workflow, backend, database, API, JavaScript event, AJAX, shortcut, or response change

## POS-PATCH-001A Opsi F Layout Override

Implemented:

- Product left, flexible Cart right, full-width Checkout below, and collapsed bottom Transaction History.
- Horizontal payment hierarchy and dedicated pre-override presentation snapshot.

Verification:

    42 tests / 302 assertions PASS
    No business, workflow, backend, database, API, JavaScript event, AJAX, shortcut, or response change

## POS-PATCH-001 Enterprise Point of Sale Workspace Redesign

Implemented:

- Cashier-first Product, Cart, Checkout, and Transaction History workspace.
- Read-only operational header, dominant Grand Total, primary BAYAR action, modern empty state, and responsive layout.
- Pre-implementation presentation snapshot and DOM/JavaScript contract verification.

Verification:

    42 tests / 300 assertions PASS
    No business rule, workflow, API, controller, service, model, database, migration, JavaScript event, AJAX, shortcut, or response change

## UX-PATCH-003 Guided UX, Smart Notification & Final Bug Hunting

Implemented:

- Global helper/relation guidance and smart status/terminology explanations.
- Read-only operational notification center and cashier Cash reminders.
- Daily operational dashboard summary with permission and branch context.
- Indonesian presentation labels for Purchase, Return, and Credit Note statuses.

Verification:

    121 tests / 936 assertions PASS
    No migration, database, API, route, service, engine, workflow, or business-rule change

## PR-PATCH-001 Enterprise Hardening & Go-Live Preparation

Implemented:

- Empty state and skeleton loading for all DataTables through the shared UI layer.
- AJAX progress, duplicate mutation guard, Indonesian validation, standardized toast and confirmation, keyboard modal support, error pages, and notification center.
- Role/permission, audit, document, print/export/PDF, performance, and go-live checklist review.

Verification:

- 132 tests / 1112 assertions PASS.
- No business rule, workflow, migration, database, API, service, or engine change.
- Ready for Final UAT; production traffic remains gated by host environment actions.

## UX-PATCH-002 Enterprise UI Modernization & Operational Bug Fix

Implemented:

- Master Product sections, Purchase Detail cards, POS transaction-history access, and responsive operational helpers.
- Credit Note count-versus-currency KPI correction.
- Credit Note auto-population, outstanding synchronization, reference summary, and localized nominal parsing.
- Regression `200000` confirms correct backend persistence.

Guardrail and verification:

- No migration, database, API, business rule, workflow, service architecture, or engine change.
- 75 tests / 638 assertions PASS; JavaScript parse, Blade cache, production build, and `git diff --check` PASS.

## BA-SUP-001 Supplier 360 Performance & Relationship Management

Implemented:

- Supplier 360 overview, transaction summary, timeline, top product, return analysis, credit/debt, lead time, delivery performance, document summary, report, insight, recommendation, dan quick action.
- Supplier list/detail entry point dan filter/prefill transaksi additive.
- Audit supplier-360.viewed.

Guardrail:

- Read-only, suggestion-only, no workflow, business rule, migration, summary table, automation, atau new engine.

Regression:

    66 passed (640 assertions)

## CN-PATCH-001 Credit Note Registration UX & Auto Population

Implemented:

- Auto-population Supplier Return pada registrasi Credit Note.
- Return Summary Card, outstanding credit, optional field helper, number preview, smart warning, dan modern modal section.
- Nilai Credit Note otomatis mengikuti retur dan tetap editable.

Guardrail:

- Tidak ada perubahan business rule, workflow, ledger, settlement, supplier debt, financial, audit, reporting, API, migration, atau engine.

Regression:

    35 passed (338 assertions)

## BA-PR-001 Goods Receiving Exception & Delivery Reconciliation

Implemented:

- Goods Receiving Over Delivery dengan konfirmasi `Terima Seluruh Barang`, `Terima Sesuai PO`, atau `Batalkan Receive`.
- Goods Receiving Under Delivery sebagai Partial Receive dengan outstanding qty.
- Receive summary untuk Qty PO, Qty Receive, Qty Returned, Outstanding Receive, Net Receive, Selisih, dan Status.
- Shortcut Supplier Return dari selisih over delivery memakai referensi Purchase/Goods Receipt dan Master Return Reason.
- Procurement reconciliation memisahkan Qty Received gross dan Net Receive setelah return.
- Report/export Procurement dan Goods Receiving memuat ordered, received, returned, net, outstanding, over delivery, dan partial receive.
- Analytics dashboard memuat KPI Over Delivery, Partial Receive, dan Outstanding Receive.

Guardrail:

- Tidak mengubah Procurement Workflow, Supplier Return Workflow, Credit Note Workflow, Approval Workflow, Inventory Workflow, atau Financial Workflow.
- Tidak membuat ReceivingEngine, DeliveryEngine, ExceptionEngine, ReconciliationEngine, summary table, atau migration baru untuk BA-PR-001.

Regression:

```text
55 passed (552 assertions)
ImportExportTest: 6 passed (32 assertions)
```

## UX-PATCH-001 Enterprise User Experience, Modern UI, Usability & Guided Interface

Implemented:

- Global page descriptions, guided steps, Help Panel, onboarding, helper text, placeholders, tooltips, relation notes, disabled-state explanations, friendly feedback, and responsive presentation.
- Sales reminder-only guidance for the no-active-cash state using existing Kas and Shift destinations.
- Credit Note Supplier summary bar synchronized with the existing DataTable footer for filtered count, initial amount, and outstanding amount.

Guardrail:

- Presentation layer only.
- No business rule, workflow, approval, governance, settlement, inventory, financial, audit, reporting, BI, API, database, migration, or engine change.

Regression:

```text
59 passed (480 assertions)
```

## BA-CR-008 Customer Return Dashboard & Business Intelligence

Implemented:

- Customer Return Executive Dashboard tersedia di existing Analytics page.
- Executive summary menampilkan Total Customer Return, Total Exchange, Total Return Value, Total Exchange Value, Net Sales Impact, Return Rate, Completed Return, Pending Return, dan Rejected Return.
- Trend tersedia untuk Customer Return, Exchange, dan Return Value dengan grouping daily, weekly, monthly, dan yearly.
- Top Product, Top Master Return Reason, Top Cashier, dan Top Branch completion rate tersedia.
- Operational KPI menggunakan ulang Customer Return Aging KPI yang sudah ada.
- Executive Insight dan Recommendation bersifat rule-based, explainable, read-only, dengan evidence dan confidence.
- Heatmap tersedia berdasarkan day, hour, dan branch.
- Perbandingan bulan berjalan versus bulan sebelumnya tersedia untuk return count, return value, completion rate, dan approval SLA.
- Filter tersedia untuk period, branch, cashier, pharmacist, product, reason, dan status.
- Existing ImportExportService memuat dashboard cards, insight, dan recommendation untuk target dashboard/business-intelligence.
- Existing Report Registry mencatat `analytics.customer-returns.dashboard` dan `analytics.customer-returns.insights`.
- Existing Audit Trail mencatat preview dashboard, generate insight, dan export.

Guardrail:

- Read only.
- Tidak mengubah transaction, workflow, lifecycle, approval, inspection, settlement, inventory, financial, document, atau Enterprise Core.
- Tidak membuat automation, prediction, AI/ML, engine baru, summary table, permanent cache, atau migration.
- Existing AnalyticsService, ReportService, ReturnOrderService, AuditTrailService, ReportRegistry, dan ImportExportService digunakan ulang.
- 001A, 001B, 001C, 001D, 001E, 001F, BA-PATCH-000, Supplier Account Statement, BA-CR-001 sampai BA-CR-007, dan BA-CR-PATCH-001 tetap kompatibel.

Regression:

```text
php artisan test tests/Feature/AnalyticsTest.php --stop-on-failure
Tests: 4 passed (45 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (32 assertions)

php artisan test tests/Feature/AnalyticsTest.php tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 38 passed (348 assertions)
```

Migration:

- None.

## BA-CR-PATCH-001 Customer Return Operational KPI Aging

Implemented:

- Customer Return Aging Summary tersedia untuk Waiting Approval, Waiting Inspection, Waiting Inventory Posting, Waiting Completion, Completed Hari Ini, dan Completed Minggu Ini.
- Operational KPI tersedia untuk Average Approval Time, Average Inspection Time, Average Inventory Posting Time, dan Average Completion Time.
- Summary card menampilkan Waiting Approval, Waiting Inspection, Waiting Completion, dan Average Resolution Time.
- SLA sederhana tersedia dengan bucket `< 1 Hari`, `1-3 Hari`, dan `> 3 Hari`.
- Aging breakdown tersedia berdasarkan Status, Cabang, Kasir, dan Apoteker.
- Filter Customer Return report menambahkan Apoteker.
- Existing Customer Return Excel/PDF export memuat Aging Summary, Aging KPI, SLA, dan breakdown.
- Existing Report Registry mencatat `reports.customer-returns.aging`.
- Existing Audit Trail mencatat generated, previewed, dan exported untuk Aging report governance.

Guardrail:

- Read only.
- Tidak mengubah business rule, workflow, lifecycle, approval, inspection, settlement, inventory, financial, document, atau Enterprise Core.
- Tidak membuat engine, scheduler, summary table, cache permanen, atau migration baru.
- Existing ReportService, ReturnOrderService, AuditTrailService, ReportRegistry, dan ImportExportService digunakan ulang.
- 001A, 001B, 001C, 001D, 001E, 001F, BA-PATCH-000, Supplier Account Statement, dan BA-CR-001 sampai BA-CR-007 tetap kompatibel.

Regression:

```text
php artisan test tests/Feature/ReportTest.php --stop-on-failure
Tests: 8 passed (96 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (32 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 34 passed (303 assertions)
```

Migration:

- None.

## BA-CR-006 Customer Return Governance & Lifecycle Validation

Implemented:

- Customer Return lifecycle governance added through existing `ReturnOrderService`.
- Official lifecycle transitions are validated from Draft through Completed.
- Completed, rejected, and cancelled Customer Returns are terminal for normal lifecycle actions.
- Inspection before approval is blocked and audited.
- Inventory posting before inspection completion and duplicate posting are blocked and audited.
- Completion requires settlement, approval, inspection, inventory posting, and final inspection DMS document evidence.
- Official Customer Return Note and Exchange Settlement Note generation is blocked until lifecycle `Completed` and no governance warning exists.
- Return UI now shows governance badge, governance warnings, and warning timeline entries.
- Official document quick actions are hidden until governance allows generation.
- `GovernanceValidationTest` covers invalid transition, inspection before approval, and duplicate posting audit.

Guardrail:

- Additive only.
- No GovernanceEngine, ValidationEngine, WorkflowEngine, StateMachine, or RuleEngine.
- Existing ReturnOrderService, ReturnOrderPolicy, PolicyEngine, ApprovalEngine, AuditTrailService, DocumentRegistryService, ReceiptService, and PrintController reused.
- Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, BA-CR-001 through BA-CR-005, and BA-CR-007 remain backward compatible.

Regression:

```text
php artisan test tests/Feature/GovernanceValidationTest.php
Tests: 3 passed (4 assertions)

php artisan test tests/Feature/GovernanceValidationTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ApprovalTest.php tests/Feature/StockTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 45 passed (396 assertions)
```

Migration:

- None.

## BA-CR-007 Customer Return Reporting & Net Sales Impact

Implemented:

- Existing report page now exposes Customer Return tabs for Summary, Detail, Exchange, Net Sales, Kasir, Produk, Reason, and Status.
- Summary cards show total customer return, total exchange, net sales impact, return percentage, completed return, and pending return.
- Customer Return detail report includes return number, date, customer, cashier, pharmacist, status, settlement, inspection, and document status.
- Exchange report shows old goods, new goods, return total, exchange total, difference, and settlement status.
- Net Sales Impact follows `Net Sales = Sales - Customer Return` and reuses existing financial record classifications when available.
- Cashier, product, Master Return Reason, and lifecycle status aggregations are available in the existing report page.
- Report filters now include period, branch, cashier, customer, product, status, and Master Return Reason.
- Customer Return report export supports CSV, Excel, and PDF through existing report/export governance.
- Report registry metadata now includes Customer Return detail, exchange, net sales, cashier, product, reason, and status report keys.
- Audit trail records Customer Return report generated, previewed, and exported activities.
- `ReportTest` covers reporting tabs, summary metrics, registry, audit trail, DataTable, and exports.
- `ImportExportTest` covers Customer Return report Excel/PDF export target.

Guardrail:

- Additive only.
- No ReportEngine, AnalyticsEngine, ExportEngine, or DashboardEngine.
- No new database table.
- Existing ReportService, ReportRegistry, AuditTrailService, ImportExportService, ReportController, DataTables, Blade report page, and export governance reused.
- Supplier Return, Credit Note, DMS, Business Intelligence, Supplier Account Statement, BA-PATCH-000, and BA-CR-001 through BA-CR-006 remain backward compatible.

Regression:

```text
php artisan test tests/Feature/ReportTest.php --stop-on-failure
Tests: 7 passed (76 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (31 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 40 passed (337 assertions)
```

Migration:

- None.

## BA-CR-005 Customer Return Document & Signature Management

Implemented:

- Official Customer Return Note and Exchange Settlement Note are available through existing `ReceiptService` print document types.
- Customer Return Note and Exchange Settlement Note numbers are generated through existing `DocumentNumberService` with CRN/ESN governance.
- Stable document numbers are stored on `return_orders`.
- Print output includes return item, exchange item, settlement, approval, inspection, and signature sections.
- Signatures reuse existing Document Signature governance for Apoteker and Owner, with Customer signature block displayed on the document.
- Existing `PrintController` supports preview, print activity, PDF export, Excel governance path, and reprint.
- Existing `DocumentRegistryService` registers document type, source transaction, version, metadata, storage path, and print history.
- Customer Return document audit events were added for generated, previewed, printed, exported PDF, and reprinted.
- Return UI quick actions open Customer Return Note and Exchange Settlement Note.
- `PrintHistoryTest` was added for Customer Return Note print/reprint history coverage.

Guardrail:

- Additive only.
- No DocumentEngine, PDFEngine, PrintEngine, SignatureEngine, ReceiptEngine, or TemplateEngine.
- Existing ReceiptService, PrintController, DocumentRegistryService, DocumentTemplateService, DocumentNumberService, Document Signature, and AuditTrailService reused.
- Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, and BA-CR-001 through BA-CR-004 remain backward compatible.

Regression:

```text
php artisan test tests/Feature/ReturnOrderTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/PrintHistoryTest.php tests/Feature/AuditTrailTest.php
Tests: 29 passed (327 assertions)
```

Migration:

- Added `2026_07_10_000005_add_customer_return_document_numbers.php`.

## BA-CR-004 Customer Return Inspection & Stock Disposition

Implemented:

- Customer Return approved must pass inspection before inventory posting.
- Inspection lifecycle and metadata are stored on `return_orders`.
- Per-item inspection result and disposition are stored on `return_order_items`.
- `LAYAK_JUAL` posts inventory back to stock through existing `InventoryEngine`.
- `KARANTINA` posts inventory to an existing warehouse/location.
- `MUSNAH` records destruction disposition without direct stock deletion.
- Existing `DocumentRegistryService` registers inspection metadata.
- Return UI displays Inspection Card and item disposition detail.
- Audit events added for inspection started, inspection updated, inspection completed, item returned to stock, item quarantined, and item destroyed.

Guardrail:

- Additive only.
- No InspectionEngine, StockDispositionEngine, new InventoryEngine, new WarehouseEngine, or QualityControlEngine.
- Existing ReturnOrderService, InventoryEngine, AuditTrailService, PolicyEngine, and DocumentRegistryService reused.
- Supplier Return behavior unchanged.

Regression:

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

Note: no separate `InventoryTest` file exists in the current repository; inventory coverage is exercised through `StockTest` and `OpeningStockTest`.

## BA-CR-003 Customer Return Approval Workflow

Implemented:

- Customer Return lifecycle now flows Draft -> Submitted -> Waiting Pharmacist Approval -> Waiting Owner Approval when required -> Approved / Rejected / Cancelled.
- Pharmacist and owner approvals reuse existing `ApprovalEngine`, `ApprovalRequest`, Approval Matrix, and Approval page.
- Owner approval is conditional based on `customer_return_owner_threshold`, default `1000000`.
- System Setting and existing `PolicyEngine` now expose Customer Return approval requirement flags and threshold.
- `ReturnOrderPolicy` enforces stage-based approver roles and prevents creator self-approval.
- Return UI displays Approval Timeline, Approval Status Badge, Current Approver, Approval Progress, and Approval History.
- Return dashboard displays Waiting Pharmacist Approval, Waiting Owner Approval, Approved Today, and Rejected Today.
- Audit events added for submitted, waiting pharmacist approval, pharmacist approved, waiting owner approval, owner approved, rejected, and cancelled.

Guardrail:

- Additive only.
- No CustomerReturnApprovalEngine, WorkflowEngine, replacement ApprovalEngine, NotificationEngine, or RuleEngine.
- Existing ReturnOrderService, ApprovalEngine, ReturnOrderPolicy, PolicyEngine, AuditTrailService, and SystemSettingService reused.
- Supplier Return behavior unchanged.
- Inspection and stock disposition remain out of scope.

Regression:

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

Note: no separate `PolicyTest` file exists in the current repository; policy behavior is covered through Return Order and Approval feature tests.

## BA-CR-002 Exchange Settlement & Difference Handling

Implemented:

- Exchange-oriented Customer Return settlement using source Sale and Exchange Sale.
- Exchange Sale validation through existing `SaleService`.
- Automatic Return Total, Exchange Total, Difference, Difference Type, and Settlement Status calculation.
- Settlement snapshot persisted on `return_orders` for BA-CR-007 reporting.
- Difference payment and refund difference recording through existing `FinancialRecordingService`.
- Exchange Summary Card and exchange settlement detail added to existing Return UI.
- Customer Return Note now includes returned items, exchange items, difference, and settlement status.
- Audit events added for exchange created, settlement calculated, difference payment, difference refund recorded, and settlement completed.

Guardrail:

- Additive only.
- No CustomerReturnEngine, ExchangeEngine, RefundEngine, FinancialEngine, ReportEngine, or DocumentEngine.
- Inventory flow unchanged.
- Supplier Return behavior unchanged.

Regression:

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 13 passed (105 assertions)

php artisan test tests/Feature/SaleTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/AuditTrailTest.php tests/Feature/DocumentRegistryTest.php
Tests: 29 passed (191 assertions)
```

Note: no separate `TaxTest` file exists in the current repository; BA-CR-002 tax prorating coverage is exercised through `ReturnOrderTest` via `TaxEngine`.

## BA-CR-001 Customer Return Eligibility & Same-Day Policy

Implemented:

- Customer Return eligibility validation for paid, valid, non-void sale invoice.
- Same-day policy with configurable return window through System Setting.
- Structured checklist fields for invoice, receipt, packaging, seal, box, and accessories/components.
- Customer Return reason code is required from active Master Return Reason.
- Customer Return Eligibility Card added to Return UI.
- Eligibility snapshot and checklist persisted on `return_orders`.
- Audit events added for eligibility checked, checklist completed, eligibility failed, invoice validation failed, and same-day validation failed.

Guardrail:

- Additive only.
- No new CustomerReturnEngine or ExchangeEngine.
- Supplier Return behavior unchanged.

Regression:

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 10 passed (72 assertions)

php artisan test tests/Feature/SaleTest.php tests/Feature/StockTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/AuditTrailTest.php tests/Feature/DocumentRegistryTest.php
Tests: 38 passed (242 assertions)

php artisan test tests/Feature/SystemSettingTest.php
Tests: 6 passed (38 assertions)
```

## Post Baseline Enhancement Phase 1

Implemented:

- BUG-001 Credit Note Supplier table server-side DataTables search/order/summary fix.
- UX-001 Return modal grouped into Supplier Return and Customer Return sections with type-aware disabling.
- DMS-001 Document Template Management for uploaded official Excel templates, active/default versioning, mapping metadata, history, Excel download, PDF metadata preview, and print-preview Excel download from the active managed template.
- EXP-001 Universal Export list/detail targets through existing `ImportExportService` and `ReportService`.
- Report Registry metadata updates for export governance.

Guardrail:

- Additive only.
- No business rule change.
- No transaction mutation.
- No new DocumentEngine, TemplateEngine, ExportEngine, PDFEngine, ExcelEngine, or PrintEngine.

Regression:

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

## Supplier Account Statement

Implemented:

- Read-only Supplier Account Statement under reporting navigation.
- Supplier profile, outstanding debt, available credit note, net payable, outstanding invoice count.
- Purchase, supplier return, and credit note summaries.
- Credit note ledger table sourced from existing `CreditNoteLedger`.
- Supplier debt aging and supplier activity timeline.
- Permission-aware quick actions to Purchase, Supplier Return, Credit Note, and Supplier Debt.
- Preview, print, PDF export, and Excel-compatible CSV export governed through `ReportService`.
- Regression coverage in `SupplierAccountStatementTest`.

Guardrail:

- No migration.
- No business rule change.
- No transaction mutation.
- No new engine.

## Phase 1 MVP

Implemented:

- Laravel 12 application foundation.
- Authentication and password reset.
- Forced password change.
- Session timeout.
- Login history.
- Role and permission.
- Branch management.
- User management.
- Doctor management.
- Pharmacist management.
- Supplier management.
- Medicine/product master.
- Medicine support master.
- Stock management.
- Purchase.
- Sales/POS foundation.
- Cash session.
- Shift.
- Patient.
- Prescription.
- Basic reports.
- DataTables server-side.
- AJAX CRUD pattern.
- SweetAlert2 and Toastr feedback.

## Bug Fix Phase 1

Fixed:

- JavaScript `$ is not a function`.
- Auth/user/branch/doctor modules failing on add/edit.
- jQuery fallback and module initialization issues.
- CRUD submit errors caused by broken JS initialization.

## Phase 2

Implemented:

- Membership level.
- Patient membership.
- Membership history.
- Loyalty point transaction.
- Earn point from sale.
- Reverse point from voided sale.
- Expire due points.
- Promotions.
- Discount percent/amount.
- Buy X get Y support.
- Warehouse.
- Warehouse mapping.
- Warehouse transfer.
- Supplier debt.
- Supplier debt payment.
- Patient receivable.
- Patient receivable payment.
- REST API v1 foundation.
- API token authentication.
- API resources and response helper.

## Phase 3

Implemented:

- Patient queue.
- Queue call, recall, serve, skip, finish.
- Medical examination.
- Clinical subjective/objective/assessment/plan fields.
- Medical examination completion.
- Generate prescription from examination.
- Medical record summary.
- Medical record timeline.
- Medical record attachment.
- Medical record audit.
- Prescription integration with sale draft.

## Phase 3.3 Business Adjustment

Implemented:

- Business adjustment foundation for Master Produk, supplier, purchasing, pricing, inventory, POS, approval, and policy.
- Additional product fields: classification, photo, description, maximum stock, batch/expiry policy, and prescription requirement.
- Additional supplier fields: PKP flag, lead time, favorite supplier, and priority score.
- Customer type master and POS customer type selection.
- Product multi-price foundation through `product_prices`.
- Product-supplier relation and supplier comparison data through `product_suppliers`.
- Purchase price history through `product_price_histories`.
- `PricingEngine` for recommended price, automatic price update, rounding, customer type price, and supplier stats.
- `PolicyEngine` for System Setting based business policy.
- `InventoryEngine` for stock availability, reserved stock, expiry policy, and stock-minus handling.
- `ApprovalEngine` foundation with default approval matrices.
- Customer Type CRUD under Pengaturan using `settings.*` permission.
- Purchase item supplier comparison and price history endpoints/UI.
- Stock-minus policy enforcement with `STOCK-MINUS` batch recording.
- Prescription policy enforcement for restricted products.
- Sales report customer type filter, export column, and operational counters.
- Stock reservation foundation.
- Business adjustment seeder.
- Regression tests `BusinessAdjustmentTest` and `CustomerTypeTest`.

## Phase 3.3 Final Business Audit

Implemented:

- Stock opname now records physical count differences without directly changing stock.
- Stock opname differences create approval requests and only affect stock after approval.
- Stock adjustment now supports approval flow for non-approver users.
- POS sale approval requests added for stock-minus and restricted prescription products.
- Prescription and non-prescription sale transactions are explicitly separated by `transaction_type`.
- Sale return now supports mandatory exchange invoice reference with branch, patient, and paid-status validation.
- Purchase tax calculation now respects supplier PKP status and include/exclude/none tax policy.
- Product classification is centralized in `config/pharmacy.php`.
- NAKES default discount is configurable through System Setting.
- Supplier bonus item database structure prepared through purchase order item fields.
- Final business audit document added: `AI_DOCUMENTATION/FINAL_BUSINESS_REQUIREMENT_AUDIT_2026_07_02.md`.

Verified:

- Full backend suite passed: 235 tests, 1257 assertions.
- Frontend production build passed.

## UI/UX Refinement

Implemented:

- Emerald/blue/slate brand identity.
- Premium sidebar visual.
- Active sidebar indicator.
- Colored dashboard stat cards.
- Consistent buttons.
- Badge color system.
- Table accent and hover states.
- Modal and card refinements.
- Responsive improvements.
- Dashboard visual polish.

## Phase 3.5 Product Refinement

Implemented:

- Master Obat evolved into Master Produk.
- Product type support.
- Brand and sub-category.
- Internal barcode and manufacturer barcode.
- Multi unit conversion.
- Base unit, purchase unit, selling unit.
- Allow fraction sale.
- Product unit conversion service.
- Conversion data on purchase/sale/return/transfer/movement.
- FEFO alignment.

## Numeric Formatting

Implemented:

- AutoNumeric for nominal inputs.
- Thousand separator realtime.
- Indonesian numeric format with dot separator.
- Submit converts formatted number to raw numeric.
- Edit forms reformat database values.
- Formatter helper standard:
  - `currency()`
  - `number()`
  - `date_id()`
  - `datetime_id()`
  - `time_id()`
  - `percentage()`

## Phase 1 Revision 1 Foundation Enhancement

Implemented:

- Enterprise Document Numbering Engine.
- `DocumentNumberService`.
- `CodeGeneratorService`.
- `document_number_settings`.
- `document_number_sequences`.
- Auto code for master data.
- Manual code support.
- Auto barcode product.
- Concurrency-safe running number.
- System setting ready for prefix/reset changes.
- Product foundation future-ready for non-medicine products.

## POS UI/UX Refinement

Implemented:

- POS-focused layout.
- Cart refinement.
- Quick product search.
- Barcode search support.
- Multi unit sale.
- Split payment UI support.
- Cashier dashboard direction.
- Receipt/print integration.
- Better loading and transaction feedback.

## Receipt Engine

Implemented:

- `ReceiptService`.
- `PrintController`.
- Single receipt template.
- Print preview page.
- Browser print.
- PDF generation via Dompdf.
- Thermal template 58mm and 80mm.
- A4 template.
- Network print socket flow.
- Printer status.
- Print activity.
- Reprint.
- Multi copy.
- QR Code.

## Receipt Revisions

Revision 2:

- Added loading state during print.
- Added toast notification.
- Added printer status indicator.
- Added network print status feedback.
- Added print history through audit logs.
- Added reprint dialog with copy/printer/template.
- Disabled print button during processing.

Revision 3:

- Fixed short receipt splitting into extra pages.
- Added dynamic thermal page height.
- Improved `@page` CSS.
- Removed print layout fixed height risks.
- Ensured browser print only prints receipt area.

Revision 4:

- Fixed right-side clipping in PDF and browser print.
- Content width now subtracts margin from paper width.
- Long text wraps safely.
- Numeric column remains right aligned.
- Barcode invoice removed from receipt display.
- QR-only footer.
- QR PNG data URI added for Dompdf.
- PDF memory guard added.
- Stress test added for 105 sale items.

## Documentation Recap

Added:

- `AI_DOCUMENTATION/README.md`
- `AI_DOCUMENTATION/SYSTEM_OVERVIEW.md`
- `AI_DOCUMENTATION/MASTER_RULES.md`
- `AI_DOCUMENTATION/PROJECT_STATUS.md`
- `AI_DOCUMENTATION/DATABASE.md`
- `AI_DOCUMENTATION/SYSTEM_ARCHITECTURE.md`
- `AI_DOCUMENTATION/BUSINESS_FLOW.md`
- `AI_DOCUMENTATION/PHASE_1_ENTERPRISE_IMPLEMENTATION.md`
- `AI_DOCUMENTATION/PHASE_2_ENTERPRISE_IMPLEMENTATION.md`
- `AI_DOCUMENTATION/PHASE_3_ENTERPRISE_IMPLEMENTATION.md`
- `AI_DOCUMENTATION/UI_UX_GUIDELINE.md`
- `AI_DOCUMENTATION/POS_GUIDELINE.md`
- `AI_DOCUMENTATION/RECEIPT_ENGINE.md`
- `AI_DOCUMENTATION/SECURITY.md`
- `AI_DOCUMENTATION/CHANGELOG.md`

## Phase 3.9 Production Readiness

Implemented:

- Global security header middleware.
- Configurable security header and HSTS settings.
- Public liveness endpoint `/health`.
- Public readiness endpoint `/health/ready` for database, cache, and storage checks.
- Login route throttle for brute-force protection.
- Verified database backup creation with SHA-256 checksum note.
- Non-destructive production indexes for sales, purchases, stock, movements, audit logs, login histories, and database backups.
- Artisan command `system:backup-create`.
- Artisan command `system:backup-prune`.
- Scheduler entries for automatic backup and backup pruning.
- Structured log channels for audit, API, printing, security, and transactions.
- Production-first `.env.example`.
- Production readiness documentation.
- Regression test `ProductionReadinessTest`.
