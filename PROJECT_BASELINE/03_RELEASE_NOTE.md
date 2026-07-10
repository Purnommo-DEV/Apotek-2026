# 03 - Release Note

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
