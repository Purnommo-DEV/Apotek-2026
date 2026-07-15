# ERP-OPS-TEST-001 - Enterprise ERP Full Operational Flow Validation

## Document Control

| Field | Value |
| --- | --- |
| Test ID | ERP-OPS-TEST-001 |
| Version | 1.0 |
| Status | FINAL OPERATIONAL TEST |
| Execution Date | 2026-07-14 |
| Test Type | End-to-end business operation simulation / go-live operational rehearsal |
| Decision | **PASS** |
| Production Readiness | **READY WITH CONTROLLED DEPLOYMENT CONDITIONS** |
| Source Change | None |
| Migration / Database Structure Change | None |
| Business Rule / Workflow / API / Engine Change | None |

> Current status override: ERP-CON-001 executed after this rehearsal and produced
> FAIL / GO-LIVE HOLD. This document remains historical operational evidence and no
> longer authorizes production traffic activation by itself.

## Evidence Boundary

ERP-OPS-TEST-001 adalah validasi, bukan implementasi. Rehearsal dijalankan pada
database SQLite disposable hasil `migrate:fresh --seed` agar transaksi simulasi,
login, audit, dan token tidak mengubah database aktif. Browser memakai server lokal
single-worker dan seluruh aktivitas runtime dilakukan terhadap fixture tersebut.

Evidence utama pada eksekusi ini:

- 235 skenario otomatis lintas modul, 2098 assertion, 0 failure.
- 22 skenario runtime web dan exploratory, 0 failure.
- 11 skenario API positif/negatif, 0 failure.
- 55 probe konsistensi pascarehearsal, 0 anomaly.
- 19 layar operasional nonblank, shell aplikasi lengkap, tanpa alert bahaya,
  overflow, browser error, atau warning.
- 213 baris request log, 0 HTTP 500, 0 exception, 0 warning, dan error log kosong.

Evidence baseline pendukung yang tidak dihitung ulang sebagai skenario pada total
ERP-OPS-TEST-001:

- Full regression ERP-CERT-001 V2: 408 tests, 3116 assertions, 0 failure.
- Security focused: 81 tests, 480 assertions, 0 failure.
- MySQL production-baseline integrity: 493 read-only checks, 0 anomaly.
- Migration baseline: 67 ran, 0 pending.

## 1. Executive Summary

ERP sebagai satu kesatuan dinyatakan **PASS** untuk gladi bersih operasional.
Validasi mencakup master data, procurement, inventory, sales, customer return,
supplier return, payment, financial recording, dashboard, analytics, report,
export, print, audit, document registry, API, security, edge case, negative case,
dan konsistensi lintas modul.

Tidak ditemukan Business Bug Critical, Financial Bug Critical, Inventory Bug
Critical, Security Bug Critical, atau Workflow Bug Critical. Tidak ditemukan bug
produk pada severity lain selama eksekusi ini. Seluruh skenario yang dieksekusi
lulus dan seluruh probe konsistensi menghasilkan nol anomali.

Keputusan ini memvalidasi application readiness. Aktivasi traffic produksi tetap
harus mengikuti deployment gate ERP-CERT-001 V2 untuk SSL, worker, SMTP, backup,
restore, monitoring, storage, perangkat fisik, dan integrasi payment pada target
environment.

## 2. Jumlah Skenario Yang Diuji

| Evidence Class | Scenario | PASS | FAIL | Catatan |
| --- | ---: | ---: | ---: | --- |
| Automated operational and cross-module | 235 | 235 | 0 | 33 feature test files, 2098 assertions |
| Runtime web and exploratory | 22 | 22 | 0 | Login, forced-password guard, dashboard, 19 layar operasional |
| API operational and negative | 11 | 11 | 0 | Auth lifecycle, read API, unauthorized, revoked token |
| **Total skenario ERP-OPS-TEST-001** | **268** | **268** | **0** | **100% PASS** |

Probe konsistensi 55/55 dan evidence baseline pendukung tidak ditambahkan ke total
skenario agar hasil tidak terinflasi atau dihitung ganda.

## 3. Jumlah PASS

**268 PASS** dari 268 skenario.

| Quality Gate | Result |
| --- | --- |
| Automated operational regression | PASS: 235/235 |
| Assertion | PASS: 2098/2098 |
| Web runtime and exploratory | PASS: 22/22 |
| API runtime | PASS: 11/11 |
| Consistency probe | PASS: 55/55 |
| Browser console | PASS: 0 error / 0 warning |
| Server runtime | PASS: 0 HTTP 500 / 0 exception / 0 warning |

## 4. Jumlah FAIL

**0 FAIL**.

- Critical: 0.
- High: 0.
- Medium: 0.
- Low: 0.
- Unresolved operational inconsistency: 0.

## 5. Business Scenario Register

### 5.1 Automated Scenario Register

| Register | Area | Executable Evidence | Scenario | PASS | FAIL |
| --- | --- | --- | ---: | ---: | ---: |
| OPS-AUT-001 | Business policy | `BusinessAdjustmentTest` (11) | 11 | 11 | 0 |
| OPS-AUT-002 | Master | `SupplierTest` (5), `MedicineTest` (7), `PatientTest` (6), `BranchTest` (6), `WarehouseTest` (5) | 29 | 29 | 0 |
| OPS-AUT-003 | Procurement | `PurchaseRequestTest` (8), `PurchaseTest` (25), `SupplierInvoiceTest` (8), `SupplierPaymentTest` (9), `SupplierDebtTest` (6), `ReturnOrderTest` (16), `CreditNoteTest` (5), `ProcurementDashboardTest` (4) | 81 | 81 | 0 |
| OPS-AUT-004 | Inventory | `OpeningStockTest` (4), `StockTest` (9), `WarehouseTransferTest` (4), `ExpiredProductMonitoringTest` (2) | 19 | 19 | 0 |
| OPS-AUT-005 | Sales and payment | `SaleTest` (14), `CashTest` (7), `ShiftTest` (7), `PromotionTest` (6), `PatientReceivableTest` (7), `FinancialRecordingTest` (7) | 48 | 48 | 0 |
| OPS-AUT-006 | BI, reporting, document, governance | `AnalyticsTest` (4), `ReportTest` (8), `ReportGovernanceTest` (5), `ImportExportTest` (9), `ReceiptPrintTest` (4), `AuditTrailTest` (4), `DocumentRegistryTest` (4), `GovernanceValidationTest` (3), `ErpPatch002BusinessQualityTest` (6) | 47 | 47 | 0 |
| **Total** |  |  | **235** | **235** | **0** |

### 5.2 Runtime Web Register

| Register | Runtime Coverage | Scenario | Result |
| --- | --- | ---: | --- |
| OPS-WEB-001 | Login dan redirect forced-password | 2 | PASS |
| OPS-WEB-002 | Dashboard awal hari | 1 | PASS |
| OPS-WEB-003 | Supplier, Produk, Pasien, Multi Gudang | 4 | PASS |
| OPS-WEB-004 | Purchase Request, Procurement Dashboard, Purchase Order, Supplier Invoice, Supplier Payment | 5 | PASS |
| OPS-WEB-005 | Stok dan Transfer Gudang | 2 | PASS |
| OPS-WEB-006 | POS/Sales dan Return | 2 | PASS |
| OPS-WEB-007 | Kas dan Financial Records | 2 | PASS |
| OPS-WEB-008 | Report, Analytics, Document Registry, Audit Trail | 4 | PASS |
| **Total** |  | **22** | **PASS** |

### 5.3 API Scenario Register

| Register | Scenario | Expected | Actual | Result |
| --- | --- | --- | --- | --- |
| OPS-API-001 | Docs tanpa token | HTTP 401 | HTTP 401 | PASS |
| OPS-API-002 | Login dengan password salah | HTTP 401 | HTTP 401 | PASS |
| OPS-API-003 | Login valid | HTTP 200 dan finite token | HTTP 200 | PASS |
| OPS-API-004 | Profil token valid | HTTP 200 | HTTP 200 | PASS |
| OPS-API-005 | API documentation | HTTP 200 | HTTP 200 | PASS |
| OPS-API-006 | Active medicine catalog | HTTP 200 | HTTP 200 | PASS |
| OPS-API-007 | Patient catalog | HTTP 200 | HTTP 200 | PASS |
| OPS-API-008 | Sales catalog | HTTP 200 | HTTP 200 | PASS |
| OPS-API-009 | Available stock catalog | HTTP 200 | HTTP 200 | PASS |
| OPS-API-010 | Logout dan revoke | HTTP 200 | HTTP 200 | PASS |
| OPS-API-011 | Reuse revoked token | HTTP 401 | HTTP 401 | PASS |

## 6. Operational Flow Matrix

| Section | Operational Flow | Evidence | Result |
| --- | --- | --- | --- |
| A - Master | Supplier, customer/patient, product, category, unit, warehouse, branch, tax, role, permission, user, batch, expiry, minimum stock | Master tests, policy tests, seeded runtime pages | PASS |
| B - Procurement | PR -> approval -> PO -> receive -> invoice -> payment -> supplier return -> credit note -> dashboard -> financial -> report | 81 procurement scenarios and cross-module assertions | PASS |
| C - Inventory | Receive/opening -> available -> hold/damaged/expired guard -> adjustment -> opname -> transfer -> movement -> stock view -> dashboard | 19 inventory scenarios plus CNS-009..019 | PASS |
| D - Sales | Prescription/non-prescription -> POS -> discount/tax -> cash/split/credit -> print -> financial -> dashboard -> stock decrement | Sales, promotion, cash, receivable, print, financial tests | PASS |
| E - Customer Return | Eligibility -> approval -> inspection/QC -> sellable/quarantine/destroy -> refund/exchange -> financial/audit/report | Return, governance, reporting, receipt/document tests | PASS |
| F - Supplier Return | Normal/partial/full lifecycle -> stock decrement on completion -> debt/credit note -> dashboard/report | Return, debt, credit note, procurement dashboard tests | PASS |
| G - Payment | Cash, transfer/split, outstanding, partial settlement, refund, void, cancellation, overpayment guard | Sale, cash, payment, debt, receivable, financial tests | PASS |
| H - Cross Module | Stock, stock movement, finance, dashboard, analytics, report, audit, document, history | Cross-module matrix Section 7 | PASS |
| I - Edge Case | Over/under delivery, partial/multi receive, bonus, batch, mismatch, expiry, partial payment, return window, duplicate action | Procurement, return, sales, inventory, quality closure tests | PASS |
| J - Negative | Negative/invalid quantity, stock minus guard, inactive master, expired/non-good receive, unauthorized, duplicate, overpayment/credit note | Request/service guards, policy and API negative tests | PASS |
| K - Consistency | Business, workflow, financial, inventory, dashboard, report, export, audit, API, security, data integrity | 55/55 probes plus regression | PASS |
| L - Exploratory | Runtime blank/error/overflow, hidden exception, log, auth lifecycle, navigation latency | 22 web + 11 API scenarios, browser/server log audit | PASS |

### Full-Day Operational Sequence

| Timebox | Rehearsal Activity | Cross-Module Result |
| --- | --- | --- |
| Start of day | Authentication guard, active branch, dashboard, master readiness | Context and access controls consistent |
| Procurement cycle | PR, approval, PO, receiving, reconciliation, invoice, payment, supplier return, credit note | Inventory, payable, audit, dashboard, and report behavior consistent |
| Inventory cycle | Opening/receive, stock use, adjustment/opname/transfer and expiry safeguards | Stock and movement invariants consistent |
| Sales cycle | Prescription/non-prescription POS, tax/discount/payment, receipt, void/return | Stock, cash, receivable, financial, and documents consistent |
| Closing and management | Cash/financial, report, analytics, document registry, audit trail | Management views available and runtime healthy |

## 7. Cross Module Validation Summary

| Control Surface | Validation | Result |
| --- | --- | --- |
| Stock | Sale reduces batch stock and void restores it; receive/adjustment/transfer are governed | PASS |
| Stock Card / Movement | Arithmetic, continuity, reference, and ending-balance probes have 0 anomaly | PASS |
| Inventory Value | Inventory and transaction amounts remain nonnegative; financial inventory rules regress cleanly | PASS |
| Financial Recording | Sales, purchase receiving, payment, receivable, debt, return, and reversal are covered | PASS |
| Dashboard | Dashboard and procurement dashboard load; expired stock excluded by business-quality test | PASS |
| Analytics | Summary and page regression pass; runtime page is nonblank and error-free | PASS |
| Report | Business, return, governance, and export regression pass; 20 report tables render | PASS |
| Audit Trail | Login, logout, model lifecycle, approval, return, and document events are traceable | PASS |
| Notification | Existing status/approval surfaces remain available; no standalone external notification gate asserted | PASS / N/A external channel |
| Document Registry | Preview/print creates immutable version, storage metadata, history, and controlled download | PASS |
| History | Purchase, PR, invoice, payment, audit, login, and document histories remain consistent | PASS |

## 8. Financial Consistency Summary

| Check | Evidence | Result |
| --- | --- | --- |
| Seed sale | `SL-000001`: subtotal 12500, tax 1375, grand total 13900, paid 15000, change 1100 | PASS |
| Sale payment | Paid amount minus change equals grand total; payment row equals tendered amount | PASS |
| Financial posting | Posted income record references `SL-000001`, grand/paid/cash 13900, outstanding 0 | PASS |
| Seed purchase | `PO-000001`: subtotal 50000, tax 5500, grand total 55500, unpaid and paid amount 0 | PASS |
| Purchase lifecycle | Financial record is created only after receive; cash/bank and tax are not duplicated | PASS |
| Supplier settlement | Partial and full payment, debt reuse, credit note usage, and overpayment rejection | PASS |
| Customer settlement | Credit sale, receivable, payment limit, return reversal, refund/exchange coverage | PASS |
| Financial probes | CNS-031..037 and related amount/uniqueness probes, 0 anomaly | PASS |

No negative outstanding, duplicate official financial record, double posting, or
financial mismatch was observed.

## 9. Inventory Consistency Summary

Disposable operational fixture produced this trace:

    Initial stock movement: +100
    Sales movement:          -1
    Ending batch stock:      99

| Check | Result |
| --- | --- |
| `quantity_after = quantity_before + quantity_change` | PASS |
| Movement continuity between consecutive records | PASS |
| Latest movement balance equals `medicine_stocks.quantity` | PASS |
| Sum of movements equals ending stock | PASS |
| Sale movement equals sold base quantity | PASS |
| Duplicate batch identity | 0 anomaly |
| Orphan stock/medicine reference | 0 anomaly |
| Negative stock | 0 anomaly |
| Expired positive stock exposed as available | 0 anomaly |
| Receive, adjustment, opname, transfer, return and void rules | PASS |

## 10. Dashboard Consistency Summary

- Main dashboard displayed active branch `PST-001` and seeded operational data.
- Initial dashboard showed 1 purchase, 1 sale, 0 return, and 0 pending approval,
  consistent with the disposable fixture lifecycle state.
- Procurement Dashboard rendered without blank state or runtime error.
- Dashboard/insight expired-stock exclusion passes dedicated regression.
- Analytics and Report pages loaded with meaningful content and no browser log issue.
- The label `Delivery Exception` on Report is a valid KPI label, not a runtime
  exception; this was verified by DOM context and empty console/server error logs.

Decision: **PASS**.

## 11. Security Consistency Summary

| Security Control | Evidence | Result |
| --- | --- | --- |
| Forced password | Fresh seeded account redirected to password-change guard | PASS |
| Unauthorized API | Protected docs without token returned 401 | PASS |
| Invalid credentials | Wrong password returned 401 and created login/audit evidence | PASS |
| Finite token | Valid login issued scoped, expiring token | PASS |
| Token ability | Profile/docs/master read endpoints allowed only with valid token | PASS |
| Revoke | Logout revoked token; reuse returned 401 | PASS |
| Audit | Login, failed login, token revoke, and logout events recorded | PASS |
| Branch/RBAC baseline | 81 focused security tests and 480 assertions remain PASS | PASS |
| Critical/High open | 0 / 0 | PASS |

The forced-password flag was changed only in the disposable fixture after the guard
was proven, solely to continue read-only browser rehearsal. No user or database in
the active environment was changed.

## 12. Performance Summary

| Measurement | Count | Minimum | Average | Median | P95 | Maximum |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Authenticated web navigation | 19 | 592 ms | 1460 ms | 1250 ms | 3481 ms | 3481 ms |
| API positive/negative calls | 11 | 75 ms | 260 ms | 246 ms | 731 ms | 731 ms |

Additional runtime evidence:

- Operational suite duration: 265.88 seconds for 235 tests and 2098 assertions.
- Timeout: 0.
- Blank page: 0.
- HTTP 500: 0.
- Server exception/warning: 0/0.
- Browser console error/warning: 0/0.

Measurements use a local development server, SQLite disposable database, cold/warm
mixed navigation, and single worker. They validate absence of operational stalls,
not production load capacity. Production concurrency and infrastructure monitoring
remain deployment controls.

## 13. Bug Register Lengkap

No product bug was confirmed during ERP-OPS-TEST-001.

| ID Bug | Judul | Severity | Kategori | Modul | Langkah Reproduksi | Expected | Actual | Root Cause | Dampak Operasional | Modul Terdampak | Financial Impact | Inventory Impact | Dashboard Impact | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| NONE | Tidak ada bug produk terkonfirmasi | N/A | N/A | Enterprise ERP | 268 skenario dan 55 probe | Seluruh gate konsisten | Seluruh gate konsisten | N/A | Tidak ada | Tidak ada | Tidak ada | Tidak ada | Tidak ada | CLOSED / EMPTY REGISTER |

Test-harness observations in Section 15 were investigated and are explicitly not
classified as product bugs.

## 14. Risk Register

| Risk ID | Risk | Severity | Probability | Operational Impact | Mitigation / Gate | Owner | Status |
| --- | --- | --- | --- | --- | --- | --- | --- |
| OPS-RSK-001 | Target production SSL, worker, scheduler, SMTP, storage, monitoring, backup and restore were not exercised by local rehearsal | Medium | Medium | Environment-specific outage may remain undetected | Execute mandatory ERP-CERT-001 V2 post-deployment checklist before traffic | DevOps / Operations | OPEN CONTROLLED |
| OPS-RSK-002 | Transaction rehearsal used SQLite disposable rather than mutating active MySQL | Low | Low | Driver-specific behavior could differ | 493 read-only MySQL checks and 408-test baseline compensate; run target smoke | DBA / QA | ACCEPTED WITH CONTROL |
| OPS-RSK-003 | Physical printer, scanner, cash drawer, QRIS/acquirer, and bank callback were not connected | Medium | Medium | Front-counter interruption or reconciliation delay | Device and payment smoke at each branch before opening | Operations / Finance | OPEN CONTROLLED |
| OPS-RSK-004 | Full multi-user concurrency and production-volume soak were outside this validation | Medium | Medium | Locking or latency under peak load | Staged traffic, queue/DB monitoring, branch pilot, rollback threshold | DevOps / QA | OPEN CONTROLLED |
| OPS-RSK-005 | Synchronous PDF remains bounded to 2000 rows | Low | Medium | Large report requires filter or XLSX | Existing explicit fail-fast and complete XLSX path | Operations | ACCEPTED DEVIATION |
| OPS-RSK-006 | Manual runtime navigation used super-admin; staff-role behavior is primarily automated evidence | Low | Low | Role-specific usability issue could emerge | Role-based branch shadow shift before independent operation | QA / Branch Manager | OPEN CONTROLLED |

No listed risk is a Critical application blocker. OPS-RSK-001, OPS-RSK-003, and
OPS-RSK-004 are traffic-activation controls, not reasons to reverse application
PASS.

## 15. Root Cause Analysis

No product defect required RCA. Two test-harness observations were closed:

| Observation | Analysis | Root Cause | Verification | Classification |
| --- | --- | --- | --- | --- |
| Report detector flagged text `Exception` | Page contained KPI label `Delivery Exception`; 20 tables rendered and logs were empty | Broad keyword heuristic in exploratory detector | DOM context, console log, server log, and repeat navigation | False positive / not a bug |
| Initial PowerShell API harness could not parse response | HTTP request succeeded but Windows PowerShell web parser raised a local object-reference error | Missing `-UseBasicParsing` in test harness | Corrected harness completed 11/11 scenarios; disposable tokens were revoked | Test harness issue / not a product bug |

Systemic product root cause: **not identified because no product failure was
reproduced**.

## 16. Production Readiness

| Readiness Dimension | Decision | Basis |
| --- | --- | --- |
| Business operation | READY | 268/268 scenarios PASS |
| Workflow | READY | Procurement, inventory, sales, return, payment lifecycle PASS |
| Financial | READY | Posting/reversal/settlement probes and regression PASS |
| Inventory | READY | 0 movement, stock, expiry, or reference anomaly |
| Dashboard/reporting | READY | Runtime pages and regression PASS |
| Security | READY | Auth lifecycle and focused security baseline PASS |
| Data integrity | READY | 55/55 current probes plus 493/493 MySQL baseline checks |
| Application deployment | READY | No Critical/High product bug open |
| Production traffic | CONDITIONALLY READY | Mandatory target-environment and device smoke remains |

Production readiness decision:

**APPLICATION READY / OPERATIONAL REHEARSAL PASS / CONTROLLED DEPLOYMENT WINDOW
AUTHORIZED**.

## 17. Final Recommendation

### Final Decision

# PASS

Criteria:

- Business Bug Critical: **0**.
- Financial Bug Critical: **0**.
- Inventory Bug Critical: **0**.
- Security Bug Critical: **0**.
- Workflow Bug Critical: **0**.
- Operationally blocking bug at any severity: **0**.

### Go-Live Recommendation

Proceed to controlled production activation after the target-environment gate is
signed. Use a monitored branch pilot, verify opening balance and active branch,
execute one low-value procurement/payment and one low-value POS/void/return smoke,
reconcile stock and financial records, then expand traffic according to the
deployment runbook.

### Operational Improvement Recommendations

1. Run one role-based shadow shift for purchasing, pharmacist, cashier, finance,
   and branch manager before independent use.
2. Add a branch opening/closing reconciliation sign-off for stock, cash, payable,
   receivable, and document sequence.
3. Keep dashboard/report comparison in the first-day command center and escalate
   any variance before the next transaction batch.
4. Record printer, scanner, QRIS, callback, SMTP, backup, restore, worker, and
   monitoring evidence in the deployment checklist.

### Validation Guardrail Confirmation

- Source code changed by ERP-OPS-TEST-001: **NO**.
- Migration added or changed: **NO**.
- Active database changed: **NO**.
- Business rule changed: **NO**.
- Workflow changed: **NO**.
- API changed: **NO**.
- Engine changed: **NO**.
- Bug fix implemented: **NO**.
- Documentation-only baseline update: **YES**.

ERP-OPS-TEST-001 is the official operational rehearsal evidence for Enterprise ERP
v2.0.0 and does not supersede mandatory post-deployment infrastructure validation.
