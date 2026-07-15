# ERP-SEC-001 Architecture Decision

## ADR-SEC-001 - Layered Zero Trust Authorization

| Item | Value |
| --- | --- |
| Status | Accepted |
| Date | 2026-07-14 |
| Context | ERP-CERT-001 CERT-SEC-001 and CERT-SEC-002 |
| Decision Owner | Security Engineering / Solution Architecture |

## Context

Branch ownership had been enforced unevenly across controllers, policies, queries,
and services. This created a systemic risk: an entry point that skipped one layer
could read or mutate another branch. API token validation also authenticated a token
without consistently proving current user permission, scoped ability, lifecycle, and
resource ownership.

The remediation must not alter business rules, workflow, financial recording,
inventory semantics, procurement semantics, database structure, migration, or API
contract.

## Decision

Use layered authorization with default-deny ownership:

1. Authentication proves the current active principal.
2. Token lifecycle proves finite, unrevoked, non-wildcard credentials.
3. Route middleware proves required API ability and user permission.
4. Branch input middleware rejects inaccessible ownership parameters.
5. Controller/Gate proves authorization on a concrete resource.
6. Policy proves permission and branch/resource ownership.
7. Service proves actor permission and ownership before transaction or side effect.
8. Model/query scope excludes inaccessible rows, including child and derived data.
9. Export, print, dashboard, and API reuse the same scoped query behavior.
10. Sensitive files remain outside the public web root and are streamed only after
    parent/resource authorization.

No individual layer is treated as the sole control.

## Ownership Patterns

### Direct Ownership

Models with branch_id use BelongsToAccessibleBranch. Authenticated non-global users
see only active accessible branch IDs. A branchless user receives an empty result.

### Parent Ownership

Child resources without branch_id use BelongsToAccessibleBranchThrough and inherit
the branch of their mandatory parent transaction.

### Optional Parent Ownership

Resources with optional ownership use BelongsToAccessibleBranchThroughOptional. When
ownership cannot be proven for a branch-restricted actor, access is denied.

### Derived Ownership

- Patient: accessible branch activity and existing creator/audit relationship.
- Doctor: branch schedule.
- Pharmacist: linked User active branch membership.
- Warehouse Transfer: accessible source and destination boundary.
- Audit, ledger, history, attachment, and line item: parent/auditable ownership.

### Global Reference

Medicine catalog support data, Supplier, Document Template, Document Signature,
System Setting, and other intentionally global resources remain global where the
existing architecture defines them as shared. Access is controlled by existing
permission and service actor checks. They are not assigned an artificial branch.

## API Authentication Decision

- Access tokens have finite expiry.
- Wildcard abilities and tokens without expiry are invalid.
- Each protected endpoint declares a minimal ability.
- Ability alone is insufficient; current user permission must also pass.
- Force password change applies to API login.
- Logout revokes the current token.
- Login, login failure, and logout use Login History and Audit Trail existing.
- No refresh token is introduced because the existing API contract has no refresh
  lifecycle. Re-login after expiry is the explicit compatible behavior.

## Sensitive File Decision

Sensitive clinical and transaction attachments use the local private filesystem.
Controllers identify the concrete parent and child without leaking its content,
authorize access, verify stored-path membership, then stream the file.

Legacy files are moved by an idempotent console command limited to four known
prefixes. This avoids database or migration changes and supports dry-run deployment.

## Approval And Direct Service Decision

ApprovalEngine and mutation services require an actor for security-relevant
operations. They repeat permission and branch checks before database transactions,
inventory mutation, financial recording, file write, or audit side effects. This
closes bypasses from console code, tests, jobs, or future controllers that invoke a
service directly.

## Reused Components

- Laravel authentication, middleware, Gate, policy, validation, Eloquent scopes,
  filesystem, and rate limiter.
- Existing User roles, permissions, branch pivot, ApiToken, LoginHistory, and
  AuditLog.
- Existing InventoryEngine, FinancialRecordingService, ApprovalEngine,
  ImportExportService, ReportService, ReceiptService, and Document Registry.

## Components Not Created

| Component Not Created | Reason |
| --- | --- |
| SecurityEngine | Laravel security primitives and existing services already provide the required boundaries |
| AuthorizationEngine | Gate, policies, middleware, and service guards are clearer and testable |
| BranchEngine | User accessible-branch API and model scopes are sufficient |
| ApiEngine | Existing controllers, ApiToken, and middleware remain the contract |
| AttachmentEngine | Existing filesystem and authorized controllers are sufficient |
| New business/workflow engine | Prohibited and unnecessary for security remediation |

The three model concerns are narrow reusable guardrails, not engines and not business
rule owners.

## Consequences

Positive:

- Cross-branch access is denied consistently at query and operation boundaries.
- Direct service calls cannot rely on controller authorization.
- PII and attachments have explicit ownership and private storage.
- API token lifecycle is deterministic and auditable.
- Branchless and inactive-membership behavior is default-deny.

Operational:

- Legacy API clients must discard wildcard/non-expiring tokens and log in again.
- Private attachment relocation must be run per environment.
- Existing tests or internal callers must provide an authorized actor.
- Queries now apply authenticated ownership scopes; system processes must use an
  explicit authorized context according to existing policy.

## Alternatives Rejected

- Controller-only authorization: does not protect service calls or child queries.
- Policy-only authorization: does not automatically constrain list/export/report
  queries.
- UI-filter-only branch control: client-controlled and not a security boundary.
- Database row-level security migration: outside scope and disruptive to the stable
  database architecture.
- New token/refresh protocol: would change the existing API contract.
- Public file URLs with obscured names: obscurity is not authorization.

## Verification

The decision is covered by 13 dedicated security tests with 97 assertions, full
regression of 408 tests with 3116 assertions, dependency audits, lint, formatting,
build, and private attachment command verification.
