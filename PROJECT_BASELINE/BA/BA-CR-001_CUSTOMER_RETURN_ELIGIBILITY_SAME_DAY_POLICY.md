# BA-CR-001 - Customer Return Eligibility & Same-Day Policy

Status: IMPLEMENTED
Tanggal Implementasi: 2026-07-10
Domain: DOMAIN-002 Customer Return & Exchange Lifecycle Management

## Context

Customer Return foundation already existed through `ReturnOrderType::Sale`, `ReturnOrderService`, `SaleService`, `InventoryEngine`, `FinancialRecordingService`, `AuditTrailService`, and `ReceiptService`. BA-CR-001 strengthens eligibility validation without creating a new engine and without changing Supplier Return business rules.

## Business Rule

- Customer Return must reference an existing Sale, Sale Item, and Sales Invoice.
- Source invoice must be valid, paid, not voided/cancelled.
- Customer Return is same-day by default.
- Return window is configurable through System Setting.
- Customer must complete structured checklist: invoice, receipt, packaging, seal, box, and accessories/components.
- Customer Return must use active Master Return Reason.
- Return quantity must not exceed remaining returnable quantity.

## Implementation Scope

- Additive eligibility/checklist fields on `return_orders`.
- Customer Return settings in System Setting and PolicyEngine.
- Customer Return validation inside existing `ReturnOrderService`.
- Customer Return Eligibility Card and structured checklist in existing return UI.
- Audit trail for eligibility checked, checklist completed, eligibility failed, invoice validation failed, and same-day validation failed.

## Out of Scope

- Exchange settlement difference.
- Customer return inspection/disposition.
- Customer signature.
- Customer return reporting/dashboard.
- New engine or architecture change.

## Verification

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 10 passed (72 assertions)

php artisan test tests/Feature/SaleTest.php tests/Feature/StockTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/AuditTrailTest.php tests/Feature/DocumentRegistryTest.php
Tests: 38 passed (242 assertions)

php artisan test tests/Feature/SystemSettingTest.php
Tests: 6 passed (38 assertions)
```

## Backward Compatibility

- Supplier Return lifecycle and credit settlement remain unchanged.
- Existing ReturnOrder, Sales, Stock, Financial Recording, Audit Trail, Document Registry, and System Setting tests pass.
- No `CustomerReturnEngine`, `ExchangeEngine`, or new business engine was introduced.
