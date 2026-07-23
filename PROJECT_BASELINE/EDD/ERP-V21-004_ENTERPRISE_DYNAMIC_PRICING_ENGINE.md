# ERP-V21-004 Enterprise Dynamic Pricing Engine

## Document Control

| Attribute | Value |
| --- | --- |
| Document ID | ERP-V21-004 |
| Product | Enterprise ERP v2.1 |
| Part | Part 3 - Enterprise Dynamic Pricing Engine |
| Document type | Enterprise Design Document / Implementation Record / ADR |
| Version | Final Enterprise Edition |
| Date | 17 July 2026 |
| Status | IMPLEMENTED |
| Architecture parent | ERP-V21-001 Enterprise Policy Architecture |
| Design parent | ERP-V21-002 Enterprise Policy Engine Implementation Design Review |
| Core parent | ERP-V21-003 Enterprise Policy Engine Core Implementation |
| Pricing baseline | EDD-001 Master Product and Pricing Engine |
| Audit baseline | ERP-POLICY-001 Enterprise Policy Engine and Batch Lifecycle Forensic Audit |
| Database migration | NONE |
| Route and API change | NONE |
| Controller change | NONE |
| Workflow change | NONE |

## 1. Executive Summary

ERP-V21-004 records the additive implementation of Enterprise Dynamic Pricing
for new Sales/POS transactions. The implementation makes the Enterprise Policy
Engine the decision maker while retaining the current ERP v2.0 components in
their certified roles:

- `PricingEngine` remains the source price and customer-price calculator.
- `CostReferenceEngine` remains the cost-reference owner.
- `TaxEngine` remains the tax calculator.
- `PromotionService` remains the promotion eligibility, calculation, and quota
  executor.
- `ApprovalEngine` remains the approval matrix and request owner.
- `InventoryEngine` remains the FEFO, stock identity, and stock-movement owner.
- `FinancialRecordingService` remains the financial-posting owner.
- `SaleService` remains the transaction executor.

The new subsystem under `App\Services\Policy\Pricing` provides immutable pricing
contracts, modular strategies, configuration, priority resolution, margin
guardrails, comparison, versioning, and audit-backed snapshots. It does not add
a second transaction engine and does not move inventory or financial posting
into the policy layer.

Dynamic Pricing is enabled and effective for new transactions only. A
configuration can run in `shadow` or `authority` mode. Defaults preserve ERP
v2.0 results because business-value collections such as near-expiry tiers,
batch-price rules, and approval thresholds start empty. No discount percentage,
near-expiry day tier, batch price, margin floor, or approval threshold is
hardcoded in the pricing implementation.

Validation result:

| Gate | Result |
| --- | --- |
| Dynamic Pricing unit and feature tests | 18 passed, 109 assertions |
| Full ERP regression | 520 passed, 4,284 assertions |
| Vite production build | PASS |
| Live local-database transaction | PASS |
| Live shadow comparison | PASS, zero differences |
| Live snapshot replay | PASS, no reevaluation |
| Financial reconciliation | PASS |
| Inventory reconciliation | PASS |
| Migration, route, controller, and API change | NONE |

## 2. Architecture

### 2.1 Ownership Model

```mermaid
flowchart LR
    Input["Sale intent"] --> Factory["PolicyEvaluationRequestFactory"]
    Factory --> Gateway["PolicyDecisionGateway"]
    Gateway --> Policy["Enterprise Policy Engine"]
    Policy --> Batch["FEFO Batch Decision"]
    Batch --> Pricing["PricingEvaluator"]
    Pricing --> Dynamic["EnterpriseDynamicPricingService"]
    Dynamic --> Existing["PricingEngine / CostReferenceEngine / TaxEngine"]
    Dynamic --> Strategies["Modular Pricing Strategies"]
    Strategies --> Resolver["DynamicPricingResolver"]
    Resolver --> Decision["Immutable Pricing Decision"]
    Decision --> Sale["SaleService executor"]
    Sale --> Inventory["InventoryEngine"]
    Sale --> Promotion["PromotionService"]
    Sale --> Finance["FinancialRecordingService"]
    Sale --> Snapshot["PricingSnapshot in AuditLog"]
```

The dependency direction is one way. Existing ERP engines do not call the
Enterprise Policy Engine. The policy layer reads facts and calculates a
decision; `SaleService` revalidates and executes it inside the existing
idempotent transaction.

### 2.2 Implemented Components

| Component | Responsibility |
| --- | --- |
| `PricingContext` | Immutable product, allocation, batch, customer, membership, cost, time, and approval facts |
| `PricingCandidate` | One semantic price effect with strategy, operation, priority, group, reason, and metadata |
| `PricingDecision` | One resolved allocation-level result, guardrail outcome, comparison, and explanation |
| `PricingSnapshot` | Integrity-protected persisted decision with no-reevaluation replay |
| `PricingVersion` | Version, effective period, mode, enabled state, and configuration hash |
| `PricingStrategy` | Common modular strategy contract |
| `PricingConfiguration` | Read-only setting parser and effective configuration |
| `PricingPriority` | Deterministic configurable strategy ordering |
| `PricingCalculator` | Candidate composition, money, margin, guardrail, and tax calculation |
| `DynamicPricingResolver` | Compatibility-versus-dynamic resolution and shadow/authority selection |
| `PricingComparison` | Money-aware reference and candidate comparison |
| `EnterpriseDynamicPricingService` | Builds allocation contexts and coordinates strategies and resolver |
| `PricingSnapshotStore` | Persists and reads snapshots through existing `AuditLog` |

### 2.3 Existing Files Integrated

- `PricingEvaluator` now delegates price decisions to the Dynamic Pricing
  subsystem and exposes aggregate status to `PolicyDecision`.
- `ApprovalEvaluator` maps pricing approval to the existing
  `sales/large-discount` matrix.
- `PolicyEvaluationRequestFactory` builds new Sale-intent facts and reuses
  existing unit conversion and membership data.
- `PolicyResolver` records active Dynamic Pricing mode in its explanation.
- `SaleService` evaluates, revalidates, executes, reconciles, and snapshots the
  decision.
- `SystemSettingService` publishes the configuration definitions without a
  schema change.

No route, controller, request contract, public API, migration, inventory
posting, financial posting, or return workflow was changed.

## 3. Pricing Pipeline

The implemented pipeline is:

1. `PricingEngine` resolves the ERP v2.0 product/customer reference price.
2. `CostReferenceEngine` resolves purchase, opening, manual, or no-cost
   reference using its existing priority.
3. `BatchEvaluator` resolves the current FEFO allocation or preserves an
   explicit historical source.
4. `EnterpriseDynamicPricingService` creates one `PricingContext` for each
   allocation.
5. Modular strategies emit semantic `PricingCandidate` values.
6. `PricingPriority` orders candidates using `dynamic_pricing_priority`.
7. `PricingCalculator` applies replacement, percentage, nominal, line-discount,
   and deferred effects.
8. Margin, minimum price, maximum discount, and approval thresholds are checked.
9. `TaxEngine` calculates the existing tax snapshot.
10. `DynamicPricingResolver` selects the compatibility result in shadow mode or
    the dynamic result in authority mode.
11. `PolicyResolver` emits one immutable `PolicyDecision`.
12. `SaleService` locks stock, revalidates allocation and monetary values,
    executes existing inventory/promotion/finance services, and persists the
    snapshot.

The executor rejects a stale allocation, tax difference, promotion difference,
or financial-basis difference. The database transaction rolls back all effects
when any comparison fails.

## 4. Pricing Strategy

| Strategy | Implementation | Fact source | Default behavior |
| --- | --- | --- | --- |
| Standard Price | `StandardPriceStrategy` | `PricingEngine`, requested v2 price, source snapshot, batch rule | Active compatibility basis |
| Near Expired Price | `NearExpiredPriceStrategy` | Batch expiry and configured tiers | No effect until tiers are configured |
| Promotion Price | `PromotionPriceStrategy` | Existing promotion ID | Deferred to `PromotionService` |
| Member Price | `MemberPriceStrategy` | Existing active `PatientMembership` and `MembershipLevel` | Disabled until configured |
| Manual Discount | `ManualDiscountStrategy` | Existing Sale item input and discount policy | Preserves v2 line-discount semantics |
| Supplier Agreement | `SupplierAgreementPriceStrategy` | Explicit internal agreement context | Disabled until configured |
| Campaign | `CampaignPriceStrategy` | Explicit internal campaign context | Disabled until configured |
| Clearance | `ClearancePriceStrategy` | Explicit internal clearance context | Disabled until configured |
| Bundle | `BundlePriceStrategy` | Explicit internal bundle context | Disabled until configured |
| Future Extension Hook | `FutureExtensionPricingStrategy` | Future approved source | Deliberate no-op |

Supplier Agreement, Campaign, Clearance, and Bundle use one common configured
context contract but remain separate strategy classes. They do not infer a
business agreement from purchase history and cannot bypass eligibility,
approval, margin, tax, or audit controls.

There is no first-class monetary Voucher model, service, route, or API in the
current ERP v2.0 implementation. Voucher wording exists only in simulation
notes and loyalty descriptions. ERP-V21-004 therefore validates voucher as a
non-authoritative future-extension/no-op case instead of inventing a voucher
workflow or discount rule. A future voucher implementation must enter through
the strategy contract and an approved business definition.

## 5. Priority Matrix

The default configurable order is:

| Order | Strategy |
| ---: | --- |
| 1 | Standard |
| 2 | Supplier Agreement |
| 3 | Campaign |
| 4 | Clearance |
| 5 | Bundle |
| 6 | Near Expired |
| 7 | Member |
| 8 | Manual Discount |
| 9 | Promotion |
| 10 | Future Extension |

The order is stored in `dynamic_pricing_priority` as JSON. Strategy identities
are code contracts; their business values remain configuration. Standard price
always establishes the starting basis, after which configurable modifiers are
resolved deterministically.

Candidate semantics:

- `replace_price`
- `percent_discount`
- `nominal_discount`
- `line_discount_percent`
- `deferred`

An optional exclusive group prevents two non-stackable candidates from winning
the same group. Rejected candidates remain in the decision explanation.
Changing priority configuration changes the configuration hash and decision ID.
The regression suite proves both campaign-before-near-expiry and
near-expiry-before-campaign outcomes.

## 6. Near Expired Policy

Near-expiry tiers are read only from
`dynamic_pricing_near_expiry_tiers`. The accepted configuration shape is a JSON
list containing:

- `max_days`
- `discount_percent`
- optional `label`

The resolver sorts valid tiers by `max_days` and selects the smallest tier that
contains the remaining shelf life. Values are validated into safe numeric
bounds. An empty list means no automatic discount.

The implementation does not contain fixed 90/60/30/15/7-day tiers or fixed
percentages. Those values must be approved and entered as policy configuration.
Expired stock remains excluded by the existing sellable-stock and FEFO rules;
the pricing strategy cannot make an expired batch sellable.

Validated cases:

- Near-expired batch receives its configured effect.
- Far-expiry batch retains the reference price.
- Expired batch is excluded.
- Shadow mode calculates but does not authorize the effect.
- Disabled or not-yet-effective policy retains ERP v2.0 price.

## 7. Batch Pricing

Batch-price rules are read from `dynamic_pricing_batch_rules`. A rule can target:

- `medicine_id`
- `medicine_stock_id`
- `stock_identity`
- `batch_number`
- optional `effective_from`
- optional `effective_to`
- `fixed_price`, `discount_percent`, or `discount_amount`

The most specific effective match wins. A rule targeting one
`medicine_stock_id` or `stock_identity` does not alter another batch of the same
product.

One Sale request may produce multiple `SaleItem` rows. Each row receives the
price decided for its exact FEFO allocation. During commit, `SaleService`
matches line ID, stock ID, batch number, and base quantity under lock. A changed
allocation is stale and causes rollback.

Live validation created:

| Field | Value |
| --- | --- |
| Sale | `SL-V21-DP-LIVE-20260717-001`, ID 2540 |
| Product | `PRD-SIM004-FEFO` |
| Near batch | `SIM004-FEFO-REMAIN-D030`, stock 2106, price 9,700 |
| Far batch | `SIM004-FEFO-D180`, stock 2104, price 10,000 |
| Base quantity | 1 + 1 |
| Subtotal | 19,700 |
| Tax | 2,167 |
| Grand total | 21,900 |
| Stock movements | 2 rows, total quantity change -2 |
| Financial records | 1 row, grand total 21,900 |

The temporary live-validation tier was restored after commit. The historical
Sale and its snapshot retained the committed values.

## 8. Margin Protection

Margin protection is evaluated after dynamic unit-price composition and manual
line discount, using the current `CostReferenceEngine` value.

| Setting | Purpose | Compatibility default |
| --- | --- | ---: |
| `dynamic_pricing_min_margin_percent` | Minimum allowed gross margin | 0 |
| `dynamic_pricing_minimum_unit_price` | Absolute net unit-price floor | 0 |
| `dynamic_pricing_max_discount_percent` | Maximum effective discount from reference | 100 |
| `dynamic_pricing_guardrail_action` | `approval` or `deny` | `approval` |
| `dynamic_pricing_approval_thresholds` | Discount-level approval matrix | empty |

The decision exposes:

- Cost source and value.
- Net unit price.
- Effective discount percentage.
- Margin percentage.
- Margin floor status.
- Discount cap status.
- Minimum price status.
- Applied and rejected modifiers.
- Stable reason codes.

A violation returns `RequiresApproval` or `Denied` according to configuration.
An approved context can release approval-gated violations but cannot convert a
configured denial into an allowed decision.

## 9. Approval

ERP-V21-004 reuses the existing `ApprovalEngine` and
`sales/large-discount` action. It creates no approval engine, table, route,
controller, or workflow.

Threshold entries can contain:

- `min_discount_percent`
- optional `level`
- optional `module`
- optional `action`
- optional `action_mode`

When a threshold or guardrail requires approval:

1. `PricingEvaluator` returns `APPROVAL.PRICING_REQUIRED`.
2. `ApprovalEvaluator` resolves the existing matrix.
3. `SaleService::requestApprovalIfNeeded` creates the existing
   `ApprovalRequest`.
4. The current Sales approval route processes the request.
5. The approved payload is reevaluated with `approval_context=true`.
6. The executor commits the same decided price and snapshot.

Regression proves pending approval, supervisor metadata, approved execution,
and snapshot persistence. Prescription and stock-minus approval retain their
existing priority and validation messages.

## 10. Pricing Snapshot

Every new Sale committed through `SaleService` records
`pricing.decision.committed` in the existing `audit_logs` table. The
`PricingSnapshot` contains:

- Full pricing decision and line breakdown.
- Policy decision ID and policy snapshot hash.
- Sale ID and number.
- Capture time.
- Integrity hash.

No migration was required. Numeric normalization keeps the hash stable across
JSON persistence while still detecting payload tampering.

Historical consistency has two layers:

1. `SaleItem` remains the authoritative execution snapshot used by current
   invoice, receipt, finance, void, customer return, refund, exchange, report,
   and audit flows.
2. `PricingSnapshot` stores the explainable policy breakdown and version
   evidence.

`PricingSnapshotStore::replay` returns the persisted decision with
`reevaluated=false`. Changing near-expiry tiers after a Sale does not change
the Sale items, return basis, financial basis, shadow result, or replay.

## 11. Shadow Validation

Mode `shadow` calculates the Dynamic Pricing candidate but returns the ERP v2.0
compatibility value as the effective line. Each line exposes:

- Reference result.
- Shadow decision.
- Applied and rejected shadow modifiers.
- Money-aware comparison.
- Difference count.

No stock, promotion usage, finance, approval request, Sale, or audit snapshot is
created by a shadow evaluation.

Automated shadow validation covers a near-expiry difference without mutation.
Live historical shadow validation for Sale 2540 produced:

| Evidence | Result |
| --- | --- |
| Policy decision | `PD-2B110B7DD2D4AA0FF52F17CF` |
| Snapshot hash | `1150a146f7f75354ec6443cb9a79d0302ef340ab50fed0be182b75b534928c90` |
| Difference count | 0 |
| Replay reevaluated | false |
| Tier restored | true |
| Idempotent rerun mutation | 0 Sale, 0 movement, 0 finance, 0 audit |

## 12. Regression

### 12.1 Dynamic Pricing Test Matrix

| Case | Result |
| --- | --- |
| Standard price compatibility | PASS |
| Near-expiry configured tier | PASS |
| Explicit batch rule isolation | PASS |
| Expired batch exclusion | PASS |
| Mixed-batch pricing | PASS |
| Shadow non-authority | PASS |
| Enable and effective-date boundary | PASS |
| Existing membership level | PASS |
| Manual discount | PASS |
| Promotion and discount stacking | PASS |
| Configurable conflict priority | PASS |
| Margin approval | PASS |
| Guardrail denial and rollback | PASS |
| Existing approval execution | PASS |
| Snapshot integrity and tamper detection | PASS |
| Historical replay without recalculation | PASS |
| Historical return/refund basis | PASS through existing `SaleItem` and Return tests |
| Retry and repeated evaluation | PASS |
| Voucher future hook/no-op | PASS; no unsupported business rule introduced |

### 12.2 Payment and Operational Coverage

The full regression includes Cash, Mixed Payment, QRIS, transfer, credit/tempo,
partial and full settlement, receivable, return, refund/reversal, exchange,
Credit Note, Supplier Invoice, Supplier Payment, dashboard, analytics, report,
export, print, audit, stock, and finance tests. ERP-V21-004 changes no payment or
posting implementation.

### 12.3 Final Test Evidence

| Command | Result |
| --- | --- |
| Dynamic unit and feature suite | 18 passed, 109 assertions |
| Full `php artisan test` | 520 passed, 4,284 assertions |
| `npm.cmd run build` | PASS, 88 modules transformed |
| `git diff --check` | PASS |
| PHP lint | PASS |
| Live validation harness | PASS |

No financial, inventory, dashboard, reporting, audit, workflow, tax, promotion,
or return mismatch was detected.

## 13. Performance

Performance controls:

- `PolicyFactCache` keeps settings, product, price, cost, and stock facts
  request-scoped.
- `ReadOnlyPolicyEngine` reads one merged settings snapshot without seeding
  during policy-only evaluation.
- Batch allocations are loaded once and keyed by line ID.
- Strategies operate in memory on immutable allocation contexts.
- Priority sorting is bounded by the strategy list.
- No strategy recursively invokes the gateway, resolver, or another strategy.
- Sale execution uses existing stock locks, transaction retry, and idempotency.
- Pricing queues make executor lookup deterministic.
- Snapshot persistence is one audit row per committed Sale.

The existing 20-line repeated-product query guard remains below its certified
limit. Twenty repeated Dynamic Pricing evaluations produce one decision ID and
one identical pricing payload with zero mutation. The full suite found no
deadlock, duplicate submit, pricing loop, or memory failure.

Vite emits the existing advisory that the main JavaScript chunk exceeds 500 kB.
ERP-V21-004 adds no frontend JavaScript and does not change that baseline risk.

## 14. ADR

### ADR-ERP-V21-004-01: Policy Decides, Existing Services Execute

**Decision:** Enterprise Policy resolves the price; existing Sales, Inventory,
Promotion, Tax, Approval, and Finance services execute and verify it.

**Reason:** Preserves ERP v2.0 ownership, workflows, posting, and rollback.

### ADR-ERP-V21-004-02: No New Pricing Engine Class

**Decision:** Add contracts, strategies, calculator, and resolver under the
existing policy subsystem. Do not create `DynamicPricingEngine`,
`PromotionEngine`, or another transaction engine.

**Reason:** `PricingEngine` remains the reference calculator and the Enterprise
Policy Engine is already the approved decision framework.

### ADR-ERP-V21-004-03: Configuration Without Migration

**Decision:** Register Dynamic Pricing values through existing
`SystemSettingService` definitions.

**Reason:** The existing key/value model supports version, dates, JSON rules,
guardrails, and feature activation without schema change.

### ADR-ERP-V21-004-04: Audit-Backed Snapshot

**Decision:** Persist the explainable snapshot as an integrity-protected
`AuditLog` event and retain `SaleItem` as the monetary execution snapshot.

**Reason:** Meets historical replay and audit requirements without changing the
certified Sale schema or return contracts.

### ADR-ERP-V21-004-05: Shadow Before Authority

**Decision:** Implement both modes, certify shadow comparison, then activate
authority for new effective transactions. Historical source snapshots always
bypass current dynamic modifiers.

**Reason:** Prevents silent repricing and enables measurable parity.

### ADR-ERP-V21-004-06: Unsupported Voucher Is Not Invented

**Decision:** Keep the future extension hook as a no-op until a first-class
voucher source and business policy are approved.

**Reason:** The current application has no monetary Voucher domain. Creating
one in this phase would violate the no-route, no-API, no-workflow, and
baseline-driven constraints.

## 15. Recommendation

1. Maintain pricing versions explicitly. Change
   `dynamic_pricing_version` whenever a production pricing policy changes.
2. Approve and document near-expiry tiers, margin floors, maximum discounts,
   approval levels, and batch rules before entering non-empty production
   values.
3. Use shadow mode for every material configuration change and require zero
   unexplained financial differences before authority.
4. Monitor `pricing.decision.committed`, approval volume, denied guardrails,
   margin exceptions, and snapshot integrity.
5. Keep returns, refunds, invoices, audit, and reports on committed
   `SaleItem`/`PricingSnapshot` values. Do not add current-policy
   recalculation.
6. Implement Part 4 Enterprise Batch Lifecycle using the existing stock
   identity and the batch-price linkage established here.
7. Define Voucher or supplier-funded benefit policy in a separate approved BA
   before activating a corresponding strategy.

## 16. Final Decision

| Quality Gate | Decision |
| --- | --- |
| Dynamic Pricing implemented | PASS |
| Enterprise Policy is decision SSOT | PASS |
| Setting-driven pricing | PASS |
| Configurable near-expiry policy | PASS |
| Batch pricing | PASS |
| Margin protection | PASS |
| Pricing approval | PASS |
| Snapshot and replay | PASS |
| Shadow validation | PASS |
| ERP v2.0 compatibility | PASS |
| Financial and inventory integrity | PASS |
| Dashboard and reporting compatibility | PASS |
| Full regression and build | PASS |
| Architecture stability | PASS |

Dynamic Pricing applies only to new transactions after the feature is enabled
and the version is effective. Historical transactions continue to use their
committed Sale item and pricing snapshots.

Enterprise Dynamic Pricing Engine = IMPLEMENTED

Policy Driven Pricing = ACTIVE

Shadow Mode = PASS

Pricing Compatibility = PASS

Architecture Stability = PASS

Ready for ERP v2.1 Part 4 (Enterprise Batch Lifecycle) = YES
