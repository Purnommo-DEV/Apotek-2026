# Project Status

Dokumen ini menjelaskan status final aplikasi saat ini.

## Daftar Isi

- [Status Project](#status-project)
- [Modul Tersedia](#modul-tersedia)
- [Modul Belum Tersedia](#modul-belum-tersedia)
- [Technical Debt](#technical-debt)
- [Known Issue](#known-issue)
- [Quality Gate](#quality-gate)
- [Rencana Pengembangan Berikutnya](#rencana-pengembangan-berikutnya)

## Update 2026-07-14 - ERP-CON-001 Concurrency Certification

- 150 synchronized parallel request attempts dijalankan pada disposable MySQL
  8.4.9 dengan isolation `REPEATABLE-READ`.
- Critical 0, High 11, Medium 1, dan 9 unhandled database exceptions.
- Duplicate/lost-update ditemukan pada PR, POS, expense, approval, Supplier Return,
  dan Stock Opname; Supplier Return quantity 10 melebihi source quantity 5.
- Negative stock/outstanding/Credit Note balance, structural orphan, duplicate
  official number, dan movement arithmetic mismatch: 0.
- Focused serial regression tetap PASS: 106 tests / 1050 assertions.
- Final decision: **FAIL / GO-LIVE HOLD / CONCURRENCY REMEDIATION REQUIRED**.
- Validation changed documentation only; no product source, migration, active
  database, business rule, workflow, API contract, architecture, or engine change.

## Update 2026-07-14 - ERP-CERT-001 Final Production Certification

- Overall certification score: 83/100.
- Business, workflow, financial, inventory, data integrity, performance, dashboard,
  reporting, export, regression, and business simulation evidence PASS.
- Full regression 395 tests / 3.019 assertions / 0 failure.
- MySQL integrity 406 read-only checks / 0 anomaly.
- `CERT-SEC-001` High OPEN: systemic API and non-procurement branch authorization
  gap permits cross-branch read and mutation.
- `CERT-SEC-002` Medium OPEN: API authentication lifecycle does not match web control.
- Production environment: POST DEPLOYMENT VALIDATION REQUIRED.
- Final decision: **GO-LIVE HOLD**.
- Certification changed documentation only; no source, migration, database, business
  rule, workflow, API, or engine change.

## Update 2026-07-14 - ERP-PATCH-002 Business Quality Closure

- Seluruh 3 Critical dan 3 High defect ERP-BS-001 ditutup.
- Active product/supplier, safe receiving, expiry, dan Credit Note source ceiling
  divalidasi pada UI/request/service serta query operasional terkait.
- PDF sinkron dibatasi 2.000 data row melalui Accepted Architecture Decision; large
  dataset memakai filter atau XLSX lengkap tanpa silent truncation.
- ERP-BS-001 v1.1: 252 scenarios, 249 PASS, 3 Accepted Existing Design, 0 FAIL.
- Full regression 395 tests / 3.019 assertions PASS; focused affected 95 PASS.
- MySQL integrity 35 checks / 0 anomaly; 67 migration ran / 0 pending.
- Vite, Blade, Composer, PHP, dan JavaScript validation PASS.
- Status: PASS / CLOSED / PRODUCTION READY / READY FOR ERP-CERT-001.

## Historical Update 2026-07-14 - ERP-BS-001 Version 1.0

- Business Scenario Register memuat 252 skenario operasional dari master data sampai
  dashboard, report, audit, dan financial consistency.
- Full regression 389 tests / 2.935 assertions PASS; dashboard/report/export/print
  focused 43 tests / 519 assertions PASS.
- MySQL integrity audit 35 checks PASS tanpa orphan, negative balance, mismatch, atau
  duplicate document key.
- Tiga defect Critical ditemukan: produk inactive dapat dipakai PR/POS, Goods
  Receiving damaged/hold masuk stock normal, dan Credit Note dapat melebihi return.
- Dua defect High baru ditemukan: supplier inactive diterima PO dan expired receive
  masuk stock tanpa disposition; PDF 5.000 OOM tetap High carry-over.
- Tidak ada coding, migration, API, workflow, business rule, atau engine change.
- Initial status: FAIL dan returned for remediation; superseded by ERP-PATCH-002 and
  ERP-BS-001 version 1.1 PASS.

## Update 2026-07-13 - ERP-PATCH-001 Final Certification Blocker Resolution

- System role `purchasing` tersedia melalui RoleSeeder dan RBAC existing.
- Role memiliki 27 exact permissions untuk PR, PO/Goods Receiving, Supplier Invoice,
  Supplier Return, Procurement Dashboard readonly, dan supporting master readonly.
- Approval PR, verification Invoice, approval Return, Supplier Payment, financial,
  user/role/permission, settings, dan audit management ditolak.
- Rack, Tax, dan Payment Method diputuskan sebagai Accepted Existing Design; tidak
  dibuat standalone master CRUD.
- Master/role regression 45 tests / 270 assertions PASS; full regression 389 tests /
  2.935 assertions PASS.
- Master audit 24 checks tanpa duplicate/orphan; Chromium 12 desktop/mobile
  combinations PASS dengan browser log bersih.
- Tidak ada business rule, workflow, approval, financial, inventory, API, route,
  service, policy, database, migration, atau engine change.
- Status: PASS / CLOSED / READY FOR ERP-CERT-001. Production GO-LIVE tetap menunggu
  keputusan certification final.

## Update 2026-07-13 - EXPORT-PATCH-001 Enterprise Export Stabilization

- PDF blank diselesaikan dengan menghapus generator PDF manual yang memiliki stream invalid dan translasi posisi kumulatif.
- Excel dan PDF sekarang dibangun dari Spreadsheet yang sama melalui PHPOffice PhpSpreadsheet.
- Excel memakai XLSX; PDF memakai adapter TCPDF 6.10 resmi PhpSpreadsheet.
- Universal export, Credit Note, Supplier Account Statement, dan Customer Return memakai format yang konsisten.
- PDF 2.000 baris terverifikasi 45 halaman tanpa blank page; XLSX 2.000 baris mempertahankan seluruh baris, Auto Filter, freeze pane, style, dan format.
- Focused regression: 28 tests / 305 assertions PASS.
- Full suite: 346 tests PASS / 2.371 assertions; satu kegagalan eksternal date-sensitive pada Patient Receivable tidak terkait export.
- Tidak ada perubahan business rule, workflow, database, migration, API, route, atau permission.

## Update 2026-07-13 - POS-PATCH-001E Enterprise POS Mode Final Edition

- POS memakai sidebar ikon 76px yang dapat melebar menjadi 292px, compact header, dan sticky toolbar tujuh akses.
- Workspace utama memakai Katalog Produk 60% / Keranjang 40%; Ringkasan Belanja berada tepat di bawah dan action bar selalu terlihat di dasar viewport.
- Riwayat Transaksi Hari Ini menjadi drawer tertutup default; Informasi Operasional tetap read-only dan memakai data existing.
- Browser verification PASS pada 1366x768, 1440x900, 1600x900, dan 1920x1080 tanpa horizontal overflow.
- Product add, sidebar expand/collapse, dan history drawer open/close: PASS.
- Regression: 42 tests / 318 assertions PASS; focused SaleTest: 14 tests / 92 assertions PASS.
- Sale JavaScript identik; tidak ada perubahan business rule, workflow, backend, database, migration, API, route, JavaScript, AJAX, shortcut, financial, stock, receipt, Cash, Return, atau audit behavior.
- Daily transaction count dan nilai near-expiry khusus tidak ditampilkan sebagai angka baru karena kontrak data existing tidak menyediakannya.

## Update 2026-07-12 - POS-PATCH-001D Next Generation Pharmacy POS Workspace V2

- POS memakai tujuh area operasional: header, toolbar delapan akses, katalog product card, keranjang utama, Ringkasan/Pembayaran terpisah, riwayat compact, dan informasi operasional readonly.
- Intro/onboarding global tidak lagi mengambil first viewport Sales; quick filter produk membungkus tanpa scroll horizontal.
- Riwayat menampilkan tujuh kolom penting dan akses Customer Return melalui route existing.
- Browser verification PASS pada 1366x768, 1440x900, 1600x900, 1920x1080, 1024x768, dan 390x844.
- Regression: 42 tests / 312 assertions PASS; focused SaleTest: 14 tests / 86 assertions PASS.
- Sale JavaScript identik; tidak ada perubahan business rule, workflow, controller, service, API, route behavior, database, migration, event, AJAX, shortcut, atau response.
- Agregat harian dan filter tanggal baru tidak ditampilkan karena data/event contract-nya tidak tersedia dan dilarang ditambahkan oleh patch presentation-only.

## Update 2026-07-12 - POS-PATCH-001C Final Enterprise Workspace

- Header readonly dilengkapi command bar native-anchor untuk Search, Barcode, Customer, Filter, Promo, dan Shortcut.
- Baris utama memakai Product 30 / Cart 70; baris bawah memakai Payment 25 / Summary 25 / History 50.
- Summary dipisahkan dari Payment, History selalu terlihat, dan card bawah memiliki tinggi stabil yang sama.
- Regression: 42 tests / 304 assertions PASS; Sale JavaScript identik dan selector contract PASS.
- Tidak ada perubahan business rule, workflow, backend, database, API, JavaScript event, AJAX, shortcut, atau response.

## Update 2026-07-12 - POS-PATCH-001B Balanced Enterprise Workspace

- POS memakai grid 4:8: Product/Cart pada baris pertama dan Payment/History pada baris kedua.
- Tinggi pasangan card stabil dan seimbang; Cart tetap menjadi fokus utama, Payment langsung terlihat, dan History selalu terbuka.
- Tablet/mobile menumpuk panel sesuai urutan kerja kasir.
- Regression: 42 tests / 303 assertions PASS; Sale JavaScript identik dan selector contract PASS.
- Tidak ada perubahan business rule, workflow, backend, database, API, JavaScript event, AJAX, shortcut, atau response.

## Update 2026-07-12 - POS-PATCH-001A Opsi F Layout Override

- POS memakai dua kolom utama Product dan Cart, dengan Cart sebagai area fleksibel terbesar.
- Checkout membentang penuh di bawah workspace dan menempatkan Grand Total, ringkasan, pembayaran, serta aksi utama dalam band horizontal.
- Riwayat Transaksi menjadi native bottom collapsible panel dan default collapse.
- Regression: 42 tests / 302 assertions PASS; Sale JavaScript identik dan selector contract PASS.
- Tidak ada perubahan business rule, workflow, backend, database, API, JavaScript event, AJAX, shortcut, atau response.

## Update 2026-07-12 - POS-PATCH-001 Enterprise Point of Sale Workspace Redesign

- POS memakai workspace cashier-first: Product di kiri, Cart sebagai area terbesar, Checkout sebagai CTA utama, dan Riwayat Transaksi tetap mudah diakses.
- Header operasional read-only menampilkan Kas, kasir, cabang, shift, tanggal, dan jam dari data existing.
- Grand Total dan tombol BAYAR menjadi fokus visual; layout responsif tersedia untuk desktop, laptop, tablet, dan mobile.
- Regression: 42 tests / 300 assertions PASS; focused SaleTest 14 tests / 74 assertions PASS.
- JavaScript POS identik dengan snapshot; tidak ada perubahan business rule, workflow, API, controller, service, model, database, migration, event, AJAX, shortcut, atau response.

## Update 2026-07-12 - UX-PATCH-003 Guided UX, Smart Notification & Final Bug Hunting

- Helper form, relation context, page information, smart tooltip, dan deskripsi status tersedia secara global pada presentation layer.
- Notification center membaca kondisi operasional existing secara permission-aware dan branch-aware tanpa menyimpan atau mengubah data.
- Dashboard menampilkan ringkasan Purchase, Receive, Sales, Supplier Return, Customer Return, Approval, dan Outstanding Receive.
- Regression: 121 tests / 936 assertions PASS; build, Blade, JavaScript, PHP lint, dan diff check PASS.
- Tidak ada business rule, workflow, service, engine, API, route, database, atau migration change.

## Update 2026-07-12 - PR-PATCH-001 Enterprise Hardening & Go-Live Preparation

- DataTable empty/loading/error state, AJAX progress, duplicate request protection, Indonesian validation, toast, confirmation, keyboard modal, error page, dan notification center telah di-hardening.
- Role Kasir, Apoteker, Owner, Admin Cabang, dan Super Admin telah diverifikasi terhadap permission boundary existing.
- Audit, PDF, export, print, Document Registry, backup, queue, scheduler, storage, dan performance readiness telah direview.
- Regression: 132 tests / 1112 assertions PASS.
- Application hardening PASS dan siap Final UAT. Aktivasi traffic production tetap menunggu environment, storage link, mail, worker, cron, ownership, dan optimize deployment.
- Tidak ada business rule, workflow, migration, database, API, service, atau engine change.

## Update 2026-07-12 - UX-PATCH-002 Enterprise UI Modernization & Operational Bug Fix

- Master Product, Purchase Detail, POS, Credit Note Dashboard, Credit Note Registration, dan Credit Note Reference dimodernisasi pada presentation layer.
- KPI jumlah Credit Note menampilkan satuan dokumen, sedangkan KPI nilai tetap Rupiah.
- Input `200000` diproses melalui numeric raw value dan terverifikasi tersimpan sebagai `200000`, bukan `200`.
- Tidak ada migration, database, API, business rule, workflow, service architecture, atau engine baru.
- Required regression: 75 tests / 638 assertions PASS; JavaScript parse, Blade cache, dan production build PASS.

## Update 2026-07-11 - BA-SUP-001 Supplier 360

- Supplier 360 tersedia sebagai halaman read-only untuk overview, transaction summary, timeline, top product, return analysis, Credit Note, Supplier Debt, lead time, delivery performance, document summary, report, insight, recommendation, dan quick action.
- Return Analysis menggunakan Master Return Reason existing.
- Business Insight dan Recommendation bersifat rule-based, evidence-based, explainable, suggestion-only, dan tidak menjalankan automation.
- Quick Action mengikuti permission dan menggunakan workflow transaksi existing.
- Tidak ada SupplierEngine, PerformanceEngine, RelationshipEngine, VendorEngine, migration, summary table, workflow, atau business rule baru.
- Regression wajib: 66 tests / 640 assertions PASS; Supplier 360 focused: 4 tests / 41 assertions PASS.

## Update 2026-07-11 - CN-PATCH-001 Credit Note Registration UX & Auto Population

- Registrasi Credit Note Supplier sekarang membaca Supplier Return existing untuk auto-population supplier, dokumen sumber, item, qty, reason, nilai, outstanding, dan status.
- Nilai Credit Note otomatis mengikuti nilai retur namun tetap editable.
- Summary card readonly, optional helper text, number preview, smart warning, info saldo, dan modal section modern tersedia.
- Preview nomor menggunakan DocumentNumberService tanpa menaikkan sequence saat form dibuka.
- Tidak ada business rule, workflow, ledger, settlement, supplier debt, financial, audit, reporting, API contract, migration, atau engine baru.
- Regression: 35 tests / 338 assertions PASS; PHP lint dan JavaScript parse check PASS.

## Update 2026-07-11 - BA-PR-001 Goods Receiving Exception & Delivery Reconciliation

- BA-PR-001 selesai dengan status PASS dan disinkronkan ke `PROJECT_BASELINE/BA/BA-PR-001_GOODS_RECEIVING_EXCEPTION_OVER_UNDER_DELIVERY.md`.
- Goods Receiving mendukung Over Delivery setelah konfirmasi, Under Delivery sebagai Partial Receive, dan outstanding receive untuk receive berikutnya.
- Receive tetap mencatat qty fisik yang diterima; Qty Received gross dipisahkan dari Net Receive setelah Supplier Return.
- Receive summary menampilkan Qty PO, Qty Receive, Qty Returned, Outstanding Receive, Net Receive, Selisih, dan Status.
- Shortcut Supplier Return dari selisih over delivery tersedia melalui modul return existing dan Master Return Reason.
- Procurement reconciliation, Report Procurement/Goods Receiving, export, dan Analytics dashboard memuat KPI delivery exception.
- Guardrail: tidak ada workflow utama yang diubah, tidak ada migration BA-PR-001, dan tidak ada engine baru.
- Regression: 55 tests / 552 assertions PASS; ImportExportTest 6 tests / 32 assertions PASS; view cache, build, dan `git diff --check` PASS.

## Update 2026-07-11 - UX-PATCH-001 Enterprise User Experience

- UX-PATCH-001 selesai sebagai presentation-only patch dengan status PASS.
- Global page intro, Help Panel, onboarding dengan `Jangan tampilkan lagi`, helper text, placeholders, tooltips, relation notes, disabled explanations, friendly feedback, dan responsive presentation tersedia.
- Credit Note Supplier menampilkan summary bar yang tersinkron dengan footer DataTable untuk count, initial amount, dan outstanding amount.
- Sales memakai daftar kas aktif existing dan menampilkan reminder presentation-only bila tidak ada kas aktif, dengan tautan ke Kas dan Shift.
- Tidak ada perubahan business rule, workflow, approval, governance, settlement, inventory, financial posting, audit, reporting, BI, API, database, migration, atau engine baru.
- Regression minimum: 59 tests / 480 assertions PASS. View cache, build, JavaScript parse check, browser desktop/mobile verification, dan `git diff --check` PASS.

## Status Project

Sistem berada pada status enterprise MVP lengkap. Modul inti apotek, klinik, POS, stok, transaksi, membership, warehouse, reporting, API, formatter, UI/UX, dan Receipt Engine tersedia dan terintegrasi.

Update 2026-07-11:

- BA-CR-008 Customer Return Dashboard & Business Intelligence selesai dan PASS.
- Customer Return Executive Dashboard tersedia di existing Analytics page.
- Executive summary menampilkan total return, total exchange, return value, exchange value, net sales impact, return rate, completed return, pending return, dan rejected return.
- Trend tersedia untuk Customer Return, Exchange, dan Return Value dengan grouping daily, weekly, monthly, dan yearly.
- Top Product, Top Master Return Reason, Top Cashier, dan Top Branch completion rate tersedia.
- Operational KPI menggunakan ulang Customer Return Aging KPI existing.
- Executive Insight dan Recommendation bersifat rule-based, explainable, read-only, dengan evidence dan confidence.
- Heatmap tersedia berdasarkan day, hour, dan branch; comparison bulan berjalan versus bulan sebelumnya tersedia untuk return count, return value, completion rate, dan approval SLA.
- Filter tersedia untuk period, branch, cashier, pharmacist, product, reason, dan status.
- Excel/PDF export berjalan melalui existing `ImportExportService`; registry memakai `analytics.customer-returns.dashboard` dan `analytics.customer-returns.insights`.
- Regression BA-CR-008: `AnalyticsTest` PASS dengan 4 tests / 45 assertions; `ImportExportTest` PASS dengan 6 tests / 32 assertions; regresi fokus `AnalyticsTest`, `ReportTest`, `ReturnOrderTest`, `ImportExportTest`, dan `AuditTrailTest` PASS dengan 38 tests / 348 assertions.
- Guardrail: read-only, tidak ada automation, prediction, AI/ML, DashboardEngine, BusinessIntelligenceEngine, RecommendationEngine, AnalyticsEngine, summary table, permanent cache, migration, atau perubahan business rule/transaksi/workflow/lifecycle.
- BA-CR-PATCH-001 Customer Return Operational KPI Aging selesai dan PASS.
- Customer Return Aging Summary tersedia untuk Waiting Approval, Waiting Inspection, Waiting Inventory Posting, Waiting Completion, Completed Hari Ini, dan Completed Minggu Ini.
- Operational KPI menghitung Average Approval Time, Average Inspection Time, Average Inventory Posting Time, dan Average Completion Time dari timestamp existing.
- Summary card menampilkan Waiting Approval, Waiting Inspection, Waiting Completion, dan Average Resolution Time.
- SLA sederhana tersedia dengan bucket `< 1 Hari`, `1-3 Hari`, dan `> 3 Hari`.
- Aging breakdown tersedia berdasarkan Status, Cabang, Kasir, dan Apoteker.
- Filter Apoteker ditambahkan pada Customer Return reporting.
- Customer Return Excel/PDF export memuat Aging Summary, Aging KPI, SLA, dan breakdown melalui existing `ImportExportService`.
- Existing `ReportRegistry` dan `AuditTrailService` mencatat generated, previewed, dan exported untuk `reports.customer-returns.aging`.
- Regression BA-CR-PATCH-001: `ReportTest` PASS dengan 8 tests / 96 assertions; `ImportExportTest` PASS dengan 6 tests / 32 assertions; regresi fokus `ReportTest`, `ReturnOrderTest`, `ImportExportTest`, dan `AuditTrailTest` PASS dengan 34 tests / 303 assertions.
- Guardrail: read-only, tidak ada perubahan business rule, workflow, lifecycle, approval, inspection, settlement, inventory, financial, document, Enterprise Core, engine, scheduler, summary table, permanent cache, atau migration baru.

Update 2026-07-10:

- BA-CR-006 Customer Return Governance & Lifecycle Validation selesai dan PASS.
- Customer Return lifecycle sekarang divalidasi dari Draft, Submitted, waiting approval, Approved, inspection, inventory posting, sampai Completed.
- Completed, Rejected, dan Cancelled menjadi terminal untuk normal lifecycle action.
- Inspection sebelum approval, inventory posting sebelum inspection selesai, duplicate posting, invalid approval, dan invalid transition diblokir serta diaudit.
- Completed hanya diberikan setelah settlement, approval, inspection, inventory posting, dan dokumen final inspection tercatat di DMS.
- Official Customer Return Note dan Exchange Settlement Note hanya bisa dibuat ketika lifecycle Completed dan tidak ada governance warning.
- Return UI menampilkan governance badge, governance warning list, dan warning timeline; quick action dokumen resmi disembunyikan sampai governance valid.
- Regression BA-CR-006: `GovernanceValidationTest` PASS dengan 3 tests / 4 assertions; regresi fokus `GovernanceValidationTest`, `ReturnOrderTest`, `ApprovalTest`, `StockTest`, `DocumentRegistryTest`, `ReceiptPrintTest`, dan `AuditTrailTest` PASS dengan 45 tests / 396 assertions.
- Guardrail: tidak ada GovernanceEngine, ValidationEngine, WorkflowEngine, StateMachine, atau RuleEngine baru.
- BA-CR-007 Customer Return Reporting & Net Sales Impact selesai dan PASS.
- Customer Return reporting layer tersedia di halaman report existing dengan tab Summary, Detail, Exchange, Net Sales, Kasir, Produk, Reason, dan Status.
- Summary card menampilkan total customer return, total exchange, net sales impact, return percentage, completed return, dan pending return.
- Detail report menampilkan return number, tanggal, customer, cashier, pharmacist, status, settlement, inspection, dan document status.
- Exchange report menampilkan old goods, new goods, return total, exchange total, difference, dan settlement status.
- Net Sales Impact memakai aturan `Net Sales = Sales - Customer Return` dengan existing financial record classification bila tersedia.
- Report Kasir, Produk, Master Return Reason, dan Status Lifecycle tersedia melalui existing `ReportService`.
- Filter report tersedia untuk period, branch, cashier, customer, product, status, dan return reason.
- Customer Return report export tersedia dalam CSV, Excel, dan PDF melalui existing `ImportExportService` dan permission export report.
- Existing `ReportRegistry` dan `AuditTrailService` mencatat generation, preview, dan export report.
- Regression BA-CR-007: `ReportTest` PASS dengan 7 tests / 76 assertions; `ImportExportTest` PASS dengan 6 tests / 31 assertions; regresi fokus `ReportTest`, `ReturnOrderTest`, `FinancialRecordingTest`, `ImportExportTest`, dan `AuditTrailTest` PASS dengan 40 tests / 337 assertions.
- Guardrail: tidak ada ReportEngine, AnalyticsEngine, ExportEngine, DashboardEngine, atau tabel baru.
- BA-CR-005 Customer Return Document & Signature Management selesai dan PASS.
- Official Customer Return Note dan Exchange Settlement Note tersedia melalui existing ReceiptService/PrintController.
- Nomor dokumen CRN/ESN menggunakan existing `DocumentNumberService` dan disimpan stabil pada `return_orders`.
- Dokumen mencakup item retur, item exchange, settlement, approval, inspection, dan signature block.
- Signature memakai existing Document Signature; Owner muncul conditional bila owner approval terjadi.
- Existing `DocumentRegistryService` menyimpan document type, source transaction, version, storage path PDF, metadata, dan print history.
- Audit trail mencatat generated, previewed, printed, exported PDF, dan reprinted untuk Customer Return document.
- Regression BA-CR-005: `ReturnOrderTest`, `ReceiptPrintTest`, `DocumentRegistryTest`, `PrintHistoryTest`, dan `AuditTrailTest` PASS dengan 29 tests / 327 assertions.
- Guardrail: tidak ada DocumentEngine, PDFEngine, PrintEngine, SignatureEngine, ReceiptEngine baru, atau TemplateEngine.
- BA-CR-004 Customer Return Inspection & Stock Disposition selesai dan PASS.
- Customer Return approved sekarang wajib melalui inspection sebelum inventory posting.
- Approval Customer Return tidak lagi langsung menaikkan stok; stok bergerak saat inspection completed.
- Inspection dilakukan per item dengan hasil `LAYAK_JUAL`, `KARANTINA`, atau `MUSNAH`.
- `LAYAK_JUAL` dikembalikan ke stok melalui existing `InventoryEngine`; `KARANTINA` masuk warehouse/lokasi existing; `MUSNAH` dicatat tanpa penghapusan stok langsung.
- Return UI menampilkan Inspection Card, disposition summary, item result, disposition, dan note.
- Existing `DocumentRegistryService` mendaftarkan metadata inspection, dan BA-CR-005 memakai DMS yang sama untuk Customer Return Note serta Exchange Settlement Note.
- Regression BA-CR-004: `ReturnOrderTest`, `StockTest`, `AuditTrailTest`, `DocumentRegistryTest`, `OpeningStockTest`, `ApprovalTest`, dan `FinancialRecordingTest` PASS dengan 49 tests / 383 assertions. Tidak ada file `InventoryTest` terpisah di repository; cakupan inventory berjalan melalui `StockTest` dan `OpeningStockTest`.
- Guardrail: tidak ada InspectionEngine, StockDispositionEngine, InventoryEngine baru, WarehouseEngine baru, atau QualityControlEngine.
- BA-CR-003 Customer Return Approval Workflow selesai dan PASS.
- Customer Return sekarang berjalan Draft -> Submitted -> Waiting Pharmacist Approval -> Waiting Owner Approval jika melebihi threshold -> Approved / Rejected / Cancelled.
- Approval apoteker dan owner menggunakan existing `ApprovalEngine`, `ApprovalRequest`, Approval Matrix, dan Approval page.
- System Setting baru menampung `customer_return_requires_pharmacist`, `customer_return_requires_owner`, dan `customer_return_owner_threshold`.
- `ReturnOrderPolicy` dan service menolak creator untuk approve Customer Return miliknya sendiri.
- Return UI menampilkan Approval Timeline, Approval Status Badge, Current Approver, Approval Progress, dan Approval History.
- Return dashboard menampilkan Waiting Pharmacist Approval, Waiting Owner Approval, Approved Today, dan Rejected Today.
- Regression BA-CR-003: `ReturnOrderTest`, `ApprovalTest`, `AuditTrailTest`, `SystemSettingTest`, `SaleTest`, dan `FinancialRecordingTest` PASS dengan 51 tests / 330 assertions. Tidak ada file `PolicyTest` terpisah di repository; policy coverage berjalan melalui `ReturnOrderTest` dan `ApprovalTest`.
- Guardrail: tidak ada CustomerReturnApprovalEngine, WorkflowEngine, replacement ApprovalEngine, NotificationEngine, atau RuleEngine. Inspection dan stock disposition tetap out of scope BA-CR-003.
- BA-CR-002 Exchange Settlement & Difference Handling selesai dan PASS.
- Customer Return sekarang menghitung Return Total, Exchange Total, Difference, Difference Type, dan Settlement Status otomatis.
- Exchange Sale wajib paid, valid, tidak void/cancel, cabang sama, dan pasien sama jika source Sale punya pasien.
- More expensive exchange dicatat sebagai difference payment; cheaper exchange dicatat sebagai refund difference tanpa auto refund; equal exchange menjadi balanced.
- Exchange Summary Card, Exchange Detail, dan Customer Return Note sudah menampilkan settlement.
- Regression BA-CR-002: `ReturnOrderTest`, `SaleTest`, `FinancialRecordingTest`, `AuditTrailTest`, dan `DocumentRegistryTest` PASS dengan 42 tests / 296 assertions. Tidak ada file `TaxTest` terpisah di repository; cakupan prorata pajak retur berjalan melalui `TaxEngine` dalam `ReturnOrderTest`.
- Guardrail: tidak ada engine baru, inventory flow tidak berubah, dan Supplier Return business rule tetap kompatibel.
- BA-CR-001 Customer Return Eligibility & Same-Day Policy selesai dan PASS.
- Customer Return sekarang memvalidasi invoice paid/non-void, same-day/window policy, checklist dokumen, reason master, dan qty returnable.
- System Setting baru menampung policy customer return dan dibaca melalui existing `PolicyEngine`.
- Audit trail mencatat eligibility checked, checklist completed, eligibility failed, invoice validation failed, dan same-day validation failed.
- Regression BA-CR-001: `ReturnOrderTest`, `SaleTest`, `StockTest`, `FinancialRecordingTest`, `AuditTrailTest`, `DocumentRegistryTest`, dan `SystemSettingTest` PASS dengan 54 tests / 352 assertions.
- Guardrail: tidak ada engine baru, tidak ada architecture change, dan Supplier Return business rule tetap kompatibel.

Update 2026-07-09:

- Post Baseline Enhancement Phase 1 selesai dan PASS.
- Credit Note Supplier table, Return form UX, Document Template Management, print-preview Excel download, dan Universal Export list/detail telah disinkronkan dengan source code.
- Regression target: `CreditNoteTest`, `DocumentTemplateTest`, dan `ImportExportTest` PASS dengan 12 tests / 67 assertions.
- Extended regression: Purchase, Return, Credit Note, Supplier Debt, Document Registry, Document Template, Report Governance, Report, Analytics, Import Export, dan Authentication PASS dengan 71 tests / 501 assertions.
- Full backend regression: `php artisan test` PASS dengan 317 tests / 1938 assertions.
- Frontend production build: `npm.cmd run build` PASS dengan warning chunk size Vite non-blocking.

Kondisi teknis:

- Laravel application berjalan dengan service layer.
- CRUD utama memakai AJAX, DataTables server-side, Form Request, Policy/Permission.
- Database memiliki migration, seeder, factory, foreign key, index, dan constraint.
- Automated test suite tersedia.
- Build frontend tersedia melalui Vite.

## Modul Tersedia

Authentication dan access:

- Login, logout, remember me.
- Password reset.
- Forced password change.
- Session timeout.
- Login history.
- Role dan permission granular.
- Policy per model.

Master data:

- Cabang dan jam operasional.
- User dan mapping role/cabang.
- Dokter dan jadwal.
- Apoteker, SIP history, dokumen.
- Supplier.
- Produk, kategori, golongan, bentuk sediaan, satuan, manufacturer.
- Warehouse dan mapping cabang.

Inventory dan transaksi:

- Stock, stock movement, adjustment, opname.
- Stock adjustment approval.
- Stock opname difference approval.
- FEFO stock selection.
- Pembelian dan penerimaan barang.
- Penjualan/POS.
- Split payment.
- Retur penjualan via exchange dan retur pembelian.
- Shift session.
- Cash session.
- Warehouse transfer.
- Supplier debt.
- Patient receivable.

Klinik:

- Pasien dan kunjungan.
- Antrian pasien.
- Pemeriksaan.
- Rekam medis.
- Attachment dan audit rekam medis.
- Resep dan verifikasi apoteker.
- Generate resep dari pemeriksaan.
- Sale draft dari resep.

Commercial:

- Membership level.
- Patient membership.
- Membership history.
- Loyalty point.
- Promotion.

Reporting dan system:

- Dashboard.
- Analytics.
- Report summary.
- Sales export.
- Sales report gross/Customer Return/net sales.
- Customer Return Report dan Customer Return CSV export.
- Low stock dan near expiry.
- Supplier Account Statement read-only inquiry untuk supplier debt, credit note, purchase, supplier return, aging, timeline, dan ledger.
- Import/export.
- System setting.
- Database backup/restore.
- Health/readiness endpoint.
- Security header middleware.
- Production backup scheduler command.
- Structured operational log channels.
- Formatter global.
- API v1.
- Receipt Engine.
- Business adjustment policy foundation.
- Pricing engine.
- Inventory engine.
- Approval matrix foundation dan approval request flow.
- Customer type management.
- Customer type pricing.
- Default NAKES discount via System Setting.
- Product-supplier price history.
- Supplier comparison insight.
- Product classification policy.
- Supplier PKP purchase tax policy.
- Product bonus supplier DB readiness.
- Stock-minus policy enforcement.
- Prescription policy enforcement.
- Prescription/non-prescription transaction separation.

## Modul Belum Tersedia

Modul yang belum tersedia sebagai fitur lengkap:

- Accounting/general ledger.
- Chart of account.
- Bank reconciliation.
- Purchase planning otomatis.
- Notification center realtime.
- API write endpoints untuk seluruh transaksi.
- Dedicated printer bridge daemon.
- Multi-company tenant isolation.

## Technical Debt

- Bundle JavaScript production masih besar dan dapat dioptimalkan dengan code splitting.
- Beberapa nama tabel/model masih memakai istilah `medicine` untuk konsep produk; ini dipertahankan sebagai naming database aplikasi saat ini.
- API v1 masih berfokus pada read endpoints.
- Code splitting frontend dapat dibuat lebih agresif bila traffic dan halaman makin besar.
- Print network memakai socket sederhana; beberapa hardware dapat membutuhkan bridge khusus.

## Known Issue

- Route preview/print web membutuhkan session login aktif.
- Network printer bergantung pada host/port dan izin jaringan.
- PDF panjang membutuhkan memory memadai; service sudah menyiapkan memory guard.
- Browser print tetap bergantung pada perilaku print dialog browser dan driver printer lokal.
- Production health/readiness harus dimonitor oleh platform deployment.

## Quality Gate

Command verifikasi:

```bash
php artisan test
npm run build
```

Status verifikasi terakhir:

- Production readiness targeted test passed: 4 tests, 37 assertions.
- Business adjustment targeted test passed: 7 tests, 47 assertions.
- Customer type targeted test passed: 5 tests, 20 assertions.
- Report targeted test passed: 6 tests, 33 assertions.
- Purchase and sale regression targeted tests passed: 19 tests, 101 assertions.
- Stock, return, medicine, and system setting targeted tests passed.
- Backend test suite passed: 317 tests, 1938 assertions.
- Vite build passed dengan warning chunk size.
- Receipt print test passed.
- Receipt PDF sample valid: satu halaman untuk struk pendek, QR tampil, sisi kanan tidak terpotong.
- Post Baseline Enhancement Phase 1 full backend suite passed: 317 tests, 1938 assertions.
- Frontend production build passed via `npm.cmd run build` dengan warning chunk size Vite.
- BA-CR-008 targeted regression passed: 38 tests, 348 assertions.
- BA-CR-PATCH-001 targeted regression passed: 34 tests, 303 assertions.
- BA-CR-007 targeted regression passed: 40 tests, 337 assertions.

## Rencana Pengembangan Berikutnya

Prioritas:

1. API write endpoints untuk mobile/integrasi.
2. Accounting module.
3. Notification scheduler untuk low stock, expiry, hutang/piutang jatuh tempo.
4. Print bridge untuk hardware printer khusus.
5. Background job untuk report berat.
6. Procurement suggestion dan inventory forecasting.
