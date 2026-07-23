# ERP-V21-005 Enterprise Batch Lifecycle

## Document Control

| Attribute | Value |
| --- | --- |
| Document ID | ERP-V21-005 |
| Product | Enterprise ERP v2.1 |
| Part | Part 4 - Enterprise Batch Lifecycle |
| Document type | Enterprise Design Document / Implementation Record / ADR |
| Version | Final Enterprise Edition |
| Date | 18 July 2026 |
| Status | IMPLEMENTED |
| Architecture parent | ERP-V21-001 Enterprise Policy Architecture |
| Design parent | ERP-V21-002 Enterprise Policy Engine Implementation Design Review |
| Core parent | ERP-V21-003 Enterprise Policy Engine Core Implementation |
| Pricing parent | ERP-V21-004 Enterprise Dynamic Pricing Engine |
| Product and pricing baseline | EDD-001 Master Product and Pricing Engine |
| Audit baseline | ERP-POLICY-001 Enterprise Policy Engine and Batch Lifecycle Forensic Audit |
| Database migration | One additive immutable evidence table |
| Route and public API change | NONE |
| Controller change | NONE |
| Business workflow change | NONE |
| Inventory or financial ownership change | NONE |

## 1. Executive Summary

ERP-V21-005 implements Enterprise Batch Lifecycle as an additive evidence and
governance subsystem. Every physical stock batch can now be represented by one
canonical identity, deterministic lifecycle state, health, risk profile,
immutable timeline, historical snapshot, replay, and cross-module
traceability.

The implementation deliberately preserves the certified ERP v2.0 ownership
model:

- `InventoryEngine` remains the stock mutation, quantity, reservation,
  allocation, and movement owner.
- Existing FEFO logic remains the batch selector.
- The Enterprise Policy Engine remains the policy decision owner.
- Enterprise Dynamic Pricing remains the pricing decision owner.
- Existing transaction services remain the workflow executors.
- Existing financial services remain the financial posting owners.
- Reporting, dashboard, and audit continue to read existing business records.

Batch Lifecycle records what happened after the existing owner successfully
performs an operation. It never selects stock, changes quantity, calculates a
transaction price, posts finance, or creates a competing workflow.

The canonical batch identity is `medicine_stocks.stock_identity`. The new
`batch_lifecycle_snapshots` table stores immutable evidence for that identity;
it is not a batch master and does not introduce a second batch ID.

Final validation result:

| Quality gate | Result |
| --- | --- |
| Batch Lifecycle unit and feature tests | 18 passed, 98 assertions |
| Policy and Dynamic Pricing dependency regression | 43 passed, 387 assertions |
| Related transaction regression | 109 passed, 1,073 assertions |
| Full ERP regression | 538 passed, 4,382 assertions |
| Live local business database validation | PASS |
| Canonical identity duplicate count | 0 |
| Timeline, snapshot, replay, and traceability | PASS |
| FEFO, policy, and pricing integration | PASS |
| Inventory and financial reconciliation | PASS |
| Dashboard and reporting reconciliation | PASS |
| Rollback and retry | PASS |

## 2. Architecture

### 2.1 Ownership Boundary

| Concern | Authoritative owner | Batch Lifecycle role |
| --- | --- | --- |
| Stock mutation | `InventoryEngine` | Observe committed movement |
| Quantity | `InventoryEngine` and stock ledger | Snapshot actual quantities |
| Reservation | `InventoryEngine` | Record reserved and released events |
| Allocation | `InventoryEngine` / existing FEFO | Record selected allocation |
| Batch identity | `MedicineStock::stock_identity` | Validate and project identity |
| Batch state | `BatchStateMachine` | Produce deterministic evidence state |
| Policy | Enterprise Policy Engine | Consume `PolicyDecision` |
| Price | Enterprise Dynamic Pricing | Consume pricing portion of `PolicyDecision` |
| Financial posting | Existing financial services | Link documents, never post |
| Timeline and replay | Batch Lifecycle snapshot store | Persist and replay evidence |
| Traceability | Batch Lifecycle traceability service | Link existing business objects |

### 2.2 Dependency Flow

```mermaid
flowchart LR
    Transaction["Existing transaction service"] --> Inventory["InventoryEngine"]
    Inventory --> Movement["StockMovement / StockReservation"]
    Movement --> Listener["Additive model listener"]
    Listener --> Lifecycle["EnterpriseBatchLifecycleService"]
    Lifecycle --> Factory["PolicyEvaluationRequestFactory::fromBatch"]
    Factory --> Policy["PolicyDecisionGateway"]
    Policy --> Decision["PolicyDecision + PricingDecision payload"]
    Lifecycle --> Snapshot["Immutable BatchLifecycleSnapshot"]
    Snapshot --> Replay["Timeline / replay"]
    Lifecycle --> Trace["Cross-module traceability"]
```

The dependency is one way. Existing ERP engines do not depend on the Batch
Lifecycle subsystem. Lifecycle listeners run inside the existing database
transaction, so an outer rollback removes both the business mutation and its
evidence. A failed evidence write therefore cannot leave a false committed
timeline.

### 2.3 Implemented Components

| Component | Responsibility |
| --- | --- |
| `BatchIdentity` | Immutable projection of canonical identity and operational references |
| `BatchLifecycleEvent` | Timestamp, actor, module, reference, reason, and state transition |
| `BatchRisk` | One fact-backed risk result and evidence |
| `BatchTraceability` | Nodes, links, and orphan-event findings |
| `BatchSnapshot` | Integrity-protected historical payload and replay contract |
| `BatchLifecycleConfiguration` | Effective version and enablement from existing settings |
| `BatchHealthPolicy` | Policy-layer batch health decision |
| `BatchStateMachine` | Deterministic transition planning and validation |
| `BatchEvidenceProjector` | Read-only projection from current models and ledger |
| `BatchRiskAssessor` | Risk classification from projected actual facts |
| `BatchTraceabilityService` | Cross-module lineage graph and orphan detection |
| `BatchSnapshotStore` | Immutable persistence, ordering, idempotency, timeline, and replay |
| `EnterpriseBatchLifecycleService` | Coordination only; no business mutation |

### 2.4 Integration Points

Additive listeners record:

- `StockMovement` creation.
- `StockReservation` creation and status update.
- `ReturnOrderItem` inventory disposition.
- `SupplierInvoice` creation and status update.
- `SupplierPayment` creation and status update.
- `CreditNote` creation and status update.
- `StockOpnameItem` creation, including zero-difference counts.

`MedicineStock` and `StockReservation` expose evidence relationships.
`InventoryEngine` exposes idempotent reservation and release operations while
retaining ownership of the quantity. Generic model audit intentionally skips
`BatchLifecycleSnapshot` because each snapshot is already dedicated immutable
audit evidence; this avoids duplicate audit noise.

No new `InventoryEngine`, `BatchAllocationEngine`, `PricingEngine`,
`PolicyEngine`, financial engine, route, controller, or public API was created.

## 3. Batch Identity

### 3.1 Single Source of Truth

`MedicineStock::identityFor()` and `medicine_stocks.stock_identity` remain the
single source of truth. The identity continues to represent the existing stock
grain of branch, warehouse, medicine, batch number, and expiry date.

The following identifiers are intentionally distinct:

- `stock_identity`: canonical batch/stock business identity.
- `medicine_stock_id`: database row reference for that canonical identity.
- `snapshot_uid`: immutable evidence-record identifier.
- `event_key`: idempotency identifier for one lifecycle event.

`snapshot_uid` and `event_key` do not identify a second batch. Every snapshot
stores and validates the same canonical `stock_identity` as its
`MedicineStock` owner.

### 3.2 Identity Projection

| Required attribute | Actual source |
| --- | --- |
| Batch Identity | `medicine_stocks.stock_identity` |
| Batch Number | `medicine_stocks.batch_number` |
| Lot Number | Existing batch number; no separate lot field exists |
| Medicine | `medicine_stocks.medicine_id` |
| Supplier | Goods Receipt -> Purchase Order -> Supplier |
| Purchase Reference | Existing Purchase Order |
| Receiving Reference | Existing Goods Receipt |
| Supplier Invoice Reference | Existing Supplier Invoice item relation |
| Supplier Payment Reference | Existing payments for the linked invoice |
| Warehouse | `medicine_stocks.warehouse_id` |
| Rack | `null`; no authoritative rack field exists in current implementation |
| Manufacture Date | `null`; no authoritative manufacture-date field exists |
| Expired Date | `medicine_stocks.expired_at` |
| Initial Quantity | Reconstructed from stock movement ledger |
| Current Quantity | Current `medicine_stocks.quantity` |
| Reserved Quantity | Active, unexpired `stock_reservations` |
| Sold Quantity | Sale movement ledger |
| Returned Quantity | Sale-return movement ledger |
| Destroyed Quantity | Return disposition and movement evidence |
| Stock Identity | Same canonical `stock_identity` |
| Policy Version | Batch health policy decision |
| Pricing Version | Dynamic Pricing decision version |
| Lifecycle Version | Batch Lifecycle configuration version |

Missing first-class rack, lot, or manufacture-date fields are not fabricated.
This preserves evidence integrity and prevents a local identity from silently
becoming authoritative.

### 3.3 Identity Verification

The live database reconciliation grouped `medicine_stocks.stock_identity` and
found zero duplicate canonical identities. Transfer creates a distinct stock
identity at the destination warehouse, then traceability links source and
destination through `transfer_lineage`; it does not reuse an identity across
two warehouse locations.

## 4. State Machine

The official state contract is:

`CREATED`, `ORDERED`, `RECEIVED`, `QUALITY_CHECK`, `AVAILABLE`, `RESERVED`,
`ALLOCATED`, `PICKED`, `SOLD`, `CUSTOMER_RETURN`, `SUPPLIER_RETURN`,
`QUARANTINE`, `DAMAGED`, `NEAR_EXPIRED`, `EXPIRED`, `DESTROYED`, and
`ARCHIVED`.

### 4.1 Deterministic Plans

| Operation | Transition plan |
| --- | --- |
| First purchase receiving | `CREATED -> ORDERED -> RECEIVED -> QUALITY_CHECK -> health state` |
| First transfer into a new identity | `CREATED -> RECEIVED -> QUALITY_CHECK -> health state` |
| Additional receiving into an active identity | Record event and preserve current health state |
| Replenish an archived/destroyed identity through a valid receive | `RECEIVED -> QUALITY_CHECK -> health state` |
| Reservation | Current state -> `RESERVED` |
| Reservation release | `RESERVED` -> current policy health state |
| Sale | `ALLOCATED -> PICKED -> SOLD`; return to health state when quantity remains |
| Sale return or void | `CUSTOMER_RETURN -> health state` |
| Supplier return | `SUPPLIER_RETURN -> health state/ARCHIVED` |
| Transfer out | `ALLOCATED -> PICKED -> health state/ARCHIVED` |
| Adjustment out to zero | Current state -> `ARCHIVED` |
| Return disposition | Policy health state such as `QUARANTINE`, `DAMAGED`, or `DESTROYED` |
| Invoice, payment, credit note, zero-difference opname | State-preserving evidence event |

Every requested transition is validated against an explicit allowed-from
matrix. Invalid transitions throw a domain exception inside the transaction.
`DESTROYED` is terminal while the source quantity is exhausted. A legitimate
later receiving or customer return may restore lineage; an arbitrary policy
checkpoint cannot reactivate it.

Partial operations describe transaction progress without falsely declaring the
whole physical batch terminal. For example, a partial sale records
`ALLOCATED`, `PICKED`, and `SOLD`, then returns the current batch to its actual
health state if stock remains.

## 5. Lifecycle

The lifecycle combines current state with immutable event evidence:

1. Existing services create or mutate the business document.
2. `InventoryEngine` locks and mutates the canonical stock row.
3. Existing stock movement or reservation records are committed in the same
   transaction.
4. The additive listener projects actual facts after mutation.
5. `PolicyDecisionGateway` evaluates the batch request in preview/read-only
   mode.
6. `BatchStateMachine` produces a valid transition plan.
7. One immutable snapshot is stored for each state step.
8. Document lifecycle events can extend the same timeline without changing
   stock.
9. Timeline, replay, health, risk, and traceability read the stored evidence.

The configured lifecycle policy ID is
`ERP-V21-005.BATCH-LIFECYCLE`, default version `4.0.0`, effective from
`2026-07-17 00:00:00` in application timezone. Enablement, version, and
effective date use existing system settings and require no new schema.

Events before the effective date are not retroactively converted to snapshots.
Existing relational records remain traceable, while authoritative lifecycle
replay begins with the first ERP-V21-005 snapshot.

## 6. Timeline

Each timeline entry contains:

- `snapshot_uid` and per-stock sequence.
- Canonical `stock_identity`.
- From-state, to-state, state, and health.
- Event type and unique event key.
- Timestamp (`occurred_at`).
- Actor.
- Source module.
- Resolved reference type, ID, and number.
- Human-readable reason.
- Quantity, policy, pricing, risk, and traceability evidence.

The implemented timeline covers:

| Business event | Evidence event |
| --- | --- |
| Receiving | `stock_movement.purchase` |
| Transfer | `stock_movement.transfer_out`, `stock_movement.transfer_in` |
| Adjustment | `stock_movement.adjustment_in`, `stock_movement.adjustment_out` |
| Stock opname | Movement event plus `stock_opname.counted`; zero difference is still recorded |
| Reservation | `reservation.reserved`, `reservation.released` |
| POS | `stock_movement.sale` |
| Sale return/void | `stock_movement.sale_return` / sale-void movement |
| Supplier return | `stock_movement.purchase_return` |
| Return quarantine/destroy | `return_disposition.quarantined`, `return_disposition.destroyed` |
| Supplier invoice | Status-specific `supplier_invoice.*` |
| Supplier payment | Status-specific `supplier_payment.*` |
| Credit note | Status-specific `credit_note.*` |

The live timeline contained all required transaction event families, including
invoice states from draft through paid, payment states from draft through paid,
credit note active, quarantine, destroy, stock opname, and all relevant stock
movements.

Retry is idempotent. A movement already represented in lifecycle evidence is a
no-op, and event keys are unique. Document event keys use a bounded composite
hash so they remain below the database length limit while preserving stock and
document specificity.

## 7. Snapshot

`batch_lifecycle_snapshots` is an additive immutable evidence table. It stores:

- Canonical stock and optional movement/actor references.
- Unique snapshot UID and per-stock sequence.
- State, health, event identity, module, reference, reason, and timestamp.
- JSON payload containing identity, quantities, price, policy, pricing,
  lifecycle, risk, traceability, and event data.
- Unique integrity hash calculated from the historical payload.

Database constraints include unique snapshot UID, unique event key, unique
integrity hash, unique stock/sequence, stock/timestamp indexing, and
reference indexing. Deleting a canonical `MedicineStock` with evidence is
restricted. Movement and actor references can become null without deleting
historical evidence.

The Eloquent model rejects update and delete operations. Tests prove direct
mutation is blocked and an outer transaction rollback removes both stock and
snapshot changes. Snapshot persistence does not call any stock or finance
mutation method.

## 8. Replay

Replay selects the latest stored snapshot at or before a requested timestamp,
verifies its integrity hash, and returns the historical payload. It does not:

- Re-run current policy.
- Re-run current Dynamic Pricing.
- Recalculate current quantity.
- Reconstruct historical state from today's models.
- Perform a mutation.

The replay response explicitly reports `reevaluated = false` and
`integrity_verified = true`. Automated tests change the current near-expiry
policy after a snapshot and prove the replayed quantity, price, state, and hash
remain unchanged. Tampered payloads are rejected.

Live replay returned a historical `SOLD` snapshot with integrity verified and
no reevaluation.

## 9. Traceability

Traceability builds a graph around the canonical stock identity. Implemented
nodes and links include:

- Medicine, branch/warehouse, and canonical batch identity.
- Supplier, Purchase Order, Goods Receipt, Supplier Invoice, and Supplier
  Payment.
- Source and destination stock identities connected by warehouse transfer.
- Reservations.
- POS/Sales and customer/patient where present.
- Customer Return, Supplier Return, and Credit Note.
- Stock Opname and Opening Stock.
- Every stock movement.
- Every lifecycle snapshot.

Adjustment, destruction, archive, and audit evidence are represented by the
movement/disposition and snapshot nodes. Rack is omitted when no authoritative
rack relation exists.

Movement references are resolved against current internal source models.
Declared external references are accepted only when a reference number and
notes exist. Anything else is reported in `orphanEvents`; it is not silently
treated as resolved.

Live validation tracked six stock identities. Each returned zero orphan
events. The largest live graph contained 31 nodes and 32 links, while transfer
source and destination identities retained bidirectional lineage.

## 10. Health

Batch Lifecycle consumes batch health from
`PolicyDecision.batchDecision.health_decisions`. It never derives health in the
lifecycle coordinator. The policy-layer health contract supports:

- `HEALTHY`
- `NEAR_EXPIRED`
- `EXPIRED`
- `RESERVED`
- `BLOCKED`
- `QUARANTINE`
- `DAMAGED`
- `RETURNED`
- `DESTROYED`

The deterministic policy priority is destroyed, damaged, expired, quarantine,
blocked, returned, reserved, near-expired, then healthy. Near-expiry uses the
existing `expired_warning_days` policy setting. Product and warehouse active
status, return disposition, actual reservations, and expiry date are projected
as facts.

The health decision records reason code, policy ID, policy version, effective
timestamp, relevant configuration, and `mutation_performed = false`.

## 11. Risk

Risk assessment uses projected current facts and the policy health result. It
does not invent supplier performance, movement, minimum, or maximum values.

| Risk | Evidence |
| --- | --- |
| Near Expired Risk | Policy health and expiry date |
| Supplier Risk | Resolved supplier active status |
| Damage Risk | Damage disposition and destroyed quantity |
| Return Risk | Actual returned quantity |
| Slow Moving Risk | Stock age, positive quantity, and no sales |
| Fast Moving Risk | Sold quantity and current quantity at/below minimum |
| Overstock Risk | Current quantity above configured product maximum |
| Understock Risk | Current quantity at/below minimum with actual sales |

Every risk result includes active state, severity, type, and evidence. A risk
classification is advisory evidence; it does not mutate stock, price, policy,
or workflow.

## 12. FEFO Integration

Existing FEFO remains the only selector. Batch Lifecycle:

- Does not query candidates to choose a batch.
- Does not reorder an allocation.
- Does not reserve or lock a candidate.
- Does not replace `InventoryEngine` allocation.
- Records the allocation and stock identity actually selected by FEFO.

The feature test creates near-expiry and far-expiry stock and proves the POS
uses the near-expiry batch first and spans both batches when required. The live
POS likewise consumed the near-expiry identity first and produced a two-batch
sale. Sale-item quantity and sale movement quantity both reconciled to `10`.

## 13. Policy Integration

`PolicyEvaluationRequestFactory::fromBatch()` builds the approved enterprise
request from canonical stock and projected facts. The request enters
`PolicyDecisionGateway` in preview mode. Batch Lifecycle then consumes:

- Decision ID, snapshot hash, and policy-set hash.
- Policy versions.
- Batch health decision.
- FEFO allocation evidence.
- Decision explanation and current fact context.

No lifecycle class calls an existing transaction executor through the policy
layer. No replay path calls policy evaluation. The Policy dependency regression
passed as part of 43 Policy/Dynamic Pricing tests and the full ERP regression.

## 14. Dynamic Pricing Integration

Batch Lifecycle consumes the pricing payload already carried by
`PolicyDecision`. Snapshot evidence contains:

- Pricing decision ID.
- Pricing version.
- Allocation-level pricing lines.
- Unit price, discount percentage, price source, and decision line ID.
- Automatic near-expiry-discount indicator.
- `mutation_performed = false`.

It does not invoke pricing strategies independently, resolve conflicts,
authorize margins, or apply prices to a transaction. `SaleService` and the
certified Dynamic Pricing flow remain authoritative. Replay returns the stored
pricing payload and never recalculates it with current settings.

## 15. Regression

### 15.1 Automated Result

| Suite | Result |
| --- | --- |
| `EnterpriseBatchLifecycleContractTest` + `EnterpriseBatchLifecycleTest` | 18 passed, 98 assertions |
| Policy architecture/core and Dynamic Pricing dependency suites | 43 passed, 387 assertions |
| Purchase, Sale, Return, Stock, Transfer, Invoice, Payment, Credit Note, Audit | 109 passed, 1,073 assertions |
| Receipt and document printing isolated regression | 4 passed, 90 assertions |
| Full application regression | 538 passed, 4,382 assertions |

The first full run reached 360 passing tests before one thermal-receipt page
count assertion observed two pages instead of one. The same test and all four
receipt tests passed immediately in isolation without a source change. The
second full run passed all 538 tests, including receipt printing. This was
classified as a non-reproduced test observation, not a Batch Lifecycle defect.

### 15.2 Business Cases

| Case | Evidence | Result |
| --- | --- | --- |
| Happy path | Receive -> invoice -> payment -> POS -> return | PASS |
| Edge and boundary | Expired boundary, zero-difference opname, stock exhaustion | PASS |
| Concurrency/duplicate submit | Locked inventory plus duplicate reservation/event keys | PASS |
| Rollback | Forced outer transaction rollback leaves no batch or evidence | PASS |
| Retry | Purchase, sale, adjustment, reservation, and snapshot retry | PASS |
| Mixed and multi-batch | Two receiving batches and two-batch FEFO POS | PASS |
| Near expired / expired | Policy health, FEFO, pricing evidence, archive | PASS |
| Damaged / quarantine / destroy | Return inspection and disposition | PASS |
| Transfer | Separate identities with lineage | PASS |
| Partial sale / partial receive | Progress states and active-state preservation | PASS |
| Customer/Supplier Return | Inventory and timeline evidence | PASS |
| Credit Note | State-preserving document event and trace link | PASS |
| Adjustment / Stock Opname | Mutation event and zero-difference count | PASS |
| Replay | Historical snapshot, integrity, no reevaluation | PASS |

### 15.3 Live Database Result

Validation used `LOCAL LIVE BUSINESS DATABASE v2` additively. It did not run
`migrate:fresh`, truncate, reset, or delete existing business history.

Created/reused validation documents:

- PO `PO-V21-BATCH-20260718-001`.
- Receivings `GR-V21-BATCH-A-20260718-001` and
  `GR-V21-BATCH-B-20260718-001`.
- Invoice `INV-V21-BATCH-A-20260718-001` and payment
  `PAY-V21-BATCH-20260718-001`.
- POS `SL-V21-BATCH-20260718-001` and exchange POS
  `SL-V21-EXCHANGE-20260718-001`.
- Customer Return `RT-V21-CUSTOMER-20260718-001`.
- Supplier Return `RT-V21-SUPPLIER-20260718-001` and Credit Note
  `CN-V21-BATCH-20260718-001`.
- Transfer `TRF-V21-BATCH-20260718-001`.
- Stock Opname `OPN-20260718-000001`.

Reconciliation proved:

- Duplicate stock identity count: `0`.
- Sale movement quantity `10` equals sale-item quantity `10`.
- Financial amount `11,100` equals Sale grand total `11,100`.
- Report reads 2 Sales, 1 Purchase, and 1 Customer Return from the validation
  scope.
- Dashboard executive, pipeline, and stock sections returned the validation
  data.
- Six tracked stock identities had zero orphan events.
- Counts before and after the idempotent rerun were identical: 552 stocks,
  5,360 movements, 52 lifecycle snapshots, 2,542 sales, 502 purchase orders,
  455 returns, and 4,722 financial records.

The machine-readable evidence is retained at
`storage/app/erp-v21-005-batch-lifecycle-live-validation.json`.

### 15.4 Defects Found and Closed

| Root cause | Correction | Regression evidence |
| --- | --- | --- |
| Listener callback signature did not match the Eloquent model event | Typed callbacks to actual model classes | Lifecycle feature suite |
| Partial sale ended on `SOLD` although quantity remained | Added post-mutation transition to actual policy health | Unit and FEFO sale tests |
| Quarantine disposition initially targeted source stock | Resolve canonical destination-warehouse identity | Quarantine destination test and live trace |
| Partial destroy could mark remaining live quantity permanently destroyed | Terminal destroy only while source is exhausted; legitimate later return/receive can restore lineage | Destroyed-return feature test |
| Reprocessed movement could duplicate evidence | Movement-level recorded check and unique event keys | Retry/idempotency tests |
| Generic audit duplicated dedicated snapshot evidence | Exclude immutable snapshot model from generic model audit | Audit regression |
| Document event key exceeded MySQL column length | Bounded composite hash of stock identity and document fingerprint | Feature assertion and live MySQL pass |
| Zero-difference opname emitted no stock movement | Record explicit `stock_opname.counted` document event | Feature and live validation |
| Invoice/payment/credit-note state changes were absent from batch history | Add state-preserving document events | Document timeline test and live validation |
| Repeated receiving into an active batch attempted `AVAILABLE -> RECEIVED` | Preserve active health state while retaining the receiving event; only reactivated terminal identities re-enter receiving stages | Purchase partial-receive regression and state contract test |

All fixes are additive evidence behavior. No business rule, workflow, API,
financial posting rule, FEFO selection rule, or inventory quantity rule was
changed.

## 16. Performance

The complete first live transaction chain, including document creation,
inventory posting, policy/pricing evidence, timeline, and reconciliation,
completed without timeout or memory error. The idempotent live rerun completed
in `1.379` seconds and produced no additional business or evidence records.

The final full regression completed in `487.33` seconds. Targeted lifecycle
tests completed in `23.14` seconds after formatting.

Performance protections:

- Event keys prevent repeated writes.
- Per-stock sequence and timestamp indexes support timeline/replay reads.
- Reference indexes support trace lookups.
- Traceability is built on demand; it is not rebuilt during every mutation.
- Replay reads a stored snapshot and does not invoke Policy or Pricing.
- No new queue, scheduler, network call, or external dependency was added.

Known operational limit: traceability currently materializes the graph for one
stock identity in memory. Very long future batch histories should use a
read-only paginated projection before exposing the graph through a public UI.
This does not affect current transaction execution.

## 17. ADR

### ADR-005-001: Reuse Canonical Stock Identity

Decision: `medicine_stocks.stock_identity` is the only batch identity.

Reason: It already owns the branch/warehouse/product/batch/expiry stock grain.
A second ID would split Inventory, Policy, Pricing, Finance, Dashboard,
Reporting, and Audit.

### ADR-005-002: Dedicated Immutable Evidence Table

Decision: Store lifecycle snapshots in `batch_lifecycle_snapshots`.

Reason: Generic audit logs do not provide per-stock sequence, state replay,
payload integrity, or strict event idempotency. The table is evidence, not a
new batch master.

### ADR-005-003: Observe Existing Events

Decision: Use additive Eloquent listeners after existing models are written.

Reason: This keeps controllers, routes, requests, workflows, and transaction
services unchanged while placing evidence in the same database transaction.

### ADR-005-004: Snapshot Replay Without Reevaluation

Decision: Replay only immutable stored payloads.

Reason: Re-running today's Policy or Pricing would rewrite historical truth.

### ADR-005-005: Consume Enterprise Decisions

Decision: Health and price evidence come from `PolicyDecision`; lifecycle does
not implement competing calculations.

Reason: This preserves ERP-V21-001 through ERP-V21-004 ownership boundaries.

### ADR-005-006: Preserve Inventory and FEFO Ownership

Decision: Batch Lifecycle never selects, reserves, allocates, or mutates stock.

Reason: `InventoryEngine` and existing FEFO remain certified transaction
owners.

### ADR-005-007: No Historical Snapshot Backfill

Decision: Do not fabricate snapshots for events before the configured effective
date.

Reason: Historical relations can be traced, but exact historical policy,
pricing, and quantity snapshots did not exist and cannot be reconstructed
without assumptions.

### ADR-005-008: State Describes Current Batch, Event Describes Operation

Decision: Additional receiving into an active canonical identity records a
receiving event without regressing the batch to `RECEIVED`.

Reason: The physical stock was already available. Terminal identities may
re-enter receiving stages only through a legitimate quantity-increasing
operation.

## 18. Recommendation

ERP v2.1 Part 5 may use this baseline for Enterprise Policy Simulation with the
following constraints:

1. Reuse `stock_identity`, `BatchSnapshot`, and stored Policy/Pricing evidence.
2. Simulate from snapshots or explicit proposed facts; never mutate production
   stock from a simulation.
3. Keep replay separate from reevaluation and clearly label any simulation as
   non-historical.
4. Add a read-only, permission-governed timeline/traceability UI only if an
   approved business requirement exists; do not expose mutation endpoints.
5. Add authoritative rack, lot, or manufacture-date master fields only through
   a separate approved data-model EDD and migration. Until then, keep them null
   rather than inferred.
6. Consider paginated trace projections when a measured production history
   proves the current on-demand graph needs it.

No Batch, Inventory, FEFO, Policy, Pricing, Report, or Financial engine should
be duplicated in Part 5.

## 19. Final Decision

All ERP-V21-005 quality gates are satisfied:

- Canonical identity has zero duplicates in live validation.
- Timeline, snapshot, replay, and traceability pass.
- FEFO, Policy, and Dynamic Pricing remain authoritative and pass regression.
- Inventory and financial values reconcile without mismatch.
- Dashboard and reporting read the resulting transactions correctly.
- Rollback and retry pass without orphan or duplicate evidence.
- Full ERP regression passes 538 tests and 4,382 assertions.
- No route, public API, controller, business workflow, or ownership boundary was
  changed.

Enterprise Batch Lifecycle = IMPLEMENTED

Batch Traceability = COMPLETE

Batch Replay = PASS

Batch Timeline = PASS

Single Source of Truth = VERIFIED

Architecture Stability = PASS

Ready for ERP v2.1 Part 5 (Enterprise Policy Simulation) = YES
