# BA-CR-007 - Customer Return Reporting & Net Sales Impact

Status: IMPLEMENTED
Date: 2026-07-10
Domain: DOMAIN-002 Customer Return & Exchange Lifecycle Management
Version: v1.3.11

## Context

BA-CR-001 through BA-CR-006 completed the Customer Return transaction lifecycle, exchange settlement, approval, inspection, stock disposition, official document/signature, and governance validation layers.

BA-CR-007 is the read-only reporting layer. It consolidates existing Customer Return transaction data into operational and managerial reports without creating a new reporting, analytics, export, dashboard, financial, or summary engine.

## Expected Behavior

- Customer Return Report is available with return number, date, customer, cashier, pharmacist, status, settlement, inspection, and document status.
- Exchange Report shows return number, old item, new item, return total, exchange total, difference, and settlement status.
- Net Sales Impact shows total sales, total return, net sales, and return percentage.
- Customer Return per Kasir shows cashier name, return count, return value, exchange value, and net difference.
- Customer Return per Produk shows product, returned count, return value, and return quantity.
- Customer Return per Alasan uses existing Master Return Reason and shows reason, count, and percentage.
- Customer Return Status shows Draft, Submitted, Waiting Approval, Inspection, Completed, Rejected, and Cancelled buckets.
- Filters cover period, branch, cashier, customer, product, status, and return reason.
- Excel/PDF export uses existing import/export governance.
- Report Registry records generated/exported metadata.
- Audit Trail records report generated, previewed, and exported activities.

## Implementation Summary

- Extended `ReportService` with Customer Return managerial reporting:
  - Summary.
  - Detail.
  - Exchange.
  - Net Sales Impact.
  - Kasir.
  - Produk.
  - Reason.
  - Status.
- Added Customer Return report registry keys:
  - `reports.customer-returns`.
  - `reports.customer-returns.exchange`.
  - `reports.customer-returns.net-sales`.
  - `reports.customer-returns.cashier`.
  - `reports.customer-returns.product`.
  - `reports.customer-returns.reason`.
  - `reports.customer-returns.status`.
- Added explicit `report.generated`, `report.previewed`, and `report.exported` audit events.
- Added `ReportController::customerReturnSummary()` endpoint for tab data.
- Added Customer Return Excel/PDF export endpoint through existing `ImportExportService` rendering helpers.
- Added universal export target `customer-return-reports`.
- Updated Report UI with Customer Return tabs:
  - Summary.
  - Detail.
  - Exchange.
  - Net Sales.
  - Kasir.
  - Produk.
  - Reason.
  - Status.
- Added summary cards for total Customer Return, total exchange, net sales impact, return percentage, completed return, and pending return.
- Added customer filter, Master Return Reason filter, document status column, and pharmacist column.

## Net Sales Rule

```text
Net Sales = Sales - Customer Return
```

Net Sales Impact uses existing `financial_records` when posted `sale_paid` and `sale_return` records are available. If financial records are absent in a test/legacy fixture, reporting falls back to existing transaction snapshots without creating summary tables or persistent cache.

## Architecture Guardrail

- No `ReportEngine`.
- No `AnalyticsEngine`.
- No `ExportEngine`.
- No `DashboardEngine`.
- No new table.
- No permanent summary/cache synchronization.
- Existing `ReportService`, `ReportRegistry`, `ImportExportService`, `AuditTrailService`, `ReturnOrderService`, and existing transaction/financial records are reused.
- Reports are read-only.
- Enterprise Core remains unchanged.

## Regression Evidence

```text
php artisan test tests/Feature/ReportTest.php --stop-on-failure
Tests: 7 passed (76 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (31 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 40 passed (337 assertions)
```

Static verification:

```text
PHP lint: PASS for ReportService, ReportController, ImportExportService, ReportTest, and ImportExportTest.
JavaScript parse check: PASS for public/js/modules/report.js.
Pint targeted: PASS.
Blade view cache: PASS.
```

## Migration

- None.

## Out Of Scope

- BA-CR-008 Customer Return Dashboard & Business Intelligence.
- New analytics/dashboard engine.
- New financial calculation engine.
- New reporting cache or summary table.
- POS one-click exchange creation.
- Automated refund execution.

## Breaking Change

None. This BA is additive and preserves Supplier Return, Credit Note, DMS, Reporting, Business Intelligence, Supplier Account Statement, BA-PATCH-000, BA-CR-001 through BA-CR-006, and Enterprise Core compatibility.
