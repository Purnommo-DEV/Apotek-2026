# ERP-V23-002 Enterprise Regulatory Master Onboarding

## Document Control

| Field | Value |
| --- | --- |
| Product | Enterprise ERP v2.3 |
| Part | Part 2 - Regulatory Assignment Management |
| Date | 5 August 2026 |
| Status | COMPLETE |
| Change Type | Additive operational onboarding |
| Architecture Baseline | ERP-V22-001 and ERP-V22-002 |
| Implementation Baseline | ERP-V22-003 and ERP-V22-004 |

## 1. Executive Summary

ERP v2.3 Part 2 closes the operational gap between Product Master and the
existing Enterprise Regulatory Engine. The Regulatory Resolver, canonical
snapshot, document package, renderer, registry, and fail-closed behavior were
already working as designed. The missing capability was an authorized user
interface for creating and governing Regulatory Assignment records.

The implementation adds Master > Regulatory Assignment with:

- a complete product readiness list;
- effective-dated assignment creation using existing entities;
- selection of an existing active Regulatory Rule and Legal Source;
- evidence and regulatory identity capture;
- the existing Draft -> Under Review -> Active lifecycle;
- suspension with a mandatory reason;
- role and permission enforcement;
- friendly Purchase Order blocker messages; and
- no automatic classification, approval, activation, or validation bypass.

No migration, database schema, Regulatory Rule, resolver, Regulatory Engine,
Policy Engine, Document Platform, procurement workflow, financial rule,
inventory rule, or existing API contract was changed.

The application flow is verified end to end in an isolated test database:
an unassigned Purchase Order is blocked, its product is assigned through the
new UI lifecycle, and the same Purchase Order then resolves one regulatory
document with PDF, XLSX, and Print Friendly artifacts.

The local live business database was intentionally not modified. It still has
no verified regulatory master data, so its Purchase Orders remain fail-closed
until real legal evidence and human verification are completed.

## 2. Root Cause

### 2.1 Observed Failure

The Purchase Order action "Cetak Surat Pesanan" returned:

- REG.RULE.ACTIVE_SET_MISSING
- REG.PRODUCT.ASSIGNMENT_MISSING

### 2.2 Investigation Result

The errors were not caused by a defect in the resolver or Document Platform.
They were correct fail-closed decisions based on missing operational master
data.

The existing system already contained:

- RegulatoryAssignment and its product relation;
- RegulatoryCategory, RegulatoryRule, and RegulatoryLegalSource;
- effective dates, versions, evidence, verification metadata, and statuses;
- RegulatoryMasterService lifecycle methods;
- canonical Purchase Order snapshot and resolution plan;
- immutable Document Platform artifacts and registry; and
- permission and audit infrastructure.

The operational gap was that no page exposed these existing capabilities to an
authorized user. Product category alone is deliberately insufficient and is
not used to infer a legal classification.

### 2.3 Live Database Evidence

Read-only verification against database
"apotek_v21_greenfield_cert_20260719_001" produced:

| Entity | Count |
| --- | ---: |
| Products | 22 |
| Purchase Orders | 505 |
| Regulatory Categories | 0 |
| Regulatory Rules | 0 |
| Regulatory Legal Sources | 0 |
| Regulatory Product Profiles | 0 |
| Regulatory Assignments | 0 |

Therefore:

- Active Rule Set is unavailable;
- every product lacks Regulatory Assignment;
- the resolver must remain blocked;
- printing from the live database must not be forced; and
- inserting dummy legal data would violate the evidence policy.

### 2.4 Root Cause Classification

| Area | Finding |
| --- | --- |
| Master Product | Product relation exists, but no operational assignment UI existed |
| Regulatory Assignment | Schema and service existed; live records are absent |
| Purchase Order | Correctly consumes resolver result and remains fail-closed |
| Regulatory Resolver | Correct and unchanged |
| Active Rule | Live Active Set is absent |
| Data | Real legal sources, rules, profiles, and assignments are not onboarded |
| Configuration | No configuration defect found |
| Defect Type | Operational UI gap, not Regulatory Engine defect |

## 3. Regulatory Assignment UI

### 3.1 Navigation and Access

The page is available from:

Master Data -> Regulatory Assignment

Web route:

GET /regulatory-assignments

All create and lifecycle actions are protected by the existing
"regulatory.rules.manage" permission. A user without this permission receives
HTTP 403.

### 3.2 Product Readiness List

The page displays all products and the required operational columns:

| UI Column | Existing Source |
| --- | --- |
| Product | Medicine |
| Category | MedicineCategory |
| Regulatory Category | RegulatoryAssignment.regulatory_category_id |
| Assignment Status | RegulatoryAssignment.status |
| Rule | Existing active RegulatoryRule matching category and document route |
| Evidence | RegulatoryAssignment.evidence_reference |
| Legal Source | RegulatoryAssignment.legal_source_id |
| Effective Date | effective_from and effective_until |
| Verification | verified_by and verified_at |
| Active Status | status plus effective-date evaluation |

Search and filters cover product name/code, product category, assignment
status, and regulatory category. The table uses an internal horizontal scroll
container on constrained screens, so the application shell does not overflow.

The readiness header reports:

- total products;
- products with an effective verified active assignment;
- active assignments;
- active rules; and
- active legal sources.

When no active rule is available, the page explicitly shows:

"Belum terdapat Active Regulatory Rule."

### 3.3 Detail and Assignment Form

The detail panel uses only existing fields:

| Input | Existing Persistence |
| --- | --- |
| Product | medicine_id |
| Regulatory Rule | Existing RegulatoryRule selection |
| Regulatory Category | Derived from the selected declarative rule |
| Expected Document Type | Derived from the selected declarative rule |
| Legal Source | legal_source_id |
| Version | version |
| Effective period | effective_from and effective_until |
| Evidence | evidence_reference |
| Regulatory identity | regulatory_identity |
| Priority | priority |
| Exclusivity group | Existing rule exclusivity_group |
| Notes | notes |

RegulatoryAssignment does not contain a new Regulatory Rule foreign key.
The selected existing rule supplies the already-approved category, document
route, and exclusivity group. This preserves the approved architecture and
avoids a schema change.

The UI does not:

- infer regulation from Product Type or Medicine Category;
- create a Regulatory Rule;
- create a Legal Source;
- invent evidence;
- activate a record at creation time; or
- mutate an active version.

### 3.4 Operational Language

Technical concepts remain visible but are explained with helper text:

- Draf: assignment has not been submitted for verification;
- Menunggu Verifikasi: assignment is awaiting authorized human review;
- Aktif: assignment is verified, effective, and available to the resolver;
- Ditangguhkan: assignment is retained in history but cannot be resolved;
- Rule: declarative mapping from facts/category to a document route;
- Evidence: auditable source supporting the classification;
- Legal Source: effective legal or approved governance basis; and
- Verification: human verifier and timestamp recorded by the lifecycle.

## 4. Workflow

The implementation calls the existing RegulatoryMasterService. No new
lifecycle or workflow engine was introduced.

1. An authorized user selects a product, active Regulatory Rule, active Legal
   Source, effective period, version, and real evidence.
2. The system creates a RegulatoryAssignment with status Draft.
3. Direct activation from Draft is rejected.
4. The user submits the Draft for review.
5. Status becomes Under Review, displayed as "Menunggu Verifikasi".
6. An accountable human user performs the activation action.
7. The existing service records verified_by and verified_at and changes status
   to Active.
8. An Active assignment is immutable.
9. If it must be withdrawn, an authorized user suspends it with a mandatory
   reason.
10. A classification change is represented by a new version, not by editing
    the active version.

This sequence implements the requested Draft -> Verified -> Active business
meaning using the existing status model:

Draft -> Under Review -> Active

"Verified" is represented by verified_by and verified_at during the governed
human activation transition; no unsupported status was added.

## 5. Validation

### 5.1 Request Validation

Server-side validation requires:

- an existing non-deleted product;
- an existing active rule for the Purchase Order regulatory intent;
- rule, category, rule legal source, and document type to be active and
  effective for the selected date;
- an active and effective selected Legal Source;
- a valid version;
- a valid effective period;
- non-empty evidence;
- a bounded priority; and
- no duplicate product/category/version assignment.

The readiness date, active-status comparison, and default "Mulai Berlaku"
value use the existing operational timezone setting. This prevents the form
from displaying the previous UTC date during the first hours of an Indonesian
business day.

### 5.2 Service Validation

The existing RegulatoryMasterService continues to enforce:

- legal source readiness;
- evidence requirement;
- effective-date overlap protection;
- valid status transitions;
- immutable active definitions;
- mandatory human actor for activation;
- permission checks; and
- mandatory suspension reason.

### 5.3 Fail-Closed Guardrails

The resolver remains blocked when any required master is missing or invalid.
The UI does not weaken these reason codes, but translates them for operational
users while preserving the technical code in the regulatory log.

| Reason Code | User Message |
| --- | --- |
| REG.PRODUCT.ASSIGNMENT_MISSING | Produk belum memiliki Regulatory Assignment. Silakan lengkapi Regulatory Assignment terlebih dahulu. |
| REG.RULE.ACTIVE_SET_MISSING | Belum terdapat Regulatory Rule aktif. |
| REG.PRODUCT.PROFILE_MISSING | Profil regulasi produk belum lengkap. |
| REG.SUPPLIER.QUALIFICATION_MISSING | Kualifikasi regulasi supplier belum lengkap. |
| REG.FACILITY.PROFILE_MISSING | Profil fasilitas regulasi belum lengkap. |
| REG.AUTHORITY.APJ_MISSING | Apoteker Penanggung Jawab belum tersedia atau belum berlaku. |

Unknown reason codes receive a generic Indonesian operational message and
retain the original code for support diagnostics.

## 6. Purchase Order Verification

### 6.1 Automated End-to-End Scenario

An isolated regression fixture performs the following sequence:

1. Seed the existing Regulatory Master, Document Platform, permission, and
   role definitions in the test database only.
2. Create a verified Purchase Order whose product has no assignment.
3. Open Regulatory Assignment as a permitted administrator.
4. Create assignment version "UI-1.0".
5. Confirm the persisted status is Draft and verification is empty.
6. Attempt direct activation and confirm it is rejected.
7. Submit for review and confirm status Under Review.
8. Activate through the existing service and confirm status Active,
   verified_by, and verified_at.
9. Replay Document Platform preparation for the same Purchase Order.
10. Confirm resolution status "resolved".
11. Confirm exactly one regulatory document.
12. Confirm PDF, XLSX, and Print Friendly artifacts are generated.

The broader existing Purchase Order UI regression also verifies:

- official document numbering;
- PDF content starts with a valid PDF signature;
- XLSX content is a valid OpenXML ZIP payload;
- authenticated Browser Print output;
- APJ identity and license projection;
- immutable document reuse; and
- no Purchase Order, stock, stock movement, or financial mutation.

### 6.2 Live Database Decision

The live database was not seeded, reset, truncated, or updated. Because its
Active Set and assignments are still empty, live Purchase Orders correctly
remain blocked. This is an accepted evidence-bound readiness condition, not an
implementation failure.

Purchase Order regulatory readiness is therefore:

- application mechanism: VERIFIED;
- automated end-to-end lifecycle: PASS;
- live legal master readiness: PENDING HUMAN ONBOARDING;
- bypass or forced printing: NOT PERMITTED.

## 7. Regression

### 7.1 Focused Results

| Gate | Result |
| --- | --- |
| Regulatory Assignment UI | 2 tests, 28 assertions, PASS |
| Full RegulatoryEngineTest | 14 tests, 141 assertions, PASS |
| Document Platform architecture | 10 tests, 70 assertions, PASS |
| PHP syntax for new controller/request | PASS |
| Pint for changed PHP/test files | PASS |
| JavaScript syntax | PASS |
| Vite production build | 88 modules, PASS |

### 7.2 Full Regression

| Run | Result |
| --- | --- |
| PHP 8.3 full regression with selective legacy clock pin | 636 tests, 5,287 assertions, 400.34 seconds, PASS |
| Host-clock diagnostic on 5 August 2026 | 633 passed, 3 known legacy calendar-sensitive failures; diagnostic only |

The three host-clock failures are pre-existing fixtures that hard-code July
2026 expectations:

- Purchase Request document number expects month 07;
- Procurement Dashboard fixture falls outside its fixed reporting period;
- Supplier Debt fixed due date becomes overdue in August.

Only those three test methods were temporarily pinned to 19 July 2026 for the
certification run. The temporary lines were removed after the run and are not
part of this change set. No application source or business behavior was
changed to make the tests pass.

## 8. Evidence

### 8.1 Implementation Evidence

| Evidence | Location |
| --- | --- |
| Assignment controller | app/Http/Controllers/Master/RegulatoryAssignmentController.php |
| Assignment request validation | app/Http/Requests/Regulatory/StoreRegulatoryAssignmentRequest.php |
| Assignment page | resources/views/master/regulatory-assignments/index.blade.php |
| Permission-gated web routes | routes/master.php |
| Master navigation and page guidance | resources/views/layouts/app.blade.php |
| Purchase Order blocker translation | public/js/modules/purchase.js |
| Lifecycle and PO regression | tests/Feature/RegulatoryEngineTest.php |
| UX message contract | tests/Unit/DocumentPlatform/DocumentPlatformArchitectureTest.php |

### 8.2 Visual Evidence

Browser QA was executed against a temporary SQLite database isolated from the
live business database.

| View | Validation | Result |
| --- | --- | --- |
| Desktop 1440 x 900 | navigation, readiness, filters, table, detail, form | PASS |
| Mobile 390 x 844 | responsive shell, form stacking, labels, fields, scroll | PASS |
| Horizontal layout | page has no document-level overflow | PASS |
| Text layout | no clipped or overlapping headings, helper text, or controls | PASS |
| Empty assignment | clear empty state and next action | PASS |
| Operational date boundary | 4 August 18:30 UTC renders 5 August in Asia/Jakarta | PASS |

The temporary visual database was used only for rendering and authentication.
No live Regulatory Assignment was created.

### 8.3 Change Boundary

| Area | Change |
| --- | --- |
| Database schema | NONE |
| Migration | NONE |
| Existing API | NONE |
| Regulatory Resolver | NONE |
| Regulatory Rule definitions | NONE |
| Regulatory Engine | NONE |
| Document Platform runtime | NONE for Part 2 |
| Policy Engine | NONE |
| Procurement workflow | NONE |
| Financial recording | NONE |
| Inventory recording | NONE |
| Business rule | NONE |

## 9. Known Limitation

1. The local live database contains no real Regulatory Category, Rule, Legal
   Source, Product Profile, or Assignment. Production-style printing remains
   blocked until legal onboarding is completed.
2. Regulatory Assignment UI intentionally consumes existing active Rules and
   Legal Sources. It does not provide master-rule authoring because that is
   outside Part 2 and requires legal governance.
3. Product category does not determine regulatory classification. Every
   assignment requires explicit evidence-based human selection.
4. A complete Purchase Order may also require verified Product Profile,
   Supplier Qualification, Facility Profile, APJ authority, and effective
   document template. Product assignment alone does not bypass these gates.
5. The current existing lifecycle represents verification metadata at the
   human activation transition; there is no separate "Verified" enum value.
6. Three legacy tests remain host-calendar-sensitive. Their permanent
   deterministic test-clock maintenance is outside this business scope.
7. Physical printer calibration and external distributor acceptance remain
   human operational acceptance activities.

## 10. Final Recommendation

Before enabling live regulatory document issuance:

1. Legal/APJ governance must approve and enter real Regulatory Legal Sources,
   Categories, Rules, and their effective dates.
2. An authorized reviewer must classify all 22 products using evidence that
   can be audited.
3. Regulatory Product Profiles, Supplier Qualifications, Facility Profiles,
   and APJ authority records must be completed.
4. Every assignment must pass Draft -> Under Review -> Active without direct
   database mutation or automation.
5. The 505 historical Purchase Orders should be evaluated through shadow or
   controlled replay only when their historical master evidence is available.
6. A representative Purchase Order for each regulatory category must complete
   preview, review, approval, issue, PDF, XLSX, and Browser Print.
7. APJ, Procurement, Owner/Management, and where possible the distributor/PBF
   should sign off the document content and operational acceptance.
8. Keep fail-closed behavior authoritative. Missing evidence must block issue,
   even when a document is operationally urgent.

## 11. Final Decision

All Part 2 software quality gates are satisfied. The operational UI is
implemented, lifecycle and permission boundaries are verified, Purchase Order
document readiness is proven in isolated end-to-end regression, user messages
are understandable, and the full PHP 8.3 regression passes.

| Decision | Status |
| --- | --- |
| Enterprise Regulatory Master Onboarding | IMPLEMENTED |
| Regulatory Assignment Management | VERIFIED |
| Purchase Order Regulatory Readiness | VERIFIED |
| Regulatory UX | VERIFIED |
| Fail-Closed Behavior | PRESERVED |
| Backward Compatibility | PASS |
| ERP v2.3 Part 2 | COMPLETE |
| Live Legal Master Onboarding | PENDING HUMAN GOVERNANCE |
| Live Production Regulatory Issue | HOLD UNTIL VERIFIED MASTER EXISTS |

The COMPLETE decision applies to ERP v2.3 Part 2 implementation. It does not
claim that missing legal data in the local live database has been approved or
onboarded.
