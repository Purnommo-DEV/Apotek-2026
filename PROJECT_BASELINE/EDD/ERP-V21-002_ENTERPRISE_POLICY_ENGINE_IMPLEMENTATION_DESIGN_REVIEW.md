# ERP-V21-002 Enterprise Policy Engine Implementation Design Review

## Document Control

| Attribute | Value |
| --- | --- |
| Document ID | ERP-V21-002 |
| Product | Enterprise ERP v2.1 |
| Part | Part 2 - Enterprise Policy Engine |
| Document type | Implementation Design Review |
| Version | Final Enterprise Edition |
| Date | 17 July 2026 |
| Status | APPROVED |
| Implementation status | CORE IMPLEMENTED - SEE ERP-V21-003 |
| Change classification | Documentation and design only |
| Architecture parent | ERP-V21-001 Enterprise Policy Architecture |
| Pricing baseline | EDD-001 Master Product & Pricing Engine |
| Current-state evidence | ERP-POLICY-001 Enterprise Policy Engine and Batch Lifecycle Forensic Audit |

## Design Review Declaration

This document approves an implementation design. It does not implement, activate,
or change any business capability.

The following controls apply to this review:

- No source code is created, edited, renamed, or refactored.
- No migration, table, column, index, seed, or live database data is changed.
- No route, controller, request payload, response payload, or API contract is
  changed.
- No ERP v2.0 business rule, workflow, approval, inventory behavior, pricing
  result, tax result, promotion behavior, or financial posting is changed.
- No automatic near-expiry discount or dynamic batch pricing is approved.
- No future implementation may use this document to bypass a Business Analysis,
  compatibility test, security review, or stage exit gate.

The only authoritative baselines for this review are:

1. `ERP-V21-001_ENTERPRISE_POLICY_ARCHITECTURE.md`
2. `EDD-001_MASTER_PRODUCT_PRICING_ENGINE.md`
3. `ERP-POLICY-001_ENTERPRISE_POLICY_ENGINE_AND_BATCH_LIFECYCLE_FORENSIC_AUDIT.md`

Current class signatures were inspected only to validate that the inventory below
still matches those baselines. The design follows the documented implementation;
it does not create a competing architecture.

## 1. Executive Summary

ERP v2.0 has stable domain components, but it does not yet have one versioned
enterprise business-policy decision contract. The current
`App\Services\Foundation\PolicyEngine` is a typed facade over
`SystemSettingService`. It supplies selected stock-minus, prescription, pricing,
tax, rounding, return, and credit-note settings. It is not a general rule
orchestrator and must not be silently converted into one.

Pricing, tax, inventory mutation, promotion, financial recording, reporting,
dashboard aggregation, and audit already have valid owners. FEFO is also valid for
automatic POS allocation, but it is implemented inside the sale flow using
`InventoryEngine::sellableStockQuery`; there is no separate FEFO Engine. Batch
identity and lifecycle behavior are distributed intentionally across
`MedicineStock`, `InventoryEngine`, source transaction services, and transaction
snapshots; there is no separate Batch Engine.

The approved implementation design therefore introduces the Enterprise Policy
Engine as a logical decision system, not as a replacement for existing engines:

```text
Authorized intent
  -> Policy Decision Gateway
  -> Enterprise Policy Orchestrator
  -> Versioned policy and authoritative fact/calculation ports
  -> Deterministic conflict resolution
  -> Immutable Policy Decision
  -> Existing transaction, inventory, and financial executors
  -> Decision snapshot, execution receipt, audit, dashboard, and reporting
```

The existing `PolicyEngine` remains the **Current Policy Settings Facade** during
compatibility adoption. A future enterprise orchestrator must have a separate
identity and must not replace the existing container binding. Existing
`PricingEngine`, `TaxEngine`, `CostReferenceEngine`, and `InventoryEngine` are
reused through one-way calculation or fact adapters. They must never call back
into the enterprise orchestrator.

This separation resolves the principal design risk: replacing the current
`PolicyEngine` with an orchestrator that itself calls Pricing, Tax, or Inventory
would create a dependency cycle because those engines already depend on the
current facade. The approved dependency direction is one-way and acyclic.

The conceptual contract is final:

```text
evaluate(PolicyEvaluationRequest) -> PolicyDecision
```

The decision contains eligibility, batch, price, restriction, warning, policy
version, reason, approval, inventory instruction, financial basis, validity, and
lineage. Transactional modules evaluate through the same gateway. Reporting,
Dashboard, and Audit consume committed decisions and projections; they do not
reevaluate historical outcomes.

The implementation strategy starts with ERP v2.0 parity and shadow evaluation.
Near-expiry work in Part 2 is limited to centralizing the existing warning and
expired restriction semantics. Dynamic pricing remains a later stage requiring an
approved Business Analysis.

Design review outcome:

| Review area | Result |
| --- | --- |
| Duplication prevention | PASS |
| Circular dependency prevention | PASS |
| Single Source of Truth design | PASS |
| Existing engine ownership | PRESERVED |
| ERP v2.0 compatibility | PRESERVED |
| Conceptual contract | FINAL |
| Implementation readiness | READY |

## 2. Current Engine Inventory

### 2.1 Inventory Interpretation

The term "engine" in this inventory means an existing runtime component or an
authoritative runtime mechanism. An absent class is reported as absent; this
review does not invent a class merely to satisfy an architectural label.

The role name **Current Policy Settings Facade** is used below for the existing
`PolicyEngine`. This is an architectural description only. It does not authorize
a source rename.

### 2.2 Component Inventory

| Component | Current responsibility | Input | Output | Current dependency | Public contract summary |
| --- | --- | --- | --- | --- | --- |
| `PolicyEngine` (Current Policy Settings Facade) | Typed access to selected global system settings for stock-minus, prescription, pricing, tax, rounding, return, and credit note | Setting key or typed policy request | Boolean, number, string, policy name, threshold, or checklist | `SystemSettingService` | `stockMinusPolicy`, `prescriptionPolicy`, pricing/tax getters, markup/margin getters, rounding getters, return/credit-note getters, and generic `bool`, `number`, `string` |
| `PricingEngine` | Product/customer selling price, cost-based recommendation, margin application, tax-aware simulation, rounding, and purchase price history | Medicine, customer type, cost reference, purchase price, markup/margin, purchase item | Selling price, recommendation, simulation breakdown, price history, supplier comparison | Current `PolicyEngine`, `CostReferenceEngine`, `TaxEngine`, product/purchase sources | `recommendSellingPrice`, `roundPrice`, `sellingPriceFor`, `recommendSellingPriceFromCostReference`, `simulate`, `syncSellingPriceFromCostReference`, `recordPurchasePrice`, `supplierComparison` |
| `CostReferenceEngine` | Select the current cost reference using purchase history, opening stock, then manual cost | Medicine identity or model | Cost reference value, source, metadata, timeline | Purchase history, opening stock, product manual cost | `forMedicine`, `costFor`, `timelineForMedicine`, `latestPurchaseHistory`, `fromPurchaseHistory` |
| `TaxEngine` | Calculate purchase/sales tax snapshots for include, exclude, or none modes and prorate snapshots | Medicine, supplier, amount, tax mode/class/rate | Tax base, percent, amount, line total, mode, class | Current `PolicyEngine`, product tax attributes, supplier tax attributes | `purchaseLine`, `saleLine`, `salesTaxPercentFor`, `salesTaxModeFor`, `calculate`, `prorateSnapshot` |
| `InventoryEngine` | Sellable-stock scope, availability, reservation subtraction, locked stock mutation, and movement ledger | Branch, warehouse, medicine, stock identity, quantity, movement type, actor | Availability, stock record, movement result, shortage, inventory summary | Current `PolicyEngine`, `MedicineStock`, `StockReservation`, `StockMovement`, quarantine source | `availableForSale`, `availability`, `sellableStockQuery`, `quarantineWarehouseIds`, `shortage`, `increase`, `decrease`, `correct`, `applyToStock`, `findOrCreateStock`, `summary`, stock-minus helpers, `usesExpiry` |
| FEFO mechanism | Automatic POS batch allocation by nearest expiry, then received date, then stable ID, under row lock | Sellable stock candidates and requested quantity | Ordered allocation copied to sale items and stock movements | `SaleService`, `InventoryEngine::sellableStockQuery`, database row lock | No standalone public engine contract; the current behavior is embedded in `SaleService::createItems` |
| Batch mechanism | Batch identity, sellable scope, explicit source selection, mutation, and transaction lineage | Branch, warehouse, medicine, batch number, expiry, source stock | `stock_identity`, stock row, movement, transaction snapshot | `MedicineStock`, `InventoryEngine`, Sale/Receiving/Transfer/Return/Adjustment/Opname services | No standalone Batch Engine contract; public behavior is split across the owning domain contracts |
| `FinancialRecordingService` | Record and reverse financial effects from source documents | Purchase, sale, return, debt, payment, credit note, receivable, expense, actor | Posted or voided `FinancialRecord` and settlement/reversal result | `DocumentNumberService`, `IdempotencyService`, source documents | Query plus purchase receipt, sale paid/void, return/exchange, supplier debt/payment, credit note, receivable/payment, expense, and `voidReference` methods |
| `PromotionService` | Promotion CRUD, eligibility, discount calculation, quota lock, and usage | Promotion, branch, sale items, current total, actor | Discount amount, promotion result, usage state | `CodeGeneratorService`, promotion/product sources, row lock | `query`, `create`, `update`, `delete`, `discountForSaleItems`, `markUsed` |
| `ReportService` | Report registry, report execution evidence, and direct operational aggregation | Filters, report key, date, branch, product/customer dimensions | Query, summary, report payload, export rows, registry evidence | `SystemSettingService`, `AuditTrailService`, `InventoryEngine`, transaction/stock/finance sources | Registry methods, `summary`, delivery exception, sales, customer return, low stock, near expiry, aging, and export contracts |
| Dashboard services | Read-only operational and procurement aggregation | Date, branch, and operational filters | KPI, trend, exception, recommendation, and document/export payload | `ReportService`, `InventoryEngine`, supplier and transaction sources | `AnalyticsService::summary`, `customerReturnDashboard`; `ProcurementDashboardService::summary`, `exportRows`, `documentPayload` |
| `AuditTrailService` | Query and record model/domain audit evidence | Event, action, module, actor, model, before/after/context | `AuditLog` query or recorded audit entry | `AuditLog`, global model listeners, schema metadata | `query`, `record`, `recordModelEvent` |
| `ApprovalEngine` | Resolve approval matrix, test approver eligibility, and create idempotent approval requests | Module, action, actor, approvable model, payload, reason | Approval matrix, eligibility, or `ApprovalRequest` | `IdempotencyService`, approval models | `matrixFor`, `canApprove`, `request` |

### 2.3 Current Responsibility Findings

1. The current `PolicyEngine` is active and useful, but it returns configuration
   values rather than a resolved cross-domain decision.
2. `PricingEngine` is authoritative for current backend pricing calculations
   defined by EDD-001. It does not own policy versioning or batch allocation.
3. `TaxEngine` is authoritative for tax math. It does not own policy selection.
4. `InventoryEngine` is the mutation Single Source of Truth and owns the movement
   ledger. It does not own selling-price or promotion decisions.
5. Automatic POS FEFO is an authoritative behavior, not a reusable engine class.
6. Explicit batch selection for transfer, return, adjustment, and opname is
   intentional. Those operations must not be forced through automatic FEFO.
7. Finance records the actual source-document values and does not recalculate a
   hidden pricing policy.
8. Report and Dashboard currently aggregate source records directly. They remain
   read-side consumers.
9. Audit records actions and mutations but does not yet record one complete policy
   version and reason lineage.
10. Approval executes approval lifecycle. It does not calculate price, tax, batch,
    or stock.

### 2.4 Current Policy Capability Boundary

ERP-POLICY-001 remains controlling evidence:

| Capability | Current state |
| --- | --- |
| Automatic POS FEFO | Implemented |
| Expired stock exclusion | Implemented and mandatory |
| Generic promotion | Implemented |
| Product/customer pricing | Implemented |
| Cost reference and tax | Implemented |
| Automatic near-expiry discount | Not implemented |
| Dynamic batch pricing | Not implemented |
| Universal batch disposition | Partial |
| Immutable policy decision | Not implemented |
| Policy-effect report | Not implemented |
| System Setting runtime coverage | 81 used, 6 partial/legacy, 53 dead |

The design may consolidate existing behavior, but it may not silently activate any
of the 53 dead settings or reinterpret the 6 partial/legacy settings.

## 3. Responsibility Matrix

### 3.1 Ownership Matrix

| Component | Owns | Does not own | Target integration role |
| --- | --- | --- | --- |
| Current Policy Settings Facade | Typed access to existing global values | Enterprise orchestration, version lifecycle, decision snapshot, conflict resolution | Compatibility setting provider |
| Enterprise Policy Orchestrator | Applicable policy selection, evaluation phases, conflict resolution, reason lineage, final decision | Authentication, stock mutation, tax arithmetic implementation, journal posting, report aggregation | Sole producer of new authoritative `PolicyDecision` |
| Policy Decision Gateway | Stable entry contract, mode enforcement, request validation, correlation | Domain fact queries or business calculation | Boundary used by transactional modules |
| Policy Catalog/Version Registry | Policy identity, scope, effective period, immutable version, lifecycle | Transaction execution | Control-plane source |
| Fact Provider | Normalized authoritative product, customer, supplier, stock, batch, cost, promotion, tax, and scope facts | Final policy outcome | Read-only adapter over existing domain sources |
| `PricingEngine` | Current price and recommendation calculation | Policy applicability, batch selection, promotion stacking governance | Pricing calculation port and parity oracle |
| `CostReferenceEngine` | Cost source priority and cost reference | Selling-price policy or final decision | Cost fact provider |
| `TaxEngine` | Tax base/rate/mode arithmetic and snapshot | Batch, eligibility, discount priority, posting | Tax calculation port |
| `InventoryEngine` | Availability facts, locked mutation, movement ledger | Price, tax, promotion, financial policy | Inventory fact provider and execution adapter |
| FEFO evaluator | Candidate ordering and allocation proposal | Stock mutation or movement ledger | Compatibility batch-policy evaluator |
| Batch fact adapter | Batch identity, expiry, quantity, disposition, reservation | Final allocation or price | Inventory-owned fact provider |
| `PromotionService` | Existing promotion eligibility, discount calculation, quota usage | Final stack order across all effects | Promotion candidate adapter and executor for current quota semantics |
| `ApprovalEngine` | Approval request and lifecycle | Recalculating a decision | Approval execution adapter |
| Transaction services | Transaction lifecycle, validation, atomic commit, source snapshots | Independent policy formula after cutover | Decision consumer and coordinator |
| `FinancialRecordingService` | Financial record, settlement, void, reversal | Repricing, rebatching, or policy reevaluation | Financial decision executor |
| `ReportService` | Read-side query, registry, export evidence | Transaction policy evaluation | Committed-decision projection consumer |
| Dashboard services | Read-only KPI and operational projection | Authoritative transaction decision | Committed-decision projection consumer |
| `AuditTrailService` | Audit evidence | Policy calculation | Decision and execution evidence consumer |

### 3.2 Non-Negotiable Separation

The following statements are normative:

- The Policy Engine decides; it does not mutate stock.
- Pricing calculates; it does not select applicable enterprise policy.
- Tax calculates; it does not select a batch.
- Inventory supplies facts and executes mutations; it does not calculate selling
  price.
- FEFO proposes allocation; it does not write inventory.
- Promotion proposes an eligible effect; it does not resolve every discount,
  floor, cap, or exclusivity rule.
- Approval executes a requirement emitted by a decision; it does not recreate the
  decision.
- Finance records an approved financial basis; it does not reevaluate current
  policy.
- Reporting and Dashboard read committed outcomes; they do not rerun policy for
  historical rows.
- Audit records evidence; it does not become a policy evaluator.

### 3.3 Security Boundary

Authentication, authorization, role permission, branch ownership, and company
scope remain before the business-policy gateway. The request receives an already
authorized context. The Enterprise Policy Engine may narrow a business outcome,
but it must never widen access granted by the existing security layer.

## 4. Dependency Analysis

### 4.1 Verified Current Dependency Shape

```mermaid
flowchart LR
    Settings["SystemSettingService"] --> LegacyPolicy["Current PolicyEngine<br/>settings facade"]
    LegacyPolicy --> Pricing["PricingEngine"]
    LegacyPolicy --> Tax["TaxEngine"]
    LegacyPolicy --> Inventory["InventoryEngine"]
    Cost["CostReferenceEngine"] --> Pricing
    Tax --> Pricing

    Sale["SaleService"] --> LegacyPolicy
    Sale --> Pricing
    Sale --> Tax
    Sale --> Inventory
    Sale --> Promotion["PromotionService"]
    Sale --> Finance["FinancialRecordingService"]

    Inventory --> Stock["MedicineStock / StockMovement"]
    Sale --> Snapshot["Sale / SaleItem snapshot"]
    Stock --> Report["ReportService"]
    Snapshot --> Report
    Finance --> Report
    Report --> Dashboard["Analytics / Procurement Dashboard"]
    Sale --> Audit["AuditTrail"]
    Inventory --> Audit
    Finance --> Audit
```

The arrows show logical dependency or consumption, not necessarily constructor
injection.

### 4.2 Circular Dependency Risk

The unsafe design would replace the existing `PolicyEngine` binding with an
enterprise orchestrator and then make that orchestrator call `PricingEngine`,
`TaxEngine`, or `InventoryEngine`.

That would create cycles such as:

```text
Enterprise PolicyEngine
  -> PricingEngine
  -> PolicyEngine
  -> Enterprise PolicyEngine
```

or:

```text
Enterprise PolicyEngine
  -> InventoryEngine
  -> PolicyEngine
  -> Enterprise PolicyEngine
```

This design is rejected.

### 4.3 Approved Target Dependency Shape

```mermaid
flowchart TB
    subgraph Entry["Authorized Module Boundary"]
        POS["POS / Sales"]
        Procurement["Procurement / Receiving"]
        Returns["Supplier / Sales Return"]
        Adjustment["Inventory / Stock Adjustment"]
    end

    Gateway["Policy Decision Gateway"]
    Orchestrator["Enterprise Policy Orchestrator"]
    Catalog["Policy Catalog and Version Port"]
    Facts["Scoped Fact Provider Ports"]
    Calculations["Pricing / Tax / Promotion Calculation Ports"]
    Evaluators["Domain Policy Evaluators"]
    Resolver["Deterministic Conflict Resolver"]
    Decision["Immutable PolicyDecision"]

    LegacySettings["Current PolicyEngine<br/>settings facade"]
    Pricing["PricingEngine"]
    Tax["TaxEngine"]
    Cost["CostReferenceEngine"]
    InventoryFacts["Inventory Fact Adapter"]
    Promotion["PromotionService Adapter"]

    Tx["Existing Transaction Services"]
    InventoryExec["InventoryEngine Executor"]
    FinanceExec["FinancialRecordingService"]
    ApprovalExec["ApprovalEngine"]
    Evidence["Snapshot and Execution Receipt"]
    Audit["AuditTrail"]
    Projection["Dashboard / Reporting Projection"]

    POS --> Gateway
    Procurement --> Gateway
    Returns --> Gateway
    Adjustment --> Gateway
    Gateway --> Orchestrator
    Catalog --> Orchestrator
    Facts --> Orchestrator
    Calculations --> Orchestrator
    Orchestrator --> Evaluators --> Resolver --> Decision

    LegacySettings --> Pricing
    LegacySettings --> Tax
    LegacySettings --> InventoryFacts
    Cost --> Pricing
    Pricing --> Calculations
    Tax --> Calculations
    Promotion --> Calculations
    InventoryFacts --> Facts

    Decision --> Tx
    Tx --> InventoryExec
    Tx --> FinanceExec
    Tx --> ApprovalExec
    Tx --> Evidence
    InventoryExec --> Evidence
    FinanceExec --> Evidence
    ApprovalExec --> Evidence
    Evidence --> Audit
    Evidence --> Projection
```

### 4.4 Dependency Rules

Permitted directions:

1. Authorized module adapter -> Policy Decision Gateway.
2. Gateway -> Enterprise Policy Orchestrator.
3. Orchestrator -> Policy Catalog/Version port.
4. Orchestrator -> read-only fact provider ports.
5. Orchestrator -> calculation ports or domain evaluators.
6. Evaluators -> candidate effects.
7. Conflict resolver -> immutable final decision.
8. Existing transaction service -> decision consumer adapter.
9. Transaction service -> existing inventory, approval, and financial executors.
10. Snapshot/receipt -> Audit, Dashboard, and Reporting projections.

Forbidden directions:

1. Current `PolicyEngine` -> Enterprise Policy Orchestrator.
2. `PricingEngine` -> Enterprise Policy Orchestrator.
3. `TaxEngine` -> Enterprise Policy Orchestrator.
4. `InventoryEngine` -> Enterprise Policy Orchestrator.
5. `FinancialRecordingService` -> Enterprise Policy Orchestrator for
   recalculation.
6. `ReportService` or Dashboard -> transactional policy reevaluation per row.
7. Enterprise Policy Orchestrator -> `SaleService`, `PurchaseService`,
   receiving/return transaction services, or financial posting services.
8. Domain evaluator -> another domain's model mutation.
9. Projection consumer -> source transaction mutation.
10. Any component -> its own gateway or evaluator recursively.

### 4.5 Existing Engine Reuse

Reuse is implemented conceptually through ports and adapters:

| Existing component | Approved reuse | Prohibited reuse |
| --- | --- | --- |
| Current `PolicyEngine` | Compatibility setting facts | Becoming the enterprise orchestrator by binding replacement |
| `PricingEngine` | ERP v2.0 parity calculation and pricing calculation adapter | Calling the enterprise gateway |
| `CostReferenceEngine` | Authoritative cost fact | Choosing final policy effect |
| `TaxEngine` | Tax calculation adapter | Selecting price/batch policy |
| `InventoryEngine` | Availability fact adapter and mutation executor | Direct orchestration or pricing |
| `PromotionService` | Current promotion candidate and quota behavior | Final cross-policy conflict resolution |
| `FinancialRecordingService` | Apply committed financial basis | Reevaluate decision from current settings |
| `ReportService`/Dashboard | Read committed projections | Recompute historical policy |
| `AuditTrailService` | Record decision and execution lineage | Decide business outcomes |

Compatibility adapters may wrap current engines. The wrapped engines remain
unaware of the enterprise orchestrator. Later parameterized calculation seams may
be added only through a separately approved additive implementation, never by
creating a return dependency.

### 4.6 Database Access Rule

The orchestrator must not receive Eloquent models as its public contract and must
not perform arbitrary domain queries.

Allowed database boundaries for future implementation:

- A Policy Catalog/Version repository may resolve approved effective versions.
- A Decision repository may persist immutable committed lineage.
- Scoped fact provider adapters may read the domain tables they own.
- Existing transaction executors may lock and mutate their existing domain data.
- Projection writers may update read models after a committed execution.

Prohibited database behavior:

- N+1 queries from individual evaluators.
- Direct stock mutation from the Policy Engine.
- Direct financial posting from the Policy Engine.
- Unscoped company/branch/warehouse reads.
- Rebuilding historical decisions from current settings.
- Treating a cache entry as authoritative after its version is superseded.

Fact requests must be batched by context and line collection. Preview may use a
bounded fact snapshot. Commit must revalidate volatile stock, reservation,
promotion quota, and approval facts under the existing transaction lock.

### 4.7 Dependency Review Result

| Gate | Result |
| --- | --- |
| Self-call possible | NO |
| Circular dependency unresolved | NO |
| Existing engine replaced | NO |
| Unnecessary database access required | NO |
| Existing domain ownership preserved | YES |
| One-way dependency graph defined | YES |

## 5. Policy Engine Contract

### 5.1 Contract Decision

The final conceptual entry contract is:

```text
PolicyDecision evaluate(PolicyEvaluationRequest request)
```

This is an internal application contract. It does not add or change an HTTP route,
controller, public API, or database schema.

The contract is:

- Immutable at the request and response boundary.
- Schema-versioned.
- Independent of Eloquent models.
- Explicit about mode, intent, scope, time, actor, and line items.
- Deterministic for the same policy versions and fact fingerprint.
- Explainable through stable reason codes.
- Safe for preview, shadow, commit, replay, and reversal.
- Extensible by additive optional fields or a new schema version.

### 5.2 `PolicyEvaluationRequest`

| Field group | Required content | Rule |
| --- | --- | --- |
| Contract identity | `schema_version`, `request_id`, `correlation_id`, `idempotency_key` | Commit requires stable idempotency |
| Evaluation | `mode`, `intent`, `requested_at`, `effective_at` | Timezone is explicit |
| Authorized actor | Actor reference, role/permission evidence reference | Authorization occurs before evaluation |
| Scope | Company, branch, warehouse, channel, currency, timezone | Engine cannot widen scope |
| Source context | Source document reference, parent decision, original transaction reference | Required for return, replay, reversal, or retry where applicable |
| Parties | Customer, membership, supplier, payer references | Include only relevant identifiers and normalized facts |
| Line intents | Stable line ID, product, unit, requested quantity, requested price/discount/promotion, source batch when explicit | Do not pass mutable ORM objects |
| Operational context | Prescription, transfer, return, receiving, adjustment, payment, or other intent-specific facts | Optional by intent, validated by request schema |
| Fact evidence | Fact version/reference, captured timestamp, fingerprint | Supports stale detection |
| Client expectation | Optional preview decision ID or expected context hash | Commit may reject changed facts |

Conceptual request modes:

| Mode | Purpose | Committable |
| --- | --- | --- |
| `preview` | Quote and UI explanation | NO |
| `shadow` | Compare v2.1 output with ERP v2.0 | NO |
| `commit` | Produce an authoritative execution decision | YES after revalidation |
| `replay` | Read and explain a stored historical decision | NO reevaluation |
| `reversal` | Produce reversal instructions from the original committed basis | YES through the owning transaction flow |

Conceptual intents include:

```text
quote
sale
reserve
transfer
procure
receive
supplier_return
sales_return
stock_adjustment
stock_opname
financial_operation
```

Reporting and Dashboard do not issue one evaluation per historical row. They
consume committed `PolicyDecision` projections. A report-generation permission or
operational policy, if introduced later, would be a separate authorized intent and
must not recalculate transaction outcomes.

### 5.3 `PolicyDecision`

| Field group | Required content | Consumer |
| --- | --- | --- |
| Identity | `decision_id`, `schema_version`, `request_id`, `correlation_id`, `idempotency_key` | All consumers |
| Lifecycle | `mode`, `state`, `outcome`, `evaluated_at`, `valid_until` | Gateway and executor |
| Scope | Company, branch, warehouse, channel, currency, timezone | Executor and audit |
| Integrity | Context hash, fact fingerprint, policy-set hash, snapshot hash | Executor, replay, reconciliation |
| Version lineage | Applied policy identities and immutable versions | Audit, report, support |
| Eligibility | Allowed/denied/requires approval plus reason codes | Transaction service |
| Restrictions | Hard restrictions with field/line/scope references | UI and transaction service |
| Warnings | Non-blocking warnings with acknowledgement rule | UI and audit |
| Batch decision | Candidate strategy, allocations, rejected candidates, source stock references | Inventory transaction adapter |
| Pricing decision | Base, modifiers, discounts, tax basis/result, rounding, final amount | Sale/procurement and Finance |
| Inventory decision | Reservation or mutation instructions and revalidation tokens | Inventory executor |
| Financial decision | Posting basis, settlement/reversal reference, amount reconciliation | Financial executor |
| Approval decision | Matrix/action requirement, threshold, reason, scope | Approval adapter |
| Explanation | Candidate effects, rejected effects, priority resolution, stable reasons | UI, audit, support |
| Lineage | Parent/original decision references and execution receipt reference | Retry, return, reversal |

The conceptual outcome vocabulary is:

```text
allowed
denied
requires_approval
```

The conceptual state vocabulary is:

```text
evaluated
non_committable
committable
stale
executed
execution_failed
reversed
```

Outcome and state are separate. For example, a preview may be `allowed` but
`non_committable`; a commit may be `allowed` but become `stale` before execution.

### 5.4 Nested Decision Contracts

#### Batch Decision

The Batch Decision contains:

- Strategy identity and version.
- Required quantity in base unit.
- Eligible candidate references.
- Rejected candidate references and reason codes.
- Ordered allocation with stock identity, batch, expiry, quantity, and warehouse.
- Explicit-source flag for transfer, return, adjustment, and opname.
- Reservation/revalidation token or fact fingerprint.
- Shortage result.

Part 2 compatibility behavior:

- Automatic POS uses the existing FEFO order: expiry, received date, stable ID.
- Expired and current quarantine-excluded stock remain unsellable.
- Explicit-source operations preserve their selected source batch.
- No near-expiry price modifier is emitted.

#### Pricing Decision

The Pricing Decision contains:

- Price source and base price.
- Cost-reference source/value where relevant.
- Customer or contract price effect.
- Requested manual price/discount effect.
- Promotion candidate effect.
- Applied and rejected modifiers in deterministic order.
- Margin floor/cap status only when a later approved policy defines it.
- Tax mode, tax base, rate, amount, and tax class.
- Rounding method, rounding delta, and final line/transaction amount.
- Reason code for every applied or rejected effect.

Part 2 compatibility behavior must reproduce current ERP v2.0 pricing. It must not
introduce batch price, automatic expiry discount, new stacking, or a new approval
threshold.

#### Restriction and Warning

Each restriction or warning contains:

- Stable code.
- Severity.
- Blocking flag.
- Human-readable localization key, not hardcoded presentation text.
- Affected decision, line, product, batch, or scope reference.
- Policy identity/version.
- Machine-readable reason parameters.
- Required acknowledgement or approval when applicable.

#### Financial Decision

The Financial Decision contains:

- Source decision and source document reference.
- Subtotal, item discount, promotion discount, tax base, tax, rounding, and grand
  total.
- Payment/settlement basis when relevant.
- Outstanding or reversal basis when relevant.
- Currency and precision.
- Reconciliation hash.

Finance consumes this basis with the source transaction snapshot. It must not
rebuild the amount from a current policy version.

### 5.5 Evaluation Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Received
    Received --> Normalized
    Normalized --> FactsResolved
    FactsResolved --> VersionsResolved
    VersionsResolved --> CandidatesEvaluated
    CandidatesEvaluated --> ConflictResolved
    ConflictResolved --> ProvisionalDecision

    ProvisionalDecision --> NonCommittable: preview or shadow
    ProvisionalDecision --> Denied: hard restriction
    ProvisionalDecision --> RequiresApproval: approval requirement
    ProvisionalDecision --> Revalidating: commit

    Revalidating --> Stale: volatile fact changed
    Revalidating --> Committable: facts valid
    Committable --> Snapshotted
    Snapshotted --> Executed
    Snapshotted --> ExecutionFailed
    Executed --> Reversed: governed reversal
```

Lifecycle rules:

1. Normalization rejects an invalid or incomplete contract before evaluation.
2. Version resolution uses effective time, scope specificity, lifecycle status,
   and stable policy identity.
3. Hard legal/product/prescription/expired eligibility is evaluated before
   pricing effects.
4. Batch candidates and inventory disposition are resolved before batch-dependent
   pricing.
5. Conflict resolution is explicit and deterministic.
6. Preview and shadow decisions are never accepted as commit authorization.
7. Commit revalidates volatile facts.
8. A stale decision is rejected or explicitly reevaluated; no silent fallback is
   allowed.
9. A committed decision snapshot exists before or atomically with source
   transaction completion.
10. Reversal references the original committed basis.

### 5.6 Evaluation Priority

The implementation must retain ERP-V21-001 phases:

| Phase | Purpose |
| ---: | --- |
| 0 | Existing authentication, authorization, branch/company access |
| 1 | Legal, product, prescription, expired, and hard eligibility |
| 2 | Inventory availability, disposition, reservation, batch candidates |
| 3 | Deterministic batch selection |
| 4 | Base price, cost reference, tax class, contractual basis |
| 5 | Batch, membership, loyalty, campaign, promotion, bundle candidates |
| 6 | Conflict, stack, cap, floor, ceiling, exclusivity |
| 7 | Manual override and approval requirement |
| 8 | Tax, rounding, payment, and financial validation |
| 9 | Immutable decision snapshot and reason lineage |

Part 2 may implement the framework and ERP v2.0 parity effects. The presence of a
phase does not authorize a future rule or percentage.

### 5.7 Reason Code Contract

Reason codes must be:

- Stable across presentation languages.
- Namespaced by policy domain.
- Attached to a policy identity/version.
- Specific enough to distinguish applied, rejected, overridden, stale, and denied.
- Safe for audit without exposing unnecessary sensitive data.

Conceptual examples:

```text
BATCH.FEFO_SELECTED
BATCH.EXPIRED_REJECTED
BATCH.EXPLICIT_SOURCE_PRESERVED
INVENTORY.INSUFFICIENT_AVAILABLE
PRICING.V2_PRODUCT_PRICE_APPLIED
PRICING.MANUAL_DISCOUNT_DISABLED
PROMOTION.V2_PROMOTION_APPLIED
TAX.V2_SALES_TAX_CALCULATED
APPROVAL.EXISTING_MATRIX_REQUIRED
DECISION.VOLATILE_FACT_STALE
```

These codes describe contract structure. They do not create new business rules.

### 5.8 Failure Semantics

| Failure | Required result |
| --- | --- |
| Missing mandatory context | Contract validation error; no decision authority |
| No approved policy version for mandatory domain | Fail closed with controlled reason |
| Invalid overlapping effective versions | Conflict error; no arbitrary query-order winner |
| Fact provider unavailable | Controlled unavailable result; no local formula fallback |
| Volatile fact changed | `stale`; explicit reevaluation required |
| Calculation adapter failure | Controlled evaluation failure; no partial decision |
| Snapshot persistence failure | Transaction must not claim committed policy authority |
| Executor failure | Preserve failed execution receipt and allow governed retry |
| Duplicate idempotency key | Return/reconcile the same committed result |
| Projection failure | Transaction remains committed; projection retry and reconciliation required |

### 5.9 Contract Finality

The semantic contract in Sections 5.1-5.8 is final for implementation planning.
Physical class names, persistence tables, serialization format, and transport
mapping require a Part 2 implementation artifact and may not weaken these fields.

Breaking changes require a new `schema_version`. Existing committed decisions must
remain replayable under their original schema and policy versions.

## 6. Call Flow Review

### 6.1 Common Transaction Flow

```mermaid
sequenceDiagram
    participant UI as Module UI/API
    participant Security as Existing Security Layer
    participant Gateway as Policy Decision Gateway
    participant Policy as Enterprise Policy Orchestrator
    participant Facts as Fact/Calculation Ports
    participant Tx as Existing Transaction Service
    participant Inv as InventoryEngine
    participant Fin as FinancialRecordingService
    participant Evidence as Snapshot/Audit/Projection

    UI->>Security: Submit command
    Security-->>UI: Authorized actor and scope
    UI->>Gateway: PolicyEvaluationRequest
    Gateway->>Policy: Normalize and evaluate
    Policy->>Facts: Resolve scoped facts and calculations
    Facts-->>Policy: Normalized fact snapshots/candidates
    Policy-->>Gateway: PolicyDecision
    Gateway-->>UI: Preview or commit decision
    UI->>Tx: Commit command with decision identity
    Tx->>Facts: Revalidate volatile facts under lock
    Tx->>Inv: Apply inventory instruction
    Tx->>Fin: Apply financial basis
    Tx->>Evidence: Persist source snapshot and receipts
    Evidence-->>UI: Committed result
```

The UI-to-transaction handoff shown above is conceptual. A future implementation
may keep gateway invocation inside the transaction service to prevent client
tampering. The authoritative commit decision and revalidation must remain on the
backend.

### 6.2 Module Call Matrix

| Module | Evaluation request | Decision consumed | Existing executor | Required guardrail |
| --- | --- | --- | --- | --- |
| POS | Sale/quote intent with branch, customer, lines, requested price/discount/promotion | Eligibility, FEFO batch allocation, price, discount, tax, warning, approval, financial basis | `SaleService`, `InventoryEngine`, `FinancialRecordingService` | Backend commit is authoritative; promotion quota and stock revalidated under lock |
| Inventory | Reserve/transfer or other governed inventory intent | Restriction, warning, explicit/automatic batch instruction, reservation/mutation instruction | Existing inventory transaction service and `InventoryEngine` | Policy cannot mutate stock; explicit source batch is preserved |
| Finance | Source transaction decision or standalone governed financial intent | Financial basis, settlement/reversal reference, reason lineage | `FinancialRecordingService` | Never reprice or rebatch a committed source document |
| Reporting | Committed decision/receipt projection plus source document filters | Policy version, reason, batch/pricing effects, execution reconciliation | `ReportService` read contracts | No evaluation per historical row and no reconstruction from current settings |
| Dashboard | Aggregated committed decision projection and source operational facts | KPI, warning/restriction counts, policy-effect metrics, projection watermark | `AnalyticsService`, `ProcurementDashboardService` | Read-only, projection lag visible, no transactional authority |
| Procurement | Procure intent with supplier, product, quantity, contract/cost context | Eligibility, warning, price/tax basis, approval requirement | Existing purchase request/order services | Preserve current workflow and approval; no new supplier rule without BA |
| Receiving | Receive intent with PO/source item, actual quantity, batch, expiry | Receiving restriction/warning and inventory instruction | Existing goods receiving service and `InventoryEngine` | Keep current expired rejection and product expiry validation |
| Supplier Return | Return intent with original receipt/source stock and explicit batch | Return eligibility, explicit batch instruction, financial/credit-note basis | Existing supplier return, inventory, finance services | Never rerun FEFO; preserve source batch and source-document lineage |
| Sales Return | Return/reversal intent referencing original sale decision and sale item | Return eligibility, original batch/value basis, disposition, refund/exchange basis | Existing customer return, inventory, finance services | Return uses original snapshot; exchange sale receives a new sale decision |
| Stock Adjustment | Adjustment intent with branch, warehouse, source/new batch, delta, reason | Restriction, warning, approval requirement, inventory correction instruction | Existing adjustment/opname service and `InventoryEngine` | Explicit batch, stale approval, authorization, and row lock remain enforced |

### 6.3 POS Review

POS is the primary synchronous consumer:

1. The backend builds one request for all sale lines.
2. Product, customer, batch, stock, cost, promotion, tax, and setting facts are
   resolved in a bounded context.
3. The compatibility batch evaluator reproduces current FEFO.
4. Pricing and tax adapters reproduce current v2.0 output.
5. Promotion is represented as a candidate effect.
6. The resolver emits one line and transaction decision.
7. Commit revalidates stock and promotion quota.
8. Existing services create Sale, SaleItem, movements, payment/receivable, and
   financial records.
9. Snapshot and receipts share one decision identity.

The current frontend price preview remains non-authoritative.

### 6.4 Inventory Review

Inventory has two roles and they must stay separate:

- Fact role: supply scoped on-hand, reservation, sellable, batch, expiry, and
  disposition facts.
- Executor role: apply approved increase/decrease/correction under lock and record
  `StockMovement`.

Neither role may calculate an enterprise price. The Policy Engine does not call
the mutation role while evaluating.

### 6.5 Finance Review

Finance consumes:

- The committed source document.
- The decision identity.
- The Financial Decision breakdown.
- The execution receipt and reconciliation hash.

Finance remains responsible for idempotent record/post/void/reversal operations.
It must reject an inconsistent source amount rather than silently recalculating a
different amount.

### 6.6 Reporting and Dashboard Review

Reporting, Analytics, and Dashboard consume the same committed lineage through a
read contract or projection:

```text
Committed PolicyDecision
  + Source transaction snapshot
  + Inventory/Financial execution receipts
  -> Projection
  -> Dashboard / Report / Audit
```

They must not call `evaluate` for every existing transaction. Historical values
come from snapshots. Current operational alerts may still use current facts, but
their status formula must be identified as a current-state projection and must not
replace historical decision evidence.

### 6.7 Return and Reversal Review

- Sales Return references the original sale line, batch, amount, tax, and decision.
- Full or partial return prorates from the original snapshot contract.
- Supplier Return preserves the original/source batch.
- Void and reversal reference the original committed Financial Decision.
- An exchange has two linked decisions: reversal/return of the original and a new
  sale decision for the replacement.
- Current policy must never be used to rewrite the historical original.

### 6.8 Call Flow Review Result

All required modules share the same request/decision vocabulary. Transactional
modules evaluate through one gateway. Read-side modules consume the resulting
decision envelope and receipts. No module is permitted to maintain a competing
formula after its domain becomes authoritative.

## 7. SSOT Review

### 7.1 Canonical Truth Matrix

| Information | Canonical source | Policy use | Consumer rule |
| --- | --- | --- | --- |
| Product attributes | Existing product master (`Medicine` backing retained) | Read normalized fact | Do not copy product master into policy storage |
| Customer/supplier attributes | Existing master data | Read normalized fact | Snapshot only relevant decision evidence |
| Authorization and branch access | Existing security layer | Receive authorized scope | Engine cannot widen access |
| Batch identity/on-hand | `MedicineStock` and movement ledger | Evaluate candidates | Inventory remains mutation SSOT |
| Reservation | `StockReservation` | Reduce available quantity | Revalidate at commit |
| Cost reference | `CostReferenceEngine` sources | Establish price basis | Snapshot source and value |
| Product/customer price | `PricingEngine` and price sources | Calculate compatibility candidate | Final applied effect comes from Policy Decision |
| Tax math | `TaxEngine` | Calculate tax candidate/result | Store tax snapshot in decision/source document |
| Promotion facts/quota | `PromotionService` and promotion data | Produce candidate effect | Final stacking is resolved once |
| Approval lifecycle | `ApprovalEngine` and approval records | Consume emitted requirement | Approval does not recreate policy |
| Stock mutation | `InventoryEngine` and `StockMovement` | None during evaluation | Execute approved instruction |
| Financial posting | `FinancialRecordingService` and source document | None during evaluation | Execute committed financial basis |
| Policy identity/version | Policy Catalog/Version Registry | Resolve applicable version | Consumers reference immutable version |
| Final business outcome | `PolicyDecision` | Produced once | All consumers use the same decision |
| Historical explanation | Decision snapshot and execution receipts | Replay only | Never use current settings to reconstruct |

### 7.2 Decision SSOT

After a domain cutover, the following outcomes come only from the Enterprise Policy
Engine:

- Batch eligibility and selected allocation.
- Near-expiry warning and expired restriction.
- Business eligibility.
- Restrictions and warnings.
- Dynamic pricing effects after their later approval.
- Discount/promotion conflict resolution after their later approval.
- Approval requirement emitted by a policy.
- Final price/tax/rounding and financial basis represented in the decision.

Existing engines remain authoritative calculators or executors, but their result
is incorporated into one Policy Decision. A consumer receives the decision; it
does not call a calculator again to create a second answer.

### 7.3 One-Decision Lineage

The following references must reconcile:

```text
request_id
  -> decision_id
  -> source transaction ID
  -> inventory movement IDs
  -> financial record IDs
  -> approval request ID, when applicable
  -> audit evidence ID
  -> dashboard/report projection watermark
```

Required invariants:

1. One idempotent commit request resolves to one authoritative decision lineage.
2. Every applied batch quantity reconciles to inventory execution receipts.
3. Every final monetary amount reconciles to source and financial records.
4. Every override or approval references its source decision and reason.
5. Every return, void, or reversal references the original committed basis.
6. Projection retry never creates a new transactional decision.

### 7.4 No-Recalculation Matrix

| Consumer | May read current facts | May evaluate a new intent | May recalculate committed history |
| --- | --- | --- | --- |
| POS | YES | YES | NO |
| Inventory transaction | YES | YES | NO |
| Procurement/Receiving | YES | YES | NO |
| Return/Reversal | YES for current eligibility | YES with original reference | NO |
| Finance | YES for standalone operation | Only when separately governed | NO |
| Reporting | YES for current-state reports | Not per historical transaction | NO |
| Dashboard | YES for current operational state | NO transactional authority | NO |
| Audit | NO business reevaluation | NO | NO |

### 7.5 Legacy SSOT Rule

ERP v2.0 transactions without a v2.1 decision remain valid. Their source document,
batch, price, discount, tax, payment, and financial snapshots are the historical
truth. No synthetic policy decision may be backfilled. A legacy lineage label may
be used conceptually, but it cannot fabricate versions or reasons.

### 7.6 SSOT Review Result

| Gate | Result |
| --- | --- |
| Canonical domain facts preserved | YES |
| One final decision producer defined | YES |
| Mutation ownership preserved | YES |
| Historical recomputation prohibited | YES |
| Dashboard/Reporting decision source defined | YES |
| Policy version and reason lineage defined | YES |

## 8. Backward Compatibility

### 8.1 Compatibility Contract

| Surface | Part 2 design rule |
| --- | --- |
| Routes | No route is changed by this review |
| API | No request/response API is changed by this review |
| Controllers | Existing controller contracts remain valid |
| Database | No schema or data change is made by this review |
| Business rules | ERP v2.0 remains authoritative until certified domain cutover |
| Workflow | Existing sale, purchase, receiving, return, approval, inventory, and finance workflows remain |
| Pricing | EDD-001 backend Pricing Engine remains the baseline |
| Tax | Existing Tax Engine behavior remains |
| FEFO | Existing POS FEFO order remains |
| Expired stock | Existing mandatory exclusion remains |
| Explicit batch operations | Existing source-batch selection remains |
| Promotion | Existing percent, nominal, and Buy X Get Y behavior remains |
| Finance | Existing source-document posting and reversal semantics remain |
| History | Legacy snapshots remain readable without fabricated decisions |

### 8.2 ERP v2.0 Compatibility Profile

The first policy profile must reproduce:

- Existing stock-minus and prescription behavior.
- Existing product/customer price and cost-reference behavior.
- Existing manual price/discount enablement.
- Existing generic promotion behavior.
- Existing tax and transaction rounding.
- Existing POS FEFO and tie-breakers.
- Existing expired and quarantine exclusion.
- Existing receiving, transfer, return, adjustment, and opname batch behavior.
- Existing return, void, settlement, and financial snapshots.
- No automatic near-expiry discount.
- No dynamic batch price.

### 8.3 Authority Modes

Each adopted domain has an explicit authority mode:

| Mode | ERP v2.0 path | v2.1 path | Transaction authority |
| --- | --- | --- | --- |
| `existing` | Execute | Not evaluated | ERP v2.0 |
| `adapter` | Execute through compatible boundary | Contract introduced, no behavior change | ERP v2.0 |
| `shadow` | Execute | Evaluate and compare | ERP v2.0 |
| `authoritative` | Retained only as certified fallback path | Evaluate and execute decision | ERP v2.1 for that domain |
| `rolled_back` | Execute previous certified path | Decision production disabled for new commits | ERP v2.0/previous certified version |

Authority is domain-specific. No big-bang cutover is approved.

### 8.4 Shadow Parity

Shadow comparison must include:

- Eligibility.
- Selected batch and quantity.
- Price and discount.
- Promotion.
- Tax base, rate, amount, and mode.
- Rounding and final total.
- Inventory availability and movement intent.
- Financial basis.
- Warnings and approval requirements.

A difference must have a classified reason. No unexplained mismatch may enter an
authoritative cutover.

### 8.5 Rollback Compatibility

Rollback returns new requests to the previous certified authority. It does not
delete or rewrite decisions already committed. Source transactions and execution
receipts remain immutable evidence. Retry after rollback must honor idempotency and
must not duplicate stock or finance effects.

### 8.6 Compatibility Review Result

Backward compatibility is achievable without changing current routes, APIs,
schema, rules, or workflows in this review. Future implementation remains subject
to additive migration and contract approval if persistence is introduced.

## 9. Extension Point

### 9.1 Stable Extension Contracts

The core supports additive extensions through:

| Extension point | Purpose | Constraint |
| --- | --- | --- |
| Fact Provider | Supply normalized domain facts | Read-only and scope-bound |
| Domain Evaluator | Convert applicable policy and facts into candidate effects | No mutation and no cross-domain service call |
| Calculation Port | Reuse deterministic math such as pricing or tax | Does not select policy |
| Candidate Effect Provider | Supply promotion, contract, membership, or recommendation effects | Resolver remains final authority |
| Conflict Rule | Define governed composition for an approved policy domain | Versioned and deterministic |
| Execution Adapter | Translate a decision into existing service inputs | Cannot alter the decision |
| Decision Projector | Build Dashboard, Reporting, and monitoring read models | Idempotent and replayable |
| Reason Presenter | Localize stable reason codes | Cannot change outcome |

### 9.2 Future Capability Matrix

| Future capability | Fact/evaluator extension | Core redesign required | Governance requirement |
| --- | --- | --- | --- |
| Membership Pricing | Membership fact provider and pricing candidate evaluator | NO | Approved eligibility, stack, floor, tax, return rules |
| Loyalty | Balance/tier fact provider and loyalty effect evaluator | NO | Earn/redeem, expiry, reversal, fraud rules |
| Campaign | Campaign candidate provider | NO | Scope, period, priority, budget/quota |
| Marketplace | Channel fact provider and channel pricing evaluator | NO | Fee, tax, settlement, channel contract |
| Flash Sale | Time-bound pricing candidate | NO | Capacity, quota, floor, conflict, rollback |
| AI Recommendation | Advisory candidate with provenance and confidence | NO | Advisory only; deterministic policy decides |
| Supplier Contract Pricing | Supplier contract fact provider and procurement price evaluator | NO | Effective period, scope, tax, approval |

### 9.3 Extension Guardrails

- An extension cannot write stock, finance, promotion usage, or approval records.
- An extension cannot bypass hard eligibility.
- An extension cannot change resolver order by registration/query order.
- An extension cannot introduce an unversioned percentage or threshold.
- An extension cannot expose a new API without separate approval.
- An extension must provide reason codes and deterministic tests.
- AI output is never an authoritative final price, batch, or eligibility decision.

### 9.4 Extension Review Result

The approved contract supports the listed future capabilities without redesigning
the core architecture. New business semantics still require a separate BA and
stage gate.

## 10. Risk Register

| ID | Risk | Severity | Design control | Required implementation evidence |
| --- | --- | --- | --- | --- |
| R-01 | Current `PolicyEngine` name/binding is replaced | Critical | Separate Current Policy Settings Facade from Enterprise Policy Orchestrator; no binding replacement | Container dependency test and architecture test |
| R-02 | Circular dependency through Pricing/Tax/Inventory | Critical | One-way ports; existing engines never call gateway/orchestrator | Static dependency test |
| R-03 | Policy Engine becomes a god service | High | Modular evaluators, fact ports, calculation ports, execution boundary | Component responsibility review |
| R-04 | Duplicate local formula remains after cutover | High | One decision producer and no-recalculation contract | Domain parity and static/runtime detection |
| R-05 | Pricing and promotion conflict leaks margin | High | Explicit candidate effects, priority, stack, cap/floor, reason codes | Approved BA, simulation, financial reconciliation |
| R-06 | Batch decision differs from stock at commit | High | Fact fingerprint and commit-time row-lock revalidation | Concurrency and stale-decision tests |
| R-07 | Financial posting differs from decision | Critical | Financial basis plus reconciliation hash; Finance does not reprice | Source/decision/financial reconciliation |
| R-08 | Cache serves superseded policy | High | Version-keyed cache, atomic activation, authoritative registry | Cache invalidation and activation tests |
| R-09 | Fact resolution causes N+1 or timeout | High | Batch fact request by transaction context; bounded synchronous path | Query count, latency, load tests |
| R-10 | Projection lag hides current outcome | Medium | Watermark, retry, backlog alert, source reconciliation | Projection recovery and monitoring tests |
| R-11 | Historical result is rebuilt from current policy | Critical | Immutable snapshot and replay-only history | Replay and historical consistency tests |
| R-12 | Silent fallback creates a different result | High | Controlled failure; no local formula fallback after cutover | Failure injection and fallback test |
| R-13 | Multi-company/branch data leaks through facts or cache | Critical | Authorized context, scope-bound ports, cache isolation, default deny | Security and isolation certification |
| R-14 | Shadow mode writes business effects | High | Shadow is non-committable and evidence-only | No-mutation contract test |
| R-15 | Promotion quota or reservation changes after preview | High | Preview non-authoritative; commit revalidation under lock | Race-condition tests |
| R-16 | Decision/audit volume grows without control | Medium | Compact immutable envelope, retention/archive governance | Capacity and recovery plan |
| R-17 | Dead settings are accidentally activated | High | Per-key disposition map; compatibility profile only | 140-setting mapping and regression |
| R-18 | Near-expiry stage is mistaken for auto discount | High | Stage 3 limited to existing warning/restriction parity | Scope test and business sign-off |
| R-19 | Return/reversal uses current policy | Critical | Original decision reference and original monetary/batch snapshots | Return, void, reversal regression |
| R-20 | Executor partially commits after decision | Critical | Existing atomic transaction, idempotency, execution receipt | Atomicity and retry certification |

### 10.1 Risk Acceptance

No design conflict remains unresolved. Risks above are implementation and
operational risks with explicit controls and required evidence. They are not
permission to begin an authoritative rollout without stage certification.

## 11. Technical Decision

### 11.1 Approved Decisions

| ID | Technical decision | Status |
| --- | --- | --- |
| TD-001 | Keep the current `App\Services\Foundation\PolicyEngine` as the Current Policy Settings Facade during compatibility adoption | APPROVED |
| TD-002 | Introduce the logical Enterprise Policy Engine as a separate Policy Decision Gateway plus Enterprise Policy Orchestrator | APPROVED |
| TD-003 | Do not replace or alias the current `PolicyEngine` container binding to the enterprise orchestrator | APPROVED |
| TD-004 | Use immutable, ORM-independent `PolicyEvaluationRequest` and `PolicyDecision` contracts | APPROVED |
| TD-005 | Reuse Pricing, Cost Reference, Tax, Inventory, Promotion, Approval, Finance, Report, Dashboard, and Audit through one-way ports/adapters | APPROVED |
| TD-006 | Keep domain facts and mutations with their current owners | APPROVED |
| TD-007 | Use deterministic phases and an explicit conflict resolver | APPROVED |
| TD-008 | Revalidate volatile facts under the existing commit transaction and locks | APPROVED |
| TD-009 | Persist or project one decision lineage; never reconstruct history from current settings | APPROVED |
| TD-010 | Start with adapter and shadow parity before domain authority | APPROVED |
| TD-011 | Keep Reporting and Dashboard on committed projections rather than per-row evaluation | APPROVED |
| TD-012 | Limit Part 2 near-expiry work to existing warning/restriction parity; defer automatic discount and dynamic batch pricing | APPROVED |
| TD-013 | Keep authorization before business-policy evaluation | APPROVED |
| TD-014 | Require separate approval for physical persistence, migration, public API, and new business semantics | APPROVED |

### 11.2 Conflict Resolution

| Potential conflict | Resolution |
| --- | --- |
| Enterprise Policy Engine vs current `PolicyEngine` | Separate logical components and bindings |
| Enterprise Policy Engine vs Pricing Engine | Policy selects/applies outcome; Pricing performs calculation |
| Enterprise Policy Engine vs Tax Engine | Policy supplies resolved basis; Tax performs tax math |
| Enterprise Policy Engine vs Inventory Engine | Policy proposes batch/instruction; Inventory owns facts and mutation |
| Enterprise Policy Engine vs Financial Recording | Policy emits financial basis; Finance records/reverses |
| Enterprise Policy Engine vs Promotion | Promotion supplies candidate; resolver decides composition |
| Enterprise Policy Engine vs Approval | Policy emits requirement; Approval executes lifecycle |
| Enterprise Policy Engine vs Reporting/Dashboard | Policy produces lineage; read side consumes projection |
| FEFO evaluator vs explicit batch workflows | FEFO only for automatic allocation; explicit source remains explicit |
| New policy vs ERP v2.0 | Compatibility and shadow modes precede authority |

### 11.3 Technical Decision Result

The design has no unresolved ownership, dependency, or SSOT conflict. Physical
implementation must preserve these decisions to retain approval.

## 12. Implementation Strategy

This strategy describes future sequencing. No implementation is performed or
authorized by the present documentation task.

### 12.1 Stage 1 - Core Policy Engine

Objective:

- Establish the separate Policy Decision Gateway and Enterprise Policy
  Orchestrator roles.
- Establish ORM-independent request/decision contracts.
- Define version lookup, fact provider, calculation port, evaluator, and resolver
  interfaces.
- Build the complete disposition map for 140 System Settings.
- Introduce ERP v2.0 compatibility adapters without changing authority.

Mandatory controls:

- Existing `PolicyEngine` binding remains unchanged.
- No dynamic pricing.
- No automatic near-expiry discount.
- No transaction mutation from the orchestrator.
- No public API change.

Exit gate:

- Architecture dependency tests pass.
- Contract tests pass.
- Every current engine has one documented adapter boundary.
- 81 used, 6 partial, and 53 dead settings have explicit dispositions.
- ERP v2.0 remains authoritative.

### 12.2 Stage 2 - Policy Decision

Objective:

- Implement decision lifecycle, reason codes, version lineage, context hash, fact
  fingerprint, idempotency, snapshot, and execution receipt.
- Support preview, shadow, commit, replay, and reversal semantics for adopted
  compatibility domains.
- Produce decision-diff evidence against ERP v2.0.
- Connect Audit and read-side projection contracts.

Mandatory controls:

- Preview and shadow cannot commit.
- Historical ERP v2.0 transactions are not backfilled with fabricated decisions.
- Any additive persistence or migration receives separate review and approval.
- Existing source documents and workflows remain valid.

Exit gate:

- No unexplained decision mismatch.
- Inventory and financial reconciliation pass.
- Retry, stale decision, concurrency, and rollback tests pass.
- Snapshot replay reproduces the stored decision without current-policy
  reevaluation.

### 12.3 Stage 3 - Near Expired Policy

Objective:

- Centralize the existing near-expiry status/warning formula.
- Represent expired blocking and near-expiry warning as versioned reasons.
- Preserve current FEFO and expired exclusion.
- Supply one current-state projection to POS, monitoring, Dashboard, and Reporting.

Explicit exclusion:

- No automatic near-expiry discount.
- No new 90/60/30/15/7 pricing tier.
- No batch price.
- No automatic quarantine or disposition transition.

Exit gate:

- Existing threshold results match all current consumers.
- POS price remains unchanged.
- Expired batches remain unsellable.
- Dashboard and Report reconcile to the same current-state projection.

### 12.4 Stage 4 - Dynamic Pricing

Prerequisite:

- Stage 1-3 certified.
- A separate BA approves tier, eligibility, cost/margin floor, tax order,
  promotion/customer discount stacking, override, approval, return/void,
  financial, report, and audit semantics.

Objective:

- Add governed pricing candidate evaluators.
- Add explicit composition, exclusivity, cap, floor, and approval effects.
- Extend Pricing Decision without changing the core contract.

Exit gate:

- Pricing, tax, promotion, return, void, Finance, Dashboard, and Reporting
  reconciliation pass.
- No uncontrolled margin leakage.
- Every effect has policy version and reason lineage.

### 12.5 Stage 5 - Simulation

Objective:

- Simulate versions, effective time, scope specificity, conflicts, stale facts,
  concurrency, override, return, reversal, and high-volume transactions.
- Compare existing, shadow, and candidate authoritative outcomes.
- Validate extension behavior without production mutation.

Exit gate:

- No unresolved Critical, High, or Medium mismatch.
- No inventory, financial, dashboard, reporting, or audit mismatch.
- Performance remains within approved SLO.

### 12.6 Stage 6 - Certification

Objective:

- Certify security, performance, concurrency, rollback, backup/recovery,
  monitoring, incident response, projection recovery, and operational readiness.
- Approve domain-by-domain authority and production rollout.

Exit gate:

- Production certification is approved.
- Rollback is rehearsed.
- Monitoring and reconciliation owners are assigned.
- No unresolved blocking risk remains.

### 12.7 Stage Dependency

```mermaid
flowchart LR
    S1["Stage 1<br/>Core Policy Engine"] --> S2["Stage 2<br/>Policy Decision"]
    S2 --> S3["Stage 3<br/>Near Expired Policy Parity"]
    S3 --> S4["Stage 4<br/>Dynamic Pricing"]
    S4 --> S5["Stage 5<br/>Simulation"]
    S5 --> S6["Stage 6<br/>Certification"]
```

Each stage is independently closable and reversible. A later stage cannot be used
to waive an earlier stage exit gate.

### 12.8 Implementation Definition of Done

For each implementation stage:

1. Scope and authority mode are explicit.
2. Current-state behavior has executable parity evidence.
3. Contract and dependency tests pass.
4. Inventory and financial effects reconcile where applicable.
5. Failure, retry, idempotency, stale facts, and rollback are tested.
6. Dashboard, Reporting, and Audit consume committed evidence.
7. Documentation matches the actual implementation.
8. No unapproved business rule is introduced.

## 13. ADR

### ADR-V21-002 - Separate Enterprise Policy Orchestration with One-Way Domain Ports

| Attribute | Decision |
| --- | --- |
| Status | APPROVED |
| Date | 17 July 2026 |
| Scope | ERP v2.1 Part 2 implementation design |
| Parent ADR | ADR-V21-001 |
| Implementation | NOT STARTED |

### Context

ERP v2.0 already has a class named `PolicyEngine`, but that class is a settings
facade. Pricing, Tax, and Inventory depend on it. The future Enterprise Policy
Engine must orchestrate those capabilities without replacing them or introducing
a dependency cycle.

The system also lacks an immutable decision contract shared by POS, Inventory,
Finance, Reporting, Dashboard, and Audit. Implementing policy independently in
each module would preserve the exact SSOT problem identified by ERP-POLICY-001.

### Decision

Adopt a separate logical Policy Decision Gateway and Enterprise Policy
Orchestrator. Keep the existing `PolicyEngine` unchanged as a compatibility
settings provider. Connect existing engines through one-way fact and calculation
ports. Emit one immutable `PolicyDecision`, execute it through existing domain
services, and publish snapshots/receipts to Audit, Dashboard, and Reporting.

Adopt these supporting rules:

1. Public decision contracts do not contain Eloquent models.
2. The orchestrator does not call transaction executors.
3. Existing engines do not call the orchestrator.
4. Transaction commit revalidates volatile facts under existing locks.
5. Reporting and Dashboard never reevaluate committed history.
6. ERP v2.0 parity and shadow evidence precede authority.
7. Dynamic pricing and automatic near-expiry discount remain outside Part 2
   compatibility scope.

### Consequences

Positive:

- Eliminates the known class-binding and circular-dependency conflict.
- Reuses certified ERP v2.0 calculators and executors.
- Produces one explainable outcome across transactional and read-side modules.
- Supports incremental domain cutover and rollback.
- Preserves historical financial and inventory consistency.
- Supports future capabilities without core redesign.

Negative:

- Requires adapters, version governance, snapshots, projections, and contract
  testing before visible new business features.
- Adds a synchronous decision dependency to checkout-critical flows.
- Requires explicit cache, performance, retention, recovery, and monitoring
  controls.
- Requires disciplined ownership so the orchestrator does not grow into a god
  service.

### Alternatives Rejected

| Alternative | Reason rejected |
| --- | --- |
| Replace current `PolicyEngine` binding | Creates naming ambiguity and circular dependency |
| Inject Enterprise Policy Engine into Pricing/Tax/Inventory | Creates a return edge to the orchestrator |
| Put all rules into `SaleService` | Preserves module-local policy and excludes procurement/returns |
| Put pricing policy into `InventoryEngine` | Violates stock mutation ownership |
| Let Finance recalculate from current policy | Breaks source-document and historical consistency |
| Let reports reevaluate each row | Produces time-dependent historical results and performance risk |
| Create standalone FEFO/Batch engines immediately | Duplicates stable behavior before Part 4 ownership is approved |
| Big-bang ERP v2.0 replacement | Unacceptable regression and rollback risk |
| Activate dead settings automatically | Changes business behavior without BA |

### ADR Acceptance Conditions

The ADR remains approved only while implementation:

- Preserves the one-way dependency graph.
- Preserves current engine and domain ownership.
- Uses the final request/decision contract.
- Begins with ERP v2.0 parity.
- Produces immutable lineage and execution reconciliation.
- Prevents preview/shadow mutation.
- Supports domain rollback.
- Defers unapproved rules.

## 14. Recommendation

1. Use this document as the mandatory Part 2 implementation design baseline.
2. Keep the existing `PolicyEngine` class and binding stable during adapter and
   shadow adoption.
3. Give the future enterprise orchestrator a separate physical identity and place
   it behind the Policy Decision Gateway contract.
4. Implement the request/decision DTO contract before persistence or module
   integration.
5. Create a complete 140-setting disposition matrix before mapping any setting to
   a versioned policy.
6. Build fact providers in batches by transaction context to control latency and
   query count.
7. Reuse current Pricing and Tax calculations through one-way adapters and use
   their outputs as parity evidence.
8. Keep Inventory and Finance as executors and require receipt reconciliation.
9. Implement shadow diff reporting before any domain becomes authoritative.
10. Centralize current near-expiry warning and expired restriction before
    considering a pricing effect.
11. Require a separate BA for dynamic pricing, near-expiry discount, margin floor,
    stacking, override, and approval semantics.
12. Build Dashboard and Reporting as projection consumers after decision snapshots
    exist.
13. Require architecture, security, concurrency, financial, recovery, and
    operational review at each domain cutover.
14. Reject any implementation that creates a callback from an existing engine to
    the enterprise orchestrator.

## 15. Final Decision

### 15.1 Quality Gate

| Quality gate | Result | Evidence |
| --- | --- | --- |
| No source code changed | PASS | Documentation-only scope |
| No migration changed or created | PASS | Documentation-only scope |
| No database changed | PASS | No database command or data mutation |
| No business rule changed | PASS | Compatibility design only |
| No workflow changed | PASS | Existing transaction services remain owners |
| No API changed | PASS | Contract is conceptual/internal |
| Current engine inventory complete | PASS | Pricing, Cost, Tax, Inventory, FEFO, Batch, Finance, Promotion, Report, Dashboard, Audit, Approval reviewed |
| Responsibility boundary complete | PASS | Own/does-not-own matrix approved |
| Circular dependency resolved | PASS | Separate facade/orchestrator and one-way ports |
| Enterprise Policy Engine contract final | PASS | Request, decision, nested output, lifecycle, reason, failure semantics defined |
| Required module call flow complete | PASS | POS, Inventory, Finance, Reporting, Dashboard, Procurement, Receiving, Supplier Return, Sales Return, Stock Adjustment reviewed |
| SSOT design complete | PASS | Canonical facts, one decision, no recalculation, lineage defined |
| Backward compatibility complete | PASS | ERP v2.0 profile, authority modes, shadow, rollback defined |
| Extension points complete | PASS | Seven future capabilities supported without core redesign |
| Risk and mitigation complete | PASS | 20 risks have controls and evidence gates |
| Six-stage strategy complete | PASS | Core, Decision, Near Expired, Dynamic Pricing, Simulation, Certification |
| ADR approved | PASS | ADR-V21-002 |
| Ready for implementation phase planning | YES | All design gates passed |

### 15.2 Files in This Documentation Review

```text
PROJECT_BASELINE/EDD/ERP-V21-002_ENTERPRISE_POLICY_ENGINE_IMPLEMENTATION_DESIGN_REVIEW.md
PROJECT_BASELINE/EDD/README.md
```

### 15.3 Final Status

```text
Enterprise Policy Engine Design = APPROVED
Implementation Strategy = READY
Architecture Conflict = NONE
Ready for ERP v2.1 Part 2 Implementation = YES
```

This approval authorizes controlled Part 2 implementation planning against the
final contract and dependency rules. It does not authorize a business-rule
change, production activation, dynamic pricing, automatic near-expiry discount,
source change, migration, or database change as part of this documentation task.
