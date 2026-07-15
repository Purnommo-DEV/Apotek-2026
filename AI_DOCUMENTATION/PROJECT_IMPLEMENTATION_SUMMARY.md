# Project Implementation Summary

## Validation 2026-07-14 - ERP-CON-001

- Validation-only concurrency certification; no implementation change.
- 150 parallel attempts on disposable MySQL; Critical 0, High 11, Medium 1.
- 9 unhandled exceptions, duplicate financial/stock side effects, lost PR update,
  and Supplier Return over-allocation were reproduced.
- Negative stock/outstanding, orphan, duplicate official number, and movement
  arithmetic mismatch remain zero.
- Focused serial regression: 106 tests / 1050 assertions / PASS.
- Final status: **FAIL / GO-LIVE HOLD** pending remediation and recertification.

## Validation 2026-07-14 - ERP-CERT-001

- Validation-only certification; no implementation change.
- Full regression 395 / 3019 PASS and 406 read-only integrity checks PASS.
- Business, financial, inventory, dashboard, reporting, export, and performance AAD
  remain stable.
- High systemic branch authorization defect reproduced on API and non-procurement
  branch-owned modules, including cross-branch Sale/Stock/Financial impact.
- Medium API authentication lifecycle gap remains open.
- Final status: GO-LIVE HOLD and feature freeze continues for blocker remediation.

## Update 2026-07-14 - ERP-PATCH-002 Enterprise ERP Business Quality Closure

Implemented:

- Enforced active medicine/supplier invariants across PR, PO, POS, preview, API
  catalog, and direct service boundaries while preserving historical reads.
- Rejected non-good and expired-at-receipt items before Goods Receipt or inventory
  mutation, and aligned operational stock queries across dashboard/report surfaces.
- Enforced locked Return Order subtotal as the Credit Note source ceiling.
- Added explicit synchronous PDF limit of 2,000 data rows and retained complete XLSX
  export for large datasets without silent truncation.

Guardrail:

- Existing workflows, approval, audit, financial posting, API schema, service
  signatures, and engines remain compatible.
- No database structure, migration, data migration, or new engine.

Verification:

    ERP-PATCH-002: 6 passed (84 assertions)
    Affected focused regression: 95 passed, 0 failure
    Full regression: 395 passed (3019 assertions), 0 failure
    MySQL integrity: 35 checks, 0 anomaly
    Migration: 67 ran, 0 pending
    Build, Blade, Composer: PASS
    Status: PASS / CLOSED / READY FOR ERP-CERT-001

## Update 2026-07-13 - ERP-PATCH-001 Final Certification Blocker Resolution

Implemented:

- Added `purchasing` as a protected system role using the existing Role and Permission
  models, pivots, middleware, Gate, Policy, branch scope, and seeder flow.
- Synchronized 27 existing permissions for procurement operations and supporting
  readonly master access.
- Preserved approval segregation for PR, Supplier Invoice, and Return, and denied all
  payment, financial, access-governance, setting, and audit-management permissions.
- Finalized Rack, Tax, and Payment Method as Accepted Existing Design.

Guardrail:

- Additive role only; existing role matrices are unchanged.
- No business rule, workflow, approval matrix, financial, inventory, API, route,
  service, policy, database, migration, or engine change.

Verification:

    RolePermissionTest: 13 passed (75 assertions)
    Master and role regression: 45 passed (270 assertions)
    Full regression: 389 passed (2935 assertions)
    Master integrity: 24 checks, 0 anomaly
    Chromium: 12 desktop/mobile combinations PASS, clean logs
    Status: PASS / CLOSED / READY FOR ERP-CERT-001

## Update 2026-07-13 - POS-PATCH-001E Enterprise POS Mode Final Edition

Implemented:

- POS shell dengan collapsed icon sidebar, compact header, sticky toolbar, Product 60 / Cart 40, horizontal Summary, fixed action bar, collapsed History drawer, dan Operational Information read-only.
- Adaptive Product Cards dan compact Cart controls tanpa page horizontal overflow.
- Dedicated v1.3.25 rollback snapshot.

Guardrail:

- Presentation layer only; Sale JavaScript, backend, database, data contract, dan seluruh business behavior tetap unchanged.
- Tidak dibuat server-side draft, daily aggregate, near-expiry rule, atau engine baru.

Verification:

    42 passed (318 assertions)
    Focused SaleTest: 14 passed (92 assertions)
    Four desktop responsive browser viewports: PASS
    Product add, sidebar, and History interactions: PASS
    Quality gates: PASS
    Baseline: v1.3.26 / Enterprise POS Mode Final Edition

## Update 2026-07-12 - POS-PATCH-001D Next Generation Pharmacy POS Workspace V2

Implemented:

- Seven-area cashier workspace, eight-entry toolbar, modern product cards, dominant Cart, separated Summary/Payment, compact History, and read-only Operational Information.
- POS-only first-surface cleanup, no-horizontal-overflow controls, 1199px stacking, and mobile transaction cards.
- Dedicated v1.3.24 rollback snapshot.

Guardrail:

- Presentation layer only; Sale JavaScript, backend, data contracts, and business behavior remain unchanged.
- Unsupported daily aggregates and date/event controls were not fabricated.

Verification:

    42 passed (312 assertions)
    Focused SaleTest: 14 passed (86 assertions)
    Six responsive browser viewports: PASS
    Quality gates: PASS
    Baseline: v1.3.25 / UI Generation 2.0

## Update 2026-07-12 - POS-PATCH-001C Final Enterprise Workspace

Implemented:

- Native-anchor command bar, Product 30 / Cart 70, and Payment 25 / Summary 25 / History 50 final workspace.
- Equal lower-panel heights, responsive stacking, and dedicated rollback snapshot.

Guardrail:

- Presentation layer only; Sale JavaScript and backend behavior remain unchanged.

Verification:

    42 passed (304 assertions)
    Quality gates: PASS
    Baseline: v1.3.24

## Update 2026-07-12 - POS-PATCH-001B Balanced Enterprise Workspace

Implemented:

- Balanced 4:8 Product/Cart and Payment/History grid with equal stable panel heights.
- Responsive stacking and dedicated rollback snapshot.

Guardrail:

- Layout only; Sale JavaScript and backend behavior remain unchanged.

Verification:

    42 passed (303 assertions)
    Quality gates: PASS
    Baseline: v1.3.23

## Update 2026-07-12 - POS-PATCH-001A Opsi F Layout Override

Implemented:

- Two-column Product/Cart workspace, full-width Checkout band, and collapsed bottom Transaction History panel.
- Dedicated rollback snapshot before the layout override.

Guardrail:

- Layout only; Sale JavaScript and backend behavior remain unchanged.

Verification:

    42 passed (302 assertions)
    Quality gates: PASS
    Baseline: v1.3.22

## Update 2026-07-12 - POS-PATCH-001 Enterprise Point of Sale Workspace Redesign

Implemented:

- Cashier-first POS workspace, operational header, dominant Grand Total, primary BAYAR action, improved empty state, and responsive grid.
- Rollback snapshot for POS Blade, JavaScript, and CSS.

Guardrail:

- Presentation layer only. Sale JavaScript remains byte-for-byte identical; backend and business implementation are unchanged.

Verification:

    42 passed (300 assertions)
    Focused SaleTest: 14 passed (74 assertions)
    Baseline: v1.3.21

## Update 2026-07-12 - UX-PATCH-003 Guided UX, Smart Notification & Final Bug Hunting

Implemented:

- Global form/relation guidance, page information, smart terminology, status descriptions, and localized transaction labels.
- Read-only operational notifications and Cash reminders using existing permissions, routes, and models.
- Permission-aware dashboard summary for today's operations and Outstanding Receive.

Guardrail:

- No business rule, workflow, service, engine, API, route, database, or migration change.

Verification:

    121 passed (936 assertions)
    Quality gates: PASS
    Baseline: v1.3.20

## Update 2026-07-12 - PR-PATCH-001 Enterprise Hardening & Go-Live Preparation

Implemented:

- Global DataTable empty/loading/error experience, AJAX progress, disabled/loading submit buttons, and duplicate mutation protection.
- Indonesian validation messages, consistent toast/confirmation behavior, modal keyboard focus, friendly error pages, and notification center.
- RBAC, audit, document, performance, and go-live environment review with explicit deployment actions.

Guardrail:

- Existing business rules, workflow, database, API, service, engine, policy, and transaction architecture are unchanged.

Verification:

    132 passed (1112 assertions)
    Application hardening: PASS
    Final UAT readiness: YES

## Update 2026-07-12 - UX-PATCH-002 Enterprise UI Modernization & Operational Bug Fix

Implemented:

- Modern Master Product grouping, Purchase Detail operational sections, POS history access, Credit Note KPI type formatting, registration synchronization, and auto-populated Credit Note Reference.
- Localized nominal submission reuses `App.numeric` raw values and preserves `200000` correctly.

Guardrail:

- No migration, database, API, business rule, workflow, engine, controller, or service architecture change.

Verification:

    MedicineTest, PurchaseTest, SaleTest, CreditNoteTest,
    ReturnOrderTest, ImportExportTest, AnalyticsTest:
    75 passed (638 assertions)

## Update 2026-07-11 - BA-SUP-001 Supplier 360

Implemented:

- Supplier 360 combines supplier master, Purchase, Goods Receive, Supplier Return, Credit Note, Supplier Debt, Payment, report, and analytics data.
- Performance coverage includes total purchase, return rate, lead time, delivery accuracy, top product, return reason, debt, credit, and documents.
- Timeline shows Purchase, Goods Receive, Supplier Return, Credit Note, Supplier Debt, and Payment activity.
- Business Insight and Recommendation are rule-based, explainable, read-only, and suggestion-only.
- Permission-aware quick actions reuse existing workflows.

Guardrail:

- No workflow, business rule, approval, settlement, inventory, financial posting, reporting, BI, migration, summary table, automation, or new engine change.

Verification:

    PurchaseTest, CreditNoteTest, SupplierDebtTest, ReturnOrderTest,
    AnalyticsTest, ReportTest, SupplierAccountStatementTest:
    66 passed (640 assertions)

## Update 2026-07-11 - CN-PATCH-001 Credit Note Registration UX & Auto Population

Implemented:

- Credit Note registration reuses Supplier Return data for supplier, return, purchase, goods receipt, item, quantity, reason, value, outstanding, and status.
- Credit Note value is filled from return value but remains editable.
- Readonly summary card, optional field helper text, number preview, amount warning, balance information, and modern modal grouping are available.
- Number preview is read-only and does not advance the existing document sequence.

Guardrail:

- No business rule, lifecycle, ledger, settlement, supplier debt, financial posting, audit, reporting, API contract, migration, or new engine change.

Verification:

    CreditNoteTest, ReturnOrderTest, SupplierDebtTest, ReportTest: 35 passed (338 assertions)
    PHP lint: PASS
    JavaScript parse check: PASS

## 1. Project Overview

| Item | Keterangan |
| --- | --- |
| Nama Project | Sistem Apotek + Klinik Multi Cabang |
| Jenis Aplikasi | Enterprise Pharmacy, Clinic, POS, Inventory, Finance, and Reporting System |
| Framework | Laravel |
| Tujuan Sistem | Mengelola operasional apotek dan klinik multi cabang dari master data, penjualan, pembelian, persediaan, pelayanan klinik, keuangan, approval, reporting, audit, hingga receipt printing. |
| Status Pengembangan | Implementasi enterprise internal sudah tersedia dan lulus regresi terakhir. |
| Last Update | 2026-07-11 |
| Sumber Audit | Source code aplikasi: migration, model, controller, service, request validation, policy, middleware, route, Blade, JavaScript module, seeder, config, test, dan dokumentasi internal. |

Dokumen ini adalah ringkasan implementasi aktual. Isi dokumen tidak menyatakan roadmap sebagai fitur selesai. Fitur yang belum penuh diberi status parsial atau dicatat sebagai future improvement.

## Update 2026-07-11 - UX-PATCH-001 Enterprise User Experience

Implemented:

- Existing application shell now provides page description, purpose, guided steps, tips, notes, quick links, Help Panel, and route-aware onboarding.
- Shared presentation styles provide consistent spacing, focus, tooltip, helper, relation-note, disabled-state, and responsive behavior.
- Friendly Indonesian validation/server feedback is applied at the shared JavaScript presentation boundary.
- Sales uses the existing active cash session data and displays a reminder-only empty-cash state pointing to Kas and Shift.
- Credit Note Supplier exposes a visible filtered summary bar synchronized with the existing DataTable footer and adds relation/ledger/helper context.

Guardrail:

- Presentation layer only.
- No business rule, workflow, approval, governance, settlement, inventory, financial, audit, reporting, BI, API, database, migration, or engine change.

Verification:

```text
Required regression: 59 passed (480 assertions)
Build and view cache: PASS
JavaScript parse check: PASS
Browser desktop/mobile verification: PASS
```

## Update 2026-07-11 - BA-CR-008 Customer Return Dashboard & Business Intelligence

Implemented:

- Customer Return Executive Dashboard tersedia di existing Analytics page.
- Executive summary menampilkan Total Customer Return, Total Exchange, Total Return Value, Total Exchange Value, Net Sales Impact, Return Rate, Completed Return, Pending Return, dan Rejected Return.
- Trend Customer Return, Exchange, dan Return Value tersedia dengan grouping daily, weekly, monthly, dan yearly.
- Top Product, Top Master Return Reason, Top Cashier, dan Top Branch completion rate tersedia.
- Operational KPI menggunakan ulang Customer Return Aging KPI existing.
- Executive Insight dan Recommendation bersifat rule-based, explainable, read-only, dengan evidence dan confidence.
- Heatmap tersedia berdasarkan day, hour, dan branch.
- Comparison bulan berjalan versus bulan sebelumnya tersedia untuk return count, return value, completion rate, dan approval SLA.
- Filter tersedia untuk period, branch, cashier, pharmacist, product, reason, dan status.
- Existing ImportExportService memuat data Customer Return pada target dashboard dan business-intelligence.
- Existing ReportRegistry mencatat `analytics.customer-returns.dashboard` dan `analytics.customer-returns.insights`.
- Existing AuditTrailService mencatat preview dashboard, generate insight, dan export.

Guardrail:

- Read only.
- No automation.
- No prediction.
- No AI/ML.
- No transaction, workflow, lifecycle, approval, inspection, settlement, inventory, financial, document, atau Enterprise Core change.
- No DashboardEngine, BusinessIntelligenceEngine, RecommendationEngine, AnalyticsEngine, summary table, permanent cache, atau migration baru.
- Existing `AnalyticsService`, `ReportService`, `ReturnOrderService`, `AuditTrailService`, `ReportRegistry`, dan `ImportExportService` digunakan ulang.

## Update 2026-07-11 - BA-CR-PATCH-001 Customer Return Operational KPI Aging

Implemented:

- Customer Return Aging Summary ditambahkan ke existing report page.
- Waiting Approval, Waiting Inspection, Waiting Inventory Posting, Waiting Completion, Completed Hari Ini, dan Completed Minggu Ini dihitung dari status/timestamp existing.
- Operational KPI menghitung Average Approval Time, Average Inspection Time, Average Inventory Posting Time, dan Average Completion Time.
- Summary card menampilkan Waiting Approval, Waiting Inspection, Waiting Completion, dan Average Resolution Time.
- SLA sederhana tersedia dengan bucket `< 1 Hari`, `1-3 Hari`, dan `> 3 Hari`.
- Breakdown tersedia berdasarkan Status, Cabang, Kasir, dan Apoteker.
- Filter Apoteker ditambahkan pada Customer Return reporting.
- Customer Return Excel/PDF export memuat Aging Summary, Aging KPI, SLA, dan breakdown.
- Report Registry menambahkan `reports.customer-returns.aging`.
- Audit Trail existing mencatat generated, previewed, dan exported.

Guardrail:

- Read only.
- No business rule change.
- No workflow change.
- No lifecycle change.
- No approval change.
- No inspection change.
- No settlement change.
- No inventory change.
- No financial change.
- No document change.
- No engine, scheduler, summary table, permanent cache, atau migration baru.
- Existing `ReportService`, `ReturnOrderService`, `AuditTrailService`, `ReportRegistry`, dan `ImportExportService` digunakan ulang.

## Update 2026-07-10 - BA-CR-006 Customer Return Governance & Lifecycle Validation

Implemented:

- Customer Return lifecycle governance ditambahkan melalui existing `ReturnOrderService`.
- Transisi lifecycle resmi divalidasi dari Draft sampai Completed.
- Completed, Rejected, dan Cancelled diperlakukan sebagai terminal state.
- Inspection tidak bisa dimulai sebelum approval selesai.
- Inventory posting tidak bisa dijalankan sebelum inspection siap diselesaikan.
- Duplicate inventory posting diblokir dan diaudit.
- Status Completed hanya diberikan setelah settlement, approval, inspection, inventory posting, dan final inspection DMS document terpenuhi.
- Official Customer Return Note dan Exchange Settlement Note diblokir sampai lifecycle Completed dan tanpa governance warning.
- Return UI menampilkan governance badge, warning list, dan warning timeline.
- Quick action dokumen resmi Customer Return hanya tampil ketika governance mengizinkan.
- Audit trail mencatat invalid transition, duplicate posting, invalid inspection, invalid approval, dan governance validation failed.

Guardrail:

- No `GovernanceEngine`.
- No `ValidationEngine`.
- No `WorkflowEngine`.
- No `StateMachine`.
- No `RuleEngine`.
- Existing `ReturnOrderService`, `ReturnOrderPolicy`, `PolicyEngine`, `ApprovalEngine`, `AuditTrailService`, `DocumentRegistryService`, `ReceiptService`, dan `PrintController` digunakan ulang.
- Supplier Return, Credit Note, Supplier Account Statement, BA-PATCH-000, BA-CR-001 sampai BA-CR-005, dan BA-CR-007 tetap kompatibel.

## Update 2026-07-10 - BA-CR-007 Customer Return Reporting & Net Sales Impact

Implemented:

- Customer Return reporting layer tersedia di halaman report existing.
- Tab laporan tersedia untuk Summary, Detail, Exchange, Net Sales, Kasir, Produk, Reason, dan Status.
- Summary card menampilkan total customer return, total exchange, net sales impact, return percentage, completed return, dan pending return.
- Detail report menampilkan return number, date, customer, cashier, pharmacist, status, settlement, inspection, dan document status.
- Exchange report menampilkan old goods, new goods, return total, exchange total, difference, dan settlement status.
- Net Sales Impact menggunakan aturan `Net Sales = Sales - Customer Return`.
- Nilai net sales memakai existing financial record classification bila tersedia dan tidak membuat financial calculation engine baru.
- Report Kasir, Produk, Master Return Reason, dan Status Lifecycle tersedia dari existing report page.
- Filter report tersedia untuk period, branch, cashier, customer, product, status, dan return reason.
- Customer Return report export tersedia dalam CSV, Excel, dan PDF melalui permission export report existing.
- Existing `ReportRegistry` mencatat generation untuk Customer Return detail dan tab reporting.
- Existing `AuditTrailService` mencatat report generated, previewed, dan exported.

Guardrail:

- No `ReportEngine`.
- No `AnalyticsEngine`.
- No `ExportEngine`.
- No `DashboardEngine`.
- No new database table.
- Existing `ReportService`, `ReportRegistry`, `AuditTrailService`, `ImportExportService`, `ReportController`, DataTables, Blade report page, dan export governance digunakan ulang.
- Supplier Return, Credit Note, Supplier Account Statement, BA-PATCH-000, dan BA-CR-001 sampai BA-CR-006 tetap kompatibel.

## Update 2026-07-10 - BA-CR-005 Customer Return Document & Signature Management

Implemented:

- Official Customer Return Note melalui `ReceiptService::CUSTOMER_RETURN_NOTE`.
- Official Exchange Settlement Note melalui `ReceiptService::EXCHANGE_SETTLEMENT_NOTE`.
- Nomor dokumen resmi CRN/ESN dibuat melalui existing `DocumentNumberService`.
- Nomor dokumen disimpan stabil di `return_orders.customer_return_note_number` dan `return_orders.exchange_settlement_note_number`.
- Dokumen Customer Return menampilkan nomor dokumen, tanggal, return number, sales invoice, customer, kasir, apoteker, item retur, item exchange, settlement, approval, inspection, dan signature block.
- Signature menggunakan existing `document_signatures`; Customer, Apoteker, dan Owner conditional ditampilkan sesuai proses yang terjadi.
- Existing `PrintController` mendukung preview, print activity, PDF, Excel governance, dan reprint untuk dokumen baru.
- Existing `DocumentRegistryService` mendaftarkan dokumen, storage path PDF, versioning immutable, metadata template, dan print history.
- Audit trail mencatat Customer Return Document Generated, Previewed, Printed, Exported PDF, dan Reprinted.
- Return UI menyediakan quick action Customer Return Note dan Exchange Settlement Note.

Guardrail:

- No `DocumentEngine`.
- No `PDFEngine`.
- No `PrintEngine`.
- No `SignatureEngine`.
- No `ReceiptEngine` baru.
- No `TemplateEngine`.
- Existing `ReceiptService`, `PrintController`, `DocumentRegistryService`, `DocumentTemplateService`, `DocumentNumberService`, `DocumentSignature`, dan `AuditTrailService` digunakan ulang.
- Supplier Return, Credit Note, Supplier Account Statement, BA-PATCH-000, dan BA-CR-001 sampai BA-CR-004 tetap kompatibel.

## Update 2026-07-10 - BA-CR-004 Customer Return Inspection & Stock Disposition

Implemented:

- Customer Return approved tidak lagi langsung menaikkan stok.
- Customer Return approved masuk Waiting Inspection melalui `inspection_status`.
- Inspection dapat dimulai dan diselesaikan dari existing Return module.
- Inspection dilakukan per item dengan result `LAYAK_JUAL`, `KARANTINA`, atau `MUSNAH`.
- `LAYAK_JUAL` melakukan stock posting melalui existing `InventoryEngine`.
- `KARANTINA` melakukan stock posting ke warehouse/lokasi existing yang dipilih.
- `MUSNAH` mencatat disposition tanpa penghapusan stok langsung.
- Customer Return menjadi Completed setelah inspection dan inventory posting selesai.
- Inspection snapshot, disposition summary, notes, attachments, inspector, dan inventory posting metadata disimpan.
- Existing `DocumentRegistryService` mendaftarkan metadata dokumen inspection.
- Return UI menampilkan Inspection Card, disposition summary, item result, disposition, dan note.
- Audit trail mencatat inspection started, inspection updated, inspection completed, item returned to stock, item quarantined, dan item destroyed.

Guardrail:

- No `InspectionEngine`.
- No `StockDispositionEngine`.
- No new `InventoryEngine`.
- No new `WarehouseEngine`.
- No `QualityControlEngine`.
- Existing `ReturnOrderService`, `InventoryEngine`, `AuditTrailService`, `PolicyEngine`, dan `DocumentRegistryService` digunakan ulang.
- Supplier Return business rule tetap tidak berubah.

## Update 2026-07-10 - BA-CR-003 Customer Return Approval Workflow

Implemented:

- Customer Return dibuat sebagai Draft dan harus disubmit sebelum approval.
- Submit Customer Return mengubah status ke Submitted lalu Waiting Pharmacist Approval.
- Existing `ApprovalEngine` dan Approval Matrix digunakan ulang untuk approval apoteker dan owner.
- Apoteker dapat approve/reject tahap Waiting Pharmacist Approval.
- Jika approval amount <= owner threshold, approval apoteker langsung final menjadi Approved.
- Jika approval amount > owner threshold, workflow berpindah ke Waiting Owner Approval.
- Owner dapat approve/reject tahap Waiting Owner Approval.
- Creator tidak dapat approve Customer Return miliknya sendiri.
- System Setting baru: `customer_return_requires_pharmacist`, `customer_return_requires_owner`, dan `customer_return_owner_threshold`.
- Return UI menampilkan Approval Timeline, Approval Status Badge, Current Approver, Approval Progress, dan Approval History.
- Return dashboard menampilkan Waiting Pharmacist Approval, Waiting Owner Approval, Approved Today, dan Rejected Today.
- Audit trail mencatat submitted, waiting pharmacist approval, pharmacist approved, waiting owner approval, owner approved, rejected, dan cancelled.

Guardrail:

- No `CustomerReturnApprovalEngine`.
- No `WorkflowEngine`.
- No replacement `ApprovalEngine`.
- No `NotificationEngine`.
- No `RuleEngine`.
- Existing `ReturnOrderService`, `ApprovalEngine`, `ReturnOrderPolicy`, `PolicyEngine`, `AuditTrailService`, dan `SystemSettingService` digunakan ulang.
- Supplier Return business rule tetap tidak berubah.
- Inspection dan stock disposition tetap out of scope BA-CR-003.

## Update 2026-07-10 - BA-CR-002 Exchange Settlement & Difference Handling

Implemented:

- Customer Return tetap exchange-oriented dan wajib memiliki source Sale serta Exchange Sale.
- Exchange Sale divalidasi paid, valid, tidak void/cancel, cabang sama, dan pasien sama ketika source Sale memiliki pasien.
- Return Total, Exchange Total, Difference, Difference Type, Settlement Status, Settlement Date, Notes, dan settlement snapshot disimpan di `return_orders`.
- Difference type: `MORE_EXPENSIVE`, `CHEAPER`, dan `EQUAL`.
- Settlement status: `pending`, `balanced`, `additional_payment_required`, `refund_difference`, `completed`, dan `cancelled`.
- More expensive exchange dicatat sebagai difference payment melalui existing `FinancialRecordingService`.
- Cheaper exchange dicatat sebagai refund difference tanpa auto refund.
- Equal exchange menjadi balanced.
- Return UI menampilkan Exchange Summary Card dan detail settlement.
- Customer Return Note menampilkan returned items, exchange items, difference, dan settlement status.
- Audit trail mencatat exchange created, settlement calculated, difference payment, difference refund recorded, dan settlement completed.

Guardrail:

- No `CustomerReturnEngine`.
- No `ExchangeEngine`.
- No `RefundEngine`.
- No new financial/report/document engine.
- Existing `SaleService`, `FinancialRecordingService`, `TaxEngine`, `AuditTrailService`, `PolicyEngine`, dan receipt/document foundation digunakan ulang.
- Inventory flow dan Supplier Return business rule tetap tidak berubah.

## Update 2026-07-10 - BA-CR-001 Customer Return Eligibility & Same-Day Policy

Implemented:

- Customer Return source invoice eligibility validation in existing `ReturnOrderService`.
- Paid/not voided invoice enforcement for `ReturnOrderType::Sale`.
- Configurable same-day/window policy through System Setting and existing `PolicyEngine`.
- Structured Customer Return checklist: invoice, receipt, packaging, seal, box, accessories/components.
- Master Return Reason enforcement for Customer Return items.
- Customer Return Eligibility Card in existing Return UI.
- Eligibility/checklist snapshot persisted on `return_orders`.
- Audit trail for eligibility checked, checklist completed, eligibility failed, invoice validation failed, and same-day validation failed.

Guardrail:

- No `CustomerReturnEngine`.
- No `ExchangeEngine`.
- No architecture change.
- Supplier Return business rule remains unchanged.

## 2. Project Statistics

| Metrik | Jumlah / Status |
| --- | ---: |
| Total Module Teraudit | 41 |
| Completed Module | 40 |
| In Progress Module | 0 |
| Pending Module | 0 |
| Partial Module | 1 |
| Total Route | 375 |
| Total Migration | 64 |
| Total Model | 85 |
| Total Controller | 61 |
| Total Service | 54 |
| Total Policy | 38 |
| Total Feature Test File | 51 |
| Total Unit Test File | 2 |
| Total Seeder | 22 |
| Regression Test Terakhir | PASS, BA-CR-008 targeted regression 38 tests / 348 assertions |
| Frontend Build Terakhir | PASS, dengan warning chunk size Vite |
| Production Ready | YES, dengan catatan deployment environment tetap harus dikonfigurasi sesuai server produksi. |

## 3. Implementation Status

| No | Module | Status | Completion | Keterangan |
| ---: | --- | --- | ---: | --- |
| 1 | Authentication & Session Security | Completed | 100% | Login, logout, password reset, force password change, inactive user guard, session timeout, security header. |
| 2 | User Management | Completed | 100% | CRUD user, status, role assignment, branch assignment, password action. |
| 3 | Role & Permission | Completed | 100% | RBAC, permission matrix, middleware permission, role policy. |
| 4 | Branch Management | Completed | 100% | Master cabang, status cabang, operating hour. |
| 5 | System Setting & Backup | Completed | 100% | Pengaturan sistem, format, policy default, backup dan restore. |
| 6 | Dashboard | Completed | 100% | Dashboard operasional dengan statistik, widget, dan monitoring Customer Return. |
| 7 | Analytics | Completed | 100% | Ringkasan analitik, chart, data performa, Customer Return executive dashboard, dan insight operasional. |
| 8 | Audit Trail & Login History | Completed | 100% | Audit activity dan riwayat login. |
| 9 | Master Product / Medicine | Completed | 100% | Produk/obat, harga, pajak, margin mode, multi satuan, stok awal, barcode. |
| 10 | Product Supporting Master | Completed | 100% | Kategori, group, manufacturer, dosage form, satuan, konversi satuan. |
| 11 | Pricing Engine | Completed | 100% | Simulasi backend, rekomendasi harga, rounding, price history, customer type price. |
| 12 | Cost Reference Engine | Completed | 100% | Sumber harga modal dari purchase, opening stock, dan manual. |
| 13 | Tax & Policy Engine | Completed | 100% | Policy pajak pembelian/penjualan, inclusive/exclusive, snapshot pajak. |
| 14 | Supplier Management | Completed | 100% | Master supplier, PKP/non-PKP, limit hutang, relasi produk. |
| 15 | Purchase Management | Completed | 100% | PO, penerimaan, item bonus, payment, tax preview, supplier comparison. |
| 16 | Opening Stock | Completed | 100% | Input stok awal, batch, expired, cost reference. |
| 17 | Inventory & Stock Management | Completed | 100% | Stock, movement, adjustment, opname, FEFO support, stock minus policy. |
| 18 | Warehouse Management | Completed | 100% | Gudang, mapping cabang, tipe gudang, status. |
| 19 | Warehouse Transfer | Completed | 100% | Transfer antar gudang/cabang dengan status dan movement. |
| 20 | Sales / POS | Completed | 100% | POS, tax preview, payment, approval, void, receipt integration. |
| 21 | Return Order | Completed | 100% | Retur penjualan/pembelian, approval, stok, dan financial recording. |
| 22 | Promotion | Completed | 100% | Promo, jenis promo, periode aktif. |
| 23 | Customer Type | Completed | 100% | Segmentasi pelanggan dan harga khusus. |
| 24 | Cash Session | Completed | 100% | Kas awal/akhir, open/close shift kas, summary. |
| 25 | Financial Record | Completed | 100% | Pencatatan pemasukan, pengeluaran, piutang, hutang, void reference. |
| 26 | Supplier Debt | Completed | 100% | Hutang supplier, pembayaran, status, financial posting. |
| 27 | Patient Receivable | Completed | 100% | Piutang pasien, pembayaran, status, financial posting. |
| 28 | Patient Management | Completed | 100% | Master pasien, status, membership, kunjungan. |
| 29 | Patient Queue | Completed | 100% | Antrian pasien, status antrian, cabang, dokter. |
| 30 | Doctor Management | Completed | 100% | Master dokter, jadwal, status. |
| 31 | Pharmacist Management | Completed | 100% | Master apoteker, SIP history, dokumen. |
| 32 | Medical Examination | Completed | 100% | Pemeriksaan klinik, status pemeriksaan, tarif, relasi resep/medical record. |
| 33 | Prescription | Completed | 100% | Resep, item resep, integrasi pemeriksaan dan penjualan. |
| 34 | Medical Record | Completed | 100% | Rekam medis, attachment, audit rekam medis. |
| 35 | Shift Management | Completed | 100% | Shift dan shift session. |
| 36 | Attendance | Completed | 100% | Absensi, request attendance, status approval. |
| 37 | Membership & Loyalty | Completed | 100% | Level membership, membership pasien, histori, loyalty point. |
| 38 | Reporting & Import Export | Completed | 100% | Laporan operasional, Customer Return net sales report, Customer Return dashboard/BI export, Supplier Account Statement, universal export list/detail, import master data. |
| 39 | Receipt & Printing Engine | Completed | 100% | Preview, HTML, PDF, active-template Excel download, network print, printer status, reprint, print activity. |
| 40 | REST API v1 | Partial | 70% | Auth API dan endpoint read untuk dokter, obat, pasien, penjualan, stok; belum seluruh modul memiliki write API. |
| 41 | Production Readiness & Health Check | Completed | 95% | Health/readiness endpoint, backup, security middleware, index migration; final server setup tetap bergantung environment. |

### Latest Value-Added Enhancement

Supplier Account Statement telah tersedia sebagai inquiry/report read-only.

- Menggabungkan data existing Supplier Debt, Credit Note, Purchase, Supplier Return, dan Credit Note Ledger.
- Menampilkan header supplier, financial summary, purchase summary, supplier return summary, credit note summary, aging, timeline, quick actions, preview, print, PDF export, dan Excel-compatible CSV export.
- Menggunakan existing service layer: `PurchaseService`, `SupplierDebtService`, `CreditNoteService`, `ReturnOrderService`, `AnalyticsService`, `ReportService`, dan `AuditTrailService`.
- Tidak membuat migration, tidak mengubah business rule, tidak mengubah transaksi, dan tidak membuat engine baru.

### Latest Post Baseline Enhancement

Post Baseline Enhancement Phase 1 telah selesai.

- Credit Note Supplier table sudah diperbaiki pada sisi server-side DataTables untuk search/order relasi, summary footer, dan outstanding balance.
- Return form memiliki grouping Supplier Return dan Customer Return dengan field aktif/nonaktif sesuai tipe return.
- Document Template Management tersedia untuk upload template Excel resmi, versioning, active/default status, mapping metadata, history, Excel download, PDF metadata preview, dan print-preview Excel download dari active managed template.
- Universal Export diperluas untuk modul utama procurement, finance, reporting, document registry, BI, dan dashboard list/detail melalui `ImportExportService` dan `ReportService`.
- Tidak mengubah business rule, transaction lifecycle, financial posting, inventory, pricing, tax, atau membuat engine baru.

## 4. Detail Implementasi Per Modul

### 4.1 Authentication & Session Security

Tujuan modul: menyediakan akses aman untuk pengguna internal.

Fitur tersedia:

- Login, logout, forgot password, reset password.
- Force password change untuk user tertentu.
- Proteksi user nonaktif.
- Session timeout.
- Security headers.
- Login history.
- Middleware API token dan JSON response untuk API.

Business rule:

- User inactive tidak boleh mengakses aplikasi.
- User dengan flag force password change diarahkan ke halaman ganti password.
- Session dapat berakhir otomatis sesuai konfigurasi.

Arsitektur:

- Controller: `AuthenticatedSessionController`, `ForcePasswordChangeController`, `PasswordResetLinkController`, `NewPasswordController`.
- Service: `AuthenticationService`.
- Middleware: `EnsureUserIsActive`, `EnsurePasswordIsChanged`, `SessionTimeout`, `SecurityHeaders`, `AuthenticateApiToken`, `ForceJsonResponse`.
- Database: `users`, `login_histories`, `password_reset_tokens`, `api_tokens`.
- UI: Blade auth pages.

Status: Completed.

### 4.2 User Management

Tujuan modul: mengelola akun pengguna internal.

Fitur tersedia:

- CRUD user.
- Status user aktif/nonaktif.
- Assignment role dan branch.
- Reset/ganti password.
- Policy user.

Business rule:

- Akses user mengikuti role dan permission.
- Cabang user menentukan konteks operasional.

Arsitektur:

- Controller: `UserController`.
- Service: `UserService`.
- Request validation: folder `app/Http/Requests/User`.
- Model: `User`.
- Policy: `UserPolicy`.
- UI: `resources/views/master/users`.
- JS: `public/js/modules/user.js`.

Status: Completed.

### 4.3 Role & Permission

Tujuan modul: menyediakan RBAC untuk seluruh menu dan aksi.

Fitur tersedia:

- CRUD role.
- CRUD permission.
- Permission matrix.
- Middleware permission.
- Policy authorization.

Business rule:

- Akses menu dan aksi harus melewati role/permission.
- Super admin dapat mengelola matrix permission.

Arsitektur:

- Controller: `RoleController`, `PermissionController`.
- Service: `RoleService`, `PermissionService`.
- Middleware: `CheckPermission`.
- Models: `Role`, `Permission`.
- Policies: `RolePolicy`, `PermissionPolicy`.
- Routes: `routes/access.php`.
- UI: `resources/views/access`.

Status: Completed.

### 4.4 Branch Management

Tujuan modul: mengelola multi cabang.

Fitur tersedia:

- CRUD cabang.
- Status cabang.
- Jam operasional cabang.
- Relasi cabang ke user, stok, transaksi, gudang, pasien, dan transaksi klinik.

Business rule:

- Data operasional dapat difilter dan dikontekstualkan berdasarkan cabang.

Arsitektur:

- Controller: `BranchController`.
- Service: `BranchService`.
- Models: `Branch`, `BranchOperatingHour`.
- Policy: `BranchPolicy`.
- Database: `branches`, `branch_operating_hours`.
- UI: `resources/views/master/branches`.
- JS: `public/js/modules/branch.js`.

Status: Completed.

### 4.5 System Setting & Backup

Tujuan modul: mengelola konfigurasi global dan operasional sistem.

Fitur tersedia:

- System setting berdasarkan group definisi.
- Format currency/number.
- Default policy untuk pricing, tax, stock, dan document number.
- Database backup.
- Restore database dari file.
- Retention/prune backup.

Business rule:

- Konfigurasi global dibaca oleh service seperti `PolicyEngine`, `PricingEngine`, `TaxEngine`, `ReceiptService`, dan helper formatting.

Arsitektur:

- Controller: `SystemSettingController`.
- Services: `SystemSettingService`, `DatabaseBackupService`.
- Models: `SystemSetting`, `DatabaseBackup`.
- Policy: `SystemSettingPolicy`.
- Routes: `routes/system.php`.
- UI: `resources/views/system/settings`.
- Config: `config/formatting.php`, `config/pharmacy.php`, `config/production.php`, `config/security.php`.

Status: Completed.

### 4.6 Dashboard

Tujuan modul: memberi ringkasan operasional harian.

Fitur tersedia:

- Ringkasan statistik dashboard.
- Widget pendapatan, pasien, produk, dokter, supplier, dan operasional.
- Integrasi data dari modul transaksi.

Business rule:

- Nilai dashboard mengikuti data transaksi dan helper formatting global.

Arsitektur:

- Controller: `DashboardController`.
- View: dashboard layout aplikasi.
- Data source: service dan model transaksi.

Status: Completed.

### 4.7 Analytics

Tujuan modul: menyediakan analisis performa bisnis.

Fitur tersedia:

- Analytics page.
- Statistik dan chart.
- Filter analitik.
- Data ringkasan operasional.

Business rule:

- Analytics membaca data transaksi aktual dan tidak mengubah transaksi.

Arsitektur:

- Controller: `AnalyticsController`.
- Service: `AnalyticsService`.
- UI: `resources/views/master/analytics`.
- JS: `public/js/modules/analytics.js`.
- Test: `AnalyticsTest`.

Status: Completed.

### 4.8 Audit Trail & Login History

Tujuan modul: menyediakan jejak aktivitas sistem.

Fitur tersedia:

- Audit log aktivitas.
- Login history.
- Filter audit trail.
- Seeder audit trail.

Business rule:

- Aktivitas penting dicatat untuk kebutuhan kontrol dan investigasi.

Arsitektur:

- Controller: `AuditTrailController`.
- Service: `AuditTrailService`.
- Models: `AuditLog`, `LoginHistory`.
- Policy: `AuditLogPolicy`.
- UI: `resources/views/master/audit-trails`.
- JS: `public/js/modules/audit-trail.js`.

Status: Completed.

### 4.9 Master Product / Medicine

Tujuan modul: mengelola produk, obat, harga, stok dasar, dan informasi farmasi.

Fitur tersedia:

- CRUD produk/obat.
- Barcode dan kode produk.
- Product type.
- Harga beli, harga jual, margin, pajak.
- `margin_mode`: `auto` dan `override`.
- Minimum stock, reorder point, expired control.
- Multi satuan dan konversi.
- Product supplier.
- Product price dan price history.
- Simulasi pricing backend.

Business rule:

- Nilai pricing final berasal dari backend `PricingEngine`.
- JavaScript boleh melakukan preview UI, tetapi tidak menjadi sumber perhitungan final.
- Field harga dan angka menggunakan format ribuan di UI dan dikirim sebagai angka murni.
- Edit product harus menampilkan data database, bukan default `0`.

Arsitektur:

- Controller: `MedicineController`.
- Service: `MedicineService`.
- Foundation service: `PricingEngine`, `CostReferenceEngine`, `ProductUnitConversionService`, `TaxEngine`.
- Models: `Medicine`, `MedicineStock`, `ProductPrice`, `ProductPriceHistory`, `ProductSupplier`, `MedicineUnitConversion`.
- Requests: folder `app/Http/Requests/Medicine`.
- Policy: `MedicinePolicy`, `MedicineStockPolicy`.
- UI: `resources/views/master/medicines`.
- JS: `public/js/modules/medicine.js`.
- Database: `medicines`, `medicine_stocks`, `product_prices`, `product_price_histories`, `product_suppliers`, `medicine_unit_conversions`.

Status: Completed.

### 4.10 Product Supporting Master

Tujuan modul: menyediakan master pendukung produk.

Fitur tersedia:

- Category.
- Group.
- Manufacturer.
- Dosage form.
- Medicine unit.
- Unit conversion.

Business rule:

- Data pendukung digunakan oleh master produk, pembelian, stok, dan penjualan.

Arsitektur:

- Controller: `MedicineSupportController`.
- Service: `MedicineSupportService`.
- Models: `MedicineCategory`, `MedicineGroup`, `MedicineManufacturer`, `DosageForm`, `MedicineUnit`, `MedicineUnitConversion`.
- UI: support pages pada master produk.

Status: Completed.

### 4.11 Pricing Engine

Tujuan modul: menjadi single source of truth untuk kalkulasi harga.

Fitur tersedia:

- Rekomendasi harga jual berdasarkan harga modal/cost reference.
- Rounding harga berdasarkan setting.
- Selling price untuk customer type.
- Simulasi pricing melalui endpoint `POST /products/pricing-simulation`.
- Sync harga jual dari cost reference.
- Record purchase price ke price history.
- Supplier comparison.

Business rule:

- Backend `PricingEngine` adalah sumber final kalkulasi.
- JavaScript hanya mengirim input dan merender hasil.
- Margin memiliki state `AUTO` dan `OVERRIDE` melalui field `margin_mode`.
- Harga modal dapat berasal dari purchase history, opening stock, atau manual.

Arsitektur:

- Service: `PricingEngine`.
- Dependency: `PolicyEngine`, `CostReferenceEngine`.
- Controller endpoint: `MedicineController@simulatePricing`.
- Request: `SimulateMedicinePricingRequest`.
- Route: `POST /products/pricing-simulation`.
- Models: `Medicine`, `ProductPrice`, `ProductPriceHistory`, `CustomerType`.
- UI: master product pricing panel.
- JS: `public/js/modules/medicine.js`.
- Documentation: `EDD-001_MASTER_PRODUCT_PRICING_ENGINE.md`.

Status: Completed.

### 4.12 Cost Reference Engine

Tujuan modul: menentukan sumber harga modal yang digunakan pricing.

Fitur tersedia:

- Cost reference dari purchase history.
- Cost reference dari opening stock.
- Cost reference manual.
- Timeline cost reference.
- Quick action berdasarkan sumber data:
  - Purchase History: lihat faktur.
  - Opening Stock: buka opening stock.
  - Manual: lihat riwayat manual.

Business rule:

- Sistem memilih sumber harga modal yang tersedia dan dapat diaudit.
- Pricing menggunakan cost reference yang konsisten.

Arsitektur:

- Service: `CostReferenceEngine`.
- Enum: `CostReferenceSource`.
- Models: `Medicine`, `ProductPriceHistory`, `OpeningStock`.
- Database: field cost reference pada `medicines`.

Status: Completed.

### 4.13 Tax & Policy Engine

Tujuan modul: mengelola aturan pajak dan policy bisnis.

Fitur tersedia:

- Policy engine untuk stock minus, prescription, pricing, purchase tax, sales tax.
- Tax engine untuk purchase line dan sale line.
- Tax inclusive/exclusive.
- Default tax rate, purchase tax percent, sales tax percent.
- Tax override policy.
- Tax snapshot dan prorate snapshot.
- Tax class.

Business rule:

- Pajak dihitung oleh `TaxEngine`, bukan manual di UI.
- Setting pajak dibaca dari `PolicyEngine`.
- Snapshot pajak disimpan agar transaksi historis tidak berubah ketika setting berubah.

Arsitektur:

- Services: `TaxEngine`, `PolicyEngine`.
- Enum: `TaxClass`.
- Models: `Medicine`, `Supplier`, `Sale`, `PurchaseOrder`, `FinancialRecord`.
- Migration: refactor tax policy engine columns dan expand tax snapshot precision.
- UI: panel pajak pada pembelian dan penjualan.
- Tests: tax-related assertions pada purchase/sale/business adjustment tests.

Status: Completed.

### 4.14 Supplier Management

Tujuan modul: mengelola supplier dan relasi bisnis pembelian.

Fitur tersedia:

- CRUD supplier.
- Status supplier.
- Informasi PKP/non-PKP.
- Limit hutang.
- Supplier product relation.
- Supplier debt relation.

Business rule:

- Supplier PKP/non-PKP memengaruhi policy pajak pembelian.
- Limit hutang digunakan pada kontrol hutang supplier.

Arsitektur:

- Controller: `SupplierController`.
- Service: `SupplierService`.
- Model: `Supplier`.
- Policy: `SupplierPolicy`.
- Database: `suppliers`, `product_suppliers`, `supplier_debts`.
- UI: `resources/views/master/suppliers`.
- JS: `public/js/modules/supplier.js`.

Status: Completed.

### 4.15 Purchase Management

Tujuan modul: mengelola pembelian dan penerimaan barang.

Fitur tersedia:

- Purchase order.
- Purchase item.
- Receive purchase.
- Item bonus supplier.
- Payment fields.
- Tax preview.
- Supplier comparison.
- Price history.
- Integrasi stock movement.
- Integrasi financial recording.

Business rule:

- Penerimaan pembelian menambah stok melalui inventory engine.
- Harga pembelian direkam ke price history.
- Pajak pembelian dihitung oleh `TaxEngine`.
- Financial record dibuat saat transaksi relevan diterima/dibayar.

Arsitektur:

- Controller: `PurchaseController`.
- Service: `PurchaseService`.
- Foundation services: `InventoryEngine`, `PricingEngine`, `TaxEngine`, `FinancialRecordingService`.
- Models: `PurchaseOrder`, `PurchaseOrderItem`, `Supplier`, `MedicineStock`, `StockMovement`.
- Requests: folder `app/Http/Requests/Purchase`.
- Policy: `PurchaseOrderPolicy`.
- UI: `resources/views/master/purchases`.
- JS: `public/js/modules/purchase.js`.
- Tests: `PurchaseTest`.

Status: Completed.

### 4.16 Opening Stock

Tujuan modul: memasukkan stok awal dan referensi modal awal.

Fitur tersedia:

- CRUD opening stock.
- Batch number.
- Expired date.
- Quantity awal.
- Harga modal awal.
- Integrasi cost reference.
- Integrasi stock movement.

Business rule:

- Opening stock dapat menjadi sumber cost reference.
- Data stok awal harus masuk ke stok dan movement secara konsisten.

Arsitektur:

- Controller: `OpeningStockController`.
- Service: `OpeningStockService`.
- Model: `OpeningStock`.
- Enum: `OpeningStockSource`.
- UI: `resources/views/master/opening-stocks`.
- JS: `public/js/modules/opening-stock.js`.
- Test: `OpeningStockTest`, `CostReferenceEngineTest`.

Status: Completed.

### 4.17 Inventory & Stock Management

Tujuan modul: mengelola persediaan, mutasi, koreksi, dan opname.

Fitur tersedia:

- Stock per branch/warehouse/product.
- Stock movement.
- Adjustment.
- Stock opname.
- Stock reservation.
- FEFO support melalui batch dan expired date.
- Stock minus policy.
- Stock summary.

Business rule:

- Perubahan stok harus menghasilkan stock movement.
- Pengurangan stok mengikuti policy stock minus.
- Produk dengan expired menggunakan batch/expired control.

Arsitektur:

- Controller: `StockController`.
- Services: `StockService`, `InventoryEngine`.
- Models: `MedicineStock`, `StockMovement`, `StockOpname`, `StockOpnameItem`, `StockReservation`.
- Enum: `StockMovementType`, `StockOpnameStatus`.
- Requests: folder `app/Http/Requests/Stock`.
- Policy: `MedicineStockPolicy`.
- UI: `resources/views/master/stocks`.
- JS: `public/js/modules/stock.js`.
- Tests: `StockTest`.

Status: Completed.

### 4.18 Warehouse Management

Tujuan modul: mengelola gudang dan mapping gudang ke cabang.

Fitur tersedia:

- CRUD warehouse.
- Warehouse type.
- Warehouse status.
- Warehouse mapping.
- Relasi warehouse ke stok.

Business rule:

- Cabang dapat memiliki mapping gudang untuk operasional stok.

Arsitektur:

- Controller: `WarehouseController`.
- Service: `WarehouseService`.
- Models: `Warehouse`, `WarehouseMapping`.
- Enums: `WarehouseType`, `WarehouseStatus`.
- Policies: `WarehousePolicy`, `WarehouseMappingPolicy`.
- UI: `resources/views/master/warehouses`.
- JS: `public/js/modules/warehouse.js`.
- Test: `WarehouseTest`.

Status: Completed.

### 4.19 Warehouse Transfer

Tujuan modul: mengelola transfer stok antar gudang/cabang.

Fitur tersedia:

- Create transfer.
- Item transfer.
- Status transfer.
- Movement saat transfer diproses.
- Policy transfer.

Business rule:

- Transfer harus mengurangi stok sumber dan menambah stok tujuan sesuai status.

Arsitektur:

- Controller: `WarehouseTransferController`.
- Service: `WarehouseTransferService`.
- Models: `WarehouseTransfer`, `WarehouseTransferItem`.
- Enum: `WarehouseTransferStatus`.
- Policy: `WarehouseTransferPolicy`.
- UI: `resources/views/master/warehouse-transfers`.
- JS: `public/js/modules/warehouse-transfer.js`.
- Test: `WarehouseTransferTest`.

Status: Completed.

### 4.20 Sales / POS

Tujuan modul: menjalankan penjualan apotek/POS.

Fitur tersedia:

- POS sales.
- Sale item.
- Payment.
- Multiple payment record.
- Tax preview.
- Approval flow.
- Void sale.
- Receipt print integration.
- Promotion/customer type integration.
- Stock deduction.

Business rule:

- Penjualan mengurangi stok melalui inventory engine.
- Pajak penjualan dihitung oleh `TaxEngine`.
- Payment status dan sale status disimpan.
- Void sale membuat financial reversal melalui `FinancialRecordingService`.
- Receipt dibuat dari `ReceiptService`.

Arsitektur:

- Controller: `SaleController`.
- Service: `SaleService`.
- Foundation services: `InventoryEngine`, `TaxEngine`, `FinancialRecordingService`, `ApprovalEngine`.
- Models: `Sale`, `SaleItem`, `SalePayment`.
- Enums: `SaleStatus`, `SalePaymentMethod`.
- Requests: folder `app/Http/Requests/Sale`.
- Policy: `SalePolicy`.
- UI: `resources/views/master/sales`.
- JS: `public/js/modules/sale.js`.
- Tests: `SaleTest`, `ReceiptPrintTest`.

Status: Completed.

### 4.21 Return Order

Tujuan modul: mengelola retur transaksi.

Fitur tersedia:

- Return order.
- Return item.
- Return type.
- Approval return.
- Stock movement.
- Financial recording untuk return approved.

Business rule:

- Retur memengaruhi stok dan catatan finansial sesuai tipe retur.
- Return approved menjadi dasar posting finansial.

Arsitektur:

- Controller: `ReturnOrderController`.
- Service: `ReturnOrderService`.
- Models: `ReturnOrder`, `ReturnOrderItem`.
- Enums: `ReturnOrderType`, `ReturnOrderStatus`.
- Policy: `ReturnOrderPolicy`.
- UI: `resources/views/master/returns`.
- JS: `public/js/modules/return.js`.
- Test: `ReturnOrderTest`.

Status: Completed.

### 4.22 Promotion

Tujuan modul: mengelola promosi penjualan.

Fitur tersedia:

- CRUD promotion.
- Promotion type.
- Periode promo.
- Status promo.
- Integrasi sale.

Business rule:

- Promo hanya berlaku sesuai periode dan status.

Arsitektur:

- Controller: `PromotionController`.
- Service: `PromotionService`.
- Model: `Promotion`.
- Enum: `PromotionType`.
- Policy: `PromotionPolicy`.
- UI: `resources/views/master/promotions`.
- JS: `public/js/modules/promotion.js`.
- Test: `PromotionTest`.

Status: Completed.

### 4.23 Customer Type

Tujuan modul: mengelola segmentasi pelanggan dan harga khusus.

Fitur tersedia:

- CRUD customer type.
- Relasi dengan pricing.
- Harga jual berdasarkan customer type.

Business rule:

- `PricingEngine` dapat memilih selling price berdasarkan customer type.

Arsitektur:

- Controller: `CustomerTypeController`.
- Service: customer type logic dalam controller/request layer.
- Model: `CustomerType`.
- Request: folder `app/Http/Requests/CustomerType`.
- UI: `resources/views/master/customer-types`.
- JS: `public/js/modules/customer-type.js`.
- Test: `CustomerTypeTest`.

Status: Completed.

### 4.24 Cash Session

Tujuan modul: mengelola kas operasional per sesi.

Fitur tersedia:

- Open cash session.
- Close cash session.
- Kas awal.
- Kas akhir.
- Summary transaksi.
- Status cash session.

Business rule:

- Transaksi kas dikaitkan dengan sesi aktif.
- Sesi kas memiliki status open/closed.

Arsitektur:

- Controller: `CashController`.
- Service: `CashService`.
- Model: `CashSession`.
- Enum: `CashSessionStatus`.
- Policy: `CashSessionPolicy`.
- UI: `resources/views/master/cash`.
- JS: `public/js/modules/cash.js`.
- Test: `CashTest`.

Status: Completed.

### 4.25 Financial Record

Tujuan modul: menyediakan pencatatan finansial operasional.

Fitur tersedia:

- Query financial record.
- Record purchase received.
- Record sale paid.
- Record sale void.
- Record return approved.
- Record supplier debt created.
- Record supplier debt payment.
- Record patient receivable created.
- Record patient receivable payment.
- Record operational expense.
- Void reference.

Business rule:

- Setiap event finansial penting diposting melalui `FinancialRecordingService`.
- Status dan arah transaksi finansial disimpan sebagai enum.
- Snapshot tax base dan nilai pajak ikut tercatat.

Arsitektur:

- Controller: `FinancialRecordController`.
- Service: `FinancialRecordingService`.
- Model: `FinancialRecord`.
- Enums: `FinancialRecordType`, `FinancialRecordDirection`, `FinancialRecordStatus`, `FinancialPaymentStatus`, `FinancialAccountType`, `OperationalExpenseCategory`.
- UI: `resources/views/master/financial-records`.
- JS: `public/js/modules/financial-record.js`.
- Tests: `FinancialRecordingTest`.

Status: Completed.

### 4.26 Supplier Debt

Tujuan modul: mengelola hutang ke supplier.

Fitur tersedia:

- Supplier debt.
- Supplier debt payment.
- Status debt.
- Integrasi financial record.

Business rule:

- Hutang supplier tercipta dari transaksi pembelian atau input relevan.
- Pembayaran hutang mengurangi saldo dan membuat financial posting.

Arsitektur:

- Controller: `SupplierDebtController`.
- Service: `SupplierDebtService`.
- Models: `SupplierDebt`, `SupplierDebtPayment`.
- Enum: `SupplierDebtStatus`.
- Policy: `SupplierDebtPolicy`.
- UI: `resources/views/master/supplier-debts`.
- JS: `public/js/modules/supplier-debt.js`.
- Test: `SupplierDebtTest`.

Status: Completed.

### 4.27 Patient Receivable

Tujuan modul: mengelola piutang pasien.

Fitur tersedia:

- Patient receivable.
- Patient receivable payment.
- Status receivable.
- Integrasi financial record.

Business rule:

- Piutang pasien dapat dibuat dari transaksi layanan/pembayaran tertunda.
- Pembayaran piutang mengurangi saldo dan membuat financial posting.

Arsitektur:

- Controller: `PatientReceivableController`.
- Service: `PatientReceivableService`.
- Models: `PatientReceivable`, `PatientReceivablePayment`.
- Enum: `PatientReceivableStatus`.
- Policy: `PatientReceivablePolicy`.
- UI: `resources/views/master/patient-receivables`.
- JS: `public/js/modules/patient-receivable.js`.
- Test: `PatientReceivableTest`.

Status: Completed.

### 4.28 Patient Management

Tujuan modul: mengelola data pasien.

Fitur tersedia:

- CRUD patient.
- Status pasien.
- Gender.
- Patient visit.
- Relasi membership.
- Relasi queue, examination, prescription, medical record.

Business rule:

- Data pasien menjadi master untuk seluruh alur klinik.

Arsitektur:

- Controller: `PatientController`.
- Service: `PatientService`.
- Models: `Patient`, `PatientVisit`, `PatientMembership`.
- Enums: `PatientStatus`, `PatientGender`, `PatientVisitStatus`.
- Policy: `PatientPolicy`.
- UI: `resources/views/master/patients`.
- JS: `public/js/modules/patient.js`.
- Test: `PatientTest`.

Status: Completed.

### 4.29 Patient Queue

Tujuan modul: mengelola antrian pelayanan klinik.

Fitur tersedia:

- Queue pasien.
- Status queue.
- Cabang, pasien, dokter.
- Integrasi pemeriksaan.

Business rule:

- Queue merepresentasikan alur tunggu pasien sampai pelayanan selesai.

Arsitektur:

- Controller: `PatientQueueController`.
- Service: `PatientQueueService`.
- Model: `PatientQueue`.
- Enum: `PatientQueueStatus`.
- Policy: `PatientQueuePolicy`.
- UI: `resources/views/master/queues`.
- JS: `public/js/modules/queue.js`.
- Test: `PatientQueueTest`.

Status: Completed.

### 4.30 Doctor Management

Tujuan modul: mengelola data dokter.

Fitur tersedia:

- CRUD doctor.
- Status doctor.
- Jadwal dokter.
- Relasi pemeriksaan dan antrian.

Business rule:

- Dokter aktif dapat digunakan dalam jadwal, antrian, dan pemeriksaan.

Arsitektur:

- Controller: `DoctorController`.
- Service: `DoctorService`.
- Models: `Doctor`, `DoctorSchedule`.
- Enum: `DoctorStatus`.
- Policy: `DoctorPolicy`.
- UI: `resources/views/master/doctors`.
- JS: `public/js/modules/doctor.js`.
- Test: `DoctorTest`.

Status: Completed.

### 4.31 Pharmacist Management

Tujuan modul: mengelola data apoteker.

Fitur tersedia:

- CRUD pharmacist.
- Status pharmacist.
- SIP history.
- Dokumen apoteker.

Business rule:

- Data SIP dan dokumen dapat diaudit dari riwayat apoteker.

Arsitektur:

- Controller: `PharmacistController`.
- Service: `PharmacistService`.
- Models: `Pharmacist`, `PharmacistSipHistory`, `PharmacistDocument`.
- Enum: `PharmacistStatus`.
- Policy: `PharmacistPolicy`.
- UI: `resources/views/master/pharmacists`.
- JS: `public/js/modules/pharmacist.js`.
- Test: `PharmacistTest`.

Status: Completed.

### 4.32 Medical Examination

Tujuan modul: mengelola pemeriksaan klinik.

Fitur tersedia:

- CRUD examination.
- Status examination.
- Tarif pemeriksaan/tindakan.
- Relasi pasien, dokter, queue, prescription, medical record.

Business rule:

- Pemeriksaan menjadi pusat transaksi klinik sebelum resep/rekam medis.

Arsitektur:

- Controller: `MedicalExaminationController`.
- Service: `MedicalExaminationService`.
- Model: `MedicalExamination`.
- Enum: `MedicalExaminationStatus`.
- Policy: `MedicalExaminationPolicy`.
- UI: `resources/views/master/examinations`.
- JS: `public/js/modules/examination.js`.
- Test: `MedicalExaminationTest`.

Status: Completed.

### 4.33 Prescription

Tujuan modul: mengelola resep pasien.

Fitur tersedia:

- Prescription.
- Prescription item.
- Status prescription.
- Integrasi pemeriksaan.
- Integrasi produk/obat.
- Integrasi sale.

Business rule:

- Resep dapat terkait dengan pemeriksaan klinik.
- Item resep mengambil referensi obat dari master product.

Arsitektur:

- Controller: `PrescriptionController`.
- Service: `PrescriptionService`.
- Models: `Prescription`, `PrescriptionItem`.
- Enum: `PrescriptionStatus`.
- Policy: `PrescriptionPolicy`.
- UI: `resources/views/master/prescriptions`.
- JS: `public/js/modules/prescription.js`.
- Tests: `PrescriptionTest`, `PrescriptionIntegrationTest`.

Status: Completed.

### 4.34 Medical Record

Tujuan modul: menyimpan rekam medis dan auditnya.

Fitur tersedia:

- Medical record.
- Attachment medical record.
- Medical record audit.
- Kategori attachment.

Business rule:

- Akses dan perubahan rekam medis harus dapat diaudit.
- Attachment dikategorikan untuk kebutuhan klinik.

Arsitektur:

- Controller: `MedicalRecordController`.
- Services: `MedicalRecordService`, `MedicalRecordAuditService`.
- Models: `MedicalRecordAttachment`, `MedicalRecordAudit`.
- Enum: `MedicalRecordAttachmentCategory`.
- Policies: `MedicalRecordAttachmentPolicy`.
- UI: `resources/views/master/medical-records`.
- JS: `public/js/modules/medical-record.js`.
- Test: `MedicalRecordTest`.

Status: Completed.

### 4.35 Shift Management

Tujuan modul: mengelola shift operasional.

Fitur tersedia:

- CRUD shift.
- Shift status.
- Shift session.

Business rule:

- Shift menjadi konteks absensi dan operasional harian.

Arsitektur:

- Controller: `ShiftController`.
- Service: `ShiftService`.
- Models: `Shift`, `ShiftSession`.
- Enums: `ShiftStatus`, `ShiftSessionStatus`.
- Policy: `ShiftPolicy`.
- UI: `resources/views/master/shifts`.
- JS: `public/js/modules/shift.js`.
- Test: `ShiftTest`.

Status: Completed.

### 4.36 Attendance

Tujuan modul: mengelola absensi dan permintaan attendance.

Fitur tersedia:

- Attendance record.
- Attendance request.
- Request type.
- Status attendance.
- Approval/policy attendance.

Business rule:

- Attendance request memiliki status yang dapat diproses.
- Hak akses attendance dikontrol policy.

Arsitektur:

- Controller: `AttendanceController`.
- Service: `AttendanceService`.
- Models: `AttendanceRecord`, `AttendanceRequest`.
- Enums: `AttendanceRecordStatus`, `AttendanceRequestStatus`, `AttendanceRequestType`.
- Policies: `AttendanceRecordPolicy`, `AttendanceRequestPolicy`.
- UI: `resources/views/master/attendance`.
- JS: `public/js/modules/attendance.js`.
- Test: `AttendanceTest`.

Status: Completed.

### 4.37 Membership & Loyalty

Tujuan modul: mengelola membership pasien dan loyalty point.

Fitur tersedia:

- Membership level.
- Patient membership.
- Membership history.
- Loyalty point transaction.
- Status membership.

Business rule:

- Membership pasien dapat memiliki histori.
- Loyalty point dicatat sebagai transaksi point, bukan hanya saldo akhir.

Arsitektur:

- Controllers: `MembershipController`, `LoyaltyPointController`.
- Services: `MembershipService`, `LoyaltyPointService`.
- Models: `MembershipLevel`, `PatientMembership`, `MembershipHistory`, `LoyaltyPointTransaction`.
- Enums: `MembershipStatus`, `LoyaltyPointTransactionType`.
- Policies: `MembershipLevelPolicy`, `PatientMembershipPolicy`, `LoyaltyPointTransactionPolicy`.
- UI: `resources/views/master/memberships`, `resources/views/master/loyalty-points`.
- JS: `public/js/modules/membership.js`, `public/js/modules/loyalty-point.js`.
- Tests: `MembershipTest`, `LoyaltyPointTest`.

Status: Completed.

### 4.38 Reporting & Import Export

Tujuan modul: menyediakan laporan dan utilitas data.

Fitur tersedia:

- Reporting page.
- Export laporan.
- Import/export master data.
- Import targets untuk data utama seperti pasien, supplier, dan medicine.
- Universal export list/detail untuk target procurement, receiving, supplier return, credit note, supplier debt, supplier account statement, report registry, document registry, BI, dan dashboard.
- Sales report gross/Customer Return/net sales columns.
- Customer Return Report by cashier, product, reason, settlement, status, inspection, and CSV export.
- Customer Return dashboard and business intelligence Excel/PDF export through existing ImportExportService.

Business rule:

- Reporting membaca data transaksi aktual.
- Import divalidasi sebelum data masuk ke database.

Arsitektur:

- Controllers: `ReportController`, `ImportExportController`.
- Services: `ReportService`, `ImportExportService`.
- Requests: folder `app/Http/Requests/ImportExport`.
- UI: `resources/views/master/reports`, `resources/views/master/import-export`.
- JS: `public/js/modules/report.js`, `public/js/modules/import-export.js`.
- Tests: `ReportTest`, `ImportExportTest`.

Status: Completed.

### 4.39 Receipt & Printing Engine

Tujuan modul: menyediakan satu engine receipt untuk preview, print, PDF, network print, dan reprint.

Fitur tersedia:

- Receipt templates.
- Printer driver config.
- Client config.
- Receipt document builder.
- Preview.
- HTML receipt.
- PDF receipt.
- Excel download dari active managed document template untuk dokumen print yang didukung.
- Network print.
- Printer status.
- Reprint.
- Print activity/history.
- Multi copy support melalui option print.

Business rule:

- Seluruh proses print menggunakan `ReceiptService`.
- Receipt mengambil data transaksi dari sumber transaksi.
- Print activity dicatat untuk audit.
- Status printer dan hasil print dikembalikan ke UI.

Arsitektur:

- Controller: `PrintController`.
- Service: `ReceiptService`.
- Views: `resources/views/prints/preview.blade.php`, `resources/views/prints/receipt.blade.php`.
- JS: `public/js/modules/print-engine.js`.
- Routes: preview, html, pdf, network, reprint, activity, status, config.
- Test: `ReceiptPrintTest`.

Status: Completed.

### 4.40 REST API v1

Tujuan modul: menyediakan akses data via API.

Fitur tersedia:

- API auth.
- API logout.
- API documentation endpoint.
- Endpoint doctors.
- Endpoint medicines.
- Endpoint patients.
- Endpoint sales.
- Endpoint stocks.
- API health.

Business rule:

- API menggunakan token dan middleware JSON.
- Endpoint yang tersedia saat ini lebih fokus pada auth dan read/list/detail resource utama.

Arsitektur:

- Controllers: `Api\V1\AuthController`, `ApiDocumentationController`, `DoctorApiController`, `MedicineApiController`, `PatientApiController`, `SaleApiController`, `StockApiController`.
- Middleware: `AuthenticateApiToken`, `ForceJsonResponse`.
- Model: `ApiToken`.
- Routes: `routes/api.php`.
- Test: `RestApiTest`.

Status: Partial.

Catatan:

- Belum semua modul enterprise memiliki write API.
- API module tetap dapat digunakan untuk integrasi terbatas sesuai endpoint yang sudah ada.

### 4.41 Production Readiness & Health Check

Tujuan modul: menyiapkan aplikasi untuk operasional produksi.

Fitur tersedia:

- Health check.
- Readiness check.
- Security headers.
- Session security.
- Production config.
- Security config.
- Database indexes migration.
- Backup/restore database.
- Production readiness test.

Business rule:

- Health/readiness digunakan untuk monitoring.
- Backup/restore dikontrol dari modul sistem.
- Final keamanan server tetap perlu konfigurasi environment seperti HTTPS, queue worker, scheduler, storage permission, dan backup location.

Arsitektur:

- Controller: `HealthCheckController`.
- Middleware: `SecurityHeaders`.
- Services: `DatabaseBackupService`, `SystemSettingService`.
- Config: `config/production.php`, `config/security.php`.
- Routes: health endpoints.
- Test: `ProductionReadinessTest`.

Status: Completed dengan catatan environment.

## 5. Database Implementation

Total migration teraudit: 49.

Kelompok database utama:

- Foundation Laravel: users, cache, jobs.
- Access control: roles, permissions, role-user, permission-role.
- Multi branch: branches, branch operating hours.
- Settings: system settings, document number settings, document number sequences.
- Master klinik: doctors, doctor schedules, pharmacists, pharmacist documents, pharmacist SIP history, patients, patient visits.
- Master farmasi: medicines, categories, groups, manufacturers, dosage forms, units, conversions, product suppliers, product prices, product price histories.
- Inventory: medicine stocks, stock movements, stock reservations, stock opnames, stock opname items, opening stocks.
- Warehouse: warehouses, warehouse mappings, warehouse transfers, warehouse transfer items.
- Transaction: purchase orders, purchase order items, sales, sale items, sale payments, return orders, return order items.
- Clinic transaction: patient queues, medical examinations, prescriptions, prescription items, medical record attachment/audit.
- Finance: cash sessions, financial records, supplier debts, supplier debt payments, patient receivables, patient receivable payments.
- Membership: membership levels, patient memberships, membership histories, loyalty point transactions.
- Governance: audit logs, login histories, approval matrices, approval requests.
- Production support: database backups, API tokens, production readiness indexes.

Important implementation notes:

- Tax snapshot precision tersedia untuk menjaga nilai pajak historis.
- `tax_base_total` tersedia pada financial record.
- `margin_mode` tersedia pada medicines untuk membedakan margin otomatis dan override.
- Cost reference fields tersedia pada medicines.
- Product unit dan stock quantity diperluas untuk kebutuhan multi satuan.
- Sale payments tersedia sebagai pencatatan pembayaran yang lebih fleksibel.

## 6. Service Architecture

Arsitektur service memakai pola Service Layer, Eloquent Model, Form Request, Policy, dan Blade/JavaScript module. Tidak ditemukan repository layer terpisah sebagai standar utama; logic bisnis ditempatkan pada service dan Eloquent.

Service utama:

- Access: `RoleService`, `PermissionService`.
- Auth: `AuthenticationService`.
- Foundation: `ApprovalEngine`, `CodeGeneratorService`, `CostReferenceEngine`, `DocumentNumberService`, `FinancialRecordingService`, `InventoryEngine`, `PolicyEngine`, `PricingEngine`, `ProductUnitConversionService`, `TaxEngine`.
- Master: `AnalyticsService`, `AttendanceService`, `AuditTrailService`, `BranchService`, `CashService`, `DoctorService`, `ImportExportService`, `LoyaltyPointService`, `MedicalExaminationService`, `MedicalRecordAuditService`, `MedicalRecordService`, `MedicineService`, `MedicineSupportService`, `MembershipService`, `OpeningStockService`, `PatientQueueService`, `PatientReceivableService`, `PatientService`, `PharmacistService`, `PrescriptionService`, `PromotionService`, `PurchaseService`, `ReportService`, `ReturnOrderService`, `SaleService`, `ShiftService`, `StockService`, `SupplierDebtService`, `SupplierService`, `UserService`, `WarehouseService`, `WarehouseTransferService`.
- Printing: `ReceiptService`.
- System: `DatabaseBackupService`, `SystemSettingService`.

Core business service:

| Service | Peran |
| --- | --- |
| `PolicyEngine` | Membaca policy operasional dari system setting. |
| `TaxEngine` | Menghitung pajak pembelian dan penjualan, termasuk inclusive/exclusive dan snapshot. |
| `PricingEngine` | Menghitung rekomendasi harga, rounding, customer price, price history, dan simulasi pricing backend. |
| `CostReferenceEngine` | Menentukan sumber harga modal dan timeline cost reference. |
| `InventoryEngine` | Menjaga stok, movement, available stock, stock minus, dan expired/batch behavior. |
| `FinancialRecordingService` | Mencatat dampak finansial dari pembelian, penjualan, retur, hutang, piutang, dan expense. |
| `ReceiptService` | Single source receipt untuk preview, print, PDF, network print, reprint, dan print activity. |
| `ApprovalEngine` | Membuat dan mengevaluasi approval request berdasarkan matrix. |

## 7. Business Rule Implementation

Business rule yang sudah terimplementasi:

- RBAC dan policy authorization untuk modul utama.
- Multi cabang untuk data operasional.
- Product pricing berbasis backend engine.
- Margin state `auto` dan `override`.
- Cost reference dari purchase history, opening stock, dan manual.
- Pajak pembelian dan penjualan melalui `TaxEngine`.
- Snapshot pajak agar transaksi historis stabil.
- Stock movement wajib untuk perubahan stok.
- Stock minus mengikuti policy.
- Multi unit conversion untuk produk.
- Purchase receive menambah stok dan merekam harga beli.
- Sale/POS mengurangi stok, menghitung pajak, mencatat payment, dan terhubung ke receipt.
- Return order dapat memengaruhi stok dan financial record.
- Supplier debt dan patient receivable masuk ke financial recording.
- Cash session untuk kontrol kas operasional.
- Approval engine untuk aksi yang membutuhkan persetujuan.
- Audit trail dan login history untuk accountability.
- Receipt engine satu sumber untuk semua workflow print.
- System setting menjadi sumber konfigurasi formatting dan policy.

## 8. UI/UX Implementation

UI aktual menggunakan Blade, layout internal, component, dan JavaScript module per halaman.

Implementasi UI yang tersedia:

- Layout utama dan auth layout.
- Sidebar/menu internal.
- Master data screens.
- POS/sales screen.
- Purchase screen.
- Stock and warehouse screens.
- Clinic screens.
- Finance screens.
- Report and analytics screens.
- Print preview dan receipt view.
- AutoNumeric/formatting untuk input nominal dan angka.
- Status badge dan helper formatting global.
- Module JavaScript terpisah per domain pada `public/js/modules`.

Catatan UI:

- Build frontend terakhir PASS.
- Vite memberi warning ukuran chunk di atas 500 KB; ini bukan error, tetapi bisa menjadi target optimasi bundling berikutnya.
- Browser print/PDF receipt sudah diarahkan ke receipt container dan `ReceiptService`.

## 9. Testing Status

Test suite tersedia:

- Feature test: 50 file.
- Unit test: 2 file.
- Regresi terakhir: PASS, 317 tests / 1938 assertions.

Coverage test berdasarkan file:

- Auth: `AuthenticationTest`.
- Access: `RolePermissionTest`.
- Master data: Branch, User, Doctor, Pharmacist, Supplier, Medicine, Customer Type.
- Product/pricing: `MedicineTest`, `CostReferenceEngineTest`, `BusinessAdjustmentTest`.
- Transaction: Purchase, Sale, Return Order, Receipt Print.
- Inventory: Stock, Opening Stock, Warehouse, Warehouse Transfer.
- Clinic: Patient, Queue, Examination, Prescription, Medical Record.
- Finance: Cash, Supplier Debt, Patient Receivable, Financial Recording.
- Governance: Approval, Audit Trail, Attendance, Shift.
- Reporting/API/production: Analytics, Report, Import Export, Rest API, Production Readiness.
- Formatter: `FormatterServiceTest`.

Quality status:

| Area | Status | Catatan |
| --- | --- | --- |
| Backend regression | PASS | 317 tests / 1938 assertions pada regresi terakhir. |
| Feature tests | PASS | 50 feature test files tersedia. |
| Unit tests | PASS | 2 unit test files tersedia. |
| Frontend build | PASS with warning | Warning chunk size Vite masih ada. |
| API tests | PASS | Scope API masih parsial. |
| Receipt tests | PASS | Receipt print test tersedia. |

## 10. Known Limitation

Limitasi yang masih tercatat:

- REST API v1 belum mencakup write endpoint untuk seluruh modul enterprise.
- Frontend build masih memiliki warning chunk size Vite di atas 500 KB.
- Network printer tetap bergantung pada environment printer, koneksi jaringan, permission, dan driver yang tersedia.
- Production readiness aplikasi sudah disiapkan, tetapi konfigurasi akhir seperti HTTPS, queue worker, scheduler, storage permission, backup location, dan monitoring tetap harus dilakukan pada server produksi.
- Repository layer terpisah tidak menjadi pola utama; business logic saat ini berada pada Service Layer dan Eloquent.

## 11. Future Improvement

Rekomendasi lanjutan, bukan fitur yang diklaim selesai:

- Memperluas REST API v1 agar mendukung create/update/delete untuk modul yang membutuhkan integrasi eksternal.
- Memecah bundle frontend untuk mengurangi warning chunk size.
- Menambahkan notification center untuk approval, stok minimum, expired date, dan printer failure.
- Menambahkan queue/background job untuk report besar, import besar, backup, dan print network tertentu.
- Menambahkan accounting ledger/COA penuh apabila sistem akan menjadi modul akuntansi formal.
- Menambahkan procurement suggestion otomatis berdasarkan reorder point, sales velocity, dan lead time supplier.
- Menyediakan dedicated printer bridge untuk environment thermal/network printer yang lebih kompleks.

## 12. Change History

| Phase | Ringkasan Implementasi |
| --- | --- |
| Phase 1 | Foundation MVP: auth, user, role, branch, supplier, medicine, stock, purchase, sales, dashboard, setting. |
| Phase 1 Revision | Foundation enhancement, master product refinement, numeric formatting, bug fix create/edit, production-oriented baseline. |
| Phase 2 | Clinic module: patient, queue, examination, prescription, medical record, pharmacist/doctor expansion. |
| Phase 3 | Enterprise module: membership, loyalty, promotion, warehouse, return, debt/receivable, API, reporting, audit, attendance. |
| Phase 3.3 | Business alignment: pricing engine, cost reference, tax policy, purchase flow, inventory refinement, approval/policy engine. |
| Production Readiness | Health check, backup, security middleware, production config, regression testing, documentation. |
| Receipt Engine Revision | Single receipt engine, PDF/browser/network print, print history, status, reprint, layout optimization. |
| EDD-001 Alignment | Master product and pricing engine documentation aligned with backend simulation endpoint, margin mode, and cost reference quick actions. |
| BA-PR-001 | Goods Receiving Exception & Delivery Reconciliation: over delivery confirmation, under delivery outstanding, supplier return shortcut, reconciliation/report/dashboard KPI, no workflow change, no migration, no new engine. |

## 13. Implementation Summary

Sistem Apotek + Klinik Multi Cabang telah memiliki fondasi enterprise yang luas: multi cabang, RBAC, master data, farmasi, klinik, POS, pembelian, inventory, warehouse, finance, approval, audit, reporting, API terbatas, production readiness, dan receipt printing.

Implementasi paling penting yang menjadi pusat konsistensi bisnis adalah:

- `PricingEngine` untuk harga.
- `CostReferenceEngine` untuk harga modal.
- `TaxEngine` dan `PolicyEngine` untuk pajak dan policy.
- `InventoryEngine` untuk stok.
- `FinancialRecordingService` untuk posting finansial.
- `ReceiptService` untuk semua workflow receipt.

Status keseluruhan: PASS untuk regresi terakhir dan siap untuk tahap UAT/operasional terbatas dengan catatan production environment harus dikonfigurasi sesuai standar deployment.
