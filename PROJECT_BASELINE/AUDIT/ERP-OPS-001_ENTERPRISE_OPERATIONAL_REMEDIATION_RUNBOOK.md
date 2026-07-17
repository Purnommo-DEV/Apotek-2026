# ERP-OPS-001 Enterprise Operational Remediation and Historical Data Governance Runbook

### Document Control

| Field | Value |
| --- | --- |
| Project | Enterprise Pharmacy Management System v2.0.0 |
| Document ID | ERP-OPS-001 |
| Edition | Final Enterprise Edition |
| Date | 2026-07-16 |
| Source Baseline | ERP-DATA-001 Enterprise Active Data Certification |
| Purpose | Operational remediation governance and historical data runbook |
| Implementation Basis | Service, policy, permission, approval, audit, document, dan recovery capability aktual |
| Historical Data Mutation | NONE |
| Source Code Change | NONE |
| Operational Framework Status | PASS |
| Active Data Certification | FAIL / NOT CERTIFIED |
| Production Decision | GO-LIVE HOLD |

## 1. Executive Summary

ERP-OPS-001 menetapkan prosedur resmi perusahaan untuk menangani historical anomaly yang ditemukan oleh ERP-DATA-001 tanpa SQL correction, destructive delete, backdate, actor replacement, atau synthetic audit.

Review implementasi aktual menemukan capability berikut sudah tersedia:

- Branch authorization, permission policy, row lock, idempotency, dan source ownership validation.
- Purchase paid-allocation guard untuk transaksi baru.
- Cancellation Supplier Invoice dan Supplier Payment sebelum settlement.
- Credit Note cancellation dengan cancellation ledger, financial source handling, Return balance synchronization, dan audit event.
- Source-specific Sale void, Return reversal, Financial Record posting, dan audit trail.
- Document Registry untuk dokumen yang dihasilkan dari source resmi.
- ApprovalEngine untuk workflow yang telah terdaftar.
- Authenticated recovery set dengan manifest, checksum, database, dan storage snapshot.

Review juga memastikan capability berikut **belum tersedia**:

- Approval matrix dan approval execution khusus historical remediation.
- Reversal untuk Supplier Payment yang sudah settled.
- Compensating correction untuk false paid atau Purchase over-settlement historis.
- Operational Expense correction/reversal.
- Endpoint resmi untuk historical remediation AuditLog.
- Workflow adopsi file orphan ke Document Registry.
- Enforced mandatory external evidence untuk seluruh invoice, receipt, dan noncash payment.
- Retention policy enterprise selain `backup_retention_days = 30`.

Karena capability tersebut belum ada, approval tertulis saja tidak mengizinkan operator menjalankan service melalui console atau membuat SQL. Kasus harus berstatus `BLOCKED-CAPABILITY` sampai BA/PATCH, implementation, regression, UAT, dan deployment resmi tersedia.

ERP-OPS-001 dinyatakan **PASS sebagai operational governance framework** karena seluruh finding, evidence, approval, RACI, decision gate, runbook, dan playbook telah didefinisikan. Status data aktif tetap **FAIL / NOT CERTIFIED / GO-LIVE HOLD** sampai evidence dikumpulkan dan remediation resmi benar-benar dieksekusi serta disertifikasi ulang.

## 2. Scope

### In Scope

- DATA-FIN-001, DATA-FIN-002, DATA-RET-001, DATA-EVD-001, DATA-AUD-001, DATA-AUD-002, DATA-DOC-001, DATA-GOV-001, dan DATA-EXP-001.
- Over-settlement, duplicate payment, false paid, missing evidence, missing audit, missing document, Return versus Credit Note, dashboard/report mismatch, expense correction, payment reversal, Credit Note cancellation, dan settlement reversal.
- Case intake, freeze, evidence, approval, segregation of duties, recovery point, official execution, reconciliation, audit, dan re-certification.
- Existing Purchase, Supplier Invoice, Supplier Payment, Supplier Debt, Credit Note, Return, Financial Record, Audit Trail, Document Registry, Approval, Dashboard, Reporting, dan Backup services.
- Historical data policy, legal hold, retention governance recommendation, and no-fake-PASS controls.

### Out of Scope

- Melakukan remediation terhadap row aktif.
- Direct SQL, database console mutation, one-off script mutation, atau model/service invocation dari interactive console.
- Mengubah original amount, identity, actor, timestamp, AuditLog, atau source document historis.
- Migration, database structure, route, controller, API, approval workflow, accounting recognition, business rule, atau engine baru.
- Menetapkan retention period legal tanpa persetujuan management, auditor, dan penasihat hukum/compliance yang berwenang.
- Menganggap management risk acceptance sebagai pengganti evidence atau data certification.

### Case Status Vocabulary

| Status | Meaning |
| --- | --- |
| `OPEN` | Anomaly terdeteksi dan belum diklasifikasikan penuh |
| `FROZEN` | Source chain tidak boleh diedit atau diselesaikan lebih lanjut |
| `EVIDENCE-PENDING` | Evidence minimum belum lengkap |
| `READY-FOR-APPROVAL` | RCA, evidence, dan proposed treatment lengkap |
| `APPROVED` | Finance/management/audit approval lengkap, capability resmi tersedia |
| `BLOCKED-EVIDENCE` | Evidence tidak cukup; no execution |
| `BLOCKED-CAPABILITY` | Tidak ada workflow/service resmi; BA/PATCH required |
| `EXECUTED` | Official transaction/action selesai dengan actual actor/time |
| `RECONCILED` | Source, financial, outstanding, dashboard, report, dan audit cocok |
| `CERTIFIED` | Independent reviewer menyetujui closure |
| `REJECTED` | Proposed remediation ditolak; history tetap dipertahankan |

## 3. Historical Finding Review

### DATA-FIN-001 - Purchase Over-Settlement

| Requirement | Review |
| --- | --- |
| Penyebab | Implementasi lama menerima `paid_amount` tanpa kas, bank, atau Credit Note; Supplier Payment resmi kemudian mengakui pembayaran kedua. |
| Dampak | `PO-20260715-000002` memiliki nilai dokumen Rp222.000 tetapi economic settlement Rp444.000. |
| Risiko | Duplicate cash out, payable understated, supplier statement dan management report salah. |
| Implementasi baru | PurchaseService sekarang mewajibkan paid allocation dapat ditelusuri dan regression mencegah recurrence. |
| Data lama | Snapshot dan Financial Record lama tetap menyimpan nilai yang dibuat sebelum guard tersedia. |
| Mengapa bukan SQL | Belum diketahui apakah Purchase allocation atau bank payment yang tidak sah; overwrite akan menghilangkan legal evidence. |
| Remediasi sah | Kumpulkan bukti, tentukan posting sah, lalu buat compensating transaction/reversal melalui capability yang disetujui. Existing app belum memiliki generic historical purchase correction atau settled payment reversal. |
| Evidence | Invoice supplier, delivery note, Goods Receipt, payment proof, transfer slip, bank statement, supplier confirmation, audit chronology. |
| Approver | Finance lead dan Owner; Auditor memberi independent approval atas evidence dan treatment. |
| Executor | Finance operator melalui workflow resmi; System Administrator hanya recovery/maintenance; Developer hanya mengimplementasikan BA/PATCH yang telah disetujui. |
| Output akhir | Signed settlement reconstruction, approved treatment, official compensating reference, AuditLog aktual, zero over-settlement, dan re-certification PASS. |
| Current decision | `BLOCKED-EVIDENCE` dan `BLOCKED-CAPABILITY`. |

### DATA-FIN-002 - False Paid

| Requirement | Review |
| --- | --- |
| Penyebab | PO lama dibuat dengan `paid_amount` Rp333.000 tanpa cash, bank, CN, invoice, atau Supplier Payment. |
| Dampak | Liability dapat terlihat lunas padahal settlement tidak dapat dibuktikan. |
| Risiko | Missing payable, supplier dispute, dan cash/accrual reporting salah. |
| Implementasi baru | Purchase allocation validation dan financial posting guard menolak paid amount tanpa channel. |
| Data lama | `PO-20260715-000003` tetap merepresentasikan old accepted state. |
| Mengapa bukan SQL | Mengubah paid menjadi nol atau membuat payable baru tanpa supplier/bank evidence adalah asumsi finansial. |
| Remediasi sah | Supplier confirmation menentukan payable sebenarnya; approved compensating payable/payment treatment dibuat melalui future governed correction capability. |
| Evidence | PO, delivery/receipt evidence, supplier statement, invoice, bank/cash proof, correspondence, audit chronology. |
| Approver | Finance lead, Procurement lead, Owner, dan Auditor. |
| Executor | Finance operator pada workflow resmi setelah BA/PATCH tersedia. |
| Output akhir | Official liability position, compensating reference, reconciled supplier balance, AuditLog aktual, dan re-certification. |
| Current decision | `BLOCKED-EVIDENCE` dan `BLOCKED-CAPABILITY`. |

### DATA-RET-001 - Supplier Return versus Cancelled Credit Note

| Requirement | Review |
| --- | --- |
| Penyebab | Lifecycle lama mengizinkan Return rejected setelah CN dibuat; CN cancellation tidak menyinkronkan old Return snapshot. |
| Dampak | Return menyimpan outstanding/credit balance Rp111.000 sementara CN ledger balance Rp0. |
| Risiko | Supplier credit, return status, dashboard, dan physical custody interpretation salah. |
| Implementasi baru | CN registration locks duplicate/rejection path dan cancellation baru menyinkronkan Return balance serta audit. |
| Data lama | CN sudah cancelled sebelum hardening; replay cancellation sekarang idempotent dan tidak menjadi historical correction mechanism. |
| Mengapa bukan SQL | Legal CN state dan lokasi fisik barang belum terbukti; status atau balance tidak boleh dipilih berdasarkan angka saja. |
| Remediasi sah | Rekonstruksi Return/CN/custody, lalu lakukan approved historical settlement treatment. No current operator workflow can repair the already-cancelled chain. |
| Evidence | Supplier Return, return receipt/tracking, warehouse custody, official CN dan cancellation, supplier confirmation, stock ledger. |
| Approver | Procurement, Warehouse, Finance, Owner, dan Auditor. |
| Executor | Authorized Return/CN operator hanya setelah approved capability tersedia; System Administrator tidak mengedit row. |
| Output akhir | One legal state, matching Return/CN/stock/report values, remediation audit, dan re-certification. |
| Current decision | `BLOCKED-EVIDENCE` dan `BLOCKED-CAPABILITY`; recurrence code `CLOSED`. |

### DATA-EVD-001 - Missing External Evidence

| Requirement | Review |
| --- | --- |
| Penyebab | Attachment, delivery note, payment reference, dan signature bersifat optional pada transaksi lama. |
| Dampak | Internal ID dapat ditelusuri tetapi penerimaan, invoice, payment, Return, dan CN tidak dapat dibuktikan secara eksternal. |
| Risiko | Fraud, duplicate payment, supplier dispute, dan audit qualification. |
| Implementasi baru | Source relation, actor, branch, amount, status history, dan attachment capability tersedia; tidak seluruh evidence diwajibkan. |
| Data lama | Empty attachment/reference tidak dapat diisi dengan file yang tidak pernah diterima. |
| Mengapa bukan SQL | File path/reference buatan bukan evidence dan akan menciptakan false assurance. |
| Remediasi sah | Collect original/certified copies, verify issuer and hash, place under legal hold, then link through an approved source/document workflow. |
| Evidence | Dokumen asli atau certified copy dari supplier, bank, warehouse, dan management. |
| Approver | Domain owner, Data Steward, Finance untuk financial evidence, dan Auditor. |
| Executor | Domain custodian mengumpulkan; Data Steward memverifikasi; authorized application operator mengunggah hanya melalui workflow resmi. |
| Output akhir | Complete evidence package with custody log, hashes, source links, and audit approval. |
| Current decision | `BLOCKED-EVIDENCE`; settled historical attachment linking may also be `BLOCKED-CAPABILITY`. |

### DATA-AUD-001 - Missing Row-Level Audit

| Requirement | Review |
| --- | --- |
| Penyebab | Seed/legacy rows dibuat sebelum authenticated model/business audit coverage konsisten. |
| Dampak | Enam active rows tidak memiliki actor/source chronology pada row level. |
| Risiko | Auditor tidak dapat membuktikan siapa, kapan, dan mengapa transaksi dibuat. |
| Implementasi baru | AuditTrailService dan authenticated model events melindungi transaksi baru; AuditLog policy hanya view. |
| Data lama | Generic `system.seed` tidak menyimpan affected IDs atau complete chronology. |
| Mengapa bukan SQL | Backfill dengan original time/actor yang ditebak adalah synthetic audit. |
| Remediasi sah | Buat `historical.remediation.discovered` pada waktu aktual, menyatakan fakta known/unknown dan evidence. Current application tidak memiliki approved remediation endpoint. |
| Evidence | Source document, deployment/seed record, backup snapshot, user assignment, system log, dan signed audit analysis. |
| Approver | Auditor dan Owner; Finance ikut menyetujui bila record berdampak finansial. |
| Executor | Data Steward melalui future approved append-only remediation workflow. |
| Output akhir | Current-time remediation event, evidence references, explicit unknown fields, dan independent audit sign-off. |
| Current decision | `BLOCKED-CAPABILITY`; synthetic backfill forbidden. |

### DATA-AUD-002 - Missing Historical Audit Targets

| Requirement | Review |
| --- | --- |
| Penyebab | Eighteen target rows tidak lagi tersedia dan tidak memiliki delete/tombstone event. |
| Dampak | Audit snapshot ada tetapi deletion chronology dan target lifecycle tidak lengkap. |
| Risiko | Undetected hard delete, retention breach, dan incomplete forensic chain. |
| Implementasi baru | Authenticated model delete events dan referential guards meningkatkan coverage; system/legacy deletion tetap harus digovern. |
| Data lama | Target tidak boleh direka ulang hanya agar polymorphic reference resolve. |
| Mengapa bukan SQL | Recreating target atau editing `auditable_id/type` mengubah history. |
| Remediasi sah | Inspect backup and release evidence; append current tombstone/remediation finding if deletion can be proven; otherwise retain `unknown deletion`. |
| Evidence | Recovery set, prior export, deployment log, source snapshot, owner confirmation, and retention approval. |
| Approver | Auditor, Data Steward, system owner, dan Owner. |
| Executor | Data Steward via approved append-only event; System Administrator supplies read-only recovery evidence. |
| Output akhir | Target classification, known/unknown deletion facts, legal-hold decision, and future tombstone control. |
| Current decision | `BLOCKED-EVIDENCE` dan `BLOCKED-CAPABILITY`. |

### DATA-DOC-001 - Unregistered Storage Documents

| Requirement | Review |
| --- | --- |
| Penyebab | Four PDFs exist in storage without active DocumentRegistry ownership. |
| Dampak | Source, version, actor, retention class, dan legal status tidak diketahui. |
| Risiko | Wrong adoption, accidental deletion, data leakage, dan unsupported audit evidence. |
| Implementasi baru | DocumentRegistryService creates/version/publishes source-generated documents and archives them with audit. |
| Data lama | Existing service has no arbitrary orphan-file adoption workflow. |
| Mengapa bukan SQL | Registry insert berdasarkan nama file memalsukan source and generation history. |
| Remediasi sah | Quarantine read-only, hash bytes, identify source; if source exists regenerate through official print flow and compare. Preserve orphan under legal hold. Adoption requires approved future workflow. |
| Evidence | File hash, storage metadata, source document, print history, owner statement, backup version, content comparison. |
| Approver | Data Steward, document owner, Auditor, dan Owner untuk disposal/adoption. |
| Executor | System Administrator performs non-destructive quarantine/hash; application operator regenerates official document. |
| Output akhir | Classified file, verified official registry or approved legal-hold/disposal record, never silent deletion. |
| Current decision | `CONDITIONAL-EXISTING` for regeneration; otherwise `BLOCKED-CAPABILITY`. |

### DATA-GOV-001 - Retention and Historical Data Governance Gap

| Requirement | Review |
| --- | --- |
| Penyebab | Current settings define backup retention only; no approved audit/document/financial retention matrix. |
| Dampak | Pruning, archival, legal hold, tombstone, and orphan handling lack one enterprise rule. |
| Risiko | Premature deletion, indefinite uncontrolled storage, inconsistent branch practice. |
| Implementasi baru | Recovery, registry archive, AuditLog, and source immutability provide technical components. |
| Data lama | Technical components cannot retroactively supply a management-approved retention decision. |
| Mengapa bukan SQL | Governance is an organizational approval, not a database value to invent. |
| Remediasi sah | Management adopts Section 11 policy, appoints custodians, and approves a jurisdiction-aware retention schedule. |
| Evidence | Signed policy, legal/compliance review, data inventory, storage classification, and approval minutes. |
| Approver | Owner/Management, Auditor, Data Steward, and legal/compliance authority. |
| Executor | Data Steward publishes controls; System Administrator configures only approved technical settings. |
| Output akhir | Approved policy version, effective date, owners, legal-hold procedure, and review cadence. |
| Current decision | Procedure `DEFINED`; formal adoption `PENDING`. |

### DATA-EXP-001 - Operational Expense Correction Gap

| Requirement | Review |
| --- | --- |
| Penyebab | Operational Expense has create/list with required source and notes, but no correction/void/reversal contract. |
| Dampak | Future input error cannot be corrected operationally without prohibited intervention. |
| Risiko | Direct database edit, mutable original, or ungoverned negative expense. |
| Implementasi baru | New expense posting is traceable, source-normalized, duplicate-guarded, and idempotent. |
| Data lama | No active expense row exists, but correction scenario remains uncertified. |
| Mengapa bukan SQL | SQL correction bypasses approval, source link, actor, report treatment, and audit. |
| Remediasi sah | New compensating reversal BA/PATCH with approval, reason, source reference, immutable original, reporting, and regression. |
| Evidence | Original expense document, correction reason, payment evidence, accounting treatment, management approval. |
| Approver | Finance lead, Owner, dan Auditor. |
| Executor | Finance operator via future official workflow; Developer only implements approved design. |
| Output akhir | Linked compensating reversal and complete report/audit treatment. |
| Current decision | `BLOCKED-CAPABILITY`. |

## 4. Root Cause Summary

| Root Cause Group | Findings | Why Old Data Survived | Current Prevention | Residual Gap |
| --- | --- | --- | --- | --- |
| Unallocated paid value | DATA-FIN-001/002 | Old Purchase accepted paid without channel | Purchase traceability guard and regression | No historical correction workflow |
| Cross-document lifecycle | DATA-RET-001 | Return/CN transitions were not synchronized | Dedicated CN registration and cancellation sync | Already-cancelled historical chain cannot be replay-repaired |
| Optional evidence | DATA-EVD-001 | Attachment/reference fields nullable | Upload capability and internal source trace | Mandatory evidence policy not enforced |
| Legacy/system audit coverage | DATA-AUD-001/002 | Seed/hard delete did not carry row chronology | Authenticated model/business audit | No remediation/tombstone workflow for old/system events |
| Registry ownership | DATA-DOC-001 | Files generated outside active registry chain | Source-generated registry/versioning | No safe orphan adoption action |
| Policy ownership | DATA-GOV-001 | Backup setting existed without full retention policy | Recovery and archive components | Formal enterprise policy and role appointment pending |
| Missing reversal contract | DATA-EXP-001 | Expense model only records original posting | Required source, notes, duplicate and idempotency guards | No approved compensating reversal |

### Why No Code Was Added

The remaining gaps are not validation bugs that can be safely patched in isolation. They require decisions about accounting treatment, approval hierarchy, evidence custody, permissions, report behavior, and legal retention. Implementing them here would create a new workflow or business rule, which ERP-OPS-001 expressly prohibits.

## 5. Operational Governance

### Governance Principles

1. Original transaction is a legal record and remains immutable in identity, amount, actor, and original timestamp.
2. Every correction is a new official event linked to the original source.
3. Evidence precedes approval; approval precedes execution; execution precedes certification.
4. Approver and executor must be different people.
5. Finance decides accounting treatment; Owner is accountable; Auditor independently verifies.
6. Data Steward owns the remediation case file and evidence chain, not the financial decision.
7. System Administrator owns recovery and maintenance controls, not business truth.
8. Developer cannot decide treatment or run production mutation; Developer may implement only an approved BA/PATCH.
9. Missing fact is recorded as `unknown`, never inferred as true.
10. Evidence shortage always results in `BLOCKED-EVIDENCE` and GO-LIVE HOLD.

### Existing Capability Boundary

| Capability | Current Behavior | Permitted Use in Remediation |
| --- | --- | --- |
| Purchase cancellation | Only before received/closed; source can be soft-deleted by normal lifecycle | Not for settled historical anomaly |
| Supplier Invoice cancellation | Draft through awaiting payment, blocked by active payment | Only ordinary pre-settlement cancellation |
| Supplier Payment cancellation | Draft or Verified only | Duplicate pre-settlement payment may be cancelled |
| Settled Supplier Payment | Cancellation explicitly rejected | Historical reversal blocked pending BA/PATCH |
| Credit Note cancellation | Existing permission, cancellation ledger, source financial void, Return balance sync, audit | Only still-active CN with complete evidence; never replay old cancelled CN as repair |
| Financial `voidReference` | Internal source-owned service method | Never invoked standalone from console; only source workflow may call it |
| AuditTrailService | Appends current event | May be used only by an approved operational workflow, not a console script |
| ApprovalEngine | Handles registered module/action flows | No remediation action exists; generic request cannot authorize execution |
| DocumentRegistryService | Registers documents generated from valid source | Regenerate official document; cannot adopt arbitrary orphan directly |
| DatabaseBackupService | Creates/verifies/restores authenticated recovery sets | Mandatory pre-execution recovery point; restore is rollback, not remediation |

### Approval Package

Every case submitted for approval must contain:

- Case ID: `ERP-REM-YYYY-NNNN` assigned by the Data Steward register.
- Finding/anomaly type and all source identifiers.
- Freeze timestamp, frozen scope, and responsible custodian.
- RCA and quantified financial/inventory/report impact.
- Evidence index, issuer, received time, byte hash, storage owner, and verification result.
- Proposed treatment with alternatives rejected.
- Capability classification: existing workflow or BA/PATCH required.
- Dry-run expected before/after and invariant checks.
- Finance approval, Owner approval, Auditor review, named executor, and maintenance window.
- Verified recovery set ID and rollback/stop criteria.

Signed approval may be maintained as a controlled company document until an in-application remediation workflow is approved. It does not permit direct SQL, console invocation, or bypassing policy/route/service controls.

## 6. Evidence Matrix

### Evidence Acceptance Standard

| Code | Evidence | Acceptance Criteria | Custodian |
| --- | --- | --- | --- |
| SI | Supplier Invoice | Issuer, number, date, amount, supplier, and line items match source | Procurement / Finance |
| DN | Delivery Note | Supplier, PO, item, qty, date, receiver, and delivery identity match | Warehouse |
| GR | Goods Receipt | Official ERP receipt plus checklist, batch, expiry, actor, and time | Warehouse |
| PP | Payment Proof | Payment number, beneficiary, amount, date, method, and authorization | Finance / Cashier |
| TS | Transfer Slip | Bank reference and beneficiary match payment | Finance |
| BS | Bank Statement | Independent bank source confirms debit/credit and date | Finance |
| CN | Credit Note | Supplier-issued number, value, source invoice/return, status, and cancellation | Procurement / Finance |
| RR | Return Receipt | Supplier receipt/tracking, item, qty, date, and receiving party | Procurement / Warehouse |
| SC | Supplier Confirmation | Signed or verifiable supplier statement of invoice/payment/return balance | Procurement |
| MA | Management Approval | Owner decision, reason, treatment, executor, and date | Owner |
| FA | Finance Approval | Accounting treatment, amounts, accounts, and reconciliation expectation | Finance |
| AA | Audit Approval | Evidence sufficiency, segregation, and no-history-manipulation review | Auditor |
| RP | Recovery Point | Verified authenticated recovery set created immediately before execution | System Administrator |
| RC | Reconciliation Pack | Source-to-financial-to-report comparison before and after | Data Steward / Finance |

Evidence is valid only when readable, attributable, unaltered, relevant, and preserved under legal hold. Screenshots without source identity, editable spreadsheets without issuer verification, chat statements without accountable sender, and recreated files are supporting clues, not primary evidence.

### Case Evidence Requirements

Legend: `M` mandatory, `C` conditional, `-` not primary.

| Case | SI | DN | GR | PP | TS | BS | CN | RR | SC | MA | FA | AA | RP | RC |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Over Settlement | M | C | M | M | M | M | C | - | M | M | M | M | M | M |
| Duplicate Payment | M | - | C | M | M | M | - | - | M | M | M | M | M | M |
| False Paid | M | M | M | M | C | M | C | - | M | M | M | M | M | M |
| Missing Evidence | C | C | C | C | C | C | C | C | C | M | C | M | - | M |
| Missing Audit | C | C | C | C | C | C | C | C | C | M | C | M | C | M |
| Missing Document | C | C | C | C | C | C | C | C | C | M | C | M | C | M |
| Return versus CN | C | C | M | - | - | - | M | M | M | M | M | M | M | M |
| Expense Correction | C | - | - | M | C | C | - | - | C | M | M | M | M | M |
| Payment/Settlement Reversal | M | C | C | M | C | M | C | C | M | M | M | M | M | M |

No case may move from `EVIDENCE-PENDING` when a mandatory evidence cell is missing. Management acceptance may document residual risk but cannot change the result to Certified.

## 7. Decision Matrix

### Master Decision Flow

```text
Anomaly detected
  -> Freeze source chain and open case
  -> Confirm anomaly using read-only reconciliation
     -> Not confirmed: close as false positive with evidence
     -> Confirmed: classify financial, inventory, audit, document, or reporting impact
  -> Mandatory evidence complete?
     -> NO: BLOCKED-EVIDENCE + maintain GO-LIVE HOLD
     -> YES: Finance treatment + Owner approval + Auditor approval
  -> Official capability exists for the exact source state?
     -> NO: BLOCKED-CAPABILITY + approved BA/PATCH + regression + UAT
     -> YES: verified recovery point + named executor + maintenance window
  -> Execute one official action using application route/service workflow
  -> Append actual-time audit event and preserve original history
  -> Reconcile source -> financial -> outstanding -> settlement -> dashboard -> report -> audit
     -> Any mismatch: stop, rollback if execution introduced inconsistency, keep HOLD
     -> Zero mismatch: independent re-certification
```

### Anomaly Decision Table

| Anomaly | Evidence Complete | Existing Capability | Decision |
| --- | --- | --- | --- |
| Over Settlement | No | No historical correction | `BLOCKED-EVIDENCE`; then `BLOCKED-CAPABILITY` |
| Duplicate Payment - Draft/Verified | Yes | SupplierPayment cancellation exists | `CONDITIONAL-EXISTING` with approval and audit |
| Duplicate Payment - Settled | Yes | Settled cancellation rejected | `BLOCKED-CAPABILITY` |
| False Paid | No | No historical Purchase restatement | `BLOCKED-EVIDENCE` and `BLOCKED-CAPABILITY` |
| Missing Evidence | No | Upload/link depends on source state | `BLOCKED-EVIDENCE`; no financial mutation |
| Missing Audit | Yes | No remediation event workflow | `BLOCKED-CAPABILITY`; no synthetic backfill |
| Missing Document with live source | Yes | Official regeneration/registry exists | Regenerate and compare; preserve orphan |
| Missing Document without source | Yes | No orphan adoption workflow | `BLOCKED-CAPABILITY` / legal hold |
| Return versus cancelled CN | No | No already-cancelled historical repair | `BLOCKED-EVIDENCE` and `BLOCKED-CAPABILITY` |
| Dashboard formula mismatch | Source truth confirmed | PATCH lifecycle exists | Correct code only, regression, no data mutation |
| Reporting formula mismatch | Source truth confirmed | PATCH lifecycle exists | Correct query/report code only |
| Expense Correction | Yes | No reversal workflow | `BLOCKED-CAPABILITY` |
| Payment Reversal - pre-settlement | Yes | Existing cancel | Execute existing cancellation |
| Payment Reversal - settled | Yes | No settled reversal | `BLOCKED-CAPABILITY` |
| Active Credit Note Cancellation | Yes | Existing cancellation | Execute existing source workflow |
| Already-cancelled CN mismatch | Yes | Replay is idempotent, not remediation | `BLOCKED-CAPABILITY` |
| Settlement Reversal | Yes | Only source-specific lifecycle | Use exact approved source flow or block; never call `voidReference` standalone |
| Retention Governance | Signed policy | Organizational action | Management adoption; no data mutation |

## 8. RACI Matrix

### Role Definition

The following are company functions, not automatically equivalent to seeded application roles. Finance, Auditor, Data Steward, Warehouse custodian, and System Administrator must be formally appointed by name. Application permissions remain least-privilege and branch-scoped.

Legend: `R` Responsible, `A` Accountable, `C` Consulted, `I` Informed. `A/R` is allowed only for non-execution administration; the remediation approver and production executor must still be different people.

| Activity | Developer | Finance | Procurement | Warehouse | Cashier | Supervisor | Owner | Auditor | Data Steward | Sys Admin |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Detect and register case | I | C | C | C | C | C | I | I | A/R | I |
| Freeze affected source chain | I | R | R | R | C | A | I | I | C | C |
| Collect financial evidence | I | A/R | C | I | R | C | I | C | C | I |
| Collect procurement evidence | I | C | A/R | R | I | C | I | C | C | I |
| Verify physical custody | I | C | C | A/R | I | C | I | C | C | I |
| Technical capability assessment | A/R | C | C | C | I | C | I | C | C | R |
| RCA and treatment proposal | C | A/R | C | C | I | C | I | C | R | I |
| Finance treatment approval | I | A/R | C | C | I | C | I | C | I | I |
| Management approval | I | C | C | C | I | C | A/R | C | I | I |
| Independent evidence approval | I | C | C | C | I | I | I | A/R | R | I |
| Create/verify recovery point | I | I | I | I | I | C | I | C | I | A/R |
| Implement approved BA/PATCH | A/R | C | C | C | I | C | I | C | C | C |
| Execute official financial action | I | R | C | I | C | A | I | C | C | I |
| Execute official return/document action | I | C | R | R | I | A | I | C | C | C |
| Maintain evidence custody register | I | C | C | C | I | I | I | C | A/R | C |
| Post-execution reconciliation | I | A/R | C | C | C | C | I | C | R | I |
| Independent re-certification | I | C | C | C | I | I | I | A/R | R | I |
| GO-LIVE decision | I | C | C | C | I | C | A | R | C | I |

### Finding Approver and Executor Matrix

| Finding | Mandatory Approvers | Permitted Executor after Approval |
| --- | --- | --- |
| DATA-FIN-001 | Finance + Owner + Auditor | Finance operator through approved compensating workflow |
| DATA-FIN-002 | Finance + Procurement + Owner + Auditor | Finance operator through approved payable/restatement workflow |
| DATA-RET-001 | Finance + Procurement + Warehouse + Owner + Auditor | Authorized Return/CN operator through approved workflow |
| DATA-EVD-001 | Domain owner + Data Steward + Auditor | Domain custodian/application operator for official evidence upload |
| DATA-AUD-001 | Auditor + Owner; Finance if financial | Data Steward through approved append-only remediation event |
| DATA-AUD-002 | Auditor + Data Steward + Owner | Data Steward; Sys Admin supplies read-only recovery evidence |
| DATA-DOC-001 | Document owner + Data Steward + Auditor + Owner | Sys Admin quarantine/hash; operator regenerates from source |
| DATA-GOV-001 | Owner + Auditor + legal/compliance authority | Data Steward publishes policy; Sys Admin applies approved settings |
| DATA-EXP-001 | Finance + Owner + Auditor | Finance operator through future compensating reversal workflow |

## 9. Operational Runbook

### Master Runbook

1. **Identify:** Record exact source IDs, amounts, statuses, dates, actors, branch, and anomaly query. Do not edit anything.
2. **Freeze:** Stop further settlement, cancellation, completion, printing, or evidence deletion on the affected chain. Record freeze time and owner.
3. **Open Case:** Data Steward assigns `ERP-REM-YYYY-NNNN` and captures ERP-DATA finding linkage.
4. **Snapshot:** Export read-only source, financial, outstanding, dashboard, report, and audit views with hashes.
5. **Collect Evidence:** Obtain all mandatory evidence from Section 6 directly from accountable issuers.
6. **Confirm Externally:** Obtain supplier/bank/customer confirmation when the anomaly concerns money, delivery, return, or credit.
7. **RCA and Alternatives:** Quantify impact, determine known/unknown facts, and document every rejected correction option.
8. **Capability Gate:** Confirm that an official route/policy/service exists for the exact current status. If not, stop and create BA/PATCH.
9. **Approval:** Finance approves treatment, Owner approves execution, Auditor approves evidence, and executor is named separately.
10. **Recovery Point:** System Administrator creates and verifies an authenticated recovery set immediately before execution.
11. **Execute:** Perform one approved action through the user-facing application workflow. No SQL, console, or standalone internal service call.
12. **Audit:** Record actual actor, actual execution time, case ID, evidence IDs, reason, and official references. Original event is not backdated.
13. **Reconcile:** Compare business source, Financial Record, outstanding, settlement, inventory, dashboard, report, and AuditLog.
14. **Regression:** Run focused tests for affected lifecycle and full regression when source code was changed.
15. **Independent Review:** Auditor and Data Steward verify zero mismatch and complete evidence custody.
16. **Re-certify:** ERP-DATA certification may be rerun only after all case exceptions are closed.

### PO Over-Settlement Runbook

1. Identify PO, GR, invoice, debt, payment, CN, Financial Record, stock movement, dashboard/report, and audit references.
2. Freeze PO8 source chain and prevent further supplier settlement or document state change.
3. Collect supplier invoice and statement.
4. Collect delivery note and ERP Goods Receipt.
5. Collect payment proof and transfer slip.
6. Obtain independent bank statement for the exact beneficiary, date, and amount.
7. Obtain supplier confirmation of amount received and remaining balance.
8. Finance reconstructs the economic timeline and identifies the legally valid settlement.
9. Owner approves proposed compensating treatment; Auditor verifies evidence and segregation.
10. If no approved historical workflow exists, retain `BLOCKED-CAPABILITY`; do not execute.
11. After approved BA/PATCH is deployed, create/verify recovery point and execute the compensating transaction through the application.
12. Reconcile Purchase total Rp222.000 against total valid economic settlement and require over-settlement Rp0.
13. Verify Supplier Invoice, debt, payment, CN, Financial Record, dashboard, report, and audit all reference the remediation case.
14. Run focused financial/procurement regression and full regression for any source change.
15. Auditor signs the reconciliation pack.
16. Re-certify; GO-LIVE HOLD remains until certification PASS.

### Mandatory Stop Conditions

- Mandatory evidence missing or contradictory.
- Supplier/bank cannot confirm money movement.
- Proposed treatment changes original actor/time/amount directly.
- No official workflow for the source state.
- Approver equals executor.
- Recovery set cannot be created or verified.
- Active transaction or attachment reconciliation prevents a clean recovery point.
- Dry-run predicts new orphan, duplicate, negative balance, or report mismatch.
- Any runtime result differs from approved before/after.

## 10. Operational Playbook

### 10.1 Over Settlement

| Item | Procedure |
| --- | --- |
| Gejala | Combined source settlements exceed document grand total. |
| Penyebab | Same liability recognized through multiple source documents or unallocated paid snapshot. |
| Dampak | Duplicate cash out and understated payable. |
| Investigasi | Trace PO -> GR -> Invoice -> Debt -> Payment/CN -> Financial -> Dashboard/Report/Audit. |
| Evidence | SI, GR, PP, TS, BS, SC, FA, MA, AA, RP, RC. |
| Approval | Finance + Owner + Auditor. |
| Executor | Finance operator via approved compensating workflow. |
| Koreksi | New compensating reversal/restatement; original rows unchanged. Current historical capability absent, so block. |
| Validasi | Valid settlement equals document total; no negative outstanding. |
| Regression | Procurement and financial focused; full suite if code changed. |
| Reconciliation | All source/financial/dashboard/report/audit totals identical. |
| Re-certification | Auditor closes only at zero over-settlement and complete evidence. |

### 10.2 Duplicate Payment

| Item | Procedure |
| --- | --- |
| Gejala | Two payments represent one economic bank/cash movement. |
| Penyebab | Replay, duplicate draft, or payment after source already marked paid. |
| Dampak | Duplicate cash out and supplier overpayment. |
| Investigasi | Compare payment references, bank statement, amount/date/beneficiary, invoice allocation, debt payment, and Financial Record. |
| Evidence | SI, PP, TS, BS, SC, FA, MA, AA, RP, RC. |
| Approval | Finance + Owner + Auditor. |
| Executor | Draft/Verified: permitted payment operator; Settled: future reversal workflow. |
| Koreksi | Cancel only Draft/Verified through SupplierPaymentService. Settled duplicate remains blocked pending BA/PATCH. |
| Validasi | One valid payment, correct outstanding, no duplicate Financial Record/economic settlement. |
| Regression | SupplierPayment, SupplierDebt, Financial tests. |
| Reconciliation | Invoice paid/outstanding equals valid bank movement. |
| Re-certification | Close after bank and supplier independently confirm. |

### 10.3 False Paid

| Item | Procedure |
| --- | --- |
| Gejala | Paid amount exists without cash, bank, CN, invoice, or payment source. |
| Penyebab | Legacy input accepted aggregate paid state without allocation. |
| Dampak | Liability omitted and reporting distorted. |
| Investigasi | Check payment channels, supplier statement, invoice, GR, Financial Record allocation, and audit chronology. |
| Evidence | SI, DN, GR, PP/BS if claimed, SC, FA, MA, AA, RP, RC. |
| Approval | Finance + Procurement + Owner + Auditor. |
| Executor | Finance operator only after approved historical restatement capability exists. |
| Koreksi | Create official payable/compensating treatment; never set `paid_amount` directly. |
| Validasi | Paid equals cash + bank + CN; outstanding equals legal liability. |
| Regression | Purchase, Invoice, Debt, Payment, Financial tests. |
| Reconciliation | Supplier statement, ledger, dashboard, and report agree. |
| Re-certification | Requires zero untraceable allocation. |

### 10.4 Missing Evidence

| Item | Procedure |
| --- | --- |
| Gejala | Transaction exists but mandatory external document/reference is absent. |
| Penyebab | Legacy optional attachment/reference or lost custody. |
| Dampak | Business event cannot be independently proven. |
| Investigasi | Inventory all source fields, attachments, registry, print history, storage, backups, and external issuers. |
| Evidence | Certified original/copy from supplier, bank, warehouse, customer, or management. |
| Approval | Domain owner + Data Steward + Auditor; Finance for money evidence. |
| Executor | Custodian collects; operator uploads only through approved source/document workflow. |
| Koreksi | Add verified evidence link as current event; do not alter original transaction facts. If linking unavailable, block capability. |
| Validasi | Hash, issuer, source link, custody, readability, and legal hold verified. |
| Regression | Document/attachment focused only if code changed. |
| Reconciliation | Evidence identifiers appear in case pack and relevant audit event. |
| Re-certification | Missing evidence count must be zero; risk acceptance is not certification. |

### 10.5 Missing Audit

| Item | Procedure |
| --- | --- |
| Gejala | Source row has no row-level business/model audit chronology. |
| Penyebab | Legacy seed/system operation predates authenticated coverage. |
| Dampak | Original actor/time/reason cannot be proven. |
| Investigasi | Review source docs, backups, deployment logs, user assignments, and linked records. |
| Evidence | Source evidence, backup snapshot, release/seed record, signed auditor analysis. |
| Approval | Auditor + Owner; Finance for financial rows. |
| Executor | Data Steward through approved append-only remediation event. |
| Koreksi | Record discovery/remediation at actual time with known/unknown facts. Never recreate original audit event. |
| Validasi | New event states case ID, evidence IDs, actual actor/time, and does not claim unknown original facts. |
| Regression | Audit policy/service focused if workflow code added. |
| Reconciliation | Source remains unchanged; audit pack explains the gap and remediation. |
| Re-certification | Requires auditor acceptance and no fabricated field. |

### 10.6 Missing Document

| Item | Procedure |
| --- | --- |
| Gejala | Registry record lacks file, or storage file lacks registry/source. |
| Penyebab | Generation outside registry, interrupted publication, or legacy storage. |
| Dampak | Unknown owner/version and unreliable document evidence. |
| Investigasi | Hash file, inspect metadata/content, search source/registry/print history/backups. |
| Evidence | File hash, source row, owner statement, backup, official regenerated comparison. |
| Approval | Document owner + Data Steward + Auditor + Owner for adoption/disposal. |
| Executor | Sys Admin quarantines/hashes; authorized operator regenerates from source. |
| Koreksi | Regenerate through DocumentRegistryService when source exists. Do not direct-insert registry or delete orphan. |
| Validasi | Registered PDF exists, source/version/hash metadata consistent, orphan under legal hold. |
| Regression | Document Registry/print/export focused if code changed. |
| Reconciliation | Registry, storage, source, and print audit agree. |
| Re-certification | Every file classified; unresolved orphan remains finding. |

### 10.7 Return versus Credit Note

| Item | Procedure |
| --- | --- |
| Gejala | Return status/balance differs from linked CN status/ledger or physical custody. |
| Penyebab | Legacy cross-lifecycle transition or cancelled CN without Return synchronization. |
| Dampak | Supplier credit and inventory/return state misrepresented. |
| Investigasi | Trace Return item, shipping history, supplier receipt, CN ledger, Financial Record, stock movement, and report. |
| Evidence | GR, RR, CN, SC, warehouse custody, FA, MA, AA, RP, RC. |
| Approval | Procurement + Warehouse + Finance + Owner + Auditor. |
| Executor | Authorized Return/CN operator after official historical treatment exists. |
| Koreksi | Use existing cancellation only for still-active CN. Already-cancelled mismatch requires approved historical workflow. |
| Validasi | One legal CN state, balance equals ledger, Return and stock/report agree. |
| Regression | CreditNote, ReturnOrder, Financial, Inventory tests. |
| Reconciliation | Return -> CN -> financial -> stock -> dashboard/report -> audit. |
| Re-certification | Zero Return/CN mismatch and verified custody. |

### 10.8 Dashboard Mismatch

| Item | Procedure |
| --- | --- |
| Gejala | Dashboard metric differs from official source query for identical filters. |
| Penyebab | Wrong value column, status scope, date field, branch filter, or duplicate join. |
| Dampak | Operational/management decisions use incorrect KPI. |
| Investigasi | Define metric owner, execute read-only source query, compare filters and aggregation. |
| Evidence | Query definition, source extract, dashboard response, filter/time/branch snapshot. |
| Approval | Business owner + Data Steward; Finance if monetary; Auditor for certification. |
| Executor | Developer through approved PATCH when formula code is wrong. |
| Koreksi | Correct dashboard query only; never alter source data to match dashboard. |
| Validasi | Dashboard equals source for empty/small/large and branch/date/status cases. |
| Regression | Dedicated dashboard tests and affected reporting tests. |
| Reconciliation | KPI and source aggregate identical. |
| Re-certification | Zero dashboard mismatch. |

### 10.9 Reporting Mismatch

| Item | Procedure |
| --- | --- |
| Gejala | Report/export total differs from official source or dashboard under same semantics. |
| Penyebab | Filter/source mismatch, stale owner, double join, or status exclusion. |
| Dampak | Financial/operational reports and audit exports become unreliable. |
| Investigasi | Compare report query, source document, Financial Record, dashboard definition, and export rows. |
| Evidence | Query/filter definition, source extract, report/export, expected reconciliation. |
| Approval | Report owner + Finance for monetary report + Auditor. |
| Executor | Developer via approved PATCH for code issue. |
| Koreksi | Fix report query/format only. If source data is wrong, route to financial remediation and keep report unchanged. |
| Validasi | Preview, PDF, Excel, totals, filters, and audit registry match. |
| Regression | Report, export, dashboard, and source lifecycle tests. |
| Reconciliation | Source = dashboard = report = export. |
| Re-certification | Zero report mismatch across required filters. |

### 10.10 Expense Correction

| Item | Procedure |
| --- | --- |
| Gejala | Posted Operational Expense has wrong amount, category, method, or source. |
| Penyebab | Human input error; current workflow has no correction action. |
| Dampak | Expense/cash reporting wrong with no governed correction path. |
| Investigasi | Verify original source, payment proof, duplicate references, Financial Record, and report impact. |
| Evidence | Original expense, payment/bank evidence, correction reason, FA, MA, AA, RP, RC. |
| Approval | Finance + Owner + Auditor. |
| Executor | Finance operator through future compensating reversal workflow. |
| Koreksi | New reversal plus corrected posting linked to original; original immutable. Current execution blocked. |
| Validasi | Net expense and cash effect correct; links and audit complete. |
| Regression | FinancialRecording, report, dashboard, idempotency tests. |
| Reconciliation | Original + reversal + corrected posting = legal economic result. |
| Re-certification | Approved workflow and executable scenario must PASS. |

### 10.11 Payment Reversal

| Item | Procedure |
| --- | --- |
| Gejala | Payment must be withdrawn because bank rejection, wrong beneficiary, duplicate, or legal cancellation. |
| Penyebab | Event after creation or erroneous payment instruction. |
| Dampak | Cash, payable, invoice, and supplier statement diverge. |
| Investigasi | Determine payment status, bank finality, invoice/debt allocation, and Financial Record. |
| Evidence | SI, PP, TS, BS, SC, FA, MA, AA, RP, RC. |
| Approval | Finance + Owner + Auditor. |
| Executor | Draft/Verified: payment operator; Settled: future reversal workflow. |
| Koreksi | Existing cancel only before settlement. Settled reversal must create compensating event, not delete payment. |
| Validasi | Bank movement, payable, invoice, and payment status agree. |
| Regression | SupplierPayment, Debt, Invoice, Financial tests. |
| Reconciliation | Payment/reversal net equals bank and supplier statement. |
| Re-certification | Zero unsupported payment and complete audit. |

### 10.12 Credit Note Cancellation

| Item | Procedure |
| --- | --- |
| Gejala | Supplier legally cancels an active CN or CN was registered incorrectly. |
| Penyebab | Supplier cancellation, duplicate issuance, wrong value/source, or expired legal validity. |
| Dampak | Supplier credit and Return settlement can be overstated. |
| Investigasi | Confirm CN active status, ledger balance, usage, Return source, supplier document, and Financial Record. |
| Evidence | CN original/cancellation, SC, Return evidence, FA, MA, AA, RP, RC. |
| Approval | Finance + Procurement + Owner + Auditor. |
| Executor | Authorized user with CN permission and branch access. |
| Koreksi | For active unused/remaining CN, use existing cancellation route with mandatory operational reason/evidence. Do not replay already-cancelled CN as repair. |
| Validasi | Cancellation ledger balance zero, Return balance sync, financial source status, and audit event correct. |
| Regression | CreditNote and ReturnOrder cancellation/idempotency tests. |
| Reconciliation | CN ledger -> Return -> financial -> dashboard/report -> audit. |
| Re-certification | Zero CN/Return mismatch and supplier confirmation. |

### 10.13 Settlement Reversal

| Item | Procedure |
| --- | --- |
| Gejala | A posted settlement must be economically reversed after finalization. |
| Penyebab | Source cancellation, duplicate settlement, bank reversal, or approved business correction. |
| Dampak | Cash, payable/receivable, source status, and reports may diverge. |
| Investigasi | Identify exact source-owned lifecycle and every Financial Record/reference affected. |
| Evidence | Source document, settlement/payment proof, bank, counterparty confirmation, FA, MA, AA, RP, RC. |
| Approval | Finance + Owner + Auditor; domain owner consulted. |
| Executor | Source workflow operator; never System Administrator or console user. |
| Koreksi | Use exact approved source cancellation/reversal if it exists. Never invoke `voidReference` standalone. Otherwise BA/PATCH required. |
| Validasi | Original remains traceable, compensating effect correct, no duplicate or orphan. |
| Regression | Source lifecycle, FinancialRecording, dashboard/report, audit tests. |
| Reconciliation | Net settlement equals legal bank/counterparty outcome. |
| Re-certification | Zero settlement mismatch and independent sign-off. |

## 11. Historical Data Policy

### Mandatory Company Policy

| Policy Area | Rule |
| --- | --- |
| Original Transaction | Immutable in identity, original values, original actor, and original timestamp |
| Correction | New compensating transaction or approved source lifecycle event |
| Financial Record | Amount/identity immutable; status transition only through approved source workflow; otherwise new compensating record |
| Audit Event | Append-only and mandatory for discovery, approval, execution, reconciliation, and certification |
| Missing Historical Fact | Stored/documented as `unknown`; never inferred |
| Backdate | Forbidden |
| Original Actor Change | Forbidden |
| Original Timestamp Change | Forbidden |
| Historical Delete | Forbidden |
| Direct SQL/Console Mutation | Forbidden |
| Synthetic Audit | Forbidden |
| Source Relationship Rewrite | Forbidden without an approved source-owned workflow and evidence |
| Recovery Restore | Rollback/recovery only; never used to make an anomaly disappear |
| Evidence | Verified, hashed, source-linked, access-controlled, and under custody log |
| Legal Hold | Mandatory for every open remediation case and related orphan file |
| Registry Adoption | Only through an approved workflow; filename inference is insufficient |
| Retention | Follow management-approved, jurisdiction-aware schedule; open cases cannot be pruned |
| Risk Acceptance | May document residual risk but cannot produce Data Certification PASS |
| Segregation | Requester, approver, executor, and certifier roles separated |

### Provisional Retention Rule

Until a legal/compliance-approved schedule is adopted, all records and files linked to ERP-DATA-001 findings remain under indefinite remediation legal hold. The existing 30-day backup retention setting is not a document/audit retention policy and must not be applied to delete case evidence.

## 12. Remediation Safety Rule

### Prohibited Actions

- SQL `UPDATE`, `DELETE`, `INSERT`, stored procedure, or database client correction.
- `artisan tinker`, one-off PHP, queue job, seeder, migration, or direct model mutation for historical repair.
- Calling internal services such as `voidReference`, `AuditTrailService::record`, or `forceFill` from a console as an operational shortcut.
- Editing original Financial Record amount, source, actor, date, or audit note manually.
- Backdating remediation or impersonating the original actor.
- Creating attachment paths, registry rows, approval rows, or AuditLog rows without source evidence.
- Deleting orphan documents before classification and approved retention decision.
- Restoring an old backup merely to remove a valid later transaction.
- Combining approver and executor roles.
- Continuing after any stop condition or unexpected reconciliation difference.

### Required Controls Before Execution

- Case is frozen and uniquely identified.
- Mandatory evidence is complete and independently verified.
- Existing capability for exact source state is documented.
- Finance, Owner, and Auditor approvals are signed.
- Executor and maintenance window are named.
- Recovery set is newly created, verified, and stored separately.
- Expected before/after, idempotency, rollback, and stop criteria are approved.
- No unrelated active transaction is running on affected sources.

### Required Controls During and After Execution

- Use authenticated application UI/API route and least-privilege user only.
- Execute one case/action at a time.
- Capture response, generated document/reference, actual time, and actor.
- Do not retry manually unless official idempotency/replay behavior is confirmed.
- Reconcile immediately; freeze remains until independent sign-off.
- If the action creates unexpected inconsistency, stop and invoke approved recovery procedure.
- Preserve all before/after extracts and logs under the case ID.

## 13. Governance Recommendation

### Current Governance Assessment

| Governance Domain | Current Assessment | Reason |
| --- | --- | --- |
| Financial Governance | PARTIAL | New posting controls are strong; historical/settled reversal absent |
| Audit Governance | PARTIAL | Append coverage exists; remediation/tombstone flow absent |
| Document Governance | PARTIAL | Source registry/versioning exists; evidence mandate and orphan adoption absent |
| Retention Governance | NOT ADEQUATE | Only backup retention is configured |
| Approval Governance | PARTIAL | ApprovalEngine exists but no remediation matrix/execution and no finance/auditor system role mapping |
| Data Governance | PARTIAL | Integrity and ownership guards exist; legal hold/case register not systemized |

### Priority Recommendations

| Priority | Recommendation | Change Governance Required |
| --- | --- | --- |
| P0 | Management formally adopts this runbook and appoints Finance, Auditor, Data Steward, and Sys Admin by name | Signed governance approval |
| P0 | Freeze ERP-DATA affected chains and open case files | Operational decision |
| P0 | Collect supplier, bank, receiving, return, CN, and audit evidence | Operational execution |
| P1 | BA for historical remediation case, append-only event, evidence index, segregation, and approval lifecycle | BA + architecture/security review |
| P1 | PATCH/BA for settled Supplier Payment compensating reversal | Accounting + workflow approval |
| P1 | PATCH/BA for Operational Expense reversal/corrected reposting | Accounting + workflow approval |
| P1 | BA for conditional mandatory invoice/receipt/noncash payment evidence | Business/API validation approval |
| P1 | BA for tombstone/hard-delete and system actor audit governance | Audit/data governance approval |
| P1 | BA for controlled orphan evidence adoption/quarantine registry | Document/retention approval |
| P2 | Approve jurisdiction-aware retention matrix and legal-hold override | Legal/compliance approval |
| P2 | Add independent recertification package/export after approved workflow exists | Reporting/document approval |

No recommendation in this section is authorized for implementation by ERP-OPS-001 alone.

## 14. Future Prevention

### Current Prevention Coverage

| Risk | Current Control | Adequacy |
| --- | --- | --- |
| New Purchase false paid/over-settlement | Traceable cash/bank/CN allocation guard | SUFFICIENT for validated application path |
| Duplicate source financial posting | Source/type lock and idempotency | SUFFICIENT |
| Supplier Payment overpayment/replay | Outstanding and source validation | SUFFICIENT for new flow |
| Draft/Verified payment cancellation | Permission, branch, status history, audit | SUFFICIENT |
| Settled payment reversal | Explicitly blocked | SAFE BLOCK, but operational capability missing |
| Duplicate CN from Return | One Return-one CN guard and row lock | SUFFICIENT |
| New CN cancellation Return balance | Cancellation ledger and Return sync | SUFFICIENT |
| Dashboard Supplier Return value | Official `subtotal` source and regression | SUFFICIENT |
| Operational Expense duplicate/source | Required source/notes and idempotency | SUFFICIENT for creation |
| Expense correction | No workflow | INSUFFICIENT / SAFE BLOCK |
| External evidence | Optional fields/uploads | INSUFFICIENT |
| Authenticated user audit | Global/business audit events | SUBSTANTIAL |
| Seed/system/hard-delete audit | Actor/event coverage not guaranteed | INSUFFICIENT |
| Source-generated documents | Registry, version, storage, print audit | SUFFICIENT |
| Orphan document adoption | No workflow | INSUFFICIENT / SAFE BLOCK |
| Remediation approval | No registered action/executor | INSUFFICIENT / SAFE BLOCK |

### Minimal-Change Direction

Future changes must reuse ApprovalEngine, AuditTrailService, FinancialRecordingService, DocumentRegistryService, AttachmentLifecycleService, DatabaseBackupService, existing policies, and source domain services. A new engine is neither required nor allowed. Nevertheless, source-specific workflow and approval contracts must be formally designed before coding; reuse does not justify calling existing internal methods outside their intended lifecycle.

### No Source Change Decision

ERP-OPS-001 makes no source change. Making attachments mandatory, adding reversal endpoints, registering remediation approval actions, or adopting orphan files would alter validation/API/workflow/business governance and therefore requires separate approved documentation.

## 15. Certification Checklist

### Per-Case Closure Checklist

| Gate | Required Result |
| --- | --- |
| Case and source IDs complete | YES |
| Freeze recorded | YES |
| RCA covers cause, impact, risk, and alternatives | YES |
| Mandatory evidence complete and verified | YES |
| Known/unknown facts explicit | YES |
| Finance treatment approved | YES |
| Owner approval | YES |
| Auditor approval | YES |
| Approver and executor separated | YES |
| Official capability exists for exact state | YES |
| Verified recovery point | YES |
| No SQL/console/synthetic audit | YES |
| Original values/actor/time/history preserved | YES |
| Official action and actual-time audit recorded | YES |
| Source/financial/outstanding/settlement reconciliation | ZERO MISMATCH |
| Inventory/dashboard/report/audit reconciliation | ZERO MISMATCH |
| Focused regression | PASS |
| Full regression when source changed | PASS |
| Independent re-certification | PASS |

### ERP-OPS-001 Framework Gate

| Quality Gate | Result |
| --- | --- |
| All nine ERP-DATA findings have official runbook treatment | PASS |
| All required anomaly types have decision/playbook treatment | PASS |
| Evidence requirements documented | PASS |
| Approval and capability gates clear | PASS |
| RACI complete | PASS |
| Historical Data Policy defined | PASS |
| SQL correction prohibited | PASS |
| History manipulation prohibited | PASS |
| Synthetic audit prohibited | PASS |
| Business rule changed | NO |
| Workflow changed | NO |
| Accounting recognition changed | NO |
| Database/API/engine changed | NO |
| Historical data mutation | NONE |
| ERP-OPS-001 Operational Framework | **PASS** |
| ERP-DATA-001 Active Data Certification | **FAIL / NOT CERTIFIED** |
| Production Readiness | **NO / GO-LIVE HOLD** |

## 16. Final Recommendation

ERP-OPS-001 should be adopted as the mandatory company procedure before any historical remediation attempt. Its immediate operational effect is governance, freeze, evidence collection, decision control, and segregation of duties. It is not authorization to mutate historical data.

Recommended next sequence:

1. Owner signs ERP-OPS-001 and appoints named Finance, Auditor, Data Steward, and System Administrator functions.
2. Data Steward opens one case for every open ERP-DATA finding and maintains legal hold.
3. Procurement, Warehouse, Finance, and System Administrator collect primary evidence without changing active data.
4. Finance and Auditor decide whether each case has sufficient evidence.
5. Cases without evidence remain `BLOCKED-EVIDENCE` and GO-LIVE HOLD.
6. Cases without an official capability receive separate BA/PATCH; no workaround is permitted.
7. Only deployed, tested, and approved application workflows may execute remediation.
8. Reconciliation and independent ERP-DATA re-certification follow every completed treatment.
9. Production status may change only when open Critical/High/Medium findings are zero and Active Data Certification is PASS.

### Final Decision

| Dimension | Decision |
| --- | --- |
| Operational Remediation Framework Complete | YES |
| Every ERP-DATA Finding Has Procedure | YES |
| Evidence/Decision/RACI Defined | YES |
| Historical Data Changed | NO |
| Source Code Changed | NO |
| ERP-OPS-001 Status | **PASS** |
| Active Data Certified | **NO** |
| Production Ready | **NO** |
| Release Status | **GO-LIVE HOLD** |

**Final statement: ERP-OPS-001 provides a safe path to remediation, but it does not convert missing evidence into truth or GO-LIVE HOLD into PASS.**
