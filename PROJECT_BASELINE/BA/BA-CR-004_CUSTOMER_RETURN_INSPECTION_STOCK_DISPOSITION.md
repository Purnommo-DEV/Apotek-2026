# BA-CR-004 - Customer Return Inspection & Stock Disposition

Status: IMPLEMENTED
Date: 2026-07-10
Domain: DOMAIN-002 Customer Return & Exchange Lifecycle Management
Version: v1.3.7

## Context

BA-CR-001 through BA-CR-003 completed Customer Return eligibility, exchange settlement, and approval workflow. BA-CR-004 adds the required inspection and stock disposition layer after Customer Return approval.

Customer Return goods must not directly return to sellable stock after approval. Goods must be inspected per item before inventory posting.

## Expected Behavior

- Only approved Customer Return can enter inspection.
- Inspection is performed per item.
- Inspector, inspection date, inspection note, inspection status, and inspection history are recorded.
- Item inspection results:
  - `LAYAK_JUAL`
  - `KARANTINA`
  - `MUSNAH`
- `LAYAK_JUAL` posts the returned item back to stock through existing `InventoryEngine`.
- `KARANTINA` posts the item to an existing warehouse/location selected as quarantine.
- `MUSNAH` records disposition without deleting stock directly.
- Inventory posting only occurs from inspection completion.
- Customer Return reaches final `Completed` status after inspection and inventory posting.
- Completed inspection is immutable through normal workflow.

## Implementation Summary

- Added additive inspection fields to `return_orders`:
  - `inspection_status`
  - `inspection_started_at`
  - `inspection_completed_at`
  - `inspected_by`
  - `inspection_snapshot`
  - `disposition_summary`
  - `inspection_notes`
  - `inspection_attachments`
  - `inventory_posted_at`
  - `inventory_posted_by`
- Added additive inspection fields to `return_order_items`:
  - `inspection_result`
  - `disposition`
  - `inspection_note`
  - `disposition_warehouse_id`
  - `inventory_posted_at`
  - `inventory_posted_by`
- Existing `ReturnOrderService` now starts and completes Customer Return inspection.
- Final approval no longer posts Customer Return inventory.
- Existing `InventoryEngine` performs stock posting after inspection completion.
- Existing warehouse/location mechanism is reused for quarantine disposition.
- Existing `DocumentRegistryService` registers Customer Return inspection metadata.
- Return UI includes Inspection Card and item disposition detail.
- Return table includes Start Inspection and Complete Inspection actions.
- Customer Return timeline includes Inspection and Inventory Posting stages.

## Audit Events

- `return.customer_inspection_started`
- `return.customer_inspection_updated`
- `return.customer_inspection_completed`
- `return.customer_item_returned_to_stock`
- `return.customer_item_quarantined`
- `return.customer_item_destroyed`

## Architecture Guardrail

- No `InspectionEngine`.
- No `StockDispositionEngine`.
- No new `InventoryEngine`.
- No new `WarehouseEngine`.
- No `QualityControlEngine`.
- Existing `ReturnOrderService`, `InventoryEngine`, `AuditTrailService`, `PolicyEngine`, and `DocumentRegistryService` are reused.
- Supplier Return behavior remains unchanged.
- Enterprise Core remains unchanged.

## Regression Evidence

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

## Migration

- `2026_07_10_000004_add_customer_return_inspection_fields.php`

## Out Of Scope

- Customer Return document/signature BA-CR-005.
- Customer Return report by cashier/product/reason BA-CR-007.
- Net sales report adjustment.
- Automated destruction certificate workflow.
- New quarantine warehouse module.

## Breaking Change

Customer Return inventory no longer increases at approval time. Inventory posting now occurs only after inspection completion. Supplier Return and existing procurement/credit note/document/reporting flows remain backward compatible.
