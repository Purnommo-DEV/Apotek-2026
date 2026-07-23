# ERP-V21-001 Enterprise Policy Architecture

## Document Control

| Attribute | Value |
| --- | --- |
| Document | ERP-V21-001 |
| Product | Enterprise ERP v2.1 |
| Part | Part 1 - Enterprise Policy Architecture |
| Document type | Enterprise Design Document / Architecture Blueprint |
| Baseline source | Enterprise ERP v2.0.0 and ERP-POLICY-001 |
| Date | 17 July 2026 |
| Status | APPROVED |
| Implementation status | CORE IMPLEMENTED - SEE ERP-V21-003 |
| Source code impact | NONE |
| Migration and database impact | NONE |

## Architecture-Only Declaration

This document is a conceptual and governance blueprint. At Part 1 approval time,
names such as Policy Decision, Policy Version, Decision Snapshot, and evaluator
described architecture responsibilities rather than existing runtime classes.
Part 1 itself did not create classes, tables, routes, services, APIs, or migrations.
The later additive core implementation is recorded by ERP-V21-003; no persistent
policy table, route, or API was added there.

The document does not change any ERP v2.0 business rule. Automatic near-expired
discount, dynamic batch pricing, centralized policy persistence, policy versioning,
and universal batch disposition remain unimplemented until their respective
implementation parts pass Business Analysis, design approval, regression, and
certification.

Normative language:

- **Current** identifies verified ERP v2.0 behavior.
- **Target** identifies the approved architecture direction for ERP v2.1.
- **Must** is an implementation constraint for a future Part.
- **May** is an extension point, not an implemented capability.

## 1. Executive Summary

ERP v2.0 has stable domain engines and transaction services. `InventoryEngine`
owns stock mutation and movement recording, `SaleService` performs FEFO allocation,
`PricingEngine` derives product-level prices from cost references, `TaxEngine`
calculates tax snapshots, and `FinancialRecordingService` records financial effects
from source transactions. Those foundations are retained.

The current `PolicyEngine` is a typed facade over `SystemSettingService`. It
successfully centralizes selected values for stock-minus, prescription, tax,
pricing, rounding, customer return, and credit-note behavior, but it is not a
general policy evaluator. Policy decisions remain distributed between POS,
Inventory, Pricing, Promotion, Finance, Dashboard, and Reporting.

ERP-POLICY-001 established four decisive facts:

1. FEFO is authoritative for automatic POS batch allocation.
2. Expired stock is blocked from sale.
3. Automatic Near Expired Discount and Dynamic Batch Pricing do not exist.
4. Policy configuration is not a complete single source of truth: 81 settings are
   used, 6 are partial/legacy, and 53 are dead.

The ERP v2.1 target is a **central, versioned, deterministic decision
architecture**. Domain systems continue to own facts and perform mutations. The
Enterprise Policy Engine becomes the sole producer of business policy decisions;
POS, Inventory, Finance, Dashboard, Reporting, and Audit consume the same immutable
decision lineage and never independently reconstruct policy outcomes.

The adoption strategy is incremental. Part 2 must first reproduce ERP v2.0 behavior
in compatibility and shadow modes. No new pricing or batch rule becomes
authoritative until parity is proven. Dynamic pricing follows in Part 3, first-class
batch lifecycle in Part 4, simulation in Part 5, and production certification in
Part 6.

Architecture decision:

| Decision | Status |
| --- | --- |
| Enterprise Policy Architecture | APPROVED |
| ERP v2.1 Foundation | READY |
| Implementation Phase | NOT STARTED |
| Ready for Part 2 | YES |

## 2. Current Architecture

### 2.1 Verified Component Ownership

| Concern | Current owner | Verified behavior |
| --- | --- | --- |
| Policy values | `SystemSettingService` and `PolicyEngine` | Typed access to selected global settings |
| Product pricing | `PricingEngine` and `CostReferenceEngine` | Cost, tax, margin, product/customer price, rounding |
| Tax | `TaxEngine` | Purchase and sales tax snapshot with include/exclude/none |
| Promotion | `PromotionService` | Percent, nominal, and Buy X Get Y |
| Batch identity | `MedicineStock::stock_identity` | Branch, warehouse, product, batch, expiry identity |
| Sellable scope | `InventoryEngine::sellableStockQuery` | Positive, non-expired, non-quarantine stock |
| Stock mutation | `InventoryEngine` | Locked mutation and `StockMovement` ledger |
| Automatic batch allocation | `SaleService` | FEFO, then received date, then stable ID |
| POS price and discount | `SaleService` | Submitted/default price, manual item discount, promo |
| Transaction snapshot | `SaleItem` and source documents | Batch, expiry, price, discount, tax, totals |
| Financial effect | `FinancialRecordingService` | Source-document totals, settlement, void, reversal |
| Dashboard | `AnalyticsService`, dashboard services | Direct source queries and derived recommendations |
| Reporting | `ReportService` | Direct transaction/stock/financial aggregation |
| Audit | `AuditTrailService` and global model listeners | Model and domain event history |

### 2.2 Current Runtime Flow

```mermaid
flowchart LR
    UI["POS / Operational UI"] --> Controller["Controller and Form Request"]
    Controller --> Sale["SaleService"]
    Sale --> Policy["PolicyEngine: setting facade"]
    Sale --> Pricing["PricingEngine"]
    Sale --> Promotion["PromotionService"]
    Sale --> Inventory["InventoryEngine"]
    Inventory --> Stock["MedicineStock and StockMovement"]
    Sale --> Snapshot["Sale and SaleItem snapshots"]
    Snapshot --> Finance["FinancialRecordingService"]
    Stock --> Dashboard["Dashboard direct queries"]
    Snapshot --> Dashboard
    Stock --> Report["ReportService direct queries"]
    Snapshot --> Report
    Finance --> Report
    Sale --> Audit["AuditTrail"]
    Inventory --> Audit
    Finance --> Audit
```

### 2.3 FEFO and Batch Selection

Current automatic POS allocation:

1. Filters by branch and product.
2. Excludes zero quantity, expired stock, and warehouses inferred as quarantine.
3. Orders by `expired_at`.
4. Uses `received_at` and ID as deterministic tie-breakers.
5. Locks rows before allocation.
6. Copies stock ID, batch, expiry, and allocated quantity into each `SaleItem`.
7. Records one stock movement per consumed batch.

Transfer, return, adjustment, and stock opname select a source batch explicitly.
They preserve batch identity instead of rerunning FEFO. This is intentional current
behavior and must remain compatible.

### 2.4 Pricing and POS

Current pricing has separate calculation paths:

- Base product selling price on `Medicine`.
- Customer-type price or discount through `ProductPrice` and `CustomerType`.
- Cost-based recommendation through `CostReferenceEngine`, tax, margin, and
  rounding.
- Manual POS `unit_price` when submitted.
- Manual item discount when `enable_sales_discount` permits it.
- Promotion discount through `PromotionService`.
- Transaction rounding through `PolicyEngine`.

There is no batch price, expiry-age modifier, unified stacking rule, margin-floor
approval, or immutable policy decision record.

### 2.5 Finance, Dashboard, Reporting, and Audit

Finance records the actual source-document subtotal, discount, tax, grand total,
payment allocation, outstanding value, and reversal. It does not recalculate batch
or pricing policy, but it also has no policy decision identifier or rule breakdown.

Dashboard and Reporting query source tables directly. Their values reconcile with
transactions, but status formulas such as near-expiry are repeated in several
consumers. Audit records actions and model changes, not a complete explanation of
which policy version produced an outcome.

### 2.6 Settings and Policy

`SystemSettingService` is global and contains 140 registered keys. ERP-POLICY-001
classified them as:

| Status | Count | Architecture meaning |
| --- | ---: | --- |
| Used | 81 | Has an effective runtime consumer |
| Partial/legacy | 6 | Fallback or incomplete effect |
| Dead | 53 | Stored/displayed but not authoritative |

`default_fefo` and `block_expired_medicine` are examples of dead configuration:
actual FEFO and expired blocking are enforced directly in runtime code.

## 3. Current Policy Analysis

### 3.1 Implemented Policy Capabilities

| Policy area | Current decision owner | Snapshot quality | Assessment |
| --- | --- | --- | --- |
| Stock-minus | `PolicyEngine` plus Sale approval checks | Approval and movement records | Implemented |
| Prescription | `PolicyEngine` plus Sale validation | Sale/approval trace | Implemented |
| Purchase/sales tax | `PolicyEngine` and `TaxEngine` | Tax fields on transaction items | Implemented |
| Product pricing mode | `PolicyEngine` and `PricingEngine` | Price and price history | Implemented |
| Product margin | `PricingEngine` | Simulation and product values | Implemented |
| Customer price | `PricingEngine` | Final SaleItem price | Implemented |
| Manual sales discount | `SaleService` | Final SaleItem discount | Implemented, limited governance |
| Promotion | `PromotionService` | Sale promotion and amount | Implemented separately |
| Customer return | `PolicyEngine` and `ReturnOrderService` | Return workflow records | Implemented |
| FEFO | `SaleService` | Batch allocations on SaleItem | Implemented, hardcoded |
| Expired blocking | `InventoryEngine` | Exclusion visible through result | Implemented, hardcoded |
| Near-expiry warning | Multiple consumers | No common decision snapshot | Partial SSOT |

### 3.2 Capabilities Not Present

- Automatic Near Expired Discount.
- Dynamic Batch Pricing.
- Versioned policy catalog.
- Effective-date policy activation.
- Immutable policy decision envelope.
- Policy snapshot shared by all modules.
- Central conflict and stacking resolution.
- Price/discount override approval with reason and floor.
- First-class batch disposition across every inventory flow.
- Policy effect, version, and FEFO decision reporting.

These are feature gaps, not defects in ERP v2.0.

### 3.3 Current Strengths to Reuse

- Domain services already provide clear mutation boundaries.
- Stock identity and movement ledger are deterministic.
- Row locking and idempotency guard transactional consistency.
- SaleItem and FinancialRecord already preserve material monetary snapshots.
- Branch authorization and accessible scopes are established.
- Tax, cost reference, pricing, approval, document, audit, and report services are
  reusable.
- Existing tests and ERP-SIM-004 provide a parity oracle for future shadow mode.

## 4. Gap Analysis

| Capability | ERP v2.0 | Target ERP v2.1 | Classification |
| --- | --- | --- | --- |
| Central policy entry point | Typed setting facade | Context-driven orchestration | Partially aligned |
| Domain engines | Strong separate engines | Reused fact providers/executors | Already aligned |
| Deterministic FEFO | POS only, hardcoded | Versioned Batch Decision | Partially aligned |
| Expired blocking | Sellable query, hardcoded | Hard eligibility policy | Partially aligned |
| Pricing | Product/cost/customer based | Composable product and batch pricing | Partially aligned |
| Promotions | Separate service | Promotion evaluator in one decision pipeline | Partially aligned |
| Manual override | Raw price/discount input | Governed override decision | Not available |
| Near-expiry pricing | Warning only | Optional versioned modifier after BA | Not available |
| Policy versioning | None | Immutable effective versions | Not available |
| Decision snapshot | Transaction fields only | Complete policy lineage | Not available |
| Historical replay | Source snapshot only | Decision replay without reevaluation | Partially aligned |
| Batch disposition | Inferred quarantine plus transaction fields | First-class lifecycle decision | Not available |
| Dashboard/report policy truth | Direct calculation | Read decision/outcome projections | Technical debt |
| Setting governance | 81 used, 6 partial, 53 dead | Versioned catalog and compatibility map | Technical debt |
| Multi-branch | Implemented | Context dimension | Already aligned |
| Multi-warehouse | Implemented | Context dimension and lifecycle scope | Already aligned |
| Multi-company | No company ownership model found | Required context boundary | Future enhancement |
| Multi-currency | Global IDR formatting | Currency-aware decision context | Future enhancement |
| Multi-tax | Configurable tax class/rate/mode | Scoped, versioned tax policy | Partially aligned |
| AI recommendation | Rule-based text recommendations | Advisory candidate only | Future enhancement |

## 5. Enterprise Vision

### 5.1 Vision Statement

Every authoritative business policy outcome in ERP v2.1 must be produced by the
Enterprise Policy Engine and represented by a traceable Policy Decision. Modules
must not independently reinterpret a policy, apply a hidden discount, select a
different batch, or rebuild historical results from current settings.

### 5.2 Ownership Boundary

Centralized decision does not mean centralized data mutation:

| Responsibility | Owner |
| --- | --- |
| Authentication, authorization, branch access | Existing security layers |
| Product, customer, supplier, stock, cost, and tax facts | Existing domain sources |
| Policy definition, version, priority, and evaluation | Enterprise Policy Engine |
| Batch selection outcome | Batch Policy Decision |
| Price, discount, tax basis, and approval outcome | Pricing/Financial Policy Decision |
| Stock mutation and movement ledger | Inventory domain executor |
| Sale/return/procurement lifecycle mutation | Existing transaction services |
| Financial posting and reversal | Financial domain executor |
| Decision explanation and immutable lineage | Policy Decision Snapshot |
| Dashboard and report projections | Read models derived from committed outcomes |

The engine decides; domain services execute and enforce transactional invariants.

### 5.3 Architecture Principles

1. **Deterministic:** identical context and versioned facts produce an explainable
   result.
2. **Versioned:** every authoritative decision identifies immutable policy versions.
3. **Snapshot-first:** committed transactions retain the decision actually used.
4. **No hidden recalculation:** consumers use outputs, not copied formulas.
5. **Domain-owned facts:** policy code cannot become a second stock or finance
   ledger.
6. **Fail closed for hard policy:** missing or invalid mandatory policy cannot
   silently permit a transaction.
7. **Explicit composition:** stacking, exclusivity, floor, ceiling, and override are
   declared.
8. **Backward compatible:** the first authoritative version reproduces ERP v2.0.
9. **Incremental:** domains are adopted independently after shadow parity.
10. **Audit friendly:** every decision has reason codes, inputs, versions, and
    execution result.

## 6. Core Architecture

### 6.1 Logical Architecture

```mermaid
flowchart TB
    subgraph Control["Policy Control Plane"]
        Catalog["Policy Catalog"]
        Version["Policy Version and Effective Period"]
        Governance["Review, Approval, Activation"]
    end

    subgraph Facts["Authoritative Fact Providers"]
        Product["Product / Customer / Supplier"]
        Stock["Inventory / Batch / Reservation"]
        Cost["Cost Reference / Promotion / Tax"]
        Context["Company / Branch / Warehouse / Channel"]
    end

    subgraph Decision["Enterprise Policy Decision Plane"]
        Builder["Decision Context Builder"]
        Orchestrator["Policy Orchestrator"]
        Evaluators["Domain Policy Evaluators"]
        Resolver["Priority and Conflict Resolver"]
        Envelope["Immutable Policy Decision Envelope"]
    end

    subgraph Execution["Transaction Execution Plane"]
        POS["POS / Sales"]
        Procurement["Procurement"]
        Inventory["Inventory Executor"]
        Finance["Financial Executor"]
    end

    subgraph Evidence["Evidence and Projection Plane"]
        Snapshot["Decision Snapshot and Execution Receipt"]
        Audit["Audit Trail"]
        Dashboard["Dashboard Projection"]
        Reporting["Reporting Projection"]
    end

    Catalog --> Version --> Governance --> Orchestrator
    Product --> Builder
    Stock --> Builder
    Cost --> Builder
    Context --> Builder
    Builder --> Orchestrator --> Evaluators --> Resolver --> Envelope
    Envelope --> POS
    Envelope --> Procurement
    Envelope --> Inventory
    Envelope --> Finance
    POS --> Snapshot
    Procurement --> Snapshot
    Inventory --> Snapshot
    Finance --> Snapshot
    Snapshot --> Audit
    Snapshot --> Dashboard
    Snapshot --> Reporting
```

### 6.2 Architecture Planes

| Plane | Responsibility | Prohibited responsibility |
| --- | --- | --- |
| Control | Define, version, approve, schedule, retire policy | Execute transactions |
| Facts | Supply current authoritative data | Decide policy outcome |
| Decision | Evaluate, resolve conflict, explain, emit decision | Mutate stock or post finance |
| Execution | Validate volatile facts and apply decision atomically | Recalculate policy |
| Evidence | Persist lineage and expose committed outcome | Rerun current policy for history |

### 6.3 Conceptual Components

| Component | Contract |
| --- | --- |
| Policy Catalog | Canonical identity, domain, scope, owner, status |
| Version Registry | Immutable rule version and effective interval |
| Decision Context Builder | Normalized facts and request intent |
| Domain Evaluator | Produces candidates/effects for one policy domain |
| Orchestrator | Selects applicable versions and evaluation stages |
| Conflict Resolver | Applies deterministic priority and composition |
| Decision Envelope | Final allow/deny, batch, price, financial basis, reasons |
| Execution Adapter | Translates a decision into existing service input |
| Snapshot Store | Immutable committed decision and source fingerprint |
| Projection Publisher | Supplies Dashboard, Reporting, and monitoring |

No future component may bypass existing authorization or directly write another
domain's tables.

### 6.4 Policy Priority Design

The architecture fixes evaluation **phases**, not business percentages or thresholds:

| Phase | Decision purpose | Precedence |
| ---: | --- | --- |
| 0 | Authentication, authorization, branch ownership | Existing security gate; outside business policy |
| 1 | Legal, product, prescription, expired, and hard eligibility | Deny dominates |
| 2 | Inventory availability, disposition, reservation, batch candidates | Mandatory before pricing |
| 3 | Deterministic batch selection such as FEFO | Produces allocation candidates |
| 4 | Base price, cost reference, tax class, and contractual basis | Establishes price basis |
| 5 | Batch, membership, loyalty, campaign, clearance, promotion, bundle effects | Explicit composition only |
| 6 | Conflict resolution, cap, floor, ceiling, and exclusivity | Deterministic resolver |
| 7 | Manual override and required approval | Cannot bypass hard eligibility |
| 8 | Tax, rounding, payment, and financial validation | Produces posting basis |
| 9 | Decision snapshot and reason lineage | Required before execution commit |

Deterministic tie-breaking must use declared priority, scope specificity, effective
version, and a stable policy identity. Evaluation order must never depend on query
return order.

### 6.5 Availability and Consistency

- Checkout-critical evaluation is synchronous.
- Stock, reservation, promotion quota, and approval facts are revalidated inside
  the transaction boundary before commit.
- A stale decision must be rejected or reevaluated explicitly; it must not silently
  fall back to a different price or batch.
- Idempotency ties one business request to one committed decision and execution.
- Dashboard, report, and analytics projection may be asynchronous because they do
  not authorize transactional outcomes.
- Cache may accelerate active policy lookup, but version identity and activation
  state remain authoritative and cache invalidation must be version based.

## 7. Policy Domain Model

The following are conceptual domain objects, not physical schema definitions.

### 7.1 Core Concepts

| Concept | Definition |
| --- | --- |
| Policy Definition | Stable identity, domain, business owner, purpose, scope dimensions |
| Policy Version | Immutable approved expression with effective interval |
| Policy Scope | Company, branch, warehouse, channel, customer, product, category, batch, currency, tax dimensions |
| Decision Intent | Operation requested: quote, sale, reserve, transfer, return, procure, adjust, report |
| Decision Context | Normalized facts, actor, time, scope, candidates, request fingerprint |
| Policy Candidate | One applicable version and its proposed effect |
| Policy Effect | Deny, warning, select batch, replace price, discount, floor, cap, approval, or financial basis |
| Policy Decision | Resolved authoritative outcome and reason codes |
| Decision Snapshot | Immutable input/output/version evidence attached to a committed transaction |
| Execution Receipt | What executors actually applied, including quantity and monetary reconciliation |
| Override Decision | Approved or rejected exception with actor, reason, limits, and source decision |

### 7.2 Policy Domains

| Domain | Responsibility | Current foundation to reuse |
| --- | --- | --- |
| Batch Policy | Candidate eligibility, FEFO/FIFO strategy, allocation, reservation | MedicineStock, SaleItem, InventoryEngine |
| Expired Policy | Warning, blocking, quarantine, recall, disposition | Expiry dates and monitoring |
| Inventory Policy | Availability, reserve, stock-minus, transfer constraints | InventoryEngine, StockReservation, ApprovalEngine |
| Pricing Policy | Base/reference price, margin, rounding, batch modifier | PricingEngine, CostReferenceEngine |
| Discount Policy | Eligibility, stacking, floor, cap, manual override | SaleItem snapshots and sales setting |
| Promotion Policy | Percent, nominal, bundle, quota, period | PromotionService |
| Sales Policy | Prescription, customer type, channel, transaction eligibility | SaleService and PolicyEngine |
| Procurement Policy | Supplier, receiving, return, credit-note constraints | Procurement services |
| Finance Policy | Tax basis, currency, payment, posting classification | TaxEngine, FinancialRecordingService |

### 7.3 Decision Envelope

Every future authoritative decision must conceptually contain:

- Decision identity, schema version, status, and evaluation mode.
- Intent, idempotency key, actor, channel, and evaluation timestamp.
- Company, branch, warehouse, currency, and operational timezone.
- Product, customer, supplier, membership, batch, and transaction references.
- Input fact fingerprint and volatile-fact validity boundary.
- Applicable policy identities and immutable versions.
- Candidate effects, rejected candidates, conflict-resolution explanation.
- Eligibility result, warnings, approval requirements, and reason codes.
- Batch allocation with stock identity, batch, expiry, and quantity.
- Base price, each modifier, discount, tax basis, rounding, and final amount.
- Inventory instructions and financial posting basis.
- Snapshot hash, parent decision for retry/override/reversal, and execution receipt.

Sensitive data must be minimized. The snapshot retains business evidence, not
unnecessary clinical or personally identifiable data.

## 8. Single Source of Truth Design

### 8.1 Canonical Truth Matrix

| Information | Canonical source | Policy Engine use | Consumer rule |
| --- | --- | --- | --- |
| Product attributes | Product master | Read fact | Never duplicate in policy storage |
| Branch/warehouse access | Security and branch model | Receive authorized context | Engine cannot widen access |
| Batch identity/on-hand | MedicineStock and movement ledger | Evaluate candidates | Inventory remains mutation owner |
| Reservation | StockReservation | Reduce available candidate | Revalidate before commit |
| Cost reference | CostReferenceEngine sources | Build price basis | Snapshot source and value |
| Customer type/membership | Customer and membership domain | Determine eligibility | Snapshot applied benefit |
| Promotion | Promotion source | Produce promotion candidate | Consume resolved effect only |
| Tax classification | Product/supplier and TaxEngine facts | Produce financial basis | Finance uses decision snapshot |
| Policy rule | Versioned Policy Catalog | Evaluate | Modules cannot copy formula |
| Business outcome | Policy Decision Envelope | Produce | All executors consume |
| Historical evidence | Decision Snapshot plus source transaction | Preserve | Dashboard/report do not reevaluate |

### 8.2 One-Decision Lineage

```mermaid
flowchart LR
    Facts["Canonical Facts"] --> Context["Decision Context"]
    Versions["Effective Policy Versions"] --> Decision["Policy Decision"]
    Context --> Decision
    Decision --> Transaction["Committed Transaction"]
    Decision --> Inventory["Inventory Execution"]
    Decision --> Finance["Financial Execution"]
    Transaction --> Snapshot["Immutable Snapshot"]
    Inventory --> Snapshot
    Finance --> Snapshot
    Snapshot --> Dashboard["Dashboard"]
    Snapshot --> Report["Reporting"]
    Snapshot --> Audit["Audit Trail"]
```

The transaction, inventory movement, and financial record must reference one
decision lineage. A consumer may aggregate outcomes, but may not derive a different
policy result.

### 8.3 Read and Write Rules

1. Fact providers expose facts; they do not choose cross-domain policy.
2. The engine reads facts and effective versions, then emits one resolved envelope.
3. Execution adapters validate the envelope and apply it through existing services.
4. If a volatile fact changes, the original envelope is marked non-committable and a
   new decision lineage is produced.
5. Finance records the exact monetary basis committed by Sales/Procurement.
6. Dashboard and Reporting read committed snapshots/projections.
7. Audit links request, decision, override, execution, reversal, and actor.
8. Historical transactions never use today's settings to reconstruct yesterday's
   result.

## 9. Policy Decision Flow

### 9.1 Synchronous Transaction Flow

```mermaid
sequenceDiagram
    actor User
    participant Channel as POS / API / Operational Channel
    participant Security as Existing Security Layer
    participant Policy as Enterprise Policy Engine
    participant Facts as Domain Fact Providers
    participant Exec as Transaction Executor
    participant Inv as Inventory Executor
    participant Fin as Financial Executor
    participant Evidence as Snapshot / Audit

    User->>Channel: Submit intent and idempotency key
    Channel->>Security: Authenticate, authorize, scope branch
    Security-->>Channel: Authorized context
    Channel->>Policy: Evaluate decision intent
    Policy->>Facts: Read normalized authoritative facts
    Facts-->>Policy: Product, batch, cost, customer, tax, promotion
    Policy-->>Channel: Resolved Policy Decision Envelope
    Channel->>Exec: Commit with decision identity
    Exec->>Facts: Revalidate volatile facts under transaction lock
    Exec->>Inv: Apply approved batch/inventory instructions
    Exec->>Fin: Apply approved financial basis
    Inv-->>Exec: Inventory execution receipt
    Fin-->>Exec: Financial execution receipt
    Exec->>Evidence: Persist decision snapshot and receipts
    Exec-->>Channel: Committed result
```

### 9.2 Producer and Consumer Responsibilities

| Participant | Produces | Consumes |
| --- | --- | --- |
| Channel adapter | Intent and channel context | Decision and controlled errors |
| Fact provider | Authoritative fact DTO/snapshot | Scoped fact request |
| Policy Engine | Resolved decision envelope | Intent, facts, versions |
| Transaction service | Source transaction | Decision envelope |
| Inventory executor | Movement and stock receipt | Batch/inventory instruction |
| Financial executor | Financial record/reversal receipt | Financial basis |
| Dashboard/report | Aggregate projection | Committed snapshots and receipts |
| Audit | Decision lineage record | Request, versions, outcome, actor |

### 9.3 Decision Modes

| Mode | Purpose | Authority |
| --- | --- | --- |
| Preview | UI quote and explanation | Non-committable |
| Shadow | Compare v2.1 decision with v2.0 result | Non-authoritative |
| Commit | Authorize transaction execution | Authoritative |
| Replay | Explain historical snapshot | Read-only; no reevaluation |
| Reversal | Reverse original committed basis | References original decision |

Preview and Commit may differ if facts change. UI must display the committed result
returned by the transaction, not assume preview remains valid.

### 9.4 Error and Re-evaluation Rules

- No applicable mandatory policy: fail closed with a reason code.
- Conflicting mandatory policies: reject decision and raise governance alert.
- Stale inventory, quota, or approval: do not partially execute.
- Retry with the same idempotency key: return the original committed lineage or a
  controlled payload-conflict error.
- Engine unavailable: transactional policy decisions fail safely; no module-local
  fallback formula is allowed after authoritative cutover.
- Shadow-mode engine failure: ERP v2.0 remains authoritative and the failure is
  monitored without affecting the transaction.

## 10. Policy Versioning Blueprint

### 10.1 Version Lifecycle

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> InReview
    InReview --> Draft: Revision requested
    InReview --> Approved
    Approved --> Scheduled
    Scheduled --> Active: Effective time reached
    Active --> Superseded: New version activated
    Active --> Retired: Controlled retirement
    Scheduled --> Retired: Cancel before activation
    Superseded --> [*]
    Retired --> [*]
```

Draft content is editable. Approved, Scheduled, Active, Superseded, and Retired
versions are immutable. A correction creates a new version; it never rewrites a
version used by a committed transaction.

### 10.2 Effective-Date Rules

- Effective intervals are evaluated in the policy scope's operational timezone.
- A version has an inclusive start and a non-overlapping end boundary.
- Two versions of the same policy identity and scope cannot both be authoritative
  for the same instant unless an explicit composition relationship exists.
- Scheduled activation is atomic from the perspective of evaluation.
- Cache keys include policy identity, version, scope, and effective interval.
- Emergency retirement prevents new decisions but does not alter historical
  snapshots.

### 10.3 Scope and Specificity

Supported target dimensions:

1. Company.
2. Branch.
3. Warehouse.
4. Channel.
5. Customer/customer type/membership.
6. Product/category/classification.
7. Supplier/agreement.
8. Batch/disposition/remaining shelf life.
9. Currency.
10. Tax jurisdiction/class.

More specific scope does not automatically override a mandatory global rule.
Override permission, precedence, and composition must be declared in the policy
definition.

### 10.4 Historical Transaction Consistency

- Sale, purchase, return, transfer, adjustment, and financial effects retain the
  decision snapshot actually committed.
- Void reverses the original monetary and batch basis.
- Return prorates the original item snapshot; it does not apply current sale price.
- An exchange sale creates a new decision for the new sale while the return keeps
  the original lineage.
- Report restatement requires an explicitly governed restatement process, never an
  implicit reevaluation.
- Policy rollback means activating a new corrective version, not deleting history.

### 10.5 Snapshot Integrity

A committed snapshot must be immutable, hashable, and independently explainable.
It includes version identities, normalized inputs, resolved outputs, reason codes,
and execution receipts. The hash detects accidental mutation; authorization and
retention follow the parent transaction and audit policy.

## 11. Dynamic Pricing Blueprint

### 11.1 Objective

Dynamic pricing composes eligible pricing effects without hidden formula order. It
must preserve ERP v2.0 price, tax, discount, and rounding behavior under the initial
compatibility version.

No near-expiry day tier, percentage, margin floor, or campaign value is defined by
this architecture. Those values require approved business policy in Part 3.

### 11.2 Pricing Pipeline

| Stage | Input | Output |
| --- | --- | --- |
| Reference | Product price, cost reference, supplier agreement | Base/reference price |
| Eligibility | Product, customer, channel, batch, time | Eligible modifiers |
| Batch | Remaining shelf life, disposition, batch scope | Optional batch modifier |
| Relationship | Customer type, membership, loyalty, agreement | Relationship modifier |
| Campaign | Promotion, campaign, clearance, bundle | Campaign effects |
| Conflict | Priority, exclusive group, stacking operator | Resolved modifiers |
| Override | Manual request, reason, actor, approval | Accepted/rejected override |
| Guardrail | Floor, ceiling, maximum benefit, legal constraint | Validated net price |
| Tax/Rounding | Tax class, mode, rate, currency precision | Final monetary basis |
| Snapshot | All applied/rejected effects | Explainable price decision |

### 11.3 Supported Effect Semantics

The future contract must distinguish effects such as:

- `DENY` or `REQUIRE_APPROVAL`.
- `WARNING`.
- `REPLACE_PRICE`.
- `PERCENT_DISCOUNT`.
- `NOMINAL_DISCOUNT`.
- `FREE_QUANTITY`.
- `PRICE_FLOOR` and `PRICE_CEILING`.
- `DISCOUNT_CAP`.
- `ROUNDING`.

These are semantic categories, not implementation constants in Part 1.

### 11.4 Conflict and Stacking

Every modifier belongs to a declared stack/exclusive group and has one composition
mode:

- Exclusive winner by deterministic priority.
- Best eligible benefit.
- Cumulative in declared order.
- Replace previous basis.
- Cap/floor guardrail.
- Approval-gated exception.

Hard eligibility and legal constraints cannot be overridden by a promotion,
membership benefit, bundle, or manual discount. A manual override must preserve the
original decision, proposed value, reason, approver, approved limits, and final
decision.

### 11.5 Pricing Decision Breakdown

The output must expose:

- Reference price and source.
- Cost reference and source date.
- Applied and rejected modifiers.
- Batch and expiry context when relevant.
- Gross amount, each discount, and net amount.
- Tax base, rate, mode, and amount.
- Rounding delta and final amount.
- Margin/floor result.
- Approval result and reason.
- Policy versions and decision identity.

POS, receipt, Finance, Dashboard, and Reporting consume this breakdown; they do not
recalculate it.

### 11.6 Integration Boundaries

- Existing `PricingEngine`, `CostReferenceEngine`, `TaxEngine`, customer price, and
  Promotion behavior are adapters/fact providers during migration.
- Part 3 must not mutate historical SaleItem prices.
- Supplier-funded pricing is represented as an explicit agreement/campaign fact,
  not inferred from the last purchase price.
- AI may propose a pricing candidate, but it cannot bypass deterministic policy,
  approval, floor, tax, or audit controls.

## 12. Batch Lifecycle Blueprint

### 12.1 Conceptual Lifecycle

The states below are a target vocabulary for Part 4. They are not current database
enums.

```mermaid
stateDiagram-v2
    [*] --> Received
    Received --> Available: Receiving accepted
    Available --> Reserved
    Reserved --> Available: Release or expiry
    Reserved --> Sold
    Available --> InTransit: Transfer shipped
    InTransit --> Available: Transfer received
    Sold --> ReturnInspection: Customer return
    ReturnInspection --> Available: Sellable
    ReturnInspection --> Quarantined
    ReturnInspection --> Destroyed
    Available --> OnHold
    OnHold --> Available: Release
    Available --> Quarantined
    Available --> Damaged
    Available --> Recalled
    Available --> Expired
    Quarantined --> ReturnedToSupplier
    Quarantined --> Destroyed
    Damaged --> ReturnedToSupplier
    Damaged --> Destroyed
    Recalled --> ReturnedToSupplier
    Recalled --> Destroyed
    Expired --> ReturnedToSupplier
    Expired --> Destroyed
    ReturnedToSupplier --> [*]
    Destroyed --> [*]
```

### 12.2 Lifecycle Decision Matrix

| Stage | Required policy decision | Existing executor/fact |
| --- | --- | --- |
| Receiving | Product/batch validity, expiry acceptance, initial disposition | PurchaseService, InventoryEngine |
| Storage | Sellable/hold/quarantine disposition | MedicineStock, warehouse |
| Reservation | Eligible quantity, expiry, owner, timeout | StockReservation |
| Transfer | Source eligibility, destination, in-transit state | WarehouseTransferService |
| POS | Sellable candidates, FEFO allocation, committed quantities | SaleService, InventoryEngine |
| Return | Original lineage, inspection, disposition | ReturnOrderService |
| Adjustment | Allowed reason, batch target, approval | StockService, ApprovalEngine |
| Opname | Snapshot freshness, variance, approval | StockService |
| Expired/recall | Block, quarantine, return, destroy path | Monitoring and return foundation |
| Destroy | Authorization, quantity, reason, evidence | Future governed disposition |
| Reporting/Audit | State history, decisions, movements | StockMovement, reports, audit |

### 12.3 Batch Decision Contract

A Batch Decision must identify:

- Product, branch, warehouse, batch, expiry, disposition, and stock identity.
- Requested and allocated base/unit quantities.
- Candidate batches and rejection reasons.
- Selection strategy and version.
- Reservation identity and validity, when applicable.
- FEFO/FIFO tie-break explanation.
- Whether split allocation is allowed.
- Inventory instructions and expected movement types.
- Pricing modifier relationship, if a batch-specific policy applies.
- Concurrency fingerprint for commit-time validation.

### 12.4 Lifecycle Invariants

1. Expired, destroyed, recalled, quarantined, or held stock cannot become sellable
   without an explicit authorized transition.
2. Quantity mutation remains exclusive to Inventory execution and movement ledger.
3. Transfer preserves batch identity and creates traceable source/destination
   effects.
4. Reservation never creates stock and cannot outlive its governed validity.
5. POS uses the committed Batch Decision; it does not run its own FEFO query after
   authoritative cutover.
6. Returns preserve original batch and price lineage.
7. Adjustment/opname cannot erase lifecycle history.
8. Destroy and return-to-supplier are terminal quantity dispositions with audit
   evidence.

## 13. Scalability Review

### 13.1 Business Scale Dimensions

| Dimension | Current state | Target design support |
| --- | --- | --- |
| Multi-branch | Implemented with branch scopes | Native decision context and policy scope |
| Multi-warehouse | Implemented | Native batch, reservation, transfer scope |
| Multi-company | No organization/company ownership model found | Top-level isolation dimension |
| Multi-currency | Global IDR setting/formatting | Currency, precision, rate-source context |
| Multi-tax | Product tax class and configurable modes/rate | Versioned jurisdiction and scoped tax policy |
| Membership | Implemented | Relationship policy candidate |
| Loyalty | Implemented | Benefit candidate with stacking rules |
| Marketplace | No transactional policy integration found | Channel adapter using same decision contract |
| Mobile POS | Read-oriented API foundation exists | Channel adapter using same commit contract |
| AI recommendation | Current deterministic recommendations only | Advisory candidate, never authority |

Adding a channel must require an adapter, not a new policy formula. Adding a company,
currency, or jurisdiction must add context and scoped facts without changing the
decision envelope shape.

### 13.2 Technical Scale

- Evaluation is stateless with versioned, cacheable policy artifacts.
- Active-version lookup is separated from immutable decision history.
- Decision history can be partitioned by company, branch, and time when scale
  requires it.
- Read projections isolate Dashboard/Reporting workloads from checkout.
- Domain evaluators are independently testable and deployable within the same
  application boundary before any service decomposition.
- Synchronous checkout uses bounded facts and avoids broad report queries.
- Asynchronous projection failure does not invalidate a committed transaction; it
  creates a monitored reconciliation backlog.
- Cross-company data is default-deny and never shares a decision cache entry.

### 13.3 Extensibility Guardrails

- AI output is untrusted advisory input with provenance and confidence.
- Marketplace/mobile requests use the same authorization, context, idempotency, and
  decision rules as web POS.
- New policy domains register through explicit contracts and priority phases.
- A new evaluator cannot write stock, finance, or transaction data.
- A new modifier cannot stack unless its composition semantics are declared.

## 14. Backward Compatibility

### 14.1 Compatibility Profile

The first ERP v2.1 policy profile must reproduce the current ERP v2.0 baseline:

- FEFO for automatic POS allocation with existing tie-breakers.
- Mandatory exclusion of expired stock.
- Existing quarantine exclusion behavior.
- Current stock-minus and prescription policy.
- Current product/customer pricing and cost recommendation behavior.
- Current manual discount enablement.
- Existing percent, nominal, and Buy X Get Y promotions.
- Existing tax and transaction rounding.
- Existing return, void, and financial snapshot semantics.
- No automatic near-expiry discount or dynamic batch price.

This profile is a parity contract, not a new business policy.

### 14.2 Incremental Adoption

| Stage | Authority | Safety condition |
| --- | --- | --- |
| Baseline | ERP v2.0 services | Existing certified behavior |
| Adapter | Existing services behind conceptual contracts | No behavior change |
| Shadow | v2.0 authoritative, v2.1 evaluates in parallel | Decision diff recorded |
| Domain cutover | One approved policy domain authoritative | Parity and rollback certified |
| Full cutover | Enterprise Policy Engine authoritative | No module-local formula remains |
| Optimization | Cache/projection/scaling | Same decision contract and snapshots |

### 14.3 Compatibility Rules

- Existing route, controller, API, and transaction payloads remain valid during
  staged adoption.
- New decision metadata is additive.
- Existing source documents remain readable without a v2.1 decision.
- Legacy transactions use their stored batch, price, discount, and tax snapshots.
- No backfill may fabricate policy decisions for historical transactions.
- A fallback reader may label legacy lineage as `V2_LEGACY_SNAPSHOT` conceptually,
  while retaining original facts.
- Rollback returns authority to the previous certified domain path; committed
  decision snapshots remain immutable evidence.
- The 53 dead and 6 partial settings are mapped, deprecated, or retained only after
  per-key governance. They are not activated automatically.

## 15. Risk Analysis

| Risk | Impact | Architecture control | Residual treatment |
| --- | --- | --- | --- |
| Policy Engine becomes a god service | High coupling and slow change | Domain evaluators, fact/execution boundaries | Architecture review per domain |
| Decision differs from execution facts | Wrong stock or amount | Commit-time revalidation and receipt reconciliation | Reject stale decision |
| Conflicting policy versions | Non-deterministic outcome | Effective interval and conflict resolver | Governance alert and fail closed |
| Historical reevaluation | Financial/audit mismatch | Immutable snapshot and replay mode | Prohibit current-policy reconstruction |
| Promotion/discount stacking error | Margin leakage | Explicit stack groups, floor, cap, approval | Simulation and certification |
| Manual override abuse | Financial loss | Reason, permission, approval, limits, audit | Monitoring and exception report |
| Cache contains stale version | Incorrect policy | Version-keyed cache and atomic activation | Cache health/reconciliation |
| Engine outage blocks POS | Operational outage | High availability and bounded synchronous path | Certified fail-safe procedure |
| Silent fallback to local formula | Divergent results | No fallback after cutover; contract tests | Static and runtime detection |
| Multi-company data leakage | Critical isolation breach | Company context, default-deny scope, cache isolation | Security certification |
| Policy history volume | Storage/report pressure | Immutable compact snapshot and partition strategy | Retention and archive governance |
| Projection lag | Dashboard/report delay | Watermark, backlog, reconciliation | Operational monitoring |
| Big-bang adoption | Broad regression | Shadow mode and domain cutover | Rollback per domain |
| AI recommendation treated as authority | Uncontrolled decision | Advisory-only provenance and deterministic resolver | Human/policy approval |

No risk authorizes implementation in Part 1. Operational SLO, capacity, retention,
and recovery targets must be approved as non-functional requirements before Part 2
production design is accepted.

## 16. Technical Debt

| Debt | Current evidence | Target treatment | Owning Part |
| --- | --- | --- | --- |
| 53 dead settings | ERP-POLICY-001 inventory | Compatibility map and governed retirement | Part 2 |
| 6 partial/legacy settings | Fallback/incomplete consumers | Version mapping or deprecation | Part 2 |
| FEFO hardcoded in SaleService | Direct ordering query | Compatibility Batch evaluator | Part 2 then Part 4 |
| Expired blocking hardcoded | Sellable query filter | Hard eligibility evaluator | Part 2 then Part 4 |
| Near-expiry formula duplicated | Controllers/services/report/provider | One Expired Policy decision | Part 2 |
| No policy decision snapshot | Transaction fields only | Immutable decision envelope | Part 2 |
| Promotion outside unified pipeline | PromotionService after item creation | Promotion evaluator and resolver | Part 3 |
| Manual price/discount governance gap | POS accepts valid numeric values | Override decision and approval | Part 3 |
| No dynamic batch pricing | No current implementation | Versioned batch modifier after BA | Part 3 |
| Quarantine/disposition inferred | Return disposition warehouse inference | First-class lifecycle state | Part 4 |
| Dashboard/report recomputation | Direct queries and formulas | Outcome projections | Part 2 and Part 4 |
| No policy effect/FEFO report | Technical trace only | Decision lineage reporting | Part 2 and Part 5 |
| Global settings scope | System settings are not company scoped | Company-aware policy context | Part 2 design, later rollout |
| POS preview scope can differ from commit | Preview aggregation vs branch commit | Preview/Commit decision modes | Part 2 |

Technical debt is not permission to refactor stable ERP v2.0 before a Part-specific
BA and compatibility test exist.

## 17. Implementation Roadmap

### 17.1 Dependency Map

```mermaid
flowchart LR
    P1["Part 1: Policy Architecture"] --> P2["Part 2: Enterprise Policy Engine"]
    P2 --> P3["Part 3: Dynamic Pricing Engine"]
    P2 --> P4["Part 4: Batch Lifecycle"]
    P3 --> P4
    P3 --> P5["Part 5: Policy Simulation"]
    P4 --> P5
    P5 --> P6["Part 6: Production Certification"]
```

### 17.2 Part Plan

| Part | Purpose | Depends on | Required output | Exit gate |
| --- | --- | --- | --- | --- |
| Part 1 | Approve architecture and boundaries | ERP-POLICY-001 | This EDD, ADR, roadmap | Architecture APPROVED |
| Part 2 | Build policy control/decision foundation and v2 parity | Part 1 | Context, version, decision, snapshot, compatibility/shadow flow | v2.0 parity and no authoritative new rule |
| Part 3 | Build composable dynamic pricing | Part 2 | Pricing modifiers, resolver, override governance, financial breakdown | Pricing regression, margin/tax/return consistency |
| Part 4 | Build first-class batch lifecycle | Parts 2 and 3 | Disposition, reservation, batch decision, movement integration | Inventory/FEFO/concurrency reconciliation |
| Part 5 | Simulate policies and cross-domain scenarios | Parts 2-4 | Version/time/conflict/replay/load simulation | No unresolved critical/high/medium mismatch |
| Part 6 | Certify production operation | Part 5 | Performance, security, recovery, monitoring, rollback, sign-off | Production certification decision |

### 17.3 Part 2 Constraints

Part 2 must:

- Start from the ERP v2.0 compatibility profile.
- Establish conceptual contracts as approved implementation artifacts.
- Provide version lifecycle, effective lookup, decision envelope, reason codes,
  snapshot, and audit lineage.
- Support Preview, Shadow, Commit, Replay, and Reversal semantics appropriate to
  implemented domains.
- Compare shadow results against existing v2.0 behavior.
- Preserve existing routes and source documents.
- Avoid implementing dynamic near-expiry discount, batch pricing, or lifecycle
  states before their owning Parts.

Part 2 exit evidence must include policy contract tests, compatibility matrices,
decision diff reports, concurrency tests, financial/inventory reconciliation, and a
rollback runbook.

### 17.4 Part 3 Constraints

Part 3 cannot start authoritative pricing until Part 2 versioning, snapshot, and
conflict resolution are stable. It requires approved business definitions for
stacking, floor, override, near-expiry eligibility, promotion interaction, tax
order, return/void behavior, and financial reporting.

### 17.5 Part 4 Constraints

Part 4 depends on Batch Decision from Part 2 and pricing linkage from Part 3. It
must preserve `stock_identity`, movement ledger, explicit transfer/return batch
lineage, and branch authorization while introducing governed disposition.

### 17.6 Part 5 and Part 6 Constraints

Part 5 must validate version boundaries, time travel, conflicting scope, stale
facts, idempotency, race conditions, override, reversal, high volume, and
cross-module reconciliation.

Part 6 must certify operational SLO, security, multi-scope isolation, backup,
restore, disaster recovery, monitoring, incident response, rollback, and user
readiness. No architecture document alone grants production approval.

## 18. Architecture Decision Record (ADR)

### ADR-V21-001 - Central Versioned Policy Decision Architecture

| Attribute | Decision |
| --- | --- |
| Status | APPROVED |
| Date | 17 July 2026 |
| Scope | ERP v2.1 Enterprise Policy Architecture |
| Baseline | ERP v2.0.0 and ERP-POLICY-001 |
| Implementation | NOT STARTED |

### Context

ERP v2.0 has reliable domain engines but distributes business policy decisions.
There is no immutable policy version or shared decision lineage. Adding dynamic
pricing directly to POS or adding batch rules directly to Inventory would increase
divergence and make Finance, Dashboard, Reporting, and Audit unable to explain one
authoritative outcome.

### Decision

Adopt a central, versioned Enterprise Policy Engine that orchestrates domain
evaluators and emits an immutable Policy Decision Envelope. Existing domains remain
authoritative fact providers and transaction executors. Every committed transaction
stores decision lineage and execution receipts. Dashboard, Reporting, and Audit
consume committed outcomes and do not rerun policy.

Adopt the following supporting decisions:

| ADR | Decision |
| --- | --- |
| ADR-V21-001A | Use one orchestrator with modular domain evaluators, not one monolithic rule body |
| ADR-V21-001B | Approved policy versions and committed decision snapshots are immutable |
| ADR-V21-001C | Resolve policy with deterministic phases, explicit composition, and reason codes |
| ADR-V21-001D | Introduce authority through compatibility adapter, shadow mode, and domain cutover |
| ADR-V21-001E | Keep checkout decision synchronous; publish dashboard/report projections asynchronously |
| ADR-V21-001F | Revalidate volatile facts under transaction lock before execution |
| ADR-V21-001G | Preserve ERP v2.0 snapshots and never fabricate historical policy decisions |
| ADR-V21-001H | Treat AI as advisory input only, never as an authoritative policy executor |

### Positive Consequences

- One explainable result for POS, Inventory, Finance, Dashboard, Reporting, and
  Audit.
- Dynamic pricing and batch lifecycle can evolve without copying formulas.
- Historical transactions remain consistent across later policy changes.
- Multi-channel and multi-scope support share one contract.
- Shadow mode reduces rollout risk.
- Existing domain engines and ledgers remain reusable.

### Negative Consequences

- A checkout-critical policy path becomes a high-availability dependency.
- Version, snapshot, and projection data increase operational complexity.
- Policy governance requires explicit ownership and approval.
- Commit-time fact revalidation adds coordination.
- Compatibility and shadow testing increase implementation effort before visible
  features are delivered.

### Alternatives Rejected

| Alternative | Reason rejected |
| --- | --- |
| Continue policy calculations in each module | Preserves divergence and prevents one audit explanation |
| Add near-expiry discount directly to POS | Creates an isolated rule without versioning, Finance, return, or report lineage |
| Put all logic into InventoryEngine | Inventory must remain stock executor, not pricing/finance policy owner |
| Replace ERP v2.0 in one release | Unacceptable regression and rollback risk |
| Stateless engine without snapshots | Cannot prove historical outcome or version |
| Recalculate history with current policy | Breaks financial and audit consistency |
| Fully asynchronous checkout decision | Cannot safely authorize immediate price and stock allocation |
| Let AI select final price/batch | Non-deterministic and cannot bypass governed policy |

### ADR Acceptance Conditions

The ADR remains valid only if future implementation:

- Preserves domain ownership and layered authorization.
- Starts with v2.0 behavior parity.
- Stores immutable version and decision lineage.
- Provides deterministic resolution and controlled failure.
- Supports rollback per adopted domain.
- Passes Parts 2-6 gates before production authority.

## 19. Recommendation

1. Use this EDD as the mandatory architecture baseline for all ERP v2.1 policy work.
2. Start Part 2 with a Business Analysis that defines policy ownership, governance
   roles, context fields, compatibility profile, and non-functional requirements.
3. Build parity and shadow evidence before any module consumes an authoritative v2.1
   decision.
4. Keep `InventoryEngine`, `PricingEngine`, `TaxEngine`,
   `FinancialRecordingService`, `ApprovalEngine`, and existing services as
   foundations; introduce adapters rather than duplicate facts or ledgers.
5. Define reason-code and decision-envelope governance before designing database or
   API representation.
6. Create a per-setting disposition map for all 140 System Settings before policy
   catalog migration.
7. Approve dynamic pricing business semantics separately; this EDD does not approve
   any discount value or stacking result.
8. Approve first-class batch state transitions separately; this EDD does not alter
   current inventory workflow.
9. Treat Dashboard and Reporting migration as projection work, not permission to
   recompute policy.
10. Require security, concurrency, financial, recovery, and audit review at every
    authoritative domain cutover.

## 20. Final Architecture Decision

### Quality Gate

| Gate | Result |
| --- | --- |
| Source code implementation | NONE |
| Migration or database change | NONE |
| New service/class/route/controller/API | NONE |
| Business rule change | NONE |
| Workflow change | NONE |
| Current-state analysis based on actual implementation | YES |
| Gap classification complete | YES |
| Core decision architecture defined | YES |
| Policy domain model defined conceptually | YES |
| Single source of truth design defined | YES |
| Versioning and historical consistency defined | YES |
| Dynamic pricing blueprint defined without pricing rules | YES |
| Batch lifecycle blueprint defined without implementation | YES |
| Multi-scope scalability reviewed | YES |
| Backward-compatible staged adoption defined | YES |
| Risks and technical debt mapped | YES |
| Dependencies for Parts 2-6 defined | YES |
| ADR approved | YES |

### Final Status

```text
Enterprise Policy Architecture = APPROVED
ERP v2.1 Foundation = READY
Implementation Phase = NOT STARTED
Architecture Ready for Part 2 (Enterprise Policy Engine) = YES
```

ERP-V21-001 completes architecture Part 1 only. It authorizes structured analysis
and implementation planning for Part 2; it does not authorize feature behavior,
source changes, migrations, database changes, or production activation.
