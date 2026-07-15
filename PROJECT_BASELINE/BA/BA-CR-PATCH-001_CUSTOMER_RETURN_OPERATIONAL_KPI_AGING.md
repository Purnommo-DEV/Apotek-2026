# BA-CR-PATCH-001 - Customer Return Operational KPI Aging

Status: IMPLEMENTED
Date: 2026-07-11
Domain: DOMAIN-002 Customer Return & Exchange Lifecycle Management
Version: v1.3.12
Type: Post Baseline Patch
Priority: Low

## Context

BA-CR-001 through BA-CR-007 are already implemented as the official Customer Return baseline.

BA-CR-PATCH-001 is a read-only operational reporting patch. It adds Customer Return Aging and Operational KPI visibility without changing Customer Return business rules, lifecycle, approval, inspection, settlement, inventory, financial posting, document governance, or Enterprise Core.

## Objective

Add Customer Return Aging and Operational KPI reporting by reusing existing transaction timestamps and reporting governance.

## Scope

- Operational KPI.
- Customer Return Aging.
- SLA buckets.
- Aging breakdown by status, branch, cashier, and pharmacist.
- Export through existing Customer Return report export.
- Report Registry and Audit Trail integration.

## Expected Behavior

- Aging summary shows Waiting Approval, Waiting Inspection, Waiting Inventory Posting, Waiting Completion, Completed Today, and Completed This Week.
- Summary cards show Waiting Approval, Waiting Inspection, Waiting Completion, and Average Resolution Time.
- KPI shows Average Approval Time, Average Inspection Time, Average Inventory Posting Time, and Average Completion Time.
- SLA rows show `< 1 Hari`, `1-3 Hari`, and `> 3 Hari`.
- Breakdown rows show aging by Status, Cabang, Kasir, and Apoteker.
- Filters reuse existing report filters and add Apoteker for Customer Return reporting.
- Excel/PDF export includes Aging Summary, Aging KPI, SLA, and breakdown sections.
- Report Registry records `reports.customer-returns.aging`.
- Audit Trail records report generated, previewed, and exported events through the existing report governance path.

## Timestamp Rules

- Approval time: `submitted_at` to `approved_at`.
- Inspection time: `inspection_started_at` to `inspection_completed_at`.
- Inventory posting time: `inspection_completed_at` to `inventory_posted_at`.
- Completion/resolution time: `created_at` to `completed_at`.
- Open aging clock: `created_at` to current time.
- Completed aging clock: `created_at` to `completed_at`.

## Architecture Guardrail

- Read-only.
- No new workflow.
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
- No migration.
- Existing `ReportService`, `ReturnOrderService`, `AuditTrailService`, `ReportRegistry`, and `ImportExportService` are reused.

## Implementation Summary

- Added Customer Return Aging data to `ReportService::customerReturnReport()`.
- Added Aging Summary, KPI, SLA, and breakdown aggregation from existing `return_orders` timestamps.
- Added `reports.customer-returns.aging` registry definition.
- Added Apoteker filter through the existing Customer Return report filter path.
- Added Aging card and Aging tab to the existing report page.
- Added Aging rows to Customer Return CSV/Excel/PDF export payload.
- Added export audit/registry update for the Aging report key.
- Hardened Customer Return report date filtering with inclusive `whereDate` comparisons.

## Regression Evidence

```text
php artisan test tests/Feature/ReportTest.php --stop-on-failure
Tests: 8 passed (96 assertions)

php artisan test tests/Feature/ImportExportTest.php --stop-on-failure
Tests: 6 passed (32 assertions)

php artisan test tests/Feature/ReportTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ImportExportTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 34 passed (303 assertions)
```

## Migration

- None.

## Breaking Change

None. This patch is additive and preserves 001A, 001B, 001C, 001D, 001E, 001F, BA-PATCH-000, Supplier Account Statement, BA-CR-001, BA-CR-002, BA-CR-003, BA-CR-004, BA-CR-005, BA-CR-006, BA-CR-007, and Enterprise Core compatibility.
