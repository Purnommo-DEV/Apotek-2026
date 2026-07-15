# BA-CR-002 - Exchange Settlement & Difference Handling

Status: IMPLEMENTED
Date: 2026-07-10
Domain: DOMAIN-002 Customer Return & Exchange Lifecycle Management
Version: v1.3.5

## Context

Customer Return is exchange-oriented. BA-CR-001 already enforces invoice eligibility, same-day/window policy, checklist completeness, and active return reason. BA-CR-002 extends the same existing return flow so every Customer Return compares the returned value with the replacement Exchange Sale value.

## Expected Behavior

- Customer Return must have a source Sale and an Exchange Sale.
- Exchange Sale must be paid, valid, not void/cancelled, same branch, and same registered customer when the source Sale has a patient.
- Return Total is calculated from returned line snapshots through the existing `TaxEngine`.
- Exchange Total is taken from the paid Exchange Sale grand total.
- Difference is calculated as `Exchange Total - Return Total`.
- Difference types: `MORE_EXPENSIVE`, `CHEAPER`, and `EQUAL`.
- Settlement statuses: `pending`, `balanced`, `additional_payment_required`, `refund_difference`, `completed`, and `cancelled`.
- More expensive exchange records additional difference payment.
- Cheaper exchange records refund difference but does not auto refund.
- Equal exchange becomes balanced.

## Implementation Summary

- Added additive settlement fields to `return_orders`.
- Added `Sale::exchangeReturnOrders()` relationship.
- Added `FinancialRecordType::CustomerExchangeSettlement`.
- Added `FinancialRecordingService::recordExchangeSettlement()`.
- Existing `ReturnOrderService` now calculates settlement after return item subtotal is finalized.
- Existing `SaleService` is reused to validate Exchange Sale eligibility.
- Return UI now includes Exchange Summary Card.
- Return detail modal shows Exchange Settlement and Exchange Detail.
- Customer Return Note / return receipt now includes returned items, exchange items, difference, and settlement status.
- Settlement snapshot is stored for BA-CR-007 reporting and net sales impact work.

## Audit Events

- `return.exchange_created`
- `return.settlement_calculated`
- `return.difference_payment`
- `return.difference_refund_recorded`
- `return.settlement_completed`

## Architecture Guardrail

- No `CustomerReturnEngine`.
- No `ExchangeEngine`.
- No `RefundEngine`.
- No `FinancialEngine`.
- No `ReportEngine`.
- No `DocumentEngine`.
- Existing `FinancialRecordingService`, `TaxEngine`, `AuditTrailService`, `PolicyEngine`, and receipt/document foundations are reused.
- Inventory flow remains unchanged.
- Supplier Return business rules remain unchanged.

## Regression Evidence

```text
php artisan test tests/Feature/ReturnOrderTest.php
Tests: 13 passed (105 assertions)

php artisan test tests/Feature/SaleTest.php tests/Feature/FinancialRecordingTest.php tests/Feature/AuditTrailTest.php tests/Feature/DocumentRegistryTest.php
Tests: 29 passed (191 assertions)
```

Note: no separate `TaxTest` file exists in the current repository. Return tax prorating coverage for BA-CR-002 is exercised through `ReturnOrderTest` via the existing `TaxEngine`.

## Out Of Scope

- Customer Return approval workflow thresholds.
- Inventory exchange flow changes.
- Signature capture.
- Customer return reporting and dashboard.
- Net sales reporting impact.
- Automated refund payment execution.

## Breaking Change

None.
