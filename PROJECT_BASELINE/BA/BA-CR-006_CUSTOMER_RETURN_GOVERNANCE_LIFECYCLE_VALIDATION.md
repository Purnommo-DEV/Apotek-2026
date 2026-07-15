# BA-CR-006 - Customer Return Governance & Lifecycle Validation

Status: IMPLEMENTED
Date: 2026-07-10
Domain: DOMAIN-002 Customer Return & Exchange Lifecycle Management
Version: v1.3.10

## Context

BA-CR-001 through BA-CR-005 established Customer Return eligibility, exchange settlement, approval, inspection, inventory disposition, official documents, signatures, DMS registration, print history, and audit behavior. BA-CR-007 then added Customer Return reporting and net sales impact.

BA-CR-006 adds an explicit governance layer over the existing Customer Return lifecycle. It validates that sale returns cannot skip official lifecycle stages, cannot inspect before approval, cannot post inventory before inspection completion, cannot generate official final documents before `Completed`, and cannot reprocess terminal records.

## Official Lifecycle

```text
Draft
-> Submitted
-> Waiting Pharmacist Approval
-> Waiting Owner Approval (conditional)
-> Approved
-> Waiting Inspection
-> Inspection In Progress
-> Inspection Completed
-> Inventory Posted
-> Completed
```

Terminal states:

- `Completed`
- `Rejected`
- `Cancelled`

## Expected Behavior

- Customer Return status transitions must follow the official lifecycle.
- Completed, rejected, and cancelled Customer Returns are immutable from normal lifecycle actions.
- Inspection cannot start before approval is completed.
- Inventory posting cannot run before inspection is in progress and ready to complete.
- Duplicate inventory posting is blocked and audited.
- Completed status is assigned only after settlement, approval, inspection, inventory posting, and final inspection DMS document are complete.
- Official Customer Return Note and Exchange Settlement Note can be generated only after lifecycle `Completed` and no governance warning exists.
- Approval history and lifecycle snapshots remain append-only governance evidence.
- Governance warning badge and warning timeline are exposed in the existing Return UI.
- Governance failure does not auto-fix data; it blocks the action and records audit evidence.

## Implementation Summary

- Added `ReturnOrderService::governance()` as an additive lifecycle validator for `ReturnOrderType::Sale`.
- Added service-level guards for submit, approval routing, approve, reject, cancel, start inspection, complete inspection, inventory posting, completion, and official document generation.
- Added governance audit events:
  - `return.customer_governance_invalid_transition`
  - `return.customer_governance_duplicate_posting`
  - `return.customer_governance_invalid_inspection`
  - `return.customer_governance_invalid_approval`
  - `return.customer_governance_validation_failed`
- Updated Customer Return inspection completion so `Completed` is assigned only after inspection data, inventory posting metadata, and final inspection document registry are present.
- Added document generation governance in `PrintController` before DMS registration for Customer Return final documents.
- Added governance status, warning count, snapshot, and document eligibility payloads in `ReturnOrderController`.
- Updated Return UI DataTable/detail to show lifecycle governance badge, warning list, and warning timeline.
- Hid official Customer Return document quick actions until lifecycle document generation is allowed.
- Hardened `ReturnOrderPolicy` inspection actions against already posted inventory.
- Added `GovernanceValidationTest` for invalid transition, inspection before approval, and duplicate inventory posting audit.
- Updated existing receipt print fixture to satisfy the completed lifecycle governance rules.

## Governance Snapshot

The governance snapshot validates:

- `settlement_resolved`
- `approval_completed`
- `inspection_completed`
- `inventory_posted`
- `document_final`

If any required checkpoint is missing for a completed Customer Return, the UI displays a lifecycle warning and official final document generation is blocked.

## Architecture Guardrail

- No `GovernanceEngine`.
- No `ValidationEngine`.
- No `WorkflowEngine`.
- No `StateMachine`.
- No `RuleEngine`.
- No new lifecycle table was added.
- Existing `ReturnOrderService`, `ReturnOrderPolicy`, `PolicyEngine`, `ApprovalEngine`, `AuditTrailService`, `DocumentRegistryService`, `ReceiptService`, and `PrintController` are reused.
- Supplier Return behavior remains unchanged.
- Credit Note behavior remains unchanged.
- Reporting and BA-CR-007 net sales behavior remain unchanged.
- Enterprise Core remains unchanged.

## Regression Evidence

```text
php artisan test tests/Feature/GovernanceValidationTest.php
Tests: 3 passed (4 assertions)

php artisan test tests/Feature/GovernanceValidationTest.php tests/Feature/ReturnOrderTest.php tests/Feature/ApprovalTest.php tests/Feature/StockTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/AuditTrailTest.php --stop-on-failure
Tests: 45 passed (396 assertions)
```

Static verification:

```text
PHP lint: PASS for ReturnOrderService, ReturnOrderController, ReturnOrderPolicy, PrintController, and GovernanceValidationTest.
JavaScript parse check: PASS for public/js/modules/return.js.
```

## Migration

- None.

## Out Of Scope

- New governance, workflow, validation, rule, or state machine engine.
- POS one-click exchange creation flow.
- Automated refund payment execution.
- Dedicated destruction certificate workflow.
- Full Customer Return analytics dashboard.
- Category-specific exchange matrix refinement.

## Breaking Change

None. This BA is additive and reuses existing Customer Return lifecycle, approval, audit, print, and DMS governance.
