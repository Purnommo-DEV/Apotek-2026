# BA-CR-003 - Customer Return Approval Workflow

Status: IMPLEMENTED
Date: 2026-07-10
Domain: DOMAIN-002 Customer Return & Exchange Lifecycle Management
Version: v1.3.6

## Context

BA-CR-001 validates Customer Return eligibility and checklist completeness. BA-CR-002 calculates exchange settlement and difference handling. BA-CR-003 adds the required approval workflow before any later inspection or stock disposition work.

Customer Return continues to use the existing `ReturnOrder` foundation and remains represented by `ReturnOrderType::Sale`.

## Expected Behavior

- Customer Return is created as `Draft`.
- Submit changes the return to `Submitted`, then routes it to `Waiting Pharmacist Approval`.
- Pharmacist approval is required by default.
- Owner approval is required by default only when the Customer Return approval amount is above the configured owner threshold.
- Default owner threshold is `1000000`.
- Approval amount uses the highest relevant Customer Return value: exchange amount, return amount, absolute difference amount, or subtotal.
- If total settlement is less than or equal to threshold, pharmacist approval finalizes the Customer Return as `Approved`.
- If total settlement is above threshold, pharmacist approval routes the Customer Return to `Waiting Owner Approval`.
- Owner can approve or reject the Customer Return at the owner stage.
- Creator cannot approve their own Customer Return when approval separation is active.
- Approved Customer Return is locked from normal edit flow; operational correction must use cancel/create-new governance.

## Implementation Summary

- Added Customer Return approval lifecycle statuses:
  - `waiting_pharmacist_approval`
  - `waiting_owner_approval`
- Added additive approval tracking fields to `return_orders`:
  - `pharmacist_approved_by`
  - `owner_approved_by`
  - `pharmacist_approved_at`
  - `owner_approved_at`
  - `approval_snapshot`
- Existing `ReturnOrderService` now owns Customer Return approval routing.
- Existing `ApprovalEngine` is reused to create and resolve `ApprovalRequest` records.
- Existing Approval Matrix is reused with these Customer Return actions:
  - `returns/customer-return-pharmacist`
  - `returns/customer-return-owner`
- Existing `ReturnOrderPolicy` enforces stage-based approval role and creator separation.
- Existing `PolicyEngine` reads the new System Settings:
  - `customer_return_requires_pharmacist`
  - `customer_return_requires_owner`
  - `customer_return_owner_threshold`
- Existing Approval page can approve/reject Customer Return approval requests.
- Existing Return UI now displays Approval Timeline, Approval Status, Current Approver, Approval Progress, and Approval History.
- Existing Return dashboard now includes Customer Return approval widgets:
  - Waiting Pharmacist Approval
  - Waiting Owner Approval
  - Approved Today
  - Rejected Today

## Roles And Permissions

- Apoteker can approve `Waiting Pharmacist Approval`.
- Owner can approve `Waiting Owner Approval`.
- Super Admin can approve Customer Return stages through the existing `returns.approve` permission.
- Approval page routes now accept `returns.approve` alongside stock and sales approval permissions.

## Audit Events

- `return.customer_submitted`
- `return.customer_waiting_pharmacist_approval`
- `return.customer_pharmacist_approved`
- `return.customer_waiting_owner_approval`
- `return.customer_owner_approved`
- `return.customer_rejected`
- `return.customer_cancelled`
- Existing `return.approved` remains the final approval audit event.

## Architecture Guardrail

- No `CustomerReturnApprovalEngine`.
- No `WorkflowEngine`.
- No replacement `ApprovalEngine`.
- No `NotificationEngine`.
- No `RuleEngine`.
- Existing `ReturnOrderService`, `ApprovalEngine`, `ReturnOrderPolicy`, `PolicyEngine`, `AuditTrailService`, and `SystemSettingService` are reused.
- Supplier Return behavior remains unchanged.
- Inspection and stock disposition remain out of BA-CR-003 scope.

## Regression Evidence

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

Note: no separate `PolicyTest` file exists in the current repository. Policy and creator-separation coverage is exercised through `ReturnOrderTest` and Approval page coverage is exercised through `ApprovalTest`.

## Migration

- `2026_07_10_000003_add_customer_return_approval_fields_to_return_orders.php`

## Out Of Scope

- Customer Return inspection.
- Quarantine/separated/destroyed stock disposition.
- Customer signature.
- Customer Return report by cashier/product/reason.
- Net sales report adjustment.
- Automated refund payment execution.
- Notification delivery workflow.

## Breaking Change

None.
