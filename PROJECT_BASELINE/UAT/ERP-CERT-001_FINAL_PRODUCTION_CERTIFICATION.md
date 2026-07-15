# ERP-CERT-001 - Enterprise ERP Final Production Certification

> Historical certification record. The GO-LIVE HOLD decision in this document was
> superseded by ERP-CERT-001 V2 Final Executive Recertification on 2026-07-14.
> Current decision: GO-LIVE READY WITH ACCEPTED DEVIATION and Enterprise ERP v2.0.0
> Production Baseline Approved.

## Document Control

| Item | Value |
| --- | --- |
| Document | ERP-CERT-001 |
| Version | Historical pre-remediation execution / superseded |
| Date | 2026-07-14 |
| Scope | Final Production Certification, Go-Live Certification, Production Baseline Approval |
| Execution Mode | Validation Only, Read-Only Audit, No Bug Fix |
| Application Regression | PASS |
| Business Simulation | PASS |
| Final Certification | **FAIL** |
| Final Decision | **GO-LIVE HOLD** |

## 1. Executive Summary

ERP-CERT-001 mengaudit dokumentasi, business rule, workflow, financial, inventory,
security, performance, dashboard, reporting, export, data integrity, architecture,
dan production readiness pada baseline setelah ERP-PATCH-002.

Core behavior stabil. Full regression lulus **395 tests, 3.019 assertions, 0
failure**. Focused business chain lulus **111 tests, 1.173 assertions**. Focused
dashboard/report/export/print lulus **42 tests, 512 assertions**. Dependency audit
Composer dan npm menemukan **0 vulnerability advisory**. Audit MySQL menjalankan
**406 read-only checks** tanpa orphan, duplicate unique key, negative financial,
inventory arithmetic mismatch, atau invalid business reference.

Certification tidak hanya mengandalkan test PASS. Negative authorization probes
menemukan satu systemic High defect: branch-limited user dapat membaca dan memutasi
data cabang lain pada modul yang belum memakai branch authorization secara konsisten.
API v1 juga memberi seluruh read resource kepada active user tanpa role/permission,
termasuk PII pasien, Sale, dan Stock lintas cabang.

Probe mutasi membuktikan actor Cabang A dapat membuat Sale Cabang B. Stok Cabang B
berkurang dan financial record Cabang B terbentuk. Karena open High harus nol untuk
GO-LIVE READY, hasil final adalah **GO-LIVE HOLD**. Tidak ada bug yang diperbaiki
dalam certification scope ini.

## 2. Overall Certification Score

| Area | Weight | Score | Result |
| --- | ---: | ---: | --- |
| Business Rule | 10 | 10 | PASS |
| Workflow | 10 | 10 | PASS functional |
| Financial | 10 | 10 | PASS calculation and reconciliation |
| Inventory | 10 | 10 | PASS engine and disposition |
| Data Integrity | 10 | 10 | PASS |
| Security, Role, Permission | 15 | 4 | **FAIL** |
| Performance | 8 | 8 | PASS |
| Dashboard, Reporting, Export | 7 | 7 | PASS |
| Architecture | 5 | 2 | **FAIL: branch guard inconsistent** |
| Regression and Business Simulation | 5 | 5 | PASS |
| Documentation | 5 | 5 | PASS after certification sync |
| Production Environment | 5 | 2 | POST DEPLOYMENT VALIDATION REQUIRED |
| **Total** | **100** | **83** | **GATE FAILED** |

Score tidak menggantikan mandatory gate. Security FAIL dan satu open High defect
secara otomatis menghasilkan GO-LIVE HOLD.

## Evidence Summary

| Evidence | Result |
| --- | --- |
| Full unit/feature/integration regression | PASS: 395 tests, 3.019 assertions, 0 failure, 275,54 seconds |
| Focused business/financial/inventory | PASS: 111 tests, 1.173 assertions |
| Existing focused security suite | PASS: 48 tests, 292 assertions |
| Focused dashboard/report/export/print | PASS: 42 tests, 512 assertions |
| ERP-CERT negative authorization probes | **FAIL: cross-role and cross-branch access/mutation reproduced** |
| MySQL foreign-key checks | PASS: 297, 0 orphan |
| MySQL unique-index checks | PASS: 83, 0 duplicate |
| MySQL domain consistency checks | PASS: 26, 0 anomaly |
| Total read-only integrity checks | PASS: 406, 0 anomaly |
| Composer audit | PASS: 0 advisory |
| npm production/full audit | PASS: 0 vulnerability |
| Vite production build | PASS: 88 modules, 5,54 seconds |
| Blade compile | PASS |
| Composer validation/platform requirements | PASS, PHP 8.3.31 |
| Migration status | PASS: 67 ran, 0 pending |
| PDF 2.000 row boundary | PASS: valid 1.118.493-byte PDF, 19,49 seconds, 204 MB peak |
| PDF 2.001 row boundary | PASS operating model: explicit rejection in 33 ms, Excel guidance, no truncation |

The existing security suite is green because it covers authentication, permission
middleware, and procurement branch protection. It does not contain negative tests
for API permission boundaries or non-procurement transactional branch isolation.

## 3. Business Rule Certification

| Business Area | Certification Evidence | Status |
| --- | --- | --- |
| Supplier | Active supplier required for new PO; inactive history remains readable | PASS |
| Product | Active product required for PR, PO, and POS; historical detail retained | PASS |
| Purchase Request | Draft, submit, approval/rejection, cancellation, conversion, audit | PASS |
| Purchase Order | Linear lifecycle, active entities, receive compatibility, reconciliation | PASS |
| Goods Receiving | Only `good` condition posts stock; expired-at-receipt rejected | PASS |
| Supplier Invoice | Official receipt source, unique identity, matching, lifecycle, outstanding | PASS |
| Supplier Payment | Draft, verify, settlement, partial/full outstanding, debt reuse | PASS |
| Supplier Return | Source quantity, shipment, supplier receipt, Credit Note lifecycle | PASS |
| Credit Note | Locked Return subtotal ceiling, partial usage, ledger, expiry, cancellation | PASS |
| POS | Active product, FEFO, prescription, discount, payment, stock-minus approval | PASS |
| Dashboard | Readonly aggregation and branch validation on procurement dashboard | PASS |
| Financial Recording | Source-driven records, reversal, debt/receivable consistency | PASS |

No contradiction was found in nominal or lifecycle rules. Security ownership of the
branch is evaluated separately and fails in Section 7.

## 4. Workflow Certification

Certified functional chain:

`Supplier -> PR -> PO -> Receive -> Invoice -> Payment -> Financial -> Dashboard`

| Workflow Gate | Result |
| --- | --- |
| Supplier to PR/PO eligibility | PASS |
| PR approval to PO conversion | PASS |
| PO to partial/full receive | PASS |
| Receive to Supplier Invoice | PASS |
| Invoice to partial/full payment | PASS |
| Payment to Supplier Debt and Financial Record | PASS |
| Supplier Return to Credit Note | PASS |
| Financial source to dashboard/report | PASS |
| Audit and document trace | PASS |

Functional workflow is complete. Authorization ownership around several
non-procurement workflow entries remains a blocker and must not be interpreted as a
workflow calculation failure.

## 5. Financial Certification

- Purchase financial record is created from received source and is not duplicated.
- Supplier Invoice outstanding equals source value less Credit Note and payment.
- Supplier Payment cannot exceed outstanding and reuses Supplier Debt consistently.
- Credit Note cannot exceed Return subtotal; ledger running balance remains valid.
- Sale income, credit receivable, void reversal, return reversal, and settlement are
  covered by executable regression.
- Read-only audit found no negative financial amount, negative outstanding, negative
  debt, negative Credit Note balance, or arithmetic mismatch.

Result: **PASS FOR CALCULATION AND RECONCILIATION**.

Certification caveat: unauthorized cross-branch Sale can create a mathematically
valid but unauthorized financial record. This is recorded under `CERT-SEC-001` and
blocks production.

## 6. Inventory Certification

- Goods Receiving posts only valid `good` and non-expired items.
- Expired batches are excluded from operational stock, API totals, analytics,
  reporting, Procurement Dashboard, and PR insight.
- Sale uses FEFO for normal stock and records movements atomically.
- Return, void, adjustment, opname, and warehouse transfer use existing Inventory
  Engine behavior and regression remains green.
- Database audit found no current negative stock or movement arithmetic mismatch.

Result: **PASS FOR INVENTORY ENGINE AND DATA CONSISTENCY**.

Certification caveat: unauthorized cross-branch Sale can mutate stock in a branch the
actor cannot access. This is an authorization blocker, not an arithmetic defect.

## 7. Security Certification

### Controls That Passed

| Control | Result |
| --- | --- |
| Web authentication, inactive user, logout, reset, session timeout | PASS |
| Web forced-password-change middleware | PASS |
| Permission middleware and Gate | PASS for covered routes |
| Purchasing least privilege | PASS |
| Procurement branch scope and policy | PASS |
| CSRF middleware on web routes | PASS |
| Eloquent/Query Builder and validated filters | PASS static review |
| Model fillable and controlled `forceFill` usage | PASS static review |
| Blade escaping | PASS; only controlled QR SVG uses raw output |
| Security headers and HTTPS-only HSTS behavior | PASS application control |
| Audit trail for covered web lifecycle | PASS |
| Dependency advisories | PASS: 0 Composer, 0 npm |
| Tracked secret signatures | PASS: 0 files |

### CERT-SEC-001 - Systemic Branch Authorization Gap

| Item | Finding |
| --- | --- |
| Severity | **High** |
| Status | **OPEN / GO-LIVE BLOCKER** |
| Type | IDOR, horizontal authorization, branch isolation failure |
| Affected surfaces | API patient/sale/stock reads; web/service Sale, Stock, Cash, and other non-procurement branch transactions requiring matrix review |

Reproduction evidence:

1. An active user with zero roles and zero permissions, mapped only to Branch A,
   received HTTP 200 for a Branch B Sale and Branch B Stock through API v1.
2. The same user received HTTP 200 with patient `identity_number` and other PII.
3. Branch A user with module permissions had `canAccessBranch(Branch B) = false`,
   while Sale, MedicineStock, and CashSession policies returned allowed.
4. Sale and Stock service queries returned Branch B rows.
5. Direct Sale service execution created a Branch B Sale and Branch B Financial
   Record for an actor mapped only to Branch A.

Root cause:

- `routes/api.php` applies token authentication but no resource permission middleware.
- API controllers do not authorize resource permission or branch ownership.
- `Sale`, `MedicineStock`, `StockMovement`, `CashSession`, and several other
  branch-owned models do not use the procurement branch scope.
- Corresponding policies check module permission but not `canAccessBranch()`.
- Sale branch input validates existence but not actor accessibility; the service does
  not enforce branch ownership.

Impact:

- Exposure of patient PII and cross-branch transaction/stock information.
- Unauthorized cross-branch inventory and financial mutation.
- Audit attribution records the actor but does not prevent unauthorized action.

Required remediation before recertification:

1. Define one branch authorization contract for all branch-owned resources.
2. Enforce permission plus branch ownership at API, policy, query, request, and
   service boundaries.
3. Preserve explicit all-branch access only for approved global roles.
4. Add a complete branch isolation matrix for list, detail, lookup, create, update,
   approve, export, print, API, and direct service calls.
5. Re-run full regression, security suite, integrity audit, and ERP-CERT-001.

### CERT-SEC-002 - API Authentication Lifecycle Gap

| Item | Finding |
| --- | --- |
| Severity | **Medium** |
| Status | **OPEN** |
| Type | Authentication policy and audit lifecycle inconsistency |

Probe evidence:

- User with `force_password_change = true` received HTTP 200 and an API token.
- Token had `expires_at = null` when expiry was omitted.
- New tokens use abilities `['*']`, while resource routes do not enforce abilities.
- API login created no Login History entry; only token timestamps provide partial
  traceability.

Recommendation: apply forced-password policy to API login, define mandatory token
expiry/abilities, enforce resource abilities and permissions, and record API auth
events through the existing audit/login-history mechanism.

Security Result: **FAIL**.

## 8. Performance Certification

| Area | Result | Decision |
| --- | --- | --- |
| Dashboard/filter/search/pagination | Historical 1k/5k/10k/20k profile had constant query count | PASS, no N+1 indication |
| Full regression runtime | 275,54 seconds | PASS |
| Excel large dataset | 5.001 row regression preserves final row and totals | PASS |
| PDF 2.000 row | Valid, nonblank, 19,49 seconds, 204 MB peak | PASS |
| PDF 2.001 row | Explicit fail-fast in 33 ms | PASS operating model |
| Print and long receipt | Executable regression PASS | PASS |
| Vite bundle | 817,70 kB, gzip 250,64 kB | Low accepted observation |

No new N+1, timeout, memory leak, blank PDF, or silent truncation was found within
the accepted operating model.

Performance Result: **PASS**.

## 9. Architecture Review

### Valid Accepted Architecture Decisions

| Decision | Certification |
| --- | --- |
| Rack as Product attribute | VALID |
| Tax through TaxClass, settings, PolicyEngine, and TaxEngine | VALID |
| Payment Method as controlled enum/options | VALID |
| Three-way mismatch visible and nonblocking | VALID |
| F.O.C as zero-value PO line | VALID |
| Large PDF bounded at 2.000 rows with complete XLSX alternative | VALID |
| Stock-minus as governed `deny/approval/allow` policy | VALID WITH ACCEPTED DEVIATION |

### Architecture Inconsistency

Procurement introduced `BelongsToAccessibleBranch` and branch-aware policies, but the
same ownership boundary is not consistently applied to other branch-owned domains or
API v1. This creates two authorization architectures inside one ERP.

Architecture Result: **FAIL UNTIL BRANCH AUTHORIZATION IS UNIFIED**.

## 10. Accepted Deviation

| ID | Deviation | Safeguard | Status |
| --- | --- | --- | --- |
| AD-001 | Synchronous PDF maximum 2.000 rows | Explicit rejection and complete XLSX alternative; no truncation | ACCEPTED |
| AD-002 | Stock-minus policy may create controlled negative `STOCK-MINUS` batch | Default approval policy, dedicated permission, approval record, movement, and audit | ACCEPTED BUSINESS DESIGN |
| AD-003 | Vite main chunk exceeds 500 kB warning threshold | Build succeeds; no correctness impact | ACCEPTED LOW |
| AD-004 | Vendor-browser and production infrastructure evidence unavailable locally | Mandatory post-deployment validation | ACCEPTED EXTERNAL PENDING |

`CERT-SEC-001` and `CERT-SEC-002` are not accepted deviations.

## 11. Production Environment Review

Active environment is local, not production. Per certification rule, unavailable
production evidence is classified **POST DEPLOYMENT VALIDATION REQUIRED**, not FAIL.

| Area | Local Evidence | Certification Status |
| --- | --- | --- |
| APP_ENV / APP_DEBUG | `local` / `true`; production template is `production` / `false` | POST DEPLOYMENT VALIDATION REQUIRED |
| APP key | Set | PASS LOCAL |
| HTTPS / secure cookie | Local HTTP, secure cookie off; production template enables HTTPS/secure cookie | POST DEPLOYMENT VALIDATION REQUIRED |
| Queue | Database queue, 0 pending, 0 failed; one-shot worker exits successfully | POST DEPLOYMENT SUPERVISOR REQUIRED |
| Scheduler | Backup 01:00 and prune 02:15 registered | POST DEPLOYMENT CRON REQUIRED |
| Mail | Active local mailer `log`; SMTP template exists | POST DEPLOYMENT DELIVERY TEST REQUIRED |
| Backup | Command and restore regression PASS; no operational backup record in local DB | POST DEPLOYMENT OFF-HOST BACKUP REQUIRED |
| Restore | Isolated round-trip regression PASS | POST DEPLOYMENT RESTORE DRILL REQUIRED |
| Monitoring | `/health` and `/health/ready` regression PASS | POST DEPLOYMENT EXTERNAL PROBE/ALERT REQUIRED |
| Storage | Application storage writable; public storage link missing locally | POST DEPLOYMENT LINK/OWNERSHIP REQUIRED |
| SSL/HSTS | HSTS application control enabled for secure requests | POST DEPLOYMENT CERTIFICATE/REDIRECT TEST REQUIRED |
| Platform | PHP 8.3.31 and all Composer platform requirements PASS | PASS LOCAL |

Production environment status does not create the application HOLD. The HOLD is
caused by `CERT-SEC-001`.

## 12. Open Issue Register

| ID | Severity | Issue | Status |
| --- | --- | --- | --- |
| CERT-SEC-001 | **High** | Systemic API and non-procurement branch authorization gap permits cross-branch read/mutation | **OPEN / GO-LIVE BLOCKER** |
| CERT-SEC-002 | Medium | API forced-password, expiry, ability, and login-audit lifecycle inconsistent with web controls | OPEN |
| BUILD-001 | Low | Vite main chunk 817,70 kB | OPEN / ACCEPTED NONBLOCKING |
| ENV-001 | External | Production environment evidence unavailable locally | POST DEPLOYMENT VALIDATION REQUIRED |

| Critical | High | Medium | Low |
| ---: | ---: | ---: | ---: |
| 0 | **1** | **1** | 1 accepted |

## 13. Risk Register

| Risk | Severity | Probability | Impact | Control / Recommendation |
| --- | --- | --- | --- | --- |
| Cross-branch PII exposure | High | High | Privacy and compliance breach | Close CERT-SEC-001 before deployment |
| Cross-branch Sale/Stock/Financial mutation | High | High | Unauthorized inventory and financial records | Enforce branch ownership at all boundaries |
| API temporary-password and non-expiring token | Medium | Medium | Prolonged unauthorized access | Close CERT-SEC-002 |
| Incomplete branch-security regression matrix | High | High | Future regression remains invisible | Add negative matrix across all branch-owned modules |
| Production daemon/SMTP/SSL/backup evidence absent | External | Medium | Operational incident after deploy | Mandatory post-deployment checklist |
| Operator requests PDF above 2.000 rows | Low | Medium | User friction, not data loss | Communicate XLSX/filter operating model |
| Large JavaScript bundle | Low | Medium | Slower initial load | Future code-splitting optimization |

## 14. Release Recommendation

**DO NOT RELEASE TO PRODUCTION.**

Permit a staging-only corrective release focused on `CERT-SEC-001` and
`CERT-SEC-002`, followed by security matrix regression and full recertification.

## 15. Production Baseline Recommendation

Release v1.8.0 remains the candidate functional baseline but is **NOT APPROVED as the
Production Baseline**. ERP-PATCH-002 closure remains valid for its six business
findings; ERP-CERT-001 adds a new security blocker discovered outside that scope.

## 16. Feature Freeze Recommendation

**CONTINUE FEATURE FREEZE.**

Allowed work:

- Authorization remediation for certification findings.
- Negative security tests and recertification evidence.
- Documentation and deployment runbook updates.

Not allowed before recertification:

- New feature, workflow, business rule, engine, API capability, or database scope.

## 17. Deployment Recommendation

- Production deployment and traffic activation: **HOLD**.
- Staging deployment for blocker remediation and verification: **ALLOWED**.
- Do not use environment configuration as a workaround for branch authorization.
- After remediation, execute full regression, focused security matrix, 406 integrity
  checks or stronger equivalent, build, dependency audits, browser validation, and
  ERP-CERT-001 retest.
- After application certification passes, execute all post-deployment environment
  checks before traffic activation.

## 18. Go-Live Recommendation

**GO-LIVE HOLD**

Blocking reason: one open High authorization defect permits cross-branch read and
mutation, including patient PII, Sale, Stock, and Financial Record impact.

Recertification entry criteria:

1. `CERT-SEC-001` closed with exhaustive branch isolation evidence.
2. `CERT-SEC-002` closed or explicitly governed without weakening mandatory auth
   controls.
3. Full regression and all financial/inventory/data-integrity gates remain PASS.
4. Critical = 0, High = 0, Medium = 0 or formally Accepted.
5. Production environment validation checklist is ready for target infrastructure.

## Change Verification

| Guardrail | Result |
| --- | --- |
| Source code changed by ERP-CERT-001 | NONE |
| Migration or database structure changed | NONE |
| Operational database mutation | NONE; local MySQL audit was read-only |
| Business rule or workflow changed | NONE |
| Financial or inventory rule changed | NONE |
| API or engine changed | NONE |
| Isolated probes | SQLite `:memory:`, destroyed with each process |
| Repository changes | Certification report and status/index documentation only |
