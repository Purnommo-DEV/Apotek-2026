# ERP-SEC-001 Security Register

## Register Control

| Item | Value |
| --- | --- |
| Register | ERP-SEC-001 |
| Date | 2026-07-14 |
| Audit Type | Certification remediation and exploratory application security review |
| Scope | Web, API, policy, service, model/query, print/export, attachment, audit |
| Critical Open | 0 |
| High Open | 0 |
| Final Status | CLOSED / PASS |

## Finding Register

| ID | Severity | Category | Affected Surface | Root Cause | Remediation | Verification | Status |
| --- | --- | --- | --- | --- | --- | --- | --- |
| SEC-ERP-001 | High | Broken Access Control | Branch-owned resources | Inconsistent branch query enforcement | Shared direct/through/optional branch scopes | Branchless/super-admin and child scope negative tests | CLOSED |
| SEC-ERP-002 | High | IDOR / Horizontal Escalation | Patient, Sale, Stock API | Direct ID and filter were not uniformly ownership-gated | API scoped query, unscoped lookup plus Gate, filter guard | API foreign list/detail/filter test | CLOSED |
| SEC-ERP-003 | High | Cross-branch Mutation | Sale, stock, financial side effects | Controller policy could be bypassed by direct service call | Mandatory actor and service/engine ownership check | Direct service mutation negative test; side-effect counts unchanged | CLOSED |
| SEC-ERP-004 | High | Missing Authorization | REST API v1 | Token authentication did not compose ability and user permission | RequireApiAbility maps ability to permission and denies before serialization | Ability/permission/PII test | CLOSED |
| SEC-ERP-005 | High | Authentication Lifecycle | API token | Wildcard and non-expiring legacy tokens accepted | Finite expiry, no wildcard, revoked/expired validation | Invalid token matrix test | CLOSED |
| SEC-ERP-006 | High | Authentication Bypass | API login/logout | Force-password and audit lifecycle differed from web | Force-password block, finite issuance, revoke, Login History and Audit Trail | API lifecycle test | CLOSED |
| SEC-ERP-007 | High | Derived Ownership | Child, ledger, audit, clinical records | Resource had no direct branch_id | Parent-derived global scopes with default-deny | Audit/medical/loyalty and clinical professional tests | CLOSED |
| SEC-ERP-008 | High | Vertical Escalation | User, role, permission, global master services | Direct service mutation lacked actor boundary | Permission guard, protected system role, branch target checks | User/role and global master service negative tests | CLOSED |
| SEC-ERP-009 | High | Approval Bypass | ApprovalEngine and approvables | Branch context could be absent or foreign | Actor required, payload branch validation, approvable accessibility | Approval policy and child query test | CLOSED |
| SEC-ERP-010 | High | Sensitive Data Exposure | Medical, receipt, supplier/customer return files | Sensitive files stored on public disk | Local private disk plus relocation command | Private attachment relocation test | CLOSED |
| SEC-ERP-011 | High | Attachment IDOR | Download, preview, delete routes | Nested IDs did not always prove parent-child ownership | Explicit parent/child match, Gate, 403, private stream | Cross-branch attachment test | CLOSED |
| SEC-ERP-012 | High | Parameter Manipulation | branch_id, foreign keys, filters | Request-controlled ownership key trusted too early | Branch input middleware and service relation ownership validation | API filter and direct service tests plus affected regression | CLOSED |
| SEC-ERP-013 | Medium | File Upload Abuse | Template, signature, clinical and procurement uploads | Some validation existed only in FormRequest | Service-level type, size, count, and relationship validation | Affected upload regression | CLOSED |
| SEC-ERP-014 | Medium | Rate Limit / Default Allow | API login/recovery and inactive membership | Broad throttle and inactive pivot handling | Dedicated throttle and active-pivot-only accessible branch set | Authentication and full regression | CLOSED |

## Security Control Inventory

### Authentication

- AuthenticateApiToken rejects missing, expired, revoked, non-expiring, and wildcard
  tokens.
- API login rejects inactive users and users required to change password.
- API logout revokes the active token.
- API login/logout and failures use Login History and Audit Trail existing.
- API login is limited to 10 attempts/minute; password recovery endpoints use stricter
  endpoint limits under the existing application throttle.

### Authorization

- RequireApiAbility composes token ability with current user permission.
- EnsureAccessibleBranchInput rejects inaccessible branch parameters before
  controller execution.
- Policies enforce permission and ownership for concrete resources.
- Services enforce actor, permission, branch, and parent ownership before mutation.
- ApprovalEngine requires actor and valid branch context for non-global actors.
- Branchless users receive no branch-owned rows by default.

### Query And Ownership

- BelongsToAccessibleBranch handles direct branch_id ownership.
- BelongsToAccessibleBranchThrough handles mandatory parent ownership.
- BelongsToAccessibleBranchThroughOptional handles optional parent ownership with
  default-deny when ownership cannot be proven.
- Patient, Doctor, Pharmacist, Warehouse Transfer, Audit, Medical Record, Loyalty,
  history, ledger, and child resources use explicit derived ownership rules.
- Active branch memberships only are considered accessible.

### PII And Files

- Patient PII is gated before API serialization.
- Medical record and clinical derived data inherit patient/branch ownership.
- Medical record, purchase receipt, supplier return, and customer return inspection
  attachments use private local storage.
- Nested attachment operations validate both parent ownership and child membership.
- Legacy public files can be relocated by the idempotent security command.

## Exploratory Review Register

| Category | Review Result | Notes |
| --- | --- | --- |
| Broken Access Control | PASS | Layered route/policy/service/query controls |
| Horizontal Privilege Escalation | PASS | Cross-branch ID, list, filter, parent-child, and service cases denied |
| Vertical Privilege Escalation | PASS | Role/user/global master service cases denied |
| IDOR | PASS | API, direct URL, attachment, print/export ownership reviewed |
| Mass Assignment | PASS | Request/service validation and ownership keys guarded |
| Missing Authorization | PASS | API ability plus permission and service guards added |
| Sensitive Data Exposure | PASS | PII gate and private storage |
| Replay/Double Submit | No new High finding | Existing transaction/lifecycle guards retained |
| Business Logic Abuse | No security change required | Business rules retained; authorization executes first |
| CSRF | PASS by existing framework control | Web mutation routes remain in Laravel web middleware |
| XSS | No new High finding | Blade escaping and existing controlled rendering retained |
| SQL Injection | No new High finding | Query Builder/Eloquent and validated filters retained |
| Path Traversal | PASS | Server-owned stored paths and indexed attachment selection |
| File Upload Abuse | PASS | Service-level file type, size, and count validation |
| Header Manipulation | No new High finding | Token and branch decisions are not trusted from arbitrary ownership headers |
| Rate Limit / Enumeration | PASS for patched auth surface | Login/recovery throttled; auth failures do not expose token secrets |

This register is an application-level review. Independent infrastructure penetration,
WAF, TLS, secret rotation, backup custody, and production host configuration remain
part of environment certification.

## Audit Evidence

- Dedicated ERP-SEC-001: 13 tests / 97 assertions / PASS.
- Full application suite: 408 tests / 3116 assertions / 0 failure.
- Composer audit: 0 advisory.
- npm audit at High threshold: 0 vulnerability.
- API auth audit records are tested not to contain plain token or token hash.
- Private attachment relocation and three cross-branch attachment paths are covered
  by executable negative tests.

## Closure

All registered application findings are CLOSED. Open Critical: 0. Open High: 0.
ERP-CERT-001 V2 has accepted this register as remediation evidence: security focused
81 tests / 480 assertions PASS, full regression 408 / 3116 PASS, and Enterprise ERP
v2.0.0 Production Baseline Approved with Accepted Deviation.
