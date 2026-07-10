# 02 - Changelog

All notable official changes to this project are documented here. Do not delete historical entries.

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
