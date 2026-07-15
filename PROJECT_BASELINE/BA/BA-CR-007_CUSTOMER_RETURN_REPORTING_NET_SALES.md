# BA-CR-007 - Customer Return Reporting & Net Sales Impact

Status: IMPLEMENTED
Date: 2026-07-10
Domain: DOMAIN-002 Customer Return & Exchange Lifecycle Management
Version: v1.3.9

Historical note: this document records the initial BA-CR-007 implementation. The current official BA-CR-007 final reporting layer is `BA-CR-007_CUSTOMER_RETURN_REPORTING_NET_SALES_IMPACT.md` at version v1.3.11.

## Context

BA-CR-001 through BA-CR-005 completed Customer Return eligibility, exchange settlement, approval workflow, inspection, stock disposition, document numbering, print output, signature, DMS registration, print history, and audit behavior.

BA-CR-007 closes the reporting and net sales impact gap for Customer Return. The implementation must reuse the existing report page, `ReportService`, report registry, DataTables, export governance, and existing sales/return data. It must not introduce a new reporting engine.

## Expected Behavior

- Sales report exposes gross sales, Customer Return adjustment, and net sales.
- Operational summary exposes Customer Return count, item count, returned value, exchange value, paid difference, refund difference, net sales, and net sales tax.
- Net tax payable uses net sales tax after Customer Return tax adjustment.
- Customer Return impact is counted only when the Customer Return is financially effective:
  - `Approved`
  - `Completed`
- Draft, submitted, waiting approval, rejected, and cancelled Customer Returns do not reduce net sales.
- Customer Return report is available by return number, date, branch, sales invoice, exchange sale, customer, cashier, product, batch, quantity, reason, settlement, status, and inspection.
- Customer Return report supports filters by date, branch, customer type, cashier, product, impact status, and reason.
- Sales report CSV includes Customer Return and Net Total columns.
- Customer Return report CSV is exportable through existing report export permission.
- Existing supplier return reporting, Credit Note reporting, Supplier Account Statement, DMS, and Dashboard behavior remain compatible.

## Implementation Summary

- Extended `ReportService::summary()` with Customer Return and net sales metrics:
  - `customer_return_count`
  - `customer_return_item_count`
  - `customer_return_total`
  - `customer_return_exchange_total`
  - `customer_return_paid_difference_total`
  - `customer_return_refund_difference_total`
  - `net_sales_total`
  - `customer_return_dpp_total`
  - `customer_return_tax_total`
  - `net_sales_dpp_total`
  - `net_sales_tax_total`
- Updated `tax_payable_total` to use net sales tax minus purchase tax.
- Extended `ReportService::salesQuery()` with Customer Return impact total per paid sale.
- Added `ReportService::customerReturnItemsQuery()` for item-level Customer Return reporting.
- Added report registry metadata for `reports.customer-returns`.
- Added Customer Return DataTable endpoint and CSV export endpoint in `ReportController`.
- Added cashier, Customer Return status, and reason filters to the existing report page.
- Added Customer Return and Net Sales summary cards.
- Added Customer Return Report table on the existing report page.
- Updated sales CSV export with Customer Return and Net Total columns.
- Added `Sale::returnOrders()` relation for sales report return impact lookup.
- Added report regression coverage for summary metrics, sales/customer-return DataTables, and CSV exports.

## Report Impact Rules

- Only sale returns (`ReturnOrderType::Sale`) are included.
- Only `Approved` and `Completed` returns affect net sales.
- Customer Return amount reduces gross sales to produce net sales.
- Customer Return item tax reduces sales tax to produce net sales tax.
- Exchange amount and difference values are reported as settlement visibility; they do not create a new sales reporting engine.
- The existing paid Exchange Sale remains part of normal sales reporting.

## Architecture Guardrail

- No `ReportEngine`.
- No `AnalyticsEngine`.
- No `CustomerReturnReportEngine`.
- No `SalesReportEngine`.
- No new reporting module.
- Existing `ReportService`, `ReportController`, DataTables, report registry, Blade report page, and CSV export flow are reused.
- Existing `ReturnOrderService`, `FinancialRecordingService`, `ReceiptService`, `DocumentRegistryService`, `ImportExportService`, and `AnalyticsService` remain compatible.
- Supplier Return behavior remains unchanged.
- Credit Note behavior remains unchanged.
- Supplier Account Statement remains unchanged.
- BA-PATCH-000 remains compatible.
- BA-CR-001 through BA-CR-005 remain compatible.
- Enterprise Core remains unchanged.

## Regression Evidence

```text
php artisan test tests/Feature/ReportTest.php
Tests: 6 passed (52 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/PrintHistoryTest.php
Tests: 31 passed (367 assertions)
```

Static verification:

```text
PHP lint: PASS for ReportService, ReportController, Sale model, and ReportTest.
JavaScript parse check: PASS for public/js/modules/report.js.
```

## Migration

- None.

## Out Of Scope

- Full Customer Return analytics dashboard by reason/cashier/product/inspection outcome.
- POS one-click exchange creation flow.
- New reporting, analytics, dashboard, or export engine.
- Automated refund payment execution.
- Dedicated destruction certificate analytics.

## Breaking Change

None. This BA is additive and reuses existing report governance.
