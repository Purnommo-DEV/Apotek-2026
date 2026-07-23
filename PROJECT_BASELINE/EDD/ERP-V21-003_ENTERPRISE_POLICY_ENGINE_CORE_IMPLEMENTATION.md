# ERP-V21-003 Enterprise Policy Engine Core Implementation

## Document Control

| Attribute | Value |
| --- | --- |
| Document ID | ERP-V21-003 |
| Product | Enterprise ERP v2.1 |
| Part | Part 2B - Enterprise Policy Engine Core Implementation |
| Document type | Enterprise Design Document / Implementation Record / ADR Update |
| Version | Final Enterprise Edition |
| Date | 17 July 2026 |
| Status | IMPLEMENTED |
| Architecture parent | ERP-V21-001 Enterprise Policy Architecture |
| Design parent | ERP-V21-002 Enterprise Policy Engine Implementation Design Review |
| Pricing baseline | EDD-001 Master Product and Pricing Engine |
| Current-state evidence | ERP-POLICY-001 Enterprise Policy Engine and Batch Lifecycle Forensic Audit |
| Database impact | NONE |
| Migration impact | NONE |
| Route and API impact | NONE |
| Business-rule impact | NONE |

## Implementation Declaration

ERP-V21-003 records the additive core implementation of the Enterprise Policy
Engine. The implementation reproduces ERP v2.0 decision semantics through
read-only adapters and does not replace the existing transaction executors.

The following capabilities remain deliberately inactive:

- Dynamic Pricing.
- Automatic Near Expired Discount.
- Persistent policy decision storage.
- Authoritative transaction cutover.
- Enterprise reversal evaluation.
- New policy rules, percentages, workflows, or approval paths.

The current ERP v2.0 transaction services, `InventoryEngine`,
`FinancialRecordingService`, `PricingEngine`, `TaxEngine`, `PromotionService`, and
`ApprovalEngine` retain their existing ownership. The Enterprise Policy Engine
evaluates and explains; it does not mutate stock, post finance, consume promotion
quota, create approval requests, or alter source documents.

## 1. Executive Summary

The Enterprise Policy Engine core has been implemented as a separate logical
foundation under `App\Services\Policy`. Its stable entry point is
`PolicyDecisionGateway`, which accepts one immutable `PolicyEvaluationRequest` and
returns one immutable `PolicyDecision`.

Seven evaluators produce candidates in a fixed order. `PolicyResolver` combines
those candidates deterministically, applies outcome precedence, and emits one
decision with policy versions, reason lineage, restrictions, warnings, FEFO batch
proposal, pricing/tax basis, inventory instruction, approval requirement, and
financial basis.

Seven read-only adapters reuse the existing ERP v2.0 settings, pricing, tax,
inventory, promotion, approval, and cost-reference components. Existing engines
have no callback to the new gateway or orchestrator. This preserves a one-way,
acyclic dependency graph.

Preview, Shadow, Commit, and Replay modes are active. Reversal is an explicit
contract stub because existing ERP v2.0 reversal services remain authoritative.
`PolicyDecisionSnapshot` is an integrity-protected in-memory snapshot; persistence
is deferred because it would require an approved database change.

Validation completed:

| Gate | Result |
| --- | --- |
| Targeted policy tests | 25 passed, 277 assertions |
| Full ERP regression | 502 passed, 4,174 assertions |
| Live local-database shadow comparison | PASS, zero differences |
| Live validation data mutation | NONE |
| Architecture and dependency tests | PASS |
| N+1 guard | PASS |
| Circular dependency | NONE |

## 2. Implementation Scope

### 2.1 Included

- Enterprise Policy Decision Gateway.
- Enterprise Policy Orchestrator.
- Immutable request, context, decision, reason, version, candidate, comparison,
  and snapshot contracts.
- Preview, Shadow, Commit, and Replay mode semantics.
- Explicit Reversal stub.
- Deterministic resolver and outcome precedence.
- ERP v2.0 compatibility policy versions.
- Read-only adapters for current engines and facts.
- Eligibility, inventory, batch, pricing, promotion, approval, and financial
  evaluators.
- Current FEFO-compatible batch proposal.
- Existing explicit-source batch preservation for receiving, transfer, returns,
  adjustment, and stock opname intents.
- ERP v2.0 Sale snapshot parity bridge.
- Request-scoped fact cache and read-only settings snapshot.
- Unit, feature, architecture, dependency, shadow, parity, concurrency, replay,
  and performance tests.

### 2.2 Excluded

- Database tables or columns for policy catalog, versions, decisions, or receipts.
- Migration, seeder, route, controller, API, Blade, or JavaScript changes.
- Transaction-result, workflow, approval, inventory, finance, pricing, promotion,
  or tax changes.
- Dynamic Pricing and Automatic Near Expired Discount.
- Replacement or rename of the existing
  `App\Services\Foundation\PolicyEngine`.
- Direct Policy Engine stock mutation or financial posting.
- Dashboard and Reporting historical reevaluation.
- Enterprise reversal execution.

### 2.3 Runtime Adoption Boundary

This phase establishes the single decision contract and a live Sales shadow
bridge, but it does not make the new engine authoritative for transaction commit.
Generic compatibility intents are available for Sales, Purchase, Receiving,
Supplier Return, Sales Return, Stock Adjustment, Stock Opname, and Finance.
Existing ERP v2.0 services remain the certified executors and current production
authority until persistent snapshots, execution receipts, and per-domain cutover
are approved.

This boundary is required to satisfy both baseline controls:

1. Part 2B must build the decision foundation and prove parity.
2. Part 2B must not change any ERP v2.0 transaction result or workflow.

## 3. Class Inventory

### 3.1 Enums

| Class | Responsibility |
| --- | --- |
| `PolicyEvaluationMode` | Preview, Shadow, Commit, Replay, and Reversal mode semantics |
| `PolicyEvaluationResult` | Allowed, Requires Approval, and Denied precedence |
| `PolicyDecisionState` | Non-committable, Committable, and Stale state |

### 3.2 Contracts

| Class | Responsibility |
| --- | --- |
| `PolicyEvaluationRequest` | Immutable approved input contract and validation |
| `PolicyContext` | Normalized facts, context hash, and fact fingerprint |
| `PolicyDecision` | Immutable final output contract |
| `PolicyVersion` | Policy identity, domain, version, status, scope, and effective period |
| `PolicyReason` | Stable reason code and explainability metadata |
| `PolicyCandidate` | Evaluator output before resolution |
| `PolicyDecisionSnapshot` | In-memory integrity snapshot and no-reevaluation replay |
| `PolicyShadowComparison` | Material parity differences and comparison timestamp |
| `PolicyEvaluator` | Common candidate-evaluation contract |
| `ReadOnlyPolicyAdapter` | Marker contract for non-mutating adapters |

### 3.3 Core Services

| Class | Responsibility |
| --- | --- |
| `PolicyDecisionGateway` | Only supported entry point for evaluation, comparison, snapshot, replay, and reversal stub |
| `EnterprisePolicyOrchestrator` | Executes evaluators in the approved fixed phase order |
| `PolicyResolver` | Deterministic candidate merge, precedence, hashes, state, and final decision |
| `PolicyShadowComparator` | Compares decision-critical ERP v2.0 and enterprise payloads |
| `PolicyEvaluationRequestFactory` | Builds normalized requests and Sale snapshot requests |
| `LegacyPolicyDecisionFactory` | Maps an existing Sale snapshot to the comparison contract without reevaluation |
| `EnterprisePolicyParityService` | Runs live read-only Sale shadow comparisons through the gateway |

### 3.4 Support Classes

| Class | Responsibility |
| --- | --- |
| `PolicyPayloadHasher` | Canonical recursive payload hashing |
| `PolicyCandidateLookup` | Reads prior candidate effects without service coupling |
| `PolicyFactCache` | Request-scoped fact and calculation memoization |
| `ReadOnlyPolicyEngine` | Reuses current `PolicyEngine` behavior with one read-only settings snapshot |

The implementation adds 35 classes/interfaces under `App\Services\Policy` and
three enums. `AppServiceProvider` only adds request-scoped bindings for
`PolicyFactCache` and `ReadOnlyPolicyEngine`.

## 4. Adapter Inventory

| Adapter | Existing source reused | Read-only output | Mutation guard |
| --- | --- | --- | --- |
| `PricingPolicyAdapter` | `PricingEngine`, `TaxEngine`, `CostReferenceEngine` | Product/customer/requested v2 price and simulation | No product sync or price-history write |
| `TaxPolicyAdapter` | `TaxEngine` | Purchase/sales tax snapshot and return proration | No posting or source mutation |
| `InventoryPolicyAdapter` | `InventoryEngine`, `MedicineStock` | Availability, sellable FEFO candidates, stock-minus candidate | No increase, decrease, correction, movement, or lock mutation |
| `PromotionPolicyAdapter` | `PromotionService` | Existing promotion eligibility and discount candidate | Does not call `markUsed` |
| `ApprovalPolicyAdapter` | `ApprovalEngine` | Existing matrix and actor eligibility | Does not create approval request |
| `CostReferencePolicyAdapter` | `CostReferenceEngine` | Current cost reference and timeline facts | No price synchronization |
| `SystemSettingPolicyAdapter` | `ReadOnlyPolicyEngine` | Existing compatibility settings and rounding | No `seedDefaults`, save, update, or audit write |

### 4.1 Read-Only Settings Correction

Initial performance validation exposed that calling
`SystemSettingService::values()` from a read-only evaluation invokes
`seedDefaults()`. On a repeated 20-line request this caused 1,128 queries and
could create missing setting rows.

The correction was additive:

- The existing `PolicyEngine` and `SystemSettingService` were not changed.
- `ReadOnlyPolicyEngine` subclasses the current facade.
- Defaults are read from `SystemSettingService::definitions()`.
- Stored overrides are loaded with one `SystemSetting::pluck`.
- The merged snapshot is cached in `PolicyFactCache`.
- Existing `PricingEngine`, `TaxEngine`, and `InventoryEngine` receive this
  read-only compatible facade only inside policy adapters.

The final architecture test also scans all seven adapter files for mutation calls.

## 5. Evaluator Inventory

| Priority | Evaluator | Candidate produced | ERP v2.0 compatibility behavior |
| ---: | --- | --- | --- |
| 10 | `EligibilityEvaluator` | Eligibility, restriction, warning, prescription and discount reasons | Preserves active-product, prescription, and manual-discount policy |
| 20 | `InventoryEvaluator` | Availability, shortage, stock-minus outcome, revalidation flag | Reuses current sellable/reserved availability |
| 30 | `BatchEvaluator` | FEFO or explicit-source allocation proposal | Matches Sale FEFO; preserves explicit source for non-POS flows |
| 40 | `PricingEvaluator` | Price, discount, tax, cost, and per-allocation line basis | Reuses current price/tax/cost behavior |
| 50 | `PromotionEvaluator` | Existing promotion candidate | Calculates without quota mutation |
| 70 | `ApprovalEvaluator` | Existing matrix requirement and actor eligibility | Does not create a request |
| 80 | `FinancialEvaluator` | Subtotal, discount, tax, rounding, total, and references | Calculates basis only; does not post |

Each evaluator returns `PolicyCandidate`. No evaluator creates the final decision
and no evaluator calls another evaluator directly.

## 6. Resolver Design

The resolver sorts candidates by numeric priority and evaluator identity. It then:

1. Applies outcome precedence: Denied, Requires Approval, Allowed.
2. Merges restrictions, warnings, reasons, and policy versions.
3. Merges decision sections by approved domain.
4. Applies promotion and final financial rounding after base pricing.
5. Produces stable context, fact, policy-set, decision, and snapshot hashes.
6. Marks Preview and Shadow as non-committable.
7. Marks an allowed Commit decision as committable.
8. Marks a client context-hash mismatch as stale and blocking.

No dynamic pricing or near-expiry pricing effect is present. Both flags are
explicitly `false`.

```mermaid
flowchart TD
    Request["PolicyEvaluationRequest"] --> Context["PolicyContext and fingerprints"]
    Context --> E1["Eligibility candidate: 10"]
    E1 --> E2["Inventory candidate: 20"]
    E2 --> E3["Batch candidate: 30"]
    E3 --> E4["Pricing candidate: 40"]
    E4 --> E5["Promotion candidate: 50"]
    E5 --> E6["Approval candidate: 70"]
    E6 --> E7["Financial candidate: 80"]
    E7 --> Resolver["PolicyResolver"]
    Resolver --> Decision["Immutable PolicyDecision"]
```

## 7. Shadow Mode

`EnterprisePolicyParityService::shadowSale` performs the approved live comparison:

1. Loads an existing Sale and immutable SaleItem values.
2. Builds a Shadow `PolicyEvaluationRequest`.
3. Builds the ERP v2.0 comparison decision from the source snapshot without
   recalculating historical values.
4. Evaluates the same intent through `PolicyDecisionGateway`.
5. Compares outcome, batch allocations, pricing totals, financial totals, and
   approval requirement.
6. Attaches `PolicyShadowComparison` to the enterprise decision.
7. Logs a warning only when a mismatch exists.

Shadow mode never writes stock, finance, promotion usage, approval, setting,
source transaction, or audit data.

```mermaid
sequenceDiagram
    participant Caller
    participant Parity as EnterprisePolicyParityService
    participant Legacy as LegacyPolicyDecisionFactory
    participant Gateway as PolicyDecisionGateway
    participant Orchestrator as EnterprisePolicyOrchestrator
    participant Comparator as PolicyShadowComparator

    Caller->>Parity: shadowSale(existing Sale, actor)
    Parity->>Legacy: map source snapshot
    Legacy-->>Parity: ERP v2.0 PolicyDecision
    Parity->>Gateway: evaluate(Shadow request, legacy)
    Gateway->>Orchestrator: evaluate(request)
    Orchestrator-->>Gateway: enterprise PolicyDecision
    Gateway->>Comparator: compare(legacy, enterprise)
    Comparator-->>Gateway: match or differences
    Gateway-->>Caller: decision with shadow comparison
```

### 7.1 Live Validation Evidence

The local MySQL database was used without reset, deletion, or migration.

| Evidence | Result |
| --- | --- |
| Existing Sale | `SL-SIM004-FEFO-001`, ID 2539 |
| Enterprise decision | `PD-B0058115291470B96BBD1C62` |
| Consecutive shadow retries | Same decision ID after a 1.1-second interval |
| Difference count | 0 |
| Grand total | 166,500.00 |
| Sales before/after | 2,539 / 2,539 |
| Sale items before/after | 2,939 / 2,939 |
| Stock movements before/after | 5,346 / 5,346 |
| Financial records before/after | 4,713 / 4,713 |
| System settings before/after | 140 / 140 |
| Audit logs before/after | 16,693 / 16,693 |
| Total stock quantity before/after | 58,739.00 / 58,739.00 |

Result: **Shadow Mode PASS, zero mutation**.

## 8. Dependency Review

The dependency direction is one-way:

```mermaid
flowchart LR
    Caller["Authorized application caller"] --> Gateway["PolicyDecisionGateway"]
    Gateway --> Orchestrator["EnterprisePolicyOrchestrator"]
    Orchestrator --> Evaluators["Seven evaluators"]
    Evaluators --> Adapters["Seven read-only adapters"]
    Adapters --> Legacy["ERP v2.0 settings, pricing, tax, inventory, promotion, approval, cost"]
    Evaluators --> Resolver["PolicyResolver"]
    Resolver --> Decision["PolicyDecision"]
    Legacy -. "no callback" .-> Gateway
```

Guardrails:

- Existing `PolicyEngine`, `PricingEngine`, `TaxEngine`, and `InventoryEngine`
  have no dependency on the gateway or orchestrator.
- The orchestrator has no transaction service, inventory mutation, or financial
  posting dependency.
- Only `PolicyDecisionGateway` owns an orchestrator dependency.
- Adapters implement `ReadOnlyPolicyAdapter`.
- Evaluators return candidates and cannot finalize decisions.
- `PolicyResolver` is independent from adapters and domain services.
- `PolicyDecision` is independent from executors.

```mermaid
classDiagram
    class PolicyDecisionGateway
    class EnterprisePolicyOrchestrator
    class PolicyEvaluator {
        <<interface>>
        +name()
        +evaluate(context, candidates)
    }
    class ReadOnlyPolicyAdapter {
        <<interface>>
        +name()
    }
    class PolicyResolver
    class PolicyEvaluationRequest
    class PolicyContext
    class PolicyCandidate
    class PolicyDecision
    class PolicyDecisionSnapshot

    PolicyDecisionGateway --> EnterprisePolicyOrchestrator
    EnterprisePolicyOrchestrator --> PolicyEvaluator
    EnterprisePolicyOrchestrator --> PolicyResolver
    PolicyEvaluator --> ReadOnlyPolicyAdapter
    PolicyEvaluationRequest --> PolicyContext
    PolicyEvaluator --> PolicyCandidate
    PolicyResolver --> PolicyDecision
    PolicyDecisionGateway --> PolicyDecisionSnapshot
```

Architecture result: **PASS**. No circular dependency, recursive gateway call,
God Service, or executor callback was found.

## 9. SSOT Validation

### 9.1 Core Decision SSOT

Within the Enterprise Policy subsystem:

- All evaluation enters through `PolicyDecisionGateway`.
- Only `EnterprisePolicyOrchestrator` coordinates evaluator execution.
- Only `PolicyResolver` produces the final enterprise decision.
- All seven domains are represented in the same `PolicyDecision`.
- One request/idempotency/context/policy-set combination produces one stable
  decision identity.
- Replay uses the captured decision and never reevaluates current facts.
- Shadow comparison uses one normalized parity payload.

This establishes `PolicyDecision` as the single source of truth for policy output
inside the new framework.

### 9.2 Canonical Fact Ownership

SSOT does not copy ownership away from existing domains:

| Fact or effect | Canonical owner | Policy use |
| --- | --- | --- |
| Settings | `SystemSetting` and definitions | Read-only compatibility snapshot |
| Price | `PricingEngine` and source snapshot | Candidate and parity value |
| Tax | `TaxEngine` and transaction item snapshot | Candidate and parity value |
| Cost | `CostReferenceEngine` | Read-only fact |
| Stock and batch | `MedicineStock`, reservation, movement ledger | Read-only availability and allocation proposal |
| Promotion | `PromotionService` and source Sale | Read-only candidate and snapshot |
| Approval | `ApprovalEngine` and approval records | Requirement only |
| Financial posting | Source document and `FinancialRecordingService` | Basis only; no posting |

### 9.3 Module Compatibility Surface

The contract accepts the current intents for Sales/POS, Purchase, Receiving,
Supplier Return, Sales Return, Stock Adjustment, Stock Opname, and Finance. The
live Sales shadow bridge is implemented. Dashboard, Reporting, and Audit remain
read-side consumers of source facts until committed decision persistence is
approved; they must not reevaluate historical transactions.

Framework SSOT result: **PASS**.

Authority cutover result: **DEFERRED BY DESIGN**. This is not a failed gate because
Part 2B forbids transaction-result and schema changes. Domain authority requires
persistent snapshots, execution receipts, and separate certified cutover.

## 10. Performance Review

| Risk | Control | Evidence |
| --- | --- | --- |
| N+1 on repeated product lines | Request-scoped `PolicyFactCache` | 20 repeated lines remain within the 12-query test ceiling |
| Repeated setting queries | One merged read-only snapshot | One settings read per evaluation scope |
| Hidden setting writes | `ReadOnlyPolicyEngine` | Setting count unchanged in feature and live validation |
| Duplicate product/stock/cost facts | Keyed memoization | Reused by adapters/evaluators |
| Long transaction | Evaluation does not open a business transaction | Architecture/source review |
| Deadlock | No mutation and no executor row-lock sequence | Architecture/source review |
| Memory leak | Request-scoped cache cleared at every evaluation | Orchestrator behavior |
| Duplicate decision | Stable request and decision hashes | 20 repeated evaluations return one decision ID |

The first implementation attempt exposed 1,128 queries because the current
settings facade seeds defaults during reads. The final read-only facade removed
that side effect and the N+1/performance test passes.

## 11. Regression Result

### 11.1 Targeted Policy Suite

| Suite | Tests | Assertions | Result |
| --- | ---: | ---: | --- |
| Unit contract/resolver/replay/shadow | 7 | Included below | PASS |
| Architecture/dependency/read-only | 5 | Included below | PASS |
| Feature/parity/concurrency/performance | 13 | Included below | PASS |
| Total | 25 | 277 | PASS |

Covered requirements:

- Policy contract and serialization.
- Adapter read-only marker and mutation scan.
- Evaluator orchestration.
- Deterministic resolver and denial precedence.
- Preview, Shadow, Commit, Replay, and Reversal stub.
- ERP v2.0 Sale parity.
- Existing FEFO, price, tax, rounding, stock-minus, and promotion behavior.
- No direct inventory or financial mutation.
- No hidden system-setting mutation.
- Stable identity under repeated evaluation.
- N+1 query guard.
- No circular dependency or gateway bypass.

### 11.2 Full ERP Regression

Command:

```powershell
C:\Users\Kelascom\.config\herd\bin\php83\php.exe artisan test
```

Result:

| Metric | Value |
| --- | ---: |
| Tests | 502 passed |
| Assertions | 4,174 |
| Failed | 0 |
| Errors | 0 |
| Duration | 248.21 seconds |

The full suite includes Sales/POS, Purchase, Receiving, Supplier Return, Customer
Return, Stock, Stock Opname, Warehouse Transfer, Pricing, Tax, Promotion,
Approval, Finance, Dashboard, Reporting, Audit, Security, concurrency,
backup/restore, and operational integrity.

### 11.3 Backward Compatibility

| Surface | Result |
| --- | --- |
| Business rules | Unchanged |
| Workflow and approval | Unchanged |
| Financial recognition and result | Unchanged |
| Inventory mutation and FEFO | Unchanged |
| Pricing, tax, and promotion result | Unchanged |
| Database schema and migration | Unchanged |
| Routes, controllers, requests, API | Unchanged |
| Dashboard, reporting, and audit | Existing behavior unchanged |

## 12. Risk Register

| ID | Risk | Level | Current control | Disposition |
| --- | --- | --- | --- | --- |
| R-001 | Decision snapshot is in memory only | High | Integrity hash and explicit non-persistence marker | Persistent design requires separate schema approval before authority cutover |
| R-002 | A module bypasses the gateway | High | Gateway-only architecture test | Retest at every future integration |
| R-003 | Existing engine calls back into orchestrator | Critical | Static dependency test and one-way adapter design | Block such change |
| R-004 | Shadow mode mutates business state | Critical | Read-only adapters and before/after state tests | PASS |
| R-005 | Promotion state changes between preview and commit | High | Preview/Shadow non-committable; existing executor remains authoritative | Commit revalidation belongs to domain cutover |
| R-006 | Stock changes after evaluation | High | Commit decision is short-lived and requires revalidation | Existing transaction lock remains authoritative |
| R-007 | Historic transaction is reevaluated using current facts | High | Legacy factory maps source snapshot; Replay never reevaluates | PASS |
| R-008 | Settings read creates rows or excessive queries | High | `ReadOnlyPolicyEngine` and request cache | PASS |
| R-009 | Dynamic pricing activates accidentally | Critical | Explicit false flags and no evaluator/rule | PASS |
| R-010 | Near-expiry discount activates accidentally | Critical | Explicit false flags; FEFO only | PASS |
| R-011 | Shadow mismatch is not persisted | Medium | Structured warning log and returned diff | Persistent evidence deferred with schema design |
| R-012 | Generic non-Sales intents lack source-specific parity factory | Medium | Shared contract is tested; current executors unchanged | Add adapters per certified domain cutover |
| R-013 | Reversal uses incomplete enterprise logic | Critical | Explicit exception stub; current reversal remains authoritative | Implement only with original committed snapshot persistence |

No open Critical or High implementation defect remains in the Part 2B scope.
Items requiring persistence or authority cutover are controlled future-phase
risks, not active production behavior.

## 13. ADR Update

### ADR-V21-003-01: Separate Enterprise Identity

**Decision:** Keep `App\Services\Foundation\PolicyEngine` unchanged as the current
settings facade. Implement the enterprise system under `App\Services\Policy`.

**Reason:** Replacing the existing binding would create circular dependencies
through Pricing, Tax, and Inventory and would increase regression risk.

**Status:** ACCEPTED AND IMPLEMENTED.

### ADR-V21-003-02: Read-Only Compatibility Facade

**Decision:** Use `ReadOnlyPolicyEngine` only inside policy adapters.

**Reason:** The existing setting service performs default seeding during `values()`.
Policy evaluation must be read-only and bounded.

**Status:** ACCEPTED AND IMPLEMENTED.

### ADR-V21-003-03: Candidate Then Resolve

**Decision:** Evaluators produce candidates; only `PolicyResolver` produces the
final decision.

**Reason:** This prevents duplicated final-decision logic and creates deterministic
precedence and explanation.

**Status:** ACCEPTED AND IMPLEMENTED.

### ADR-V21-003-04: In-Memory Snapshot

**Decision:** Implement an integrity-protected in-memory snapshot and defer
persistence.

**Reason:** Persistent decision lineage requires a schema change, while this phase
explicitly prohibits migration and database changes.

**Status:** ACCEPTED WITH CONTROLLED DEFERMENT.

### ADR-V21-003-05: Shadow Before Authority

**Decision:** Implement live Sale shadow parity before changing any transaction
authority.

**Reason:** ERP-V21-002 requires parity evidence before domain cutover and this
phase prohibits result changes.

**Status:** ACCEPTED AND IMPLEMENTED.

### ADR-V21-003-06: Reversal Stub

**Decision:** Expose a deliberate Reversal stub that throws a domain-safe
`LogicException`.

**Reason:** Enterprise reversal requires an original persistent committed decision.
ERP v2.0 reversal services remain certified and authoritative.

**Status:** ACCEPTED WITH CONTROLLED DEFERMENT.

## 14. Recommendation

1. Treat `PolicyDecisionGateway` as the only integration boundary for all future
   policy work.
2. Keep existing engines as calculators/executors and prohibit callbacks into the
   enterprise policy namespace.
3. Before any domain becomes authoritative, approve persistent decision snapshot,
   execution receipt, mismatch evidence, retention, and recovery design.
4. Add source-specific parity factories one domain at a time, beginning with the
   transaction selected for certified cutover.
5. Preserve current commit locks and revalidate stock, promotion quota, approval,
   and other volatile facts inside the owning transaction.
6. Build Dashboard, Reporting, and Audit projections from committed snapshots;
   never reevaluate historical rows.
7. Keep Dynamic Pricing and Automatic Near Expired Discount disabled until their
   own BA, pricing-floor, stacking, approval, finance, tax, and rollback reviews
   pass.
8. Re-run the architecture, shadow, concurrency, performance, and full regression
   gates at every domain adoption.

## 15. Final Decision

All Part 2B implementation and validation gates are complete.

| Final gate | Decision |
| --- | --- |
| Enterprise Policy Engine Core | IMPLEMENTED |
| Shadow Mode | PASS |
| Business Rule Compatibility | PASS |
| Architecture Stability | PASS |
| Full Regression | PASS |
| Circular Dependency | NONE |
| Inventory or Financial Mutation by Policy Engine | NONE |
| Dynamic Pricing | NOT ACTIVATED |
| Automatic Near Expired Discount | NOT ACTIVATED |
| Ready for ERP v2.1 Part 3 (Enterprise Dynamic Pricing Engine) | YES |

Enterprise Policy Engine Core = IMPLEMENTED

Shadow Mode = PASS

Business Rule Compatibility = PASS

Architecture Stability = PASS

Ready for ERP v2.1 Part 3 (Enterprise Dynamic Pricing Engine) = YES
