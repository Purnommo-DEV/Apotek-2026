# DOMAIN-002 Traceability Matrix

## Metadata

| Item | Value |
| --- | --- |
| Domain | DOMAIN-002 Customer Return & Exchange Management |
| Version | v1.3.13 |
| Status | FINAL / READY |
| Coverage | BA-CR-001 sampai BA-CR-008 dan BA-CR-PATCH-001 |

## Traceability Matrix

| Requirement | BA | Implementation | Service | Controller | View | Test | Status |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Validasi source sale/invoice, same-day/window policy, checklist, active reason, dan remaining quantity | BA-CR-001 | Eligibility fields, checklist, policy validation, dan audit event | `ReturnOrderService`, `SaleService`, `PolicyEngine`, `AuditTrailService` | `ReturnOrderController`, `SystemSettingController` | `resources/views/master/returns/index.blade.php`, `public/js/modules/return.js` | `ReturnOrderTest`, `SaleTest`, `SystemSettingTest`, `AuditTrailTest` | PASS |
| Return total vs Exchange Sale, difference type, settlement status, additional payment/refund traceability | BA-CR-002 | Exchange relation, settlement snapshot, difference handling, financial event | `ReturnOrderService`, `SaleService`, `TaxEngine`, `FinancialRecordingService`, `AuditTrailService` | `ReturnOrderController` | `resources/views/master/returns/index.blade.php`, `resources/views/prints/receipt.blade.php`, `public/js/modules/return.js` | `ReturnOrderTest`, `SaleTest`, `FinancialRecordingTest`, `AuditTrailTest`, `ReceiptPrintTest` | PASS |
| Pharmacist/Owner approval, threshold, creator separation, approval history | BA-CR-003 | Approval statuses, approval snapshot, role routing, and approval request | `ReturnOrderService`, `ApprovalEngine`, `ReturnOrderPolicy`, `PolicyEngine`, `AuditTrailService` | `ReturnOrderController`, `ApprovalController` | `resources/views/master/returns/index.blade.php`, `resources/views/master/approvals/index.blade.php`, `public/js/modules/return.js`, `public/js/modules/approval.js` | `ReturnOrderTest`, `ApprovalTest`, `AuditTrailTest`, `SystemSettingTest` | PASS |
| Per-item inspection dan stock disposition `LAYAK_JUAL`, `KARANTINA`, `MUSNAH` | BA-CR-004 | Inspection metadata, disposition summary, delayed inventory posting | `ReturnOrderService`, `InventoryEngine`, `AuditTrailService`, `DocumentRegistryService` | `ReturnOrderController` | `resources/views/master/returns/index.blade.php`, `public/js/modules/return.js` | `ReturnOrderTest`, `StockTest`, `OpeningStockTest`, `AuditTrailTest`, `DocumentRegistryTest` | PASS |
| Official Customer Return Note, Exchange Settlement Note, signature, DMS, print/reprint history | BA-CR-005 | Document numbers, signature blocks, registry metadata, print activity | `DocumentNumberService`, `DocumentRegistryService`, `ReceiptService`, `AuditTrailService` | `PrintController`, `ReturnOrderController`, `DocumentRegistryController` | `resources/views/prints/receipt.blade.php`, `resources/views/master/returns/index.blade.php`, `public/js/modules/return.js`, `public/js/modules/document-registry.js` | `ReturnOrderTest`, `ReceiptPrintTest`, `PrintHistoryTest`, `DocumentRegistryTest`, `AuditTrailTest` | PASS |
| Lifecycle checkpoint, terminal-state protection, document eligibility, governance warnings | BA-CR-006 | Governance snapshot, validation, immutability guard, blocked official document generation | `ReturnOrderService`, `ReturnOrderPolicy`, `PolicyEngine`, `DocumentRegistryService`, `AuditTrailService` | `ReturnOrderController`, `PrintController` | `resources/views/master/returns/index.blade.php`, `resources/views/prints/receipt.blade.php`, `public/js/modules/return.js` | `GovernanceValidationTest`, `ReturnOrderTest`, `ApprovalTest`, `DocumentRegistryTest`, `ReceiptPrintTest`, `AuditTrailTest` | PASS |
| Return report, exchange report, net sales impact, per cashier/product/reason/status | BA-CR-007 | Read-only report queries, net sales aggregation, registry, CSV/Excel/PDF output | `ReportService`, `ImportExportService`, `AuditTrailService`, `ReturnOrderService` | `ReportController`, `ImportExportController` | `resources/views/master/reports/index.blade.php`, `public/js/modules/report.js` | `ReportTest`, `ImportExportTest`, `ReturnOrderTest`, `AuditTrailTest` | PASS |
| Aging dan operational KPI: waiting approval, inspection, completion, SLA/aging buckets | BA-CR-PATCH-001 | Aging rows, KPI aggregation, Apoteker filter, export payload | `ReportService`, `ImportExportService`, `AuditTrailService` | `ReportController`, `ImportExportController` | `resources/views/master/reports/index.blade.php`, `public/js/modules/report.js` | `ReportTest`, `ImportExportTest`, `AuditTrailTest` | PASS |
| Executive dashboard, trends, top dimensions, KPI, insight, recommendation, heatmap, comparison, filters, export | BA-CR-008 | Customer Return dashboard payload and read-only BI output | `AnalyticsService`, `ReportService`, `ImportExportService`, `AuditTrailService` | `AnalyticsController`, `ImportExportController` | `resources/views/master/analytics/index.blade.php`, `public/js/modules/analytics.js` | `AnalyticsTest`, `ReportTest`, `ImportExportTest`, `AuditTrailTest` | PASS |

## Traceability Interpretation

- Semua requirement utama mempunyai jalur dari BA ke implementation, service, controller, view, dan test.
- Transactional BA memakai Return UI dan lifecycle service sebagai jalur utama.
- Reporting BA memakai Report UI, ReportService, export service, registry, dan audit.
- BI BA memakai Analytics UI dan analytics module, tetapi tetap menggunakan data/report service existing.
- Tidak ada baris traceability yang bergantung pada engine baru.

## Verification

| Verification item | Result |
| --- | --- |
| BA-CR coverage | 8 BA covered |
| Patch coverage | 1 patch covered |
| Required traceability columns | Complete |
| Status per requirement | PASS |
| New engine dependency | None |
| Closure documentation change only | PASS |
