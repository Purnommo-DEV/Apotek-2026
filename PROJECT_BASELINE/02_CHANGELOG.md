# 02 - Changelog

All notable official changes to this project are documented here. Do not delete historical entries.

## [v2.3 / ERP-V23-004 Procurement Letter Type] - 2026-08-05

### Implemented

- Added the versioned `ProcurementLetterType` enum and additive nullable
  `purchase_orders.procurement_letter_type` column with historical backfill.
- Made the Purchase Order field the only template-resolution input for Regular,
  Precursor, Alkes, and BMHP operational letters.
- Preserved existing `procurement_letter_id` behavior for document numbering.
- Added required form selection, submit/approve/print guardrails, nonblocking
  product-composition warning, colored list badge, and detail visibility.

### Verified

- Purchase regression: 28 tests and 291 assertions PASS.
- Full PHP 8.3 regression: 640 tests and 5,457 assertions PASS.
- Desktop and mobile browser QA passed with zero console errors or warnings;
  QA also corrected stale regulatory wording on the operational print panel.
- Blade cache, PHP/JavaScript syntax, and Vite 88-module production build: PASS.
- Additive migration ran successfully; 505 historical Purchase Orders were
  backfilled and no `procurement_letter_type` remains empty.
- Explicit Purchase Order selection wins over Procurement Letter category and
  mixed Product Type composition.
- Regulatory Rule/Assignment queries and package/instance mutations: ZERO.
- Approval transition, financial, inventory, route, and API URL changes: NONE.

### Decision

- Procurement Letter Type: IMPLEMENTED.
- Purchase Order Document Resolution: VERIFIED.
- Operational Document Architecture and Enterprise Document Platform: VERIFIED.
- ERP v2.3 Procurement Letter Type: COMPLETE.

## [v2.3 / ERP-V23-003 Document Routing Refactor] - 2026-08-05

### Implemented

- Reclassified the four Atlas Farma Purchase Order letters as internal
  operational documents based on the Product Owner decision.
- Routed Purchase Order prepare/generate directly through an operational
  snapshot adapter and the existing Document Platform Template Resolver.
- Added deterministic routing for Regular, Precursor/Obat Tertentu, Alkes,
  BMHP, and combined Alkes-BMHP Purchase Orders.
- Removed frontend coupling to Regulatory blocker wording while preserving
  existing route, response, permission, template, renderer, and audit contracts.

### Verified

- Four-template PDF, XLSX, and Print Friendly output with zero Regulatory Rules
  and zero Product Assignments: 2 tests and 126 assertions PASS.
- Document Platform, Purchase, Regulatory, operational routing, renderer, and
  architecture regression: 88 tests and 832 assertions PASS.
- PHP 8.3 full regression with a temporary clock pin limited to three known
  July 2026 calendar-sensitive methods: 638 tests and 5,421 assertions PASS.
  Temporary clock lines were removed before closing the change set.
- PHP lint, JavaScript syntax, Blade cache, Vite 88-module production build,
  and `git diff --check`: PASS.
- Regulatory rules, assignments, product profiles, packages, and instances are
  not queried by the Purchase Order operational route.
- Regulatory package/instance mutation, business rule, workflow, database,
  migration, API, financial, and inventory impact: NONE.

### Decision

- Operational Document Routing: VERIFIED.
- Regulatory Platform: PRESERVED.
- Purchase Order Printing: VERIFIED.
- ERP v2.3 Document Routing: COMPLETE.

## [v2.3 / ERP-V23-002 Regulatory Master Onboarding] - 2026-08-05

### Implemented

- Added permission-gated Master Data > Regulatory Assignment using the
  existing RegulatoryAssignment entity and RegulatoryMasterService.
- Added product readiness, search/filter, versioned Draft creation, evidence
  capture, review, human activation, immutable active history, and reasoned
  suspension without adding a schema or engine.
- Aligned assignment readiness and default effective date with the existing
  operational timezone, including an Indonesian day-boundary regression.
- Translated Active Set and product-assignment reason codes into actionable
  Indonesian Purchase Order messages while retaining technical log evidence.

### Verified

- Assignment UI permission, empty Active Set, direct-activation rejection,
  Draft -> Under Review -> Active lifecycle, verification metadata, and
  Purchase Order document unblocking: PASS.
- Regulatory focused regression: 14 tests and 141 assertions PASS.
- PHP 8.3 full regression with a temporary clock pin limited to three known
  legacy calendar-sensitive methods: 636 tests and 5,287 assertions PASS.
  Temporary clock lines were removed before closing the change set.
- Desktop 1440 x 900 and mobile 390 x 844 browser QA, JavaScript syntax,
  Vite 88-module production build, PHP lint, and formatting: PASS.

### Decision

- Enterprise Regulatory Master Onboarding: IMPLEMENTED.
- Regulatory Assignment Management and Regulatory UX: VERIFIED.
- Regulatory Resolver, Rules, Engine, Document Platform, Policy Engine,
  workflow, business rule, database schema, migration, existing API,
  financial recording, and inventory recording impact: NONE.
- Local live legal onboarding remains HOLD because its 22 products and 505
  Purchase Orders still have no verified Regulatory Master or Assignment data.

## [v2.3 / ERP-V23-001A Official Template Refinement] - 2026-08-01

### Refined

- Regular, Alkes, dan BMHP sekarang memakai hanya formulir pertama dari master
  Excel dua-up: satu PDF, satu halaman, satu surat pesanan resmi.
- Prekursor tetap memakai satu formulir master dan seluruh empat tipe template
  menggunakan layout immutable `atlas-farma-official-v1.1`.
- Signature APJ PNG transparan diambil dari `DocumentSignature` dan public
  storage existing, diikat ke canonical snapshot melalui hash dan effective
  date, lalu dipakai bersama oleh XLSX, PDF, dan Print Friendly.
- Signature invalid atau tidak tersedia tetap menghasilkan area signature
  kosong, tanpa gambar dummy atau perubahan workflow.

### Verified

- Four-type artifact matrix: 4 PDF satu halaman, 4 XLSX satu sheet, content
  hash parity PASS, dan signature evidence PASS.
- Browser Document Platform preview dan Cetak Browser: PASS; browser log
  error/warning: 0.
- Focused regression: 83 test, 667 assertion PASS.
- PHP 8.3 full regression dengan clock legacy selektif: 633 test, 5.256
  assertion PASS. Clock pin sementara dihapus sebelum change set ditutup.
- PHP lint, Blade cache, Vite production build, dan `git diff --check`: PASS.

### Decision

- Enterprise Regulatory Document Templates: IMPLEMENTED.
- Official Template Compliance: VERIFIED.
- Visual Compliance, Print Compliance, dan PDF Compliance: PASS.
- Business rule, workflow, database, migration, API, route, dan Regulatory
  Engine impact: NONE.

## [v2.3 / ERP-V23-001A Official Document Platform UI Integration] - 2026-08-01

### Integrated

- Added a permission-gated `Cetak Surat Pesanan` entry point to Purchase Order
  detail and list actions.
- Reused the existing Regulatory Resolver and Document Platform endpoints to
  render every automatically resolved package document in one modal.
- Added Preview Surat, Download PDF, Download Excel, and authenticated Browser
  Print actions without adding a route, API contract, engine, or workflow.

### Remediated

- Aligned Purchase Order UI adapter requests with the canonical snapshot
  provider intent.
- Preserved immutable document replay across repeated preview and generation
  by reusing the stored canonical snapshot only for an identical source type,
  source ID, and source version; changed sources remain fail-closed.

### Verified

- End-to-end lifecycle from Purchase Order through issue, official numbering,
  PDF, XLSX, and Print: 1 test and 52 assertions PASS.
- Purchase, Regulatory, Document Platform, architecture, and renderer focused
  regression: 81 tests and 654 assertions PASS.
- PHP 8.3 full regression with only three legacy calendar-sensitive methods
  pinned to the repository's July 2026 baseline: 631 tests and 5,243
  assertions PASS. The temporary clock hook is not part of this change set.
- Browser visual QA, one-page PDF render, OpenXML workbook, automatic mixed-PO
  split, permission gates, and no Purchase/Inventory/Financial mutation PASS.

### Decision

- Document Platform UI and Purchase Order Integration: VERIFIED.
- End-to-End Official Regulatory Printing: READY.
- Database, migration, route, API, workflow, business rule, financial,
  inventory, and Regulatory Engine impact: NONE.

## [v2.3 / ERP-V23-001 Official Regulatory Document Templates] - 2026-08-01

### Implemented

- Replicated the two official Apotek Atlas Farma Excel masters for Regular Drug,
  Medical Device, BMHP, and Precursor order documents.
- Added immutable effective-dated template version `2.3.0` while preserving
  historical template versions and existing automatic resolution.
- Reused the canonical projection, PhpSpreadsheet XLSX/PDF adapters, TCPDF,
  Print Friendly renderer, numbering, registry, storage, and audit lifecycle.

### Remediated

- Closed PDF overflow and blank-page defects caused by Excel cell overflow,
  vertical merged headers, and TCPDF line-height behavior.
- Added exact page-count, layout, mapping, pagination, registry, and
  compatibility regression coverage.

### Verified

- Document Platform, Regulatory, Registry, and Import/Export focused
  regression: 80 tests and 528 assertions PASS.
- PHP 8.3 full regression with only three legacy calendar-sensitive methods
  pinned to the repository's July 2026 baseline: 630 tests and 5,182
  assertions PASS. The temporary clock hook is not part of this change set.
- Blade compile, PHP formatting, and the 88-module Vite production build PASS.
- Visual evidence confirms one-page Folio Regular and one-page Letter
  Precursor output without a blank trailing page.

### Decision

- Enterprise Regulatory Document Templates: IMPLEMENTED.
- Official Template, Visual, Print, and PDF Compliance: PASS.
- Workflow, business rule, database, API, route, controller, and Regulatory
  Engine impact: NONE.

## [v2.2 / ERP-V22-009 Exploratory Chaos Simulation] - 2026-07-29

### Validated

- Preserved the live greenfield business database and completed 109 adversarial
  application scenarios covering repeated actions, session interruption,
  navigation, invalid workflow, extreme values, dashboard, reporting, and
  integrity reconciliation.
- Completed 5,111 isolated concurrency attempts across document numbering,
  idempotency, POS, approval, receiving, return, inventory, payment, cash
  closing, dashboard, reporting, backup/recovery, and regulatory documents.
- Verified 29/29 final live integrity gates, PHP 8.3 full regression with
  620 tests and 5,112 assertions, production build, security audits, and a
  final recovery-set checksum.

### Remediated

- Closed a High-severity Cash Session stale-state race by moving close,
  approve, and reject validation into row-locked database transactions.
- Closed a Minor UX issue by changing the empty Return Status report filter
  label from `Impact` to `Semua status`.
- Added focused regression, live chaos, and concurrency harnesses for the
  discovered defects and all mandatory paired workloads.

### Decision

- Enterprise Exploratory Simulation: PASS.
- Enterprise Chaos, Edge Case, Concurrency, UX, Reliability, and Stability:
  VERIFIED.
- Enterprise ERP v2.2 software scope: COMPLETE.
- Production GO-LIVE: NO pending the existing regulatory, human sign-off, and
  production infrastructure gates.

## [v2.2.0-rc.1 / ERP-V22-RC1 Release Candidate] - 2026-07-28

### Prepared

- Created immutable RC1 source branch and annotated release tag.
- Added root `VERSION`, machine-readable version manifest, frozen dependency
  and environment hashes, verified Vite build hashes, release manifest,
  deployment checklist, rollback checklist, environment checklist, and final
  release checklist.
- Removed tracked runtime database, local package store, logs, compiled views,
  backup archives, PID, error dump, and temporary images from release source.
- Preserved local historical runtime evidence outside the source package and
  relocated referenced regulatory visual evidence into `PROJECT_BASELINE`.

### Verified

- Composer validate/install and non-dev platform requirements PASS.
- npm clean install and Vite 88-module production build PASS.
- Laravel optimize/cache build PASS.
- Composer audit: 0 advisory.
- npm audit: 0 vulnerability.
- Fresh migration/seed: 72 migrations PASS on SQLite in-memory.
- Live migration status: 72 Ran, 0 pending.
- Business reconciliation: 28/28 PASS.
- Focused security: 73 tests, 484 assertions, PASS.
- Focused recovery/readiness: 41 tests, 324 assertions, PASS.
- Final full regression: 619 tests, 5,108 assertions, PASS.

### Defect

- Closed RC1-DEF-001: recovery verification tests assumed exactly one globally
  reconciled item. Assertions now preserve exact target state verification and
  permit the recovery service to reconcile additional eligible orphan work.
  Application recovery behavior did not change.

### Decision

- Enterprise ERP v2.2 Release Candidate: APPROVED.
- Version: `2.2.0-rc.1`.
- Deployment package: READY.
- Ready for controlled production deployment: YES.
- Ready for production business traffic: NO.
- GO-LIVE APPROVED: NO pending all ERP-V22-006 exit gates.

## [v2.2 / ERP-V22-006 Enterprise Production Certification] - 2026-07-28

### Audited

- Audited architecture, source, security, finance, inventory, regulatory,
  document platform, performance, recovery, observability, operations,
  documentation, and release readiness against the current implementation.
- Reconciled the local business dataset through 28/28 integrity checks and
  confirmed zero stock, ledger, financial formula, report, dashboard, approval,
  and document-number mismatch.
- Revalidated the isolated regulatory sandbox with 1,000 Purchase Orders,
  complete shadow parity, three render formats, stress, negative, concurrency,
  and integrity evidence.
- Ran the complete PHP 8.3 regression: 619 tests and 5,105 assertions passed.

### Remediated

- Updated vulnerable locked dependencies: `dompdf/dompdf` 3.1.6,
  `guzzlehttp/guzzle` 7.15.2, `guzzlehttp/promises` 2.5.1,
  `guzzlehttp/psr7` 2.13.0, `concurrently` 9.2.4, `postcss` 8.5.23,
  `shell-quote` 1.9.0, and `nanoid` 3.3.16.
- Added fail-safe Regulatory and Document Platform environment variables to
  `.env.example`.
- Synchronized the current project status, release note, EDD index, and
  certification report while preserving earlier entries as historical evidence.

### Decision

- Production Technical Certification: PASS.
- Production Operational Certification: PASS.
- Production Legal Certification: PENDING HUMAN APPROVAL.
- Overall Production Status: CONDITIONAL GO.
- GO-LIVE APPROVED: NO until real regulatory master data, live parity,
  APA/APJ and business sign-off, production environment acceptance, and a clean
  tagged release are evidenced.

## [v2.0.0 / ERP-CON-001 Concurrency Certification] - 2026-07-14

### Validated

- Menjalankan 150 synchronized parallel request attempts pada procurement, POS,
  inventory, financial, approval, return, API read, dan export melalui disposable
  MySQL 8.4.9 dengan isolation `REPEATABLE-READ`.
- Memverifikasi atomic rollback, dirty-read isolation, negative balance, movement
  arithmetic, official number uniqueness, dan foreign-key orphan.
- Menjalankan focused serial regression lintas sembilan suite setelah workload.

### Findings

    Critical: 0
    High: 11 open
    Medium: 1 open
    Unhandled exception: 9
    Duplicate financial record: 11 surplus
    Duplicate stock movement: 3 surplus
    Logical over-allocation: Supplier Return 10 against source 5
    Negative stock/outstanding/Credit Note balance: 0
    Structural orphan/movement arithmetic mismatch: 0
    Focused serial regression: 106 passed (1050 assertions)

### Decision

- FAIL / GO-LIVE HOLD / concurrency remediation required.
- Previous operational rehearsal remains historical PASS, tetapi traffic-readiness
  recommendation ditangguhkan oleh latest concurrency safety gate.
- Validation and documentation only; no product source, migration, active database,
  business rule, workflow, API contract, architecture, engine, or bug-fix change.

## [v2.0.0 / ERP-OPS-TEST-001 Full Operational Flow Validation] - 2026-07-14

### Validated

- Menjalankan gladi bersih lintas master, procurement, inventory, sales, customer
  return, supplier return, payment, financial, dashboard, analytics, report,
  export, print, audit, document registry, API, security, edge, dan negative flow.
- Memvalidasi runtime web pada 19 layar operasional serta authentication guard,
  dashboard, dan API token lifecycle pada environment SQLite disposable.
- Memeriksa konsistensi movement, stock, payment, financial posting, nomor dokumen,
  foreign key, audit, login history, dan revoked token.

### Evidence

    Operational scenarios: 268 passed, 0 failure
    Automated operational regression: 235 passed (2098 assertions)
    Runtime web/exploratory: 22 passed
    API positive/negative: 11 passed
    Consistency: 55 checks, 0 anomaly
    Browser/server error, warning, HTTP 500: 0
    Product bug register: empty

### Decision

- PASS / GO-LIVE OPERATIONAL REHEARSAL COMPLETE.
- Application is ready for controlled deployment; target environment and physical
  device/payment smoke remain mandatory traffic-activation controls.
- Documentation-only validation; no source, migration, active database, business
  rule, workflow, API, architecture, engine, or bug-fix change.

## [v2.0.0 / ERP-CERT-001 V2 Final Executive Recertification] - 2026-07-14

### Recertified

- Memverifikasi CERT-SEC-001 CLOSED melalui branch isolation, API/resource ownership,
  attachment IDOR, policy, query, dan direct-service no-side-effect evidence.
- Memverifikasi CERT-SEC-002 CLOSED melalui finite scoped token, force-password API
  guard, revoke, ability plus permission, rate limit, Login History, dan Audit Trail.
- Memverifikasi ulang business rule, workflow, financial, inventory, dashboard,
  reporting, export, role, permission, architecture, dan Business Simulation.
- Menjalankan 493 read-only integrity checks tanpa orphan, duplicate, negative
  stock/outstanding/financial, atau domain anomaly.

### Evidence

    Security focused: 81 passed (480 assertions)
    Business/reporting focused: 156 passed (1642 assertions)
    Full regression: 408 passed (3116 assertions), 0 failure
    Data integrity: 493 checks, 0 anomaly
    Migration: 67 ran, 0 pending
    Composer/npm vulnerability: 0
    PHP lint: 662 files, 0 failure
    Pint, Composer validation/platform, Vite 88 modules, git diff check: PASS

### Decision

- Production Readiness Score: 97/100.
- GO-LIVE READY WITH ACCEPTED DEVIATION.
- Enterprise ERP v2.0.0 Production Baseline APPROVED.
- Release, Feature Freeze, dan Deployment APPROVED.
- Target environment remains POST DEPLOYMENT VALIDATION REQUIRED and is nonblocking
  to application certification.
- Recertification changed documentation only; no source, migration, database,
  business rule, workflow, API, architecture, or engine change.

## [v1.8.1 Candidate / ERP-SEC-001 Enterprise ERP Security Hardening] - 2026-07-14

### Security Remediation

- Menutup CERT-SEC-001 melalui branch ownership scope, input middleware, policy,
  controller Gate, dan direct service actor guard.
- Menutup CERT-SEC-002 melalui finite ability-specific API token, force-password
  guard, revoke lifecycle, Login History, Audit Trail, dan auth throttling.
- Menutup exploratory findings pada child/derived ownership, clinical PII,
  user/role escalation, approval context, global master service, attachment IDOR,
  public sensitive files, foreign key injection, dan service-level upload validation.
- Memindahkan jalur attachment medis, purchase receipt, supplier return, dan customer
  return inspection ke private local storage.
- Menambahkan command security:private-attachments dengan mode dry-run untuk
  relokasi file legacy tanpa migration database.

### Architecture Decision

- Authorization menggunakan defense in depth pada route/middleware, controller,
  policy, service, model/query, export, print, dashboard, API, dan attachment.
- Reuse Laravel Gate, policy, scopes, filesystem, rate limiter, Login History, Audit
  Trail, dan engine/service existing.
- Tidak membuat SecurityEngine, AuthorizationEngine, BranchEngine, ApiEngine, atau
  business engine baru.

### Verification

    ERP-SEC-001 dedicated: 13 passed (97 assertions)
    Focused affected: 125 passed (1187 assertions)
    Full regression: 408 passed (3116 assertions), 0 failure
    Post-format affected: 118 passed (697 assertions)
    PHP lint: 659 files PASS
    Pint, Composer validate, Vite 88 modules, git diff check: PASS
    Composer advisory: 0
    npm vulnerability at High threshold: 0
    Sensitive attachment relocation in current workspace: 0 file pending

### Decision

- PASS; Critical open 0 dan High open 0 dalam scope audit aplikasi.
- Ready for ERP-CERT-001 recertification.
- Production remains HOLD until formal recertification and environment validation.
- Tidak ada perubahan business rule, workflow, financial, inventory, procurement,
  database structure, migration, atau API contract existing.

## [Certification / ERP-CERT-001 Final Production Certification] - 2026-07-14

### Validated

- Full regression 395 tests / 3019 assertions PASS.
- Focused business 111 tests / 1173 assertions PASS.
- Dashboard/report/export/print 42 tests / 512 assertions PASS.
- MySQL 406 read-only integrity checks PASS with 0 anomaly.
- Composer and npm dependency audits report 0 vulnerability.
- PDF 2.000-row boundary PASS; 2.001-row explicit fail-fast AAD PASS.

### Certification Findings

- `CERT-SEC-001` High: API and non-procurement branch authorization are not applied
  consistently; cross-branch read and Sale/Stock/Financial mutation reproduced.
- `CERT-SEC-002` Medium: API forced-password, token expiry/ability, and login-audit
  lifecycle do not match web controls.
- Production infrastructure remains POST DEPLOYMENT VALIDATION REQUIRED.

### Decision

- Overall score: 83/100.
- GO-LIVE HOLD; v1.8.0 is not approved as Production Baseline.
- Feature freeze remains active.
- Certification made no source, migration, database, business rule, workflow, API,
  or engine change.

## [Unreleased / ERP-PATCH-002 Enterprise ERP Business Quality Closure] - 2026-07-14

### Fixed

- Menutup bypass produk inactive pada PR, PO, POS, preview, dan active API catalog.
- Menutup bypass supplier inactive pada PO request dan direct service.
- Menolak Goods Receiving non-good dan expired-at-receipt sebelum inventory mutation.
- Membatasi Credit Note agar tidak melebihi locked Return Order subtotal.
- Mengecualikan expired stock dari operational API, dashboard, analytics, report, dan
  Purchase Request insight.
- Mengganti failure PDF large dataset dengan fail-fast operating model yang eksplisit;
  XLSX tetap lengkap dan tidak ada silent truncation.

### Architecture Decision

- PDF sinkron didukung sampai 2.000 data row. Dataset lebih besar memakai filter atau
  XLSX lengkap. Async PDF menjadi enhancement terpisah bila dibutuhkan.
- Tetap memakai request, service, Inventory Engine, financial flow, PhpSpreadsheet,
  PDF writer, dashboard, report, dan audit components existing.

### Verification

    ERP-PATCH-002: 6 passed (84 assertions)
    Focused affected regression: 95 passed, 0 failure
    Full regression: 395 passed (3019 assertions), 0 failure
    MySQL integrity: 35 checks, 0 anomaly
    Migration: 67 ran, 0 pending; no patch migration
    Vite 88 modules, Blade, Composer: PASS

### Status

- 3 Critical closed; 0 open.
- 3 High closed; 0 open.
- ERP-BS-001 v1.1 PASS; ready for ERP-CERT-001.

## [Unreleased / ERP-PATCH-001 Final Certification Blocker Resolution] - 2026-07-13

### Added

- Menambahkan system role `purchasing` melalui mekanisme RBAC dan seeder existing.
- Menyinkronkan 27 permission existing untuk procurement operation dan supporting
  master readonly.
- Menambahkan regression untuk exact permission list, allowed/denied route boundary,
  dan least-privilege role behavior.

### Architecture Decision

- Rack tetap menjadi atribut Master Product.
- Tax tetap memakai TaxClass, System Setting, PolicyEngine, dan TaxEngine existing.
- Payment Method tetap menjadi controlled enum/validated option existing.
- Ketiganya berstatus Accepted Existing Design; tidak dibuat standalone CRUD.

### Verification

    RolePermissionTest: 13 passed (75 assertions)
    Master and role focused regression: 45 passed (270 assertions)
    Full regression: 389 passed (2935 assertions), 0 failure
    Master integrity: 24 checks, 0 anomaly
    Chromium desktop/mobile: 12 combinations PASS, no browser log issue

### Guardrail

- Tidak ada business rule, workflow, approval flow, financial, inventory,
  procurement rule, API, route, service, policy, database, migration, atau engine
  change.
- ERP-PATCH-001 PASS / CLOSED; project ready for ERP-CERT-001, tetapi belum otomatis
  dinyatakan production GO-LIVE READY.

## [Unreleased / ERP-E2E-001 Enterprise ERP Master Certification] - 2026-07-13

### Stabilized

- Menghapus silent export truncation pada list procurement/document dan memastikan
  5.001 Purchase Request tetap diekspor lengkap.
- Mengganti per-supplier dan per-Credit-Note aggregate query dengan eager aggregate
  pada export existing.
- Mengoptimalkan XLSX dengan bulk write, range styling, dan bounded column widths;
  20.000 rows lulus dengan data lengkap.
- Memperbaiki horizontal overflow halaman report pada laptop, tablet, dan mobile.

### Certification

- Full regression PASS: 386 tests, 2.908 assertions, 0 failure.
- Data integrity, financial consistency, inventory consistency, application security,
  dependency audit, build, dan Chromium-compatible responsive matrix PASS.
- Strict certification FAIL / NO-GO karena large PDF 5.000 rows OOM, role
  `purchasing` belum tersedia, standalone master scope gap, vendor-browser evidence,
  dan production-environment evidence belum lengkap.

### Guardrail

- Tidak ada fitur bisnis, business rule, workflow, approval, migration, database
  structure, API/route, atau engine baru.
- Release baseline tetap v1.8.0 dan tidak ditandai sebagai Production Baseline.

## [v1.8.0 / BA-PROC-001 Enterprise Procurement Command Center] - 2026-07-13

### Implemented

- Menambahkan Dashboard Procurement readonly sebagai executive command center.
- Menambahkan KPI, summary hari/bulan, pipeline, module health, outstanding, payment health, aging, supplier performance, top product, trend, stock health, Quick Access, insight, dan recommendation.
- Menambahkan filter cabang/tanggal/interval serta branch isolation.
- Menambahkan Excel, PDF, preview, print, Document Registry, report governance, dan audit melalui service existing.

### Migration

- None.
- Tidak ada tabel, kolom, index, cache, scheduler, atau permission baru.

### Guardrail

- Seluruh dashboard bersifat GET dan readonly.
- Tidak ada workflow, business rule, approval, financial, inventory, API, atau service contract existing yang diubah.
- Tidak dibuat Procurement, Dashboard, BI, Analytics, Query, Recommendation, Report, atau Export Engine baru.

### Verification

    ProcurementDashboardTest: 4 passed (62 assertions)
    Focused cross-module regression: 95 passed (1053 assertions)
    PHP, Pint, Blade, JavaScript, Vite build,
    desktop/mobile browser QA, and git diff check: PASS
    Browser console issues: none
    Direct summary service profile: approximately 1148 ms

## [v1.7.0 / BA-PI-002 Enterprise Supplier Payment & Settlement Management] - 2026-07-13

### Implemented

- Menambahkan dokumen Pembayaran Supplier dari Invoice Supplier yang siap dibayar.
- Menambahkan lifecycle Draf, Diverifikasi, Dibayar Sebagian, Lunas, dan Dibatalkan dengan status history serta audit.
- Menambahkan settlement parsial/penuh melalui Supplier Debt dan Financial Recording existing.
- Menambahkan due reminder, aging, progress pembayaran, attachment bukti, timeline, smart badge, dan related document flow.
- Menambahkan payment history pada Invoice Supplier, statistik Supplier 360, dan payment summary pada Procurement Reconciliation.
- Menambahkan list/detail Excel dan PDF, preview, print, serta Document Registry melalui service existing.

### Migration

- Added `2026_07_13_000003_create_supplier_payments_tables.php`.
- Menambahkan header, attachment, dan status history Pembayaran Supplier.

### Guardrail

- Tidak ada perubahan workflow, approval, inventory, formula invoice/Credit Note, atau kontrak API/service existing.
- Settlement memakai `SupplierDebtService` dan `FinancialRecordingService` existing.
- Tidak dibuat engine baru.

### Verification

    SupplierPaymentTest: 9 passed (141 assertions)
    Focused cross-module regression: 63 passed (583 assertions)
    Total: 72 passed (724 assertions)
    Migration, static quality gate, production build,
    desktop/mobile browser QA, and git diff check: PASS
    Full suite: 373 passed, 1 unrelated date-sensitive PatientReceivable failure
    Full suite assertions: 2777

## [v1.6.1 / PI-PATCH-001 Supplier Invoice UX Refinement] - 2026-07-13

### Improved

- Menambahkan enam kartu ringkasan readonly pada detail Invoice Supplier.
- Menambahkan Invoice Health, status operasional, dan procurement progress berbasis data existing.
- Menambahkan Smart Validation duplikasi, mismatch nilai Purchase Order, dan mismatch Qty Goods Receiving.
- Menambahkan Procurement Summary lengkap serta tautan dokumen terkait yang membuka modul existing dengan filter relevan.
- Menambahkan helper text berbahasa Indonesia pada proses registrasi dan pemeriksaan invoice.

### Guardrail

- Tidak ada perubahan workflow, business rule, payment, approval, financial, audit behavior, export, Document Registry, service, controller, route, API, database, atau migration.
- Seluruh warning mismatch tetap informatif dan nonblocking.
- Tidak dibuat engine baru.

### Verification

    SupplierInvoiceTest: 8 passed (131 assertions)
    Cross-module focused regression: 98 passed (1009 assertions)
    PHP, Pint, Blade, JavaScript, Vite build, browser QA, and git diff check: PASS
    Desktop/mobile layout and filtered related-document navigation: PASS

## [v1.6.0 / BA-PI-001 Enterprise Supplier Invoice Management] - 2026-07-13

### Implemented

- Menambahkan dokumen Supplier Invoice dari Goods Receiving dengan lifecycle Draf sampai Menunggu Pembayaran.
- Menambahkan three-way matching Qty PO, Qty Receive, dan Qty Invoice yang transparan serta nonblocking.
- Menambahkan total invoice, jatuh tempo, outstanding, smart supplier information, attachment PDF/JPG/PNG, timeline, audit, dan document history.
- Menambahkan list/detail Excel, PDF, preview, dan print melalui service existing.
- Menghubungkan invoice resmi ke Purchase, Procurement Reconciliation, Supplier Return, dan Credit Note secara additive.

### Migration

- Added `2026_07_13_000002_create_supplier_invoices_tables.php`.
- Menambahkan header, item snapshot, attachment, dan status history Supplier Invoice.

### Guardrail

- Tidak ada pembayaran, Supplier Debt, Financial Recording, atau inventory movement dari BA-PI-001.
- Tidak ada workflow existing yang diganti dan tidak dibuat business engine baru.
- Status pembayaran tetap readonly sebagai fondasi BA-PI-002.

### Verification

    SupplierInvoiceTest: 8 passed (119 assertions)
    Cross-module focused regression: 98 passed (997 assertions)
    Migration and permission synchronization: PASS
    Static quality gate, production build, desktop/mobile browser QA, and git diff check: PASS

## [v1.5.0 / BA-PO-002 Enterprise Purchase Order Integration] - 2026-07-13

### Implemented

- Mengaktifkan Purchase Order manual atau konversi dari Purchase Request Approved.
- Menjaga cabang, produk, quantity, dan catatan PR sebagai sumber struktural yang divalidasi ulang pada server.
- Menambahkan relasi dua arah PR dan PO, panel informasi PR readonly, serta audit konversi pada kedua dokumen.
- Menambahkan Supplier Snapshot, badge kondisi operasional, perbandingan supplier, dan performa deterministik dari histori existing.
- Memodernisasi detail PO dengan delapan ringkasan procurement dan timeline high-level yang berurutan.
- Menambahkan pesan validasi PO berbahasa Indonesia dan versioned static module URL untuk cache browser.

### Guardrail

- Tidak ada migration, tabel, engine, workflow, business rule, approval matrix, receiving, return, Credit Note, reconciliation, financial recording, route, atau kontrak wajib API lama yang diubah.
- `PurchaseService` tetap menjadi service pembuatan PO; informasi supplier bersifat readonly dan tidak memilih supplier otomatis.

### Verification

    PurchaseTest: 25 passed (253 assertions)
    PurchaseRequestTest: 8 passed (95 assertions)
    Cross-module regression: 67 passed (612 assertions)
    Total: 100 passed (960 assertions)
    PHP, Pint, Blade, JavaScript, Vite build, desktop/mobile browser QA: PASS
    Browser console issues: none

## [v1.4.1 / PR-PATCH-001 Purchase Request UX Refinement] - 2026-07-13

### Improved

- Menambahkan lima KPI Purchase Request readonly pada Dashboard Pembelian.
- Menambahkan panel Rekomendasi Sistem deterministik dari smart information existing tanpa AI atau engine baru.
- Menyeragamkan label status Purchase Request dalam Bahasa Indonesia pada list, detail, timeline, badge, export, dan print.
- Mengubah timeline menjadi step progress modern menuju kesiapan BA-PO-002.

### Guardrail

- Tidak ada perubahan workflow, approval, business rule, database, migration, financial, audit, export writer, Document Registry, route, atau API response.

### Verification

    PurchaseRequestTest: 8 passed (95 assertions)
    Cross-module focused regression: 58 passed (513 assertions)
    PHP, Pint, Blade, JavaScript, Vite build, browser QA, and git diff check: PASS

## [v1.4.0 / BA-PR-002 Enterprise Purchase Request] - 2026-07-13

### Implemented

- Menambahkan Permintaan Pembelian sebagai dokumen perencanaan sebelum Purchase Order.
- Menambahkan lifecycle Draft, Submitted, Waiting Approval, Approved, Rejected, Cancelled, Converted to Purchase Order, dan Completed.
- Menggunakan ApprovalEngine, CostReferenceEngine, DocumentNumberService, AuditTrailService, Document Registry, serta PhpSpreadsheet export existing.
- Menambahkan smart product information, attachment, timeline, approval detail, Excel, PDF, preview, print, dan relation placeholder BA-PO-002.

### Guardrail

- Purchase Request tidak memilih supplier dan tidak menentukan harga transaksi, pajak, diskon, biaya, atau pembayaran.
- Tidak ada Purchase Order, mutasi stok, hutang supplier, atau financial record yang dibuat dari PR.
- Existing Purchase Order, Goods Receiving, Supplier Return, Credit Note, Financial Recording, reporting, analytics, service, dan API tetap kompatibel.

### Verification

    PurchaseRequestTest: 7 passed (77 assertions)
    Cross-module focused regression: 66 passed (520 assertions)
    Full suite: 353 passed (2442 assertions), 1 unrelated date-sensitive failure
    Migration, Blade cache, JavaScript syntax, Vite build, and server health: PASS

## [v1.3.27 / EXPORT-PATCH-001 Enterprise Export Stabilization] - 2026-07-13

### Fixed

- Menghapus generator PDF manual yang menghasilkan stream invalid, posisi teks keluar halaman, dan truncation 40 baris.
- Menyatukan layout Excel/PDF melalui PHPOffice PhpSpreadsheet.
- Mengubah Excel HTML/CSV terselubung menjadi workbook XLSX valid dengan Auto Filter, freeze header, style, format Indonesia, summary, dan print setup.
- Menyatukan universal export, Credit Note, Supplier Account Statement, dan Customer Return export pada writer existing yang sama.
- Menggunakan adapter TCPDF 6.10 yang didukung PhpSpreadsheet untuk stabilitas dataset besar dan menghapus trailing header-only page.

### Verification

    Focused export regression: 28 passed (305 assertions)
    Full suite: 346 passed (2371 assertions), 1 unrelated date-sensitive assertion
    PDF 2,000 rows: 45 pages, 31.84s, 256 MB peak, PASS
    XLSX 2,000 rows: 12.10s, 56 MB peak, PASS
    Composer validate/audit, Pint, visual PDF QA, and parser verification: PASS

### Guardrail

- Tidak ada business rule, workflow, database, migration, API, route, permission, atau CSV contract yang diubah.
- Tidak dibuat export/report engine baru.

## [v1.3.26 / POS-PATCH-001E Enterprise POS Mode Final Edition] - 2026-07-13

### Implemented

- POS-only shell dengan collapsed icon sidebar, click/hover expansion, compact application header, dan sticky seven-entry toolbar.
- CSS Grid Katalog Produk 60% / Keranjang 40%, adaptive Product Cards, compact cart controls, dan no-horizontal-overflow guard.
- Ringkasan Belanja langsung di bawah workspace serta fixed bottom action bar dengan Bayar Sekarang sebagai aksi utama.
- Riwayat Transaksi Hari Ini menjadi collapsed bottom drawer dan Informasi Operasional tetap read-only.
- Label utama POS disederhanakan ke Bahasa Indonesia tanpa mengganti selector atau event existing.

### Guardrail

- Presentation-only patch. Business rules, workflows, backend, database, migration, API, route behavior, JavaScript, AJAX, shortcut, financial, stock, receipt, Cash, Return, dan audit behavior tidak berubah.
- Tidak dibuat draft workflow, daily aggregate, near-expiry rule, atau engine baru.
- Sale JavaScript tetap byte-for-byte identik dan seluruh selector contract dipertahankan.

### Regression Evidence

    42 passed (318 assertions)
    Duration: 48.36s
    Focused SaleTest: 14 passed (92 assertions)
    Four desktop viewports and browser interaction verification: PASS
    Blade, Vite build, scoped Pint, selector contract, and JavaScript identity: PASS

## [v1.3.25 / POS-PATCH-001D Next Generation Pharmacy POS Workspace V2] - 2026-07-12

### Implemented

- Modern seven-area POS workspace with an operational header and eight-entry toolbar.
- Product card catalog, priority shopping cart, separated Summary/Payment hierarchy, compact seven-column History, and full-width Operational Information.
- Responsive desktop proportions, 1199px stacking boundary, mobile card history, and POS-only page-overflow protection.
- Existing Return route exposed from History without a new event or API.
- Sales-page intro/onboarding removed from the first operational surface.

### Guardrail

- Presentation-only patch. Business rules, workflows, backend, database, API, route behavior, JavaScript events, AJAX, shortcuts, and responses are unchanged.
- Daily totals, a new Today filter, and a per-invoice Return action were not added because the required data/event contracts do not exist in the view.
- Sale JavaScript remains byte-for-byte identical and no selector contract was removed.

### Regression Evidence

    42 passed (312 assertions)
    Duration: 40.39s
    Focused SaleTest: 14 passed (86 assertions)
    Four desktop viewports plus tablet/mobile browser verification: PASS
    Blade, Vite build, scoped Pint, selector contract, JavaScript identity, and git diff check: PASS

## [v1.3.24 / POS-PATCH-001C Final Enterprise Workspace] - 2026-07-12

### Implemented

- Header plus six-item native-anchor POS command bar.
- Product 30 / Cart 70 primary workspace.
- Payment 25 / Summary 25 / History 50 secondary workspace.
- Separate Payment and Summary visual hierarchy with visible Transaction History.
- Equal stable lower-card heights, responsive command bar, and dedicated rollback snapshot.

### Guardrail

- Presentation-only patch. Business rule, workflow, backend, database, API, route, JavaScript event, AJAX, shortcut, and response behavior are unchanged.
- Sale JavaScript remains byte-for-byte identical and no existing selector was removed.

### Regression Evidence

    42 passed (304 assertions)
    Duration: 42.52s
    Blade, Vite build, Pint, selector contract, JavaScript identity, and git diff check: PASS

## [v1.3.23 / POS-PATCH-001B Balanced Enterprise Workspace] - 2026-07-12

### Implemented

- Product 4 / Cart 8 first-row workspace.
- Payment 4 / History 8 second-row workspace with equal stable heights.
- Visible Payment and Transaction History with internal scroll boundaries.
- Tablet/mobile stacking in natural cashier workflow order.
- Dedicated pre-override rollback snapshot.

### Guardrail

- Layout-only presentation patch. Business rule, workflow, backend, database, API, route, JavaScript event, AJAX, shortcut, and response behavior are unchanged.
- Sale JavaScript remains byte-for-byte identical and no existing selector was removed.

### Regression Evidence

    42 passed (303 assertions)
    Duration: 46.19s
    Blade, Vite build, Pint, selector contract, JavaScript identity, and git diff check: PASS

## [v1.3.22 / POS-PATCH-001A Opsi F Layout Override] - 2026-07-12

### Implemented

- Two-column Product and flexible Cart primary workspace.
- Full-width Checkout band below Product/Cart with horizontal Grand Total, summary, payment, and primary actions.
- Transaction context and receipt remain available below primary payment controls.
- Transaction History defaults to a native collapsed bottom panel.
- Dedicated pre-override rollback snapshot for Blade, Sale JavaScript, and CSS.

### Guardrail

- Layout-only presentation patch. Business rule, workflow, backend, database, API, route, JavaScript event, AJAX, shortcut, and response behavior are unchanged.
- Sale JavaScript hash remains identical and no existing selector was removed.

### Regression Evidence

    42 passed (302 assertions)
    Duration: 38.17s
    Blade, Vite build, Pint, selector contract, JavaScript identity, and git diff check: PASS

## [v1.3.21 / POS-PATCH-001 Enterprise Point of Sale Workspace Redesign] - 2026-07-12

### Implemented

- Cashier-first POS grid with Product, flexible Cart, Checkout, and collapsible Transaction History.
- Read-only operational header for Cash, cashier, branch, shift, date, and time.
- Stronger Grand Total and `BAYAR` hierarchy, modern cart empty state, simpler helper text, and restrained card styling.
- Responsive contracts for wide desktop, desktop, laptop, tablet, and mobile.
- Pre-implementation rollback snapshot with SHA256 verification.

### Guardrail

- Presentation-only patch. Existing business rules, workflows, API, controller, service, model, database, migration, JavaScript events, AJAX, shortcuts, and responses are unchanged.
- Sale JavaScript hash is identical before and after implementation.

### Regression Evidence

    42 passed (300 assertions)
    Duration: 52.41s
    Blade, Vite build, Pint, selector contract, JavaScript identity, and git diff check: PASS

## [v1.3.20 / UX-PATCH-003 Guided UX, Smart Notification & Final Bug Hunting] - 2026-07-12

### Implemented

- Global form helper text and relation-source descriptions for labeled controls.
- Existing page onboarding enriched with contextual information and smart terminology explanations.
- Read-only operational notifications for stock, purchasing, returns, Credit Note, debt, approval, print, and Cash conditions.
- Permission-aware daily dashboard summary and Outstanding Receive visibility.
- Indonesian Purchase, Return, and Credit Note status presentation labels.
- Final bug hunting and read-only rendering regression evidence.

### Guardrail

- No migration, database, business rule, workflow, API, route, service, or engine change.

### Regression Evidence

    121 passed (936 assertions)
    Duration: 79.22s
    Build, Blade, JavaScript, PHP lint, and git diff check: PASS

## [v1.3.19 / PR-PATCH-001 Enterprise Hardening & Go-Live Preparation] - 2026-07-12

### Implemented

- Modern global DataTable loading, empty, filtered-empty, and error states.
- AJAX progress indicator, submit loading protection, and duplicate mutation-request prevention.
- Indonesian validation catalog and friendly validation fallback.
- Standardized toast titles, confirmation defaults, modal focus, Tab, and Escape behavior.
- Friendly 403, 404, 419, and 500 pages.
- Authenticated notification center for flash and validation messages.
- Role/permission, audit, document, responsive source, and performance review evidence.
- Internal go-live checklist with explicit environment deployment gates.

### Guardrail

- No migration, database, business rule, workflow, API, service architecture, or engine change.

### Regression Evidence

    132 passed (1112 assertions)
    Duration: 144.59s
    Final UAT readiness: PASS

## [v1.3.18 / UX-PATCH-002 Enterprise UI Modernization & Operational Bug Fix] - 2026-07-12

### Implemented

- Master Product modal sections and responsive two-column field grouping.
- Dedicated unit conversion presentation with a simple packaging-to-base-unit example.
- Purchase Detail operational cards, prominent nominal/status, and supplier invoice empty-state badge/helper.
- POS history access refinement while retaining the existing three-column workflow and shortcuts.
- Credit Note KPI count-versus-Rupiah formatter correction.
- Credit Note registration amount/outstanding synchronization.
- Supplier Return Credit Note Reference summary and existing-data auto-population.
- Localized nominal raw parsing that preserves `200000` as `Rp200.000`.

### Guardrail

- No migration, database, API, business rule, workflow, lifecycle, engine, controller, or service architecture change.
- Existing Master Product, Purchase, POS, Supplier Return, Credit Note, reporting, and analytics contracts remain compatible.

### Regression Evidence

    MedicineTest, PurchaseTest, SaleTest, CreditNoteTest,
    ReturnOrderTest, ImportExportTest, AnalyticsTest
    75 passed (638 assertions)
    JavaScript parse and Blade view cache: PASS

## [v1.3.17 / BA-SUP-001 Supplier 360 Performance & Relationship Management] - 2026-07-11

### Implemented

- Supplier 360 read-only page with overview, transaction summary, and modern activity timeline.
- Top Purchased Product and Master Return Reason analysis.
- Credit Note, Supplier Debt, Lead Time, Delivery Performance, and Document Summary.
- Rule-based Business Insight and suggestion-only Recommendation with evidence.
- Permission-aware Quick Action and Quick Report.
- Supplier list/detail entry point and additive supplier filter/prefill support.
- Audit event supplier-360.viewed.

### Guardrail

- Reuses PurchaseService, CreditNoteService, SupplierDebtService, ReturnOrderService, ReportService, AnalyticsService, and existing tables.
- No SupplierEngine, PerformanceEngine, RelationshipEngine, VendorEngine, migration, summary table, workflow, automation, or business rule change.

### Regression Evidence

    66 passed (640 assertions)
    Supplier 360 focused: 4 passed (41 assertions)
    PHP lint, JavaScript parse, Blade cache: PASS

## [v1.3.16 / CN-PATCH-001 Credit Note Registration UX & Auto Population] - 2026-07-11

### Implemented

- Auto-population Supplier Return ke form registrasi Credit Note.
- Return Summary Card readonly untuk supplier, return, purchase, goods receipt, product, qty, reason, value, outstanding, dan status.
- Nilai Credit Note otomatis mengikuti nilai retur tetapi tetap editable.
- Optional helper text untuk Invoice Reference dan Expired Date.
- Preview Credit Note Number tanpa mengonsumsi sequence.
- Smart warning untuk nominal Credit Note yang lebih besar dari nilai retur.
- Modal registration dikelompokkan dengan section header, card, divider, icon, dan whitespace.

### Guardrail

- Reuses existing CreditNoteService, DocumentNumberService, Return Order relations, and Master Return Reason.
- No CreditNoteEngine, RegistrationEngine, or SettlementEngine.
- No migration, business rule, lifecycle, ledger, financial, supplier debt, reporting, audit, or API contract change.

### Regression Evidence

    35 passed (338 assertions)
    PHP lint: PASS
    JavaScript parse check: PASS

## [v1.3.15 / BA-PR-001 Goods Receiving Exception & Delivery Reconciliation] - 2026-07-11

### Implemented

- Goods Receiving over delivery confirmation with options to receive all physical qty, receive only according to PO, or cancel receive.
- Over delivery status as `Over Received` while preserving physical received quantity.
- Under delivery status as `Partial Receive` with outstanding receive quantity.
- Dynamic receive checklist and business warnings for over/under delivery.
- Receive summary for Qty PO, Qty Receive, Qty Returned, Outstanding Receive, Net Receive, Difference, and Status.
- Supplier Return shortcut from over delivery difference through existing Purchase/Goods Receipt references.
- Master Return Reason support for wrong quantity / over delivery without hardcoded business flow.
- Procurement reconciliation visibility for ordered, received, returned, net receive, outstanding, over receive, invoiced, and reconciled qty.
- Procurement and Goods Receiving report/export metrics for ordered, received, returned, net, outstanding, over delivery, and partial receive.
- Analytics dashboard KPI for Over Delivery, Partial Receive, and Outstanding Receive.
- Audit coverage for Over Delivery, Under Delivery, Receive Confirmation, and Supplier Return Shortcut.

### Guardrail

- Reuses existing purchase, supplier return, credit note, reporting, analytics, import/export, and audit services.
- No `ReceivingEngine`, `DeliveryEngine`, `ExceptionEngine`, or `ReconciliationEngine`.
- No procurement, supplier return, credit note, approval, inventory, or financial workflow replacement.
- No migration, summary table, or database structure change for BA-PR-001.
- New API/payload fields are additive and preserve existing compatibility.

### Regression Evidence

```text
php artisan test tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\CreditNoteTest.php tests\Feature\ReportTest.php tests\Feature\AnalyticsTest.php
Tests: 55 passed (552 assertions)
Duration: 48.67s

php artisan test tests\Feature\ImportExportTest.php --stop-on-failure
Tests: 6 passed (32 assertions)
Duration: 4.68s
```

### Build Verification

- PHP lint: PASS.
- JavaScript parse check: PASS.
- `php artisan view:cache`: PASS.
- `npm.cmd run build`: PASS; existing Vite chunk-size warning remains non-blocking.
- `git diff --check`: PASS with CRLF normalization warning only.

### Migration and Breaking Change

- Migration: None for BA-PR-001.
- Breaking change: None.

## [v1.3.14 / UX-PATCH-001 Enterprise User Experience, Modern UI, Usability & Guided Interface] - 2026-07-11

### Implemented

- Global page descriptions, guided steps, tips, notes, quick links, Help Panel, and route-aware onboarding.
- Indonesian-friendly labels, helper text, placeholders, tooltips, disabled-state explanations, focus styling, and responsive layout refinements.
- Sales reminder for the no-active-cash state using existing Kas and Shift destinations; reminder-only behavior preserves the existing POS workflow.
- Credit Note Supplier summary bar synchronized with the existing DataTable footer for filtered count, initial amount, and outstanding amount.
- Credit Note Supplier relation guidance, ledger explanation, expired-date helper, placeholders, and stable presentation.

### Guardrail

- Presentation layer only.
- No business rule, transaction workflow, approval, governance, settlement, inventory, financial, audit, reporting, or BI behavior change.
- No migration, database change, API change, route contract change, or new engine.
- Existing controllers, services, requests, policies, models, DataTable endpoints, and permission boundaries remain the source of truth.

### Regression Evidence

```text
php artisan test tests\Feature\PurchaseTest.php tests\Feature\CreditNoteTest.php tests\Feature\ReturnOrderTest.php tests\Feature\SaleTest.php tests\Feature\AnalyticsTest.php --stop-on-failure
Tests: 59 passed (480 assertions)
```

### Build and Browser Verification

- `php artisan view:cache`: PASS.
- `npm.cmd run build`: PASS; existing Vite chunk-size warning remains non-blocking.
- JavaScript parse check for `resources/js/app.js` and `public/js/modules/credit-note.js`: PASS.
- Desktop/mobile browser verification for Credit Note intro, summary, Help Panel, helper text, tooltip, and overflow: PASS.
- `git diff --check`: PASS.

### Migration and Breaking Change

- Migration: None.
- Breaking change: None.

## [v1.3.13 / BA-CR-008 Customer Return Dashboard & Business Intelligence] - 2026-07-11

### Closed

- BA-CR-008 Customer Return Dashboard & Business Intelligence.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Customer Return Executive Dashboard section on the existing Analytics page.
- Executive summary for Total Customer Return, Total Exchange, Total Return Value, Total Exchange Value, Net Sales Impact, Return Rate, Completed Return, Pending Return, and Rejected Return.
- Trend datasets for Customer Return Trend, Exchange Trend, and Return Value Trend with daily, weekly, monthly, and yearly grouping.
- Top Product by return count/value, Top Master Return Reason with count/percentage/trend, Top Cashier, and Top Branch completion rate.
- Operational KPI reuse from the existing Customer Return Aging report.
- Rule-based executive insights and explainable recommendations with recommendation, reason, evidence, and confidence.
- Heatmap by day, hour, and branch.
- Current month versus previous month comparison for return count, return value, completion rate, and approval SLA.
- Filters for period, branch, cashier, pharmacist, product, reason, and status.
- Excel/PDF export coverage through existing `ImportExportService`.
- Report Registry keys `analytics.customer-returns.dashboard` and `analytics.customer-returns.insights`.
- Audit coverage for dashboard preview, insight generation, and export activity.

### Guardrail

- Read-only Dashboard and Business Intelligence layer.
- No transaction, workflow, lifecycle, approval, inspection, settlement, inventory, financial, document, or Enterprise Core behavior change.
- No automation, prediction, AI, or ML.
- No `DashboardEngine`, `BusinessIntelligenceEngine`, `RecommendationEngine`, or `AnalyticsEngine`.
- No summary table, permanent cache, or migration.
- Existing `AnalyticsService`, `ReportService`, `ReturnOrderService`, `AuditTrailService`, `ReportRegistry`, and `ImportExportService` are reused.

### Regression Evidence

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

- None for 001A, 001B, 001C, 001D, 001E, 001F, BA-PATCH-000, Supplier Account Statement, BA-CR-001 through BA-CR-007, BA-CR-PATCH-001, or Enterprise Core.

## [v1.3.12 / BA-CR-PATCH-001 Customer Return Operational KPI Aging] - 2026-07-11

### Closed

- BA-CR-PATCH-001 Customer Return Operational KPI Aging.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Customer Return Aging Summary for Waiting Approval, Waiting Inspection, Waiting Inventory Posting, Waiting Completion, Completed Today, and Completed This Week.
- Operational KPI for Average Approval Time, Average Inspection Time, Average Inventory Posting Time, and Average Completion Time.
- SLA buckets `< 1 Hari`, `1-3 Hari`, and `> 3 Hari`.
- Aging breakdown by Status, Cabang, Kasir, and Apoteker.
- Summary cards for Waiting Approval, Waiting Inspection, Waiting Completion, and Average Resolution Time.
- Apoteker filter for Customer Return reporting.
- Aging tab on the existing Customer Return Report page.
- Aging sections in Customer Return Excel/PDF export through existing `ImportExportService`.
- Report registry key `reports.customer-returns.aging`.
- Regression coverage for Aging KPI, export, registry, and audit trail.

### Changed

- Customer Return report date filtering now uses inclusive `whereDate` comparisons for stable end-date behavior.
- Customer Return format export records both the main Customer Return report key and the Aging report key in existing Report Registry/Audit Trail governance.

### Guardrail

- Read-only operational reporting patch.
- No business rule change.
- No workflow change.
- No lifecycle change.
- No approval change.
- No inspection change.
- No settlement change.
- No inventory change.
- No financial change.
- No document change.
- No new engine.
- No scheduler.
- No summary table.
- No permanent cache.
- Existing `ReportService`, `ReturnOrderService`, `AuditTrailService`, `ReportRegistry`, and `ImportExportService` are reused.

### Regression Evidence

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

- None for 001A, 001B, 001C, 001D, 001E, 001F, BA-PATCH-000, Supplier Account Statement, BA-CR-001 through BA-CR-007, or Enterprise Core.

## [v1.3.11 / BA-CR-007 Customer Return Reporting & Net Sales Impact] - 2026-07-10

### Closed

- BA-CR-007 Customer Return Reporting & Net Sales Impact final reporting layer.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Customer Return Report tabs for Summary, Detail, Exchange, Net Sales, Kasir, Produk, Reason, and Status in the existing report page.
- Customer Return summary cards for total return, total exchange, net sales impact, return percentage, completed return, and pending return.
- Exchange report rows for old goods, new goods, return total, exchange total, difference, and settlement status.
- Net Sales Impact section with `Net Sales = Sales - Customer Return`.
- Cashier, product, reason, and status aggregations using existing Customer Return transaction data.
- Filters for period, branch, cashier, customer, product, status, and Master Return Reason.
- Excel and PDF export for Customer Return reporting through existing `ImportExportService`.
- Report registry keys for Customer Return detail, exchange, net sales, cashier, product, reason, and status reporting.
- Audit trail entries for report generated, previewed, and exported actions.
- `ReportTest` coverage for reporting tabs, registry, audit trail, and export behavior.
- `ImportExportTest` coverage for Customer Return report Excel/PDF export target.

### Changed

- Customer Return reporting now uses all lifecycle statuses for operational visibility, while net sales impact still follows existing financial record treatment.
- Customer Return reason filter now uses Master Return Reason instead of free-text matching.
- Customer Return detail report now includes pharmacist and document status context.

### Guardrail

- Additive reporting layer only.
- No `ReportEngine`.
- No `AnalyticsEngine`.
- No `ExportEngine`.
- No `DashboardEngine`.
- No new database table.
- Existing `ReportService`, `ReportRegistry`, `AuditTrailService`, `ImportExportService`, `ReportController`, DataTables, Blade report page, and export governance are reused.
- Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, BA-CR-001 through BA-CR-006, and Enterprise Core remain backward compatible.

### Regression Evidence

```text
php artisan test tests/Feature/ReportTest.php --stop-on-failure
Tests: 7 passed (76 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (31 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 40 passed (337 assertions)
```

### Static Verification

```text
node --check public/js/modules/report.js
Status: PASS

php artisan view:cache
Status: PASS

vendor/bin/pint --test targeted BA-CR-007 files
Status: PASS
```

### Migration

- None.

### Breaking Change

- None for Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, BA-CR-001 through BA-CR-006, or Enterprise Core.

## [v1.3.10 / BA-CR-006 Customer Return Governance & Lifecycle Validation] - 2026-07-10

### Closed

- BA-CR-006 Customer Return Governance & Lifecycle Validation.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Customer Return lifecycle governance validator through existing `ReturnOrderService`.
- Official lifecycle transition validation from Draft through Completed.
- Terminal lifecycle protection for Completed, Rejected, and Cancelled records.
- Governance checks before approve, inspect, inventory posting, complete, and official document generation.
- Duplicate inventory posting block with audit evidence.
- Governance warning badge, warning list, and warning timeline in the existing Return UI.
- Official Customer Return document action visibility based on governance eligibility.
- `GovernanceValidationTest` coverage for invalid transition, inspection before approval, and duplicate posting audit.

### Changed

- Customer Return completion now validates settlement, approval, inspection, inventory posting, and final inspection DMS document before assigning `Completed`.
- Official Customer Return Note and Exchange Settlement Note generation now requires lifecycle `Completed` without governance warnings.
- Existing receipt print Customer Return fixture now follows completed lifecycle governance evidence.

### Guardrail

- Additive only.
- No `GovernanceEngine`.
- No `ValidationEngine`.
- No `WorkflowEngine`.
- No `StateMachine`.
- No `RuleEngine`.
- Existing `ReturnOrderService`, `ReturnOrderPolicy`, `PolicyEngine`, `ApprovalEngine`, `AuditTrailService`, `DocumentRegistryService`, `ReceiptService`, and `PrintController` are reused.
- Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, BA-CR-001 through BA-CR-005, and BA-CR-007 remain backward compatible.

### Regression Evidence

```text
php artisan test tests/Feature/GovernanceValidationTest.php
Tests: 3 passed (4 assertions)

php artisan test tests/Feature/GovernanceValidationTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ApprovalTest.php tests/Feature/StockTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 45 passed (396 assertions)
```

### Migration

- None.

### Breaking Change

- None for Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, BA-CR-001 through BA-CR-005, BA-CR-007, or Enterprise Core.

## [v1.3.9 / BA-CR-007 Customer Return Reporting & Net Sales Impact] - 2026-07-10

### Closed

- BA-CR-007 Customer Return Reporting & Net Sales Impact.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Net sales treatment in operational report summary.
- Customer Return adjustment metrics for count, item count, returned value, exchange value, paid difference, refund difference, DPP, and tax.
- Customer Return impact total on Sales report rows.
- Net Total column in Sales report and Sales CSV export.
- Customer Return Report table by return number, date, branch, sales invoice, exchange sale, customer, cashier, product, batch, quantity, reason, settlement, status, and inspection.
- Filters for cashier, Customer Return impact status, and reason in the existing report page.
- Customer Return CSV export through existing report export governance.
- Report registry metadata for `reports.customer-returns`.
- `ReportTest` coverage for summary metrics, Sales DataTable return impact, Customer Return DataTable, and CSV exports.

### Changed

- `tax_payable_total` now uses net sales tax after Customer Return tax adjustment.
- Sales CSV export now includes `Customer Return` and `Net Total` columns.

### Guardrail

- Additive only.
- No `ReportEngine`.
- No `AnalyticsEngine`.
- No `CustomerReturnReportEngine`.
- No `SalesReportEngine`.
- Existing `ReportService`, `ReportController`, DataTables, report registry, Blade report page, and CSV export flow are reused.
- Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, and BA-CR-001 through BA-CR-005 remain backward compatible.

### Regression Evidence

```text
php artisan test tests/Feature/ReportTest.php
Tests: 6 passed (52 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/PrintHistoryTest.php
Tests: 31 passed (367 assertions)
```

### Migration

- None.

### Breaking Change

- None for Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, BA-CR-001 through BA-CR-005, or Enterprise Core.

## [v1.3.8 / BA-CR-005 Customer Return Document & Signature Management] - 2026-07-10

### Closed

- BA-CR-005 Customer Return Document & Signature Management.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Official Customer Return Note print document type.
- Official Exchange Settlement Note print document type.
- CRN/ESN document number governance through existing `DocumentNumberService`.
- Stable Customer Return document number fields on `return_orders`.
- Return item, exchange item, settlement, approval, inspection, and signature sections in print output.
- Document Signature integration for Apoteker and conditional Owner signatures.
- Customer signature block on official Customer Return documents.
- Document Registry registration, storage path, immutable versioning, metadata, and print history for Customer Return documents.
- Return UI quick actions for Customer Return Note and Exchange Settlement Note.
- Audit events for customer document generated, previewed, printed, exported PDF, and reprinted.
- `PrintHistoryTest` coverage for Customer Return Note print/reprint history.

### Guardrail

- Additive only.
- No `DocumentEngine`.
- No `PDFEngine`.
- No `PrintEngine`.
- No `SignatureEngine`.
- No new `ReceiptEngine`.
- No `TemplateEngine`.
- Existing `ReceiptService`, `PrintController`, `DocumentRegistryService`, `DocumentTemplateService`, `DocumentNumberService`, Document Signature, and `AuditTrailService` are reused.
- Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, and BA-CR-001 through BA-CR-004 remain backward compatible.

### Regression Evidence

```text
php artisan test tests/Feature/ReturnOrderTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/PrintHistoryTest.php tests/Feature/AuditTrailTest.php
Tests: 29 passed (327 assertions)
```

### Migration

- Added `2026_07_10_000005_add_customer_return_document_numbers.php`.

### Breaking Change

- None for Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, BA-CR-001 through BA-CR-004, or Enterprise Core.

## [v1.3.7 / BA-CR-004 Customer Return Inspection & Stock Disposition] - 2026-07-10

### Closed

- BA-CR-004 Customer Return Inspection & Stock Disposition.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Customer Return inspection lifecycle after approval.
- Order-level inspection status, inspector, timestamps, notes, attachments, snapshot, disposition summary, and inventory posting metadata.
- Item-level inspection result, disposition, inspection note, quarantine warehouse, and inventory posting metadata.
- Start Inspection and Complete Inspection workflow in existing Return module.
- Per-item disposition options: `LAYAK_JUAL`, `KARANTINA`, and `MUSNAH`.
- Inventory posting after inspection completion through existing `InventoryEngine`.
- Quarantine posting to existing warehouse/location.
- Customer Return inspection metadata registration through existing `DocumentRegistryService`.
- Inspection Card and item disposition detail in Return UI.
- Customer Return timeline stages for Inspection and Inventory Posting.
- Audit events for inspection started, inspection updated, inspection completed, item returned to stock, item quarantined, and item destroyed.

### Changed

- Customer Return approval no longer directly increases inventory.
- Customer Return final status becomes `Completed` only after inspection and inventory posting.

### Guardrail

- Additive only.
- No `InspectionEngine`.
- No `StockDispositionEngine`.
- No new `InventoryEngine`.
- No new `WarehouseEngine`.
- No `QualityControlEngine`.
- Existing `ReturnOrderService`, `InventoryEngine`, `AuditTrailService`, `PolicyEngine`, and `DocumentRegistryService` are reused.
- Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, and BA-CR-001 through BA-CR-003 remain backward compatible.

### Regression Evidence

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

Note: no separate `InventoryTest` file exists in the current repository. Available inventory coverage is exercised through `StockTest` and `OpeningStockTest`.

### Migration

- Added `2026_07_10_000004_add_customer_return_inspection_fields.php`.

### Breaking Change

- Customer Return inventory timing changes by business rule: stock no longer increases at approval time and is posted only after inspection completion.

## [v1.3.6 / BA-CR-003 Customer Return Approval Workflow] - 2026-07-10

### Closed

- BA-CR-003 Customer Return Approval Workflow.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Customer Return approval statuses for Waiting Pharmacist Approval and Waiting Owner Approval.
- Pharmacist and owner approval tracking fields on `return_orders`.
- Approval snapshot persistence for Customer Return lifecycle history.
- Customer Return approval requests through existing `ApprovalEngine` and Approval Matrix.
- System Setting keys for pharmacist requirement, owner requirement, and owner threshold.
- Stage-based role enforcement for Apoteker, Owner, and Super Admin.
- Creator self-approval prevention.
- Approval Timeline, Approval Status, Current Approver, Approval Progress, and Approval History in Return detail UI.
- Dashboard widgets for Customer Return approval monitoring.
- Audit trail events for submitted, waiting pharmacist approval, pharmacist approved, waiting owner approval, owner approved, rejected, and cancelled.

### Guardrail

- Additive only.
- No `CustomerReturnApprovalEngine`.
- No `WorkflowEngine`.
- No replacement `ApprovalEngine`.
- No `NotificationEngine`.
- No `RuleEngine`.
- Existing `ReturnOrderService`, `ApprovalEngine`, `ReturnOrderPolicy`, `PolicyEngine`, `AuditTrailService`, and `SystemSettingService` are reused.
- Supplier Return, Credit Note, Supplier Account Statement, and existing 001A-001F behavior remain backward compatible.
- Inspection and stock disposition remain out of BA-CR-003 scope.

### Regression Evidence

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

### Migration

- Added `2026_07_10_000003_add_customer_return_approval_fields_to_return_orders.php`.

### Breaking Change

- None.

## [v1.3.5 / BA-CR-002 Exchange Settlement & Difference Handling] - 2026-07-10

### Closed

- BA-CR-002 Exchange Settlement & Difference Handling.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Exchange settlement fields and snapshot on `return_orders`.
- Automatic Return Total, Exchange Total, Difference, Difference Type, and Settlement Status calculation.
- Financial record type `customer_exchange_settlement`.
- Difference payment/refund difference recording through existing `FinancialRecordingService`.
- Exchange Summary Card and exchange settlement detail in existing Return UI.
- Customer Return Note output for returned items, exchange items, difference, and settlement status.
- Audit trail events for exchange created, settlement calculated, difference payment, difference refund recorded, and settlement completed.

### Guardrail

- Additive only.
- No `CustomerReturnEngine`.
- No `ExchangeEngine`.
- No `RefundEngine`.
- No new Financial, Report, or Document engine.
- Inventory flow unchanged.
- Supplier Return, Credit Note, Supplier Account Statement, and existing 001A-001F behavior remain backward compatible.

### Regression Evidence

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 13 passed (105 assertions)

php artisan test tests/Feature/SaleTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/AuditTrailTest.php tests/Feature/DocumentRegistryTest.php
Tests: 29 passed (191 assertions)
```

### Migration

- Added `2026_07_10_000002_add_exchange_settlement_fields_to_return_orders.php`.

### Breaking Change

- None.

## [v1.3.4 / BA-CR-001 Customer Return Eligibility & Same-Day Policy] - 2026-07-10

### Closed

- BA-CR-001 Customer Return Eligibility & Same-Day Policy.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- Customer Return eligibility validation for source sale invoice.
- Paid and non-void invoice enforcement for Customer Return.
- Configurable same-day/window policy through System Setting and existing `PolicyEngine`.
- Structured Customer Return checklist persisted on `return_orders`.
- Customer Return reason requirement using active Master Return Reason.
- Customer Return Eligibility Card in existing Return UI.
- Audit trail events for eligibility checked, checklist completed, eligibility failed, invoice validation failed, and same-day validation failed.

### Guardrail

- Additive only.
- No `CustomerReturnEngine`.
- No `ExchangeEngine`.
- No Enterprise Core architecture change.
- Supplier Return, Credit Note, Supplier Account Statement, and existing 001A-001F behavior remain backward compatible.

### Regression Evidence

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 10 passed (72 assertions)

php artisan test tests/Feature/SaleTest.php tests/Feature/StockTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/AuditTrailTest.php tests/Feature/DocumentRegistryTest.php
Tests: 38 passed (242 assertions)

php artisan test tests/Feature/SystemSettingTest.php
Tests: 6 passed (38 assertions)
```

### Migration

- Added `2026_07_10_000001_add_customer_return_eligibility_fields.php`.

### Breaking Change

- None.

## [v1.3.3 / Post Baseline Enhancement Phase 1] - 2026-07-09

### Closed

- BUG-001 Credit Note Supplier Table Fix.
- UX-001 Return Form Improvement.
- DMS-001 Document Template Management.
- EXP-001 Universal Export.
- Full regression status: PASS.
- Documentation synchronized.

### Added

- Credit Note Supplier DataTable custom server-side search/order for relationship and computed columns.
- Credit Note Supplier summary footer for filtered total notes, initial amount, and outstanding balance.
- Return modal grouped into Supplier Return and Customer Return sections with type-aware field disabling.
- `DocumentTemplateController`, `DocumentTemplateService`, `DocumentTemplatePolicy`, UI, JS module, routes, and tests.
- Document template upload/versioning metadata columns.
- Excel template storage and download.
- Print preview Excel download using active managed document templates.
- PDF metadata preview for document templates.
- Initial managed document types for Surat Pesanan Reguler, OOT, Prekursor, Alkes & BMHP, and Surat Retur.
- Universal export targets for procurement, receiving, returns, finance, report registry, document registry, BI, and dashboard areas.
- Universal detail export route for supported operational records with row-level Excel/PDF actions.
- Report Registry export format metadata for new universal export targets.

### Changed

- Document Registry metadata can include active managed document template reference and Excel export URL.
- Import Export page target list now comes from `ImportExportService`.
- Existing Report Registry definitions include export governance metadata for additional operational reports.

### Guardrail

- Additive only.
- No business rule change.
- No transaction flow change.
- No new business, document, template, export, PDF, Excel, print, or recommendation engine.
- Existing Module 001A, 001B, 001C, BA-PATCH-000, and Supplier Account Statement behavior remains backward compatible.

### Regression Evidence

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

- Added `2026_07_09_000002_enhance_document_templates_management.php`.

### Breaking Change

- None.

## [v1.3.2 / Value-Added Supplier Account Statement] - 2026-07-09

### Closed

- Supplier Account Statement read-only executive inquiry/report.
- Targeted regression status: PASS.
- Documentation synchronized.

### Added

- `supplier-account-statements` page under reporting navigation.
- Supplier profile header with status, PIC, and contact.
- Financial summary: outstanding supplier debt, available credit note, net payable, and outstanding invoice count.
- Purchase, supplier return, and credit note summaries.
- Credit note ledger visibility sourced from existing `CreditNoteLedger`.
- Supplier debt aging buckets.
- Supplier timeline for latest purchase, return, credit note, and supplier payment.
- Permission-aware quick actions to Purchase, Supplier Return, Credit Note, and Supplier Debt.
- Preview, browser print, PDF export, and Excel-compatible CSV export.
- Report Registry metadata for `supplier-account-statements.report`.
- Feature regression coverage in `SupplierAccountStatementTest`.

### Guardrail

- Read-only inquiry/report only.
- No business rule change.
- No transaction mutation.
- No migration.
- No `StatementEngine`, `SupplierBalanceEngine`, `FinancialEngine`, `LedgerEngine`, or new reporting engine.
- Existing Module 001A, 001B, 001C, and BA-PATCH-000 behavior remains backward compatible.

### Regression Evidence

```text
php artisan test tests\Feature\SupplierAccountStatementTest.php tests\Feature\SupplierDebtTest.php tests\Feature\CreditNoteTest.php tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\ReportGovernanceTest.php tests\Feature\ReportTest.php tests\Feature\AnalyticsTest.php tests\Feature\AuthenticationTest.php
Tests: 62 passed (441 assertions)
Duration: 43.23s
```

### Migration

- None.

### Breaking Change

- None.

## [v1.3.1 / BA-PATCH-000] - 2026-07-09

### Closed

- BA-PATCH-000 Interview Alignment Correction.
- Final business intent correction patch is implemented and documented.
- Targeted regression status: PASS.

### Added

- Procurement Order Method metadata on purchase/procurement.
- Master Return Reason CRUD and supplier return integration with `return_reasons`.
- Credit Note usage for supplier debt payment through existing Credit Note ledger and services.
- Master Signature UI Management for existing `document_signatures`.
- Rule-based Business Insight recommendations in analytics.
- Patch-specific regression coverage for supplier debt payment with credit note and master return reason label binding.

### Changed

- Supplier Return reason source moved from enum-based hardcoded options to master data.
- Supplier debt payment can record `credit_note` method without reducing cash/bank and with ledger-backed supplier credit usage.
- Operational Procurement Report metadata now includes `order_method` as an available filter.
- Business Insight outputs are structured as Recommendation, Reason, Evidence, and Confidence.

### Guardrail

- No WhatsApp API, chat integration, auto-send workflow, settlement engine, document engine, report engine, recommendation engine, AI engine, machine learning, or prediction engine was introduced.
- All changes are additive and preserve Module 001A, 001B, and 001C behavior.

### Regression Evidence

```text
php artisan test tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\CreditNoteTest.php tests\Feature\SupplierDebtTest.php tests\Feature\DocumentRegistryTest.php tests\Feature\ReportGovernanceTest.php
Tests: 45 passed (378 assertions)
Duration: 28.57s
```

### Migration

- Added `2026_07_09_000001_apply_final_business_alignment_patch.php`.

### Breaking Change

- None.

## [v1.3.0 / BASELINE-001C] - 2026-07-08

### Baseline Updated

- Credit Note Management & Supplier Settlement Enhancement Module 001C entered the official project baseline.
- Project status updated to `v1.3.0`.
- Implementation summary updated with Module 001C business rule baseline.
- Release note updated for `v1.3.0`.
- Project baseline index updated with BASELINE-001C closure.

### Added

- BA-CN-001 Credit Note Registration.
- BA-CN-002 Supplier Credit Balance.
- BA-CN-003 Credit Ledger.
- BA-CN-004 Credit Usage.
- BA-CN-005 Credit Expiration.
- BA-CN-006 Dashboard.
- BA-CN-007 Reporting.
- Credit note and credit note ledger tables.
- Supplier credit balance monitoring through ledger source of truth.
- Purchase credit note usage and partial usage through `CreditNoteService`.
- Credit note dashboard, ledger report, supplier balance endpoint, Excel/CSV export, and PDF export.

### Changed

- Module 001B credit note reference now registers operational credit notes through the existing return flow.
- Purchase settlement can apply supplier credit while keeping purchase logic behind the existing service boundary.
- Credit note usage is posted through `FinancialRecordingService`.
- Credit note registration, usage, adjustment, cancellation, and expiration are auditable.

### Closed

- REG-001C: PASS.
- UAT-001C: PASS.
- DOC-001C: SYNCHRONIZED.
- BASELINE-001C: CLOSED.

### Regression Evidence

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
```

### UAT Evidence

```text
UAT-001C Credit Note Management & Supplier Settlement: PASS
```

### Migration

- Added `2026_07_08_000005_create_credit_note_management_tables.php`.

### Source Code Change

- Implemented Module 001C in the existing return, purchase, financial, audit, policy, dashboard, reporting, and UI flow.
- No new Supplier Return module was created.
- No prohibited business engine was introduced.

### Breaking Change

- None. Module 001A and Module 001B remain backward compatible.

## [v1.2.0 / BASELINE-001B] - 2026-07-08

### Baseline Updated

- Supplier Return Lifecycle & Credit Settlement Enhancement Module 001B entered the official project baseline.
- Project status updated to `v1.2.0`.
- Implementation summary updated with Module 001B business rule baseline.
- Release note updated for `v1.2.0`.
- Project baseline index updated with BASELINE-001B closure.

### Added

- BA-SR-001 Supplier Return Lifecycle.
- BA-SR-002 Supplier Return Policy.
- BA-SR-003 Return Document Management.
- BA-SR-004 Return Shipment.
- BA-SR-005 Supplier Return Timeline.
- BA-SR-006 Credit Note Integration.
- BA-SR-007 Supplier Return Dashboard.
- Supplier policy fields for expired return permission, minimum remaining ED, return window, maximum return days, required return documents, and special return note.
- Return order lifecycle fields for waiting approval, waiting pickup, shipping, supplier received, waiting credit note, credit note reference, settlement status, policy warnings, supporting documents, and shipping history.

### Changed

- Purchase supplier return lifecycle now uses Draft -> Waiting Approval -> Waiting Pickup -> Shipping -> Waiting Credit Note -> Completed.
- Module 001A supplier return foundation remains backward compatible.
- Stock decrease and financial reversal remain at Completed only.
- Credit note reference is recorded before completion without creating a separate credit note engine.
- Dashboard now monitors supplier return operational states and return value.

### Closed

- REG-001B: PASS.
- UAT-001B: PASS.
- DOC-001B: SYNCHRONIZED.
- BASELINE-001B: CLOSED.

### Regression Evidence

```text
REG-001B targeted regression:
Tests: 62 passed (435 assertions)
Duration: 36.34s

Full regression:
php artisan test
Tests: 296 passed (1751 assertions)
Duration: 153.43s
```

### UAT Evidence

```text
UAT-001B Supplier Return Lifecycle & Credit Settlement: PASS
```

### Migration

- Added `2026_07_08_000004_enhance_supplier_return_lifecycle_credit_settlement.php`.

### Source Code Change

- Implemented Module 001B in the existing return, supplier, policy, approval, inventory, tax, financial, audit, dashboard, and UI flow.
- No new Supplier Return module was created.
- No new business engine was introduced.

### Breaking Change

- None. Legacy Module 001A supplier return statuses remain compatible.

## [v1.1.0 / BASELINE-001A] - 2026-07-08

### Baseline Updated

- Procurement Management Enhancement Module 001A entered the official project baseline.
- Project status updated to `v1.1.0`.
- Implementation summary updated with Module 001A business rule baseline.
- Release note updated for `v1.1.0`.
- Project baseline index updated with BASELINE-001A closure.

### Closed

- REG-001A: PASS.
- UAT-001A: PASS.
- DOC-001A: SYNCHRONIZED.
- BASELINE-001A: CLOSED.

### Regression Evidence

```text
REG-001A targeted regression:
Tests: 114 passed (763 assertions)
Duration: 93.59s

Full regression:
php artisan test
Tests: 295 passed (1738 assertions)
Duration: 268.41s
```

### UAT Evidence

```text
UAT-001A Procurement Management: PASS
```

### Migration

- No migration was added for BASELINE-001A.

### Source Code Change

- None. This task updates the official baseline documentation after completed implementation, regression, UAT, and documentation synchronization.

### Breaking Change

- None for the baseline update task.

## [DOC-001A] - 2026-07-08

### Synchronized

- Project baseline documentation synchronized after Procurement Management Enhancement Module 001A.
- `PROJECT_IMPLEMENTATION_SUMMARY`, `CHANGELOG`, `PROJECT_STATUS`, `RELEASE_NOTE`, and `PROJECT_BASELINE` index updated.
- REG-001A regression evidence added to official baseline documentation.
- UAT-001A acceptance evidence added to official baseline documentation.

### Confirmed

- Enhancement Module 001A regression status: PASS.
- Enhancement Module 001A UAT status: PASS.
- At DOC-001A stage, software version remained `v1.0.0` until baseline closure. This is superseded by `v1.1.0 / BASELINE-001A`.
- Documentation baseline is now `DOC-001A`.

### Regression Evidence

```text
REG-001A targeted regression:
Tests: 114 passed (763 assertions)
Duration: 93.59s

Full regression:
php artisan test
Tests: 295 passed (1738 assertions)
Duration: 268.41s
```

### UAT Evidence

```text
UAT-001A Procurement Management: PASS
```

### Migration

- No migration was added for DOC-001A.

### Source Code Change

- None. This task is documentation synchronization only.

### Breaking Change

- None.

## [BA-PU-006] - 2026-07-08

### Added

- Supplier Return Management as a derived return document from Purchase and Goods Receipt.
- Supplier return workflow: Draft, Submitted, Approved, Sent to Supplier, Completed, Cancelled.
- Goods Receipt Item as mandatory source for supplier return item selection.
- Supplier expired return support flag.
- Supplier return attachments, structured reason codes, send/completion tracking, and audit trail integration.
- Purchase detail supplier return history with returned and returnable quantities.

### Changed

- Purchase return inventory decrease now occurs only when supplier return reaches Completed.
- Purchase return financial reversal now uses completed timing.
- Expired product monitoring reads supplier expired return support.

### Regression

```text
php artisan test
Tests: 295 passed (1738 assertions)
Duration: 268.41s

ReturnOrderTest: 5 passed (37 assertions)
FinancialRecordingTest: 7 passed (55 assertions)
PurchaseTest: 21 passed (176 assertions)
SupplierTest: 5 passed (22 assertions)
ExpiredProductMonitoringTest: 2 passed (17 assertions)
```

### Migration

- Added `2026_07_08_000003_enhance_supplier_return_management.php`.

### Breaking Change

- Supplier/purchase return workflow is now completed-based for stock and financial impact. Sale return workflow remains unchanged.

## [v1.0.0] - 2026-07-07

### Added

- Official `PROJECT_BASELINE/` documentation structure.
- Project governance and development lifecycle.
- Baseline project status.
- Baseline implementation summary.
- Official release note.
- Official BA, EDD, PATCH, UAT, and AUDIT documentation folders.

### Confirmed

- `PROJECT_BASELINE/` is the official documentation and single source of truth.
- `AI_DOCUMENTATION/` remains working documentation.
- Future development must follow Interview -> Business Analysis -> Business Adjustment -> Business Review -> Implementation -> Regression Test -> UAT -> Documentation Synchronization -> Project Baseline Update -> Freeze.

### Regression

```text
php artisan test
Tests: 282 passed (1582 assertions)
```

### Migration

- No migration was added for this governance task.

### Breaking Change

- None.
