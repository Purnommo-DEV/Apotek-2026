# ERP-SEC-001 Risk Register

## Risk Summary

| Item | Value |
| --- | --- |
| Assessment Date | 2026-07-14 |
| Application Critical Risk Open | 0 |
| Application High Risk Open | 0 |
| Security Remediation | PASS |
| Production Approval | ERP-CERT-001 V2 APPROVED WITH ACCEPTED DEVIATION |

## Active And Residual Risk

| ID | Risk | Inherent | Control | Residual | Owner | Status |
| --- | --- | --- | --- | --- | --- | --- |
| R-SEC-001 | Legacy sensitive attachment remains on public disk in another environment | High | Mandatory dry-run and execution of private attachment relocation command; verify public path empty | Low after deployment control | DevOps / Security | OPEN ACTION |
| R-SEC-002 | Production is activated before formal recertification | High | ERP-CERT-001 V2 completed with 97/100 and baseline approval | Low | Release Manager | CLOSED |
| R-SEC-003 | Production auth/storage configuration differs from tested environment | High | Post-deployment validation for token expiry, local storage, filesystem ACL, proxy/TLS, cache, and rate limit | Medium until validated | DevOps / Security | OPEN GATE |
| R-SEC-004 | Existing clients use legacy wildcard or non-expiring API tokens | High | Such tokens are intentionally rejected; clients must authenticate again | Low | API Owner | ACCEPTED TRANSITION |
| R-SEC-005 | No refresh-token contract exists | Medium | Finite access token followed by explicit re-login; no undocumented refresh behavior added | Low | API Owner | ACCEPTED DESIGN |
| R-SEC-006 | Global reference master is visible across branches when permission permits | Medium | Explicit permission-gated global-reference design; mutation service also checks actor permission | Low | Solution Architect | ACCEPTED DESIGN |
| R-SEC-007 | External host/network issue is not visible to application test suite | Medium | Independent environment validation and optional penetration test | Medium | Security / Infrastructure | OPEN ASSURANCE |
| R-SEC-008 | Large JavaScript bundle could affect client performance | Low | Existing Vite chunk warning tracked outside security patch | Low | Frontend Owner | OBSERVATION |

## Closed Certification Risks

| ID | Prior Risk | Resolution | Residual |
| --- | --- | --- | --- |
| CERT-SEC-001 | Systemic branch authorization gap permits cross-branch reads/mutations | Layered model, policy, middleware, controller, and service ownership enforcement | Low |
| CERT-SEC-002 | API authentication lifecycle differs from web control | Finite scoped token, force-password block, revoke, throttle, login history, audit | Low |
| EX-SEC-001 | Direct service bypass | Mandatory actor and pre-side-effect guard | Low |
| EX-SEC-002 | Derived child/clinical ownership gap | Parent-derived branch scopes and explicit policy | Low |
| EX-SEC-003 | Public sensitive attachment | Private disk and controlled relocation | Low |
| EX-SEC-004 | Vertical role/global master escalation | Actor permission and protected administration boundary | Low |

## Deployment Controls

Before production traffic activation:

1. Back up attachment storage metadata and filesystem according to existing runbook.
2. Run php artisan security:private-attachments --dry-run.
3. Review the listed files and expected prefixes.
4. Run php artisan security:private-attachments.
5. Confirm public storage has no sensitive files under medical-records,
   purchase-receipts, supplier-returns, and customer-return-inspections.
6. Confirm local storage is not directly served by the web server.
7. Revoke legacy API tokens and require clients to authenticate again.
8. Verify token expiry, logout revocation, force-password behavior, and auth throttles.
9. Run focused security and operational smoke against the deployed artifact.

## Production Gate

ERP-CERT-001 V2 has issued GO-LIVE READY WITH ACCEPTED DEVIATION. Remaining OPEN
items are deployment/environment actions, not unresolved Critical or High source
findings. Traffic activation requires those post-deployment actions to pass.
