# ERP-SEC-001 Security Matrix

## Authorization Matrix

Legend: ALLOW means permission and ownership conditions are satisfied. DENY means
HTTP 403 or empty scoped result as appropriate.

| Actor | Own Active Branch | Foreign Branch | Global Reference | User/Role Administration |
| --- | --- | --- | --- | --- |
| Super Admin | ALLOW | ALLOW by existing policy | ALLOW | ALLOW |
| Owner/Admin Pusat | ALLOW where accessible | DENY unless existing policy grants branch | ALLOW with permission | ALLOW with administration permission |
| Admin Cabang | ALLOW with permission | DENY | ALLOW with permission | DENY escalation and foreign target |
| Purchasing | ALLOW with procurement permission | DENY | ALLOW with supporting permission | DENY |
| Apoteker | ALLOW with clinical/pharmacy permission | DENY | ALLOW with supporting permission | DENY |
| Kasir | ALLOW with POS permission | DENY | ALLOW with supporting permission | DENY |
| User without permission | DENY | DENY | DENY | DENY |
| User without branch | Empty/default DENY | DENY | Permission-gated only | Policy-gated only |
| Inactive user | Authentication DENY | Authentication DENY | Authentication DENY | Authentication DENY |

## Authentication Matrix

| Scenario | HTTP/Result | Token Issued/Usable | Audit |
| --- | --- | --- | --- |
| Valid active user | 200 | Finite, minimal abilities | Login History and auth.api_login |
| Wrong credentials | 422/unauthorized response existing | No | Failed login history/audit |
| Inactive user | Denied | No | Failed event existing |
| Force password change | 403 | No | Failed history and auth.api_login_failed |
| Missing token | 401 | No | No protected resource response |
| Expired token | 401 | No | Token rejected |
| Revoked token | 401 | No | Token rejected |
| Token without expiry | 401 | No | Token rejected |
| Wildcard ability token | 401 | No | Token rejected |
| Missing endpoint ability | 403 | Token remains valid elsewhere | Ability denial |
| Ability present, user permission absent | 403 | Token remains valid elsewhere | Permission denial |
| Logout | 200 | Current token revoked | API logout history and auth.api_logout |

## Branch Isolation Matrix

| Surface | Own Branch | Foreign Branch | Primary Control | Secondary Control |
| --- | --- | --- | --- | --- |
| UI navigation | Visible by permission | Hidden/denied | Permission UI existing | Route/policy |
| Route | Allowed | 403 | Auth/permission middleware | Controller Gate |
| Request branch_id | Accepted | 403 | EnsureAccessibleBranchInput | Service ownership |
| List/datatable | Included | Excluded | Model/query scope | Service filter |
| Detail/direct URL | Allowed | 403 | Gate/policy | Model/service ownership |
| Search/autocomplete/lookup | Included | Excluded | Scoped query | Branch filter validation |
| Create | Allowed with local branch | 403/no row | Request + service guard | Policy |
| Update/delete | Allowed with ownership | 403/no mutation | Policy | Service guard |
| Approve/reject/verify/cancel | Allowed with ownership | 403/no transition | ApprovalEngine/policy | Service guard |
| Stock mutation | Allowed | 403/no movement | InventoryEngine actor guard | Branch scope |
| Financial mutation | Allowed | 403/no ledger | Financial service actor guard | Parent ownership |
| Dashboard/analytics | Local aggregate | Foreign excluded | Scoped query | Branch input guard |
| Report/export/print | Local rows | Foreign excluded/403 | Scoped query/policy | Controller Gate |
| Attachment download | Stream after authorize | 403 | Parent-child Gate | Private filesystem |
| Direct service call | Allowed with actor | AuthorizationException | Service actor guard | Query scope |

## Resource Ownership Matrix

| Resource Family | Ownership |
| --- | --- |
| Sale, cash, financial, stock, opening stock, opname | Direct branch |
| Purchase, receipt, invoice, payment, return, credit note, debt | Direct branch or procurement parent |
| Line item, payment, status history, ledger | Parent transaction |
| Patient, queue, visit, receivable, prescription, examination | Patient/clinical branch relation |
| Medical attachment/audit | Clinical parent |
| Doctor | Schedule branch |
| Pharmacist and SIP/document history | Linked user branch |
| Audit log and print history | Auditable/document parent |
| Loyalty and membership history | Patient/sale parent |
| Warehouse mapping | Direct branch |
| Warehouse transfer/item | Source and destination/transfer parent |
| Medicine and selected support master | Global reference plus permission |
| Supplier | Global reference plus permission; transactions remain branch-owned |
| Document template/signature | Global or assigned branch according existing model and policy |

## API Matrix

| Endpoint Family | Authentication | Ability | Permission | Ownership |
| --- | --- | --- | --- | --- |
| auth/login | Credential and user lifecycle | N/A | N/A | N/A |
| auth/logout | Valid finite token | auth.logout | Mapped permission | Current token only |
| auth/me | Valid finite token | profile.view | Mapped permission | Current user |
| docs | Valid finite token | docs.view | Mapped permission | Global documentation |
| patients | Valid finite token | patients.view | patients.view | Patient/branch |
| medicines | Valid finite token | medicines.view | medicines.view | Global reference |
| doctors | Valid finite token | doctors.view | doctors.view | Schedule-derived branch |
| sales | Valid finite token | sales.view | sales.view | Sale branch |
| stocks | Valid finite token | stocks.view | stocks.view | Stock branch |

## PII Matrix

| Data | Authorized Actor | Unauthorized/Foreign Actor |
| --- | --- | --- |
| Patient identity and NIK | Available according to patient permission and branch | 403 or excluded |
| Address and phone | Available according to patient permission and branch | Not serialized |
| Date of birth | Available according to patient permission and branch | Not serialized |
| Prescription | Parent patient/branch and permission | 403 or excluded |
| Examination/medical record | Clinical parent/branch and permission | 403 or excluded |
| Medical attachment | Authorized private stream | 403; no public URL |
| Financial/payment detail | Transaction branch and permission | 403 or excluded |

## IDOR Negative Matrix

| Attack | Expected | Verified Control |
| --- | --- | --- |
| Increment foreign numeric ID | 403 | Unscoped identify plus Gate |
| Replace UUID/route key | 403 | Resource policy |
| Inject foreign branch_id filter | 403 | Branch input middleware |
| Inject foreign relation ID | 403 | Service relation ownership |
| Direct attachment URL | 403 | Parent-child authorization |
| Replace attachment index | 403/not found without content | Stored metadata membership |
| API detail foreign ID | 403 | API Gate and scope |
| Print/export foreign resource | 403 or excluded | Policy/scoped query |
| Direct service invocation | AuthorizationException | Actor guard |

## Regression Evidence

| Matrix Area | Evidence |
| --- | --- |
| Token lifecycle | ERP-SEC dedicated token tests |
| API ability/permission/PII | ERP-SEC dedicated API negative test |
| Branch list/detail/filter | ERP-SEC API isolation test |
| Direct service mutation | ERP-SEC no-side-effect test |
| Vertical escalation | ERP-SEC role/user/global service tests |
| Derived ownership | ERP-SEC audit/clinical child tests |
| Attachment storage and IDOR | ERP-SEC relocation/download tests |
| Full compatibility | 408 tests / 3116 assertions / PASS |

## Decision

The negative matrix is PASS for the tested application scope. Open Critical: 0.
Open High: 0. ERP-CERT-001 V2 independently reran the focused security matrix and
approved Enterprise ERP v2.0.0 as Production Baseline with Accepted Deviation.
