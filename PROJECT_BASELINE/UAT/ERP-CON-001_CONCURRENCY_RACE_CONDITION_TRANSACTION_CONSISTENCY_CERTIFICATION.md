# ERP-CON-001 - Enterprise ERP Concurrency, Race Condition, and Transaction Consistency Certification

## Document Control

| Field | Value |
| --- | --- |
| Certification ID | ERP-CON-001 |
| Version | 1.0 |
| Status | FINAL CONCURRENCY CERTIFICATION |
| Execution Date | 2026-07-14 |
| Decision | **FAIL** |
| Production Recommendation | **GO-LIVE HOLD / REMEDIATION REQUIRED** |
| Critical Open | 0 |
| High Open | 11 |
| Medium Open | 1 |
| Source Change | None |
| Migration / Database Structure Change | None |
| Business Rule / Workflow / API / Engine Change | None |

## Evidence Boundary

ERP-CON-001 adalah validation-only certification. Pengujian memakai database MySQL
disposable `apotek_con_001_c7af6f1e`, terpisah dari database aktif pada `.env`.
Database disposable dibangun dengan `migrate:fresh --seed`; seluruh 67 migration
berhasil dijalankan. Tidak ada data pengujian yang ditulis ke database aktif.

Environment eksekusi:

| Component | Evidence |
| --- | --- |
| PHP | 8.3.31 CLI |
| Framework | Laravel 12.62.0 |
| Database | MySQL 8.4.9 |
| Isolation | `REPEATABLE-READ` |
| Concurrent attempts | 150 request attempts dalam lebih dari 30 synchronized batches |
| Valid workload attempts | 148; 2 customer-return preflight attempts dikeluarkan karena fixture awal belum memenuhi mandatory exchange prerequisite |
| Focused serial regression | 106 tests, 1050 assertions, 0 failure |

Mutation concurrency dieksekusi langsung pada service/application transaction path
yang sama dengan controller web. Public API v1 saat ini hanya menyediakan read
resources dan auth lifecycle; karena itu Create, Update, Delete, Approve, Payment,
dan Return melalui API ditandai N/A, bukan dianggap PASS. API read dan export tetap
diuji paralel. Exception pada mutation path dicatat sebagai unhandled exception;
tanpa exception mapping/retry pada endpoint, exception tersebut berpotensi menjadi
HTTP 500, tetapi tidak diklaim sebagai HTTP response yang diamati langsung.

## 1. Executive Summary

ERP-CON-001 menghasilkan keputusan **FAIL**. Operasi serial, transaksi yang sudah
memakai row lock secara benar, API read, export, dan rollback tetap stabil. Namun
quality gate enterprise tidak terpenuhi karena ditemukan race condition High,
duplicate business transaction, duplicate financial recording, duplicate stock
movement, lost update, double approval side effect, supplier-return over-allocation,
dan deadlock/constraint exception yang keluar tanpa penanganan.

Evidence positif utama:

- Sepuluh kasir terhadap stok 5 menghasilkan 5 sale dan 5 controlled rejection;
  stok akhir tidak negatif.
- Dua kasir terhadap stok 1 menghasilkan 1 sale dan 1 controlled rejection.
- Invoice dari receipt yang sama, payment draft, settlement, PR conversion, void,
  Credit Note registration, transfer ship, dan transfer receive hanya efektif sekali.
- Dirty read tidak terjadi; uncommitted value tidak terlihat dan rollback berhasil.
- Tidak ada orphan, negative stock, negative outstanding, duplicate official number,
  duplicate stock key, atau stock-movement arithmetic mismatch.
- API read 20/20, XLSX 10/10, dan PDF 5/5 berhasil secara paralel.

Evidence blocker utama:

- 11 bug High dan 1 bug Medium masih OPEN.
- 9 request berakhir dengan unhandled database exception.
- Retry identik membuat 2 PR dan 2 sale; sale tersebut juga membuat 2 financial
  records dan 2 stock movements.
- Sepuluh request expense identik membuat 10 financial records senilai total
  Rp250.000, atau 9 record surplus.
- Satu stock approval membuat 2 movements; satu sale approval membuat 2 sales,
  2 movements, dan 2 financial records.
- Dua Supplier Return pada source receipt quantity 5 menghasilkan total return
  quantity 10.
- Dua Stock Opname identik sama-sama berstatus Selesai.
- Concurrent PR edit menerima kedua stale payload; hasil akhir hanya memuat payload
  worker terakhir, sehingga update worker lain hilang.

### Quality Gate

| Gate | Required | Actual | Result |
| --- | ---: | ---: | --- |
| Critical Race Condition | 0 | 0 | PASS |
| High Race Condition | 0 | 11 open bugs | **FAIL** |
| Duplicate Transaction | 0 | 14 surplus business/financial records | **FAIL** |
| Duplicate Financial Recording | 0 | 11 surplus records | **FAIL** |
| Duplicate Stock Movement | 0 | 3 surplus movements | **FAIL** |
| Negative Stock | 0 | 0 | PASS |
| Negative Outstanding | 0 | 0 | PASS |
| HTTP 500 observed directly | 0 | 0 on exercised HTTP read paths | PASS WITH BOUNDARY |
| Unhandled Exception | 0 | 9 | **FAIL** |
| Data Corruption | 0 | 1 logical over-allocation: return 10 from source 5 | **FAIL** |

## 2. Concurrency Matrix

### A. Procurement Concurrency

| ID | Scenario | Parallel Load | Actual Result | Status |
| --- | --- | ---: | --- | --- |
| CON-A-001 | Membuat PR bersamaan | 10 | 7 created, 3 unhandled deadlock pada initial sequence | FAIL |
| CON-A-002 | Retry payload PR identik | 2 | 2 PR berbeda tercatat | FAIL |
| CON-A-003 | Edit PR yang sama | 2 | 2 success; final payload worker 1 mengganti payload worker 2 | FAIL |
| CON-A-004 | Membuka/membaca PR yang sama | 2 | Read konsisten; uncommitted update tidak terlihat | PASS |
| CON-A-005 | Konversi PR menjadi PO | 2 | 1 PO created, 1 controlled rejection | PASS |
| CON-A-006 | Receive PO yang sama | 2 | 1 receive committed; 1 unhandled unique constraint | FAIL |
| CON-A-007 | Invoice dari receipt yang sama | 5 | 1 invoice; 4 controlled rejection | PASS |
| CON-A-008 | Payment draft pada invoice yang sama | 5 | 1 payment; 4 controlled rejection | PASS |
| CON-A-009 | Settlement payment yang sama | 2 | 1 settlement; 1 controlled rejection | PASS |
| CON-A-010 | Supplier Return item receipt yang sama | 2 | 2 returns; quantity 10 terhadap source 5 | FAIL |
| CON-A-011 | Credit Note dari Return yang sama | 2 | Kedua request mengembalikan Credit Note ID yang sama | PASS |

### B. POS Concurrency

| ID | Scenario | Parallel Load | Actual Result | Status |
| --- | --- | ---: | --- | --- |
| CON-B-001 | Sepuluh kasir, stok 5 | 10 | 5 paid sales, 5 controlled insufficient-stock rejection, stock 0 | PASS |
| CON-B-002 | Dua kasir, stok 1 | 2 | 1 paid sale, 1 controlled rejection, stock 0 | PASS |
| CON-B-003 | Retry/double-click sale identik | 2 | 2 sales, 2 movements, 2 financial records | FAIL |
| CON-B-004 | Customer return/refund source yang sama | 2 + 2 | Per batch 1 commit dan 1 unhandled deadlock | FAIL |
| CON-B-005 | Void sale yang sama | 2 | 1 void, 1 controlled rejection, 1 restore movement | PASS |
| CON-B-006 | Edit sale | N/A | Current application tidak mendukung edit paid sale | N/A |

### C. Inventory Concurrency

| ID | Scenario | Parallel Load | Actual Result | Status |
| --- | --- | ---: | --- | --- |
| CON-C-001 | Receive bersamaan | 2 | Atomic commit/rollback, tetapi 1 unhandled exception | FAIL |
| CON-C-002 | Adjustment pada batch existing | 10 | 10 movements; stock 0 -> 10; arithmetic konsisten | PASS |
| CON-C-003 | Adjustment membuat batch baru | 5 | 3 commit pada 1 row; 2 unhandled deadlock | FAIL |
| CON-C-004 | Stock Opname identik | 2 | 2 dokumen completed untuk stock/date yang sama | FAIL |
| CON-C-005 | Ship transfer yang sama | 2 | 1 ship, 1 controlled rejection | PASS |
| CON-C-006 | Receive transfer yang sama | 2 | 1 receive, 1 controlled rejection; movement -2/+2 | PASS |
| CON-C-007 | Expired marking | N/A | Expired Product adalah derived/read-only state, tidak ada mutation endpoint | N/A |
| CON-C-008 | Damaged marking | N/A dynamic | Disposition ada pada Return inspection; serial regression PASS dan lifecycle memakai lock, tetapi tidak dieksekusi sebagai batch paralel terpisah | NOT CERTIFIED |

### D. Financial Concurrency

| ID | Scenario | Parallel Load | Actual Result | Status |
| --- | --- | ---: | --- | --- |
| CON-D-001 | Payment invoice yang sama | 5 | 1 active payment | PASS |
| CON-D-002 | Settlement yang sama | 2 | 1 paid settlement; outstanding 0 | PASS |
| CON-D-003 | Customer refund/return yang sama | 4 total | 2 unhandled deadlock across 2 isolated batches | FAIL |
| CON-D-004 | Credit Note registration yang sama | 2 | 1 Credit Note dan 1 registration ledger | PASS |
| CON-D-005 | Credit Note dipakai pada dua PO | 2 | 1 usage; 1 unhandled deadlock | FAIL |
| CON-D-006 | Expense manual identik | 10 | 10 posted records; 9 surplus | FAIL |

### E. API and Export Concurrency

| ID | Scenario | Parallel Load | Actual Result | Status |
| --- | --- | ---: | --- | --- |
| CON-E-001 | Stock API read endpoint | 20 | 20 HTTP 200, success response | PASS |
| CON-E-002 | API Create/Update/Delete | N/A | Public API v1 tidak menyediakan mutation route | N/A |
| CON-E-003 | API Approve/Payment/Return | N/A | Public API v1 tidak menyediakan route tersebut | N/A |
| CON-E-004 | XLSX export | 10 | 10 valid ZIP/XLSX, masing-masing 8598 bytes | PASS |
| CON-E-005 | PDF export | 5 | 5 valid `%PDF-`, masing-masing 797843 bytes | PASS |

### F. Locking and Transaction Controls

| ID | Control | Evidence | Status |
| --- | --- | --- | --- |
| CON-G-001 | Dirty read | Reader tetap melihat committed `CON PR EDIT 1`, bukan uncommitted value | PASS |
| CON-G-002 | Rollback on receive failure | 1 receipt, PO qty 5, stock +5, movement 1; failed request tidak meninggalkan partial rows | PASS |
| CON-G-003 | Movement arithmetic | 0 row dengan `before + change != after` | PASS |
| CON-G-004 | Foreign-key orphan | 0 pada sale, receipt, return, movement, payment, credit ledger, transfer item | PASS |
| CON-G-005 | Official number uniqueness | 0 duplicate PR/PO/sale/return/financial document number | PASS |
| CON-G-006 | Logical source allocation | Supplier Return total 10 dari source receipt 5 | FAIL |

## 3. Race Condition Matrix

| Pattern | Expected | Actual | Finding |
| --- | --- | --- | --- |
| Double-click Simpan PR | Satu business request | Dua PR dengan nomor berbeda | ERP-CON-BUG-002 |
| Concurrent stale PR edit | Satu update ditolak atau conflict terdeteksi | Dua success; satu update hilang | ERP-CON-BUG-003 |
| Retry POS setelah timeout | Satu sale/posting/movement | Dua sale/posting/movement | ERP-CON-BUG-004 |
| Concurrent PO receive | Satu success, satu controlled conflict | Satu success, satu unhandled unique exception | ERP-CON-BUG-005 |
| Concurrent customer return | Satu success, satu controlled conflict | Satu success, satu unhandled deadlock | ERP-CON-BUG-006 |
| Concurrent new stock batch | Semua success ter-serialisasi atau controlled retry | Dua unhandled deadlock | ERP-CON-BUG-007 |
| Retry expense | Satu posted expense | Sepuluh posted expenses | ERP-CON-BUG-008 |
| Double stock approval | Satu movement | Dua movements | ERP-CON-BUG-009 |
| Double sale approval | Satu sale/posting/movement | Dua sale/posting/movement | ERP-CON-BUG-009 |
| Concurrent Supplier Return | Return quantity tidak melebihi source | 10 returned dari source 5 | ERP-CON-BUG-010 |
| Concurrent Stock Opname | Satu active/completed document untuk event yang sama | Dua completed documents | ERP-CON-BUG-011 |
| Concurrent Credit Note use | Saldo aman dan loser controlled | Saldo aman karena rollback, tetapi loser deadlock | ERP-CON-BUG-012 |
| Concurrent invoice registration | Satu invoice | Satu invoice, loser controlled | PASS |
| Concurrent payment/settlement | Satu payment/settlement | Satu payment/settlement, loser controlled | PASS |
| Concurrent void | Satu reversal | Satu reversal, loser controlled | PASS |
| Concurrent transfer | Satu out dan satu in | Satu out dan satu in, loser controlled | PASS |

## 4. Transaction Consistency Summary

### Final Data Reconciliation

| Consistency Check | Result |
| --- | --- |
| Negative medicine stock | 0 |
| Negative supplier invoice outstanding | 0 |
| Negative supplier debt remaining | 0 |
| Negative Credit Note balance | 0 |
| Stock movement arithmetic mismatch | 0 |
| Duplicate physical stock key | 0 |
| Duplicate official PR/PO/sale number | 0 |
| Orphan business child rows | 0 |
| Goods Receive final state | 1 receipt, ordered 5, received 5, stock +5, movement 1 |
| Supplier Invoice final state | 1 invoice for source receipt |
| Supplier Payment final state | 1 paid payment, invoice paid 1000, outstanding 0 |
| Credit Note final state | 1 note, 1 registration, 1 usage, balance 0 |
| Warehouse Transfer final state | 1 received transfer, source -2, destination +2 |
| Supplier Return source allocation | **FAIL: returned 10, source 5** |

Database transaction berhasil menjaga atomic rollback pada request yang gagal.
Karena itu tidak ditemukan orphan atau partial posting. Atomicity saja belum cukup:
beberapa transaksi yang masing-masing valid tetap dapat committed dua kali karena
tidak memiliki idempotency identity atau source-row lock.

### Locking Review

Kontrol yang terbukti efektif:

- `SupplierInvoiceService` mengunci Goods Receipt sebelum uniqueness check.
- `SupplierPaymentService` mengunci payment dan invoice pada verification/settlement.
- `WarehouseTransferService` mengunci transfer dan stock pada ship/receive.
- `SaleService::void` mengunci sale dan stock sebelum reversal.
- `CreditNoteService::registerFromReturn` mengunci Return dan menggunakan unique
  `return_order_id`, sehingga dua request mengembalikan Credit Note yang sama.
- `InventoryEngine` mengunci existing stock row; adjustment existing batch konsisten.

Kontrol yang tidak cukup:

- Row lock tanpa optimistic version pada PR update hanya men-serialisasi overwrite,
  bukan mendeteksi stale payload.
- Check approval dilakukan sebelum transaction dan approval row tidak dikunci sebelum
  side effect.
- Returned quantity dibaca tanpa lock pada source sale/receipt item.
- Create/retry paths tidak memiliki idempotency key atau request fingerprint.
- Retry sequence berada di nested transaction; deadlock outer transaction tetap
  keluar ke caller.
- New stock row dan Credit Note usage belum memiliki outer transaction retry/backoff
  yang aman terhadap deadlock.

## 5. Bug Register

| Bug ID | Severity | Module | Reproduction and Actual | Expected | Root Cause | Impact | Recommendation | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| ERP-CON-BUG-001 | High | PR / Document Number | 10 PR create paralel: 7 success, 3 `DeadlockException` pada `document_number_sequences` | Semua valid request selesai atau mendapat controlled retry response | `DocumentNumberService::nextSequence()` retry berada di nested transaction; initial row contention meng-abort outer create transaction | Business: request hilang; Financial/Inventory/Dashboard: PR KPI undercount; API/Web: server error risk | Retry whole outer unit dengan bounded backoff; konsistenkan lock order; pre-initialize sequence bila sesuai desain | OPEN |
| ERP-CON-BUG-002 | High | Purchase Request | Kirim 2 payload identik: tercatat `PR/2026/07/000008` dan `000009` | Satu business request | Tidak ada idempotency identity pada `PurchaseRequestService::create()` | Business duplicate procurement demand; Dashboard overcount; downstream PO duplication risk | Tambahkan idempotency contract/fingerprint pada command boundary dan replay response existing | OPEN |
| ERP-CON-BUG-003 | High | Purchase Request Update | 2 stale update pada PR sama sama-sama success; final notes/qty hanya salah satu worker | Conflict terdeteksi atau merge terkontrol | `lockForUpdate()` ada, tetapi tidak ada expected version/`updated_at` precondition sebelum full item replacement | Business lost update; nilai estimasi dan dashboard dapat salah | Optimistic concurrency token dan HTTP/application conflict; pertahankan row lock | OPEN |
| ERP-CON-BUG-004 | High | POS / Financial / Inventory | 2 retry identik membuat 2 sales, 2 financial records, 2 stock movements | Satu sale | Auto-number uniqueness menghasilkan nomor berbeda; tidak ada idempotency key untuk transaction intent | Financial +1 posting surplus; Inventory +1 movement surplus; sales/dashboard overstated | Idempotency key per checkout/tender; persist result sebelum client retry; reject mismatched replay | OPEN |
| ERP-CON-BUG-005 | High | Goods Receiving | 2 receive pada PO sama: 1 commit, 1 `UniqueConstraintViolationException` pada `product_suppliers` | Loser menjadi controlled already-received conflict | PO/item diterima dari stale model tanpa source row lock; concurrent supplier-link insert bertabrakan | Operator melihat failure; integration retry ambiguity; no partial corruption due rollback | Lock/reload PO dan items di awal outer transaction; atomic upsert/duplicate recovery untuk supplier link | OPEN |
| ERP-CON-BUG-006 | High | Customer Return / Financial | Dua isolated 2-request batches masing-masing menghasilkan 1 commit dan 1 unhandled deadlock pada financial sequence | Satu return dan controlled loser | Source return eligibility dibaca sebelum source lock; lock order return/financial sequence tidak stabil; no outer retry | Refund/return availability risk; endpoint 500 risk; customer retry ambiguity | Lock source sale/item before remaining-qty check; deterministic lock order; outer deadlock retry | OPEN |
| ERP-CON-BUG-007 | High | Inventory New Batch | 5 adjustment paralel pada absent batch: 3 success, 2 unhandled deadlock saat insert stock row | Lima adjustment ter-serialisasi pada satu stock row atau controlled retry | Concurrent find-or-create absent row dan nullable warehouse identity menimbulkan insert/gap-lock contention | Inventory operation failure; dashboard temporarily undercounts committed intent | Atomic upsert/duplicate recovery, deterministic identity, and bounded outer retry | OPEN |
| ERP-CON-BUG-008 | High | Operational Expense | 10 payload identik membuat 10 posted financial records, total Rp250.000 | Satu expense untuk satu request intent | `recordOperationalExpense()` selalu create; reference number tidak menjadi idempotency constraint | Financial overstated Rp225.000; cash/dashboard/report overstated | Idempotency key or command reference unique within branch/type; return existing response on replay | OPEN |
| ERP-CON-BUG-009 | High | Approval / Stock / Sale | Satu stock approval menghasilkan 2 movements; satu sale approval menghasilkan 2 sales, 2 movements, 2 financial records | Satu approval side effect | Approval status dicek sebelum transaction; approval row tidak di-reload dengan `lockForUpdate()` sebelum side effect | Double approval, duplicate stock/financial/sales, dashboard overstatement | Lock approval row first inside one outer transaction; re-check pending; mark/claim before side effect | OPEN |
| ERP-CON-BUG-010 | High | Supplier Return | 2 returns pada receipt item quantity 5 sama-sama commit; total return quantity 10 | Total active return <= source quantity 5 | Remaining quantity query tidak mengunci receipt item/source allocation dan tidak ada domain uniqueness/allocation guard | Logical data corruption; potential double stock-out/Credit Note downstream; dashboard overcount | Lock receipt item and active return allocations; re-check under lock; add domain-level allocation protection | OPEN |
| ERP-CON-BUG-011 | Medium | Stock Opname | 2 opname identik pada stock/date sama-sama completed | Satu event opname atau explicit separate session identity | Stock row dikunci, tetapi command tidak memiliki idempotency/session identity dan tidak ada active event guard | Duplicate operational document/audit/dashboard count; tidak mengubah stock pada zero difference | Tambahkan opname session identity/idempotency dan duplicate active-event validation | OPEN |
| ERP-CON-BUG-012 | High | Credit Note Usage | Dua PO memakai Credit Note paralel: 1 usage commit, 1 unhandled deadlock saat update status | Saldo tidak negatif dan loser controlled/retriable | Purchase rows berbeda dikunci, tetapi Credit Note/balance tidak diklaim dengan lock order yang sama; no outer retry | Financial operation failure dan retry ambiguity; saldo final tetap aman karena rollback | Lock Credit Note rows before balance/read ledger; deterministic order; bounded outer retry | OPEN |

### Bug Impact Totals

| Impact | Actual |
| --- | ---: |
| Surplus Purchase Request | 1 |
| Lost PR update | 1 |
| Surplus Sale | 2 |
| Surplus Financial Record | 11 |
| Surplus Stock Movement | 3 |
| Surplus Supplier Return | 1, menyebabkan 5 unit over-allocation |
| Surplus Stock Opname | 1 |
| Unhandled deadlock | 8 requests |
| Unhandled unique constraint | 1 request |
| Negative stock/outstanding/Credit Note balance | 0 |
| Structural orphan/partial row | 0 |

## 6. Root Cause Analysis

### RCA-1 - Missing Idempotency Identity

PR create, POS checkout, dan operational expense menganggap setiap HTTP/application
invocation sebagai business intent baru. Nomor dokumen unique hanya mencegah nomor
yang sama, bukan payload atau transaction intent yang sama. Retry karena double-click,
timeout, refresh, atau network replay karena itu dapat committed kembali.

### RCA-2 - Check Before Lock

Approval status dan remaining return quantity diperiksa pada model/read snapshot
sebelum row sumber dikunci dalam outer transaction. Dua worker dapat sama-sama
melihat state valid lalu menjalankan side effect berbeda.

### RCA-3 - Locking Without Conflict Detection

PR update memakai `lockForUpdate()`, tetapi tidak membawa expected version dari
client. Worker kedua menunggu dengan benar lalu tetap menerapkan stale full payload.
Lock mencegah write interleaving, tetapi tidak mencegah lost update.

### RCA-4 - Retry Boundary and Lock Ordering

Document sequence, customer return financial recording, absent stock creation, dan
Credit Note usage memakai nested transactions/locks. Retry lokal tidak selalu dapat
memulihkan outer transaction yang sudah dipilih sebagai deadlock victim. Tidak ada
bounded retry pada outer command boundary.

### RCA-5 - Constraint Protects Identity, Not Allocation

Unique constraints tersedia untuk official document number, invoice per receipt,
Credit Note per Return, dan financial record per typed source. Tidak ada constraint
atau locked allocation guard untuk total active Supplier Return per receipt item,
stock opname event identity, atau generic approval side-effect claim.

### Architecture Assessment

Arsitektur transaction/service existing tetap dapat dipertahankan. Tidak diperlukan
ConcurrencyEngine, LockEngine, IdempotencyEngine, atau business engine baru.
Remediasi sebaiknya berada pada command boundary, service transaction existing,
database uniqueness/allocation control yang spesifik, dan focused MySQL concurrency
tests. Business rule dan workflow tidak perlu diubah.

## 7. Regression Impact

Focused serial regression setelah concurrency run:

| Suite | Result |
| --- | --- |
| PurchaseRequestTest | PASS |
| PurchaseTest | PASS |
| SaleTest | PASS |
| SupplierInvoiceTest | PASS |
| SupplierPaymentTest | PASS |
| ReturnOrderTest | PASS |
| StockTest | PASS |
| ImportExportTest | PASS |
| RestApiTest | PASS |
| **Total** | **106 tests, 1050 assertions, 0 failure, 113.48 seconds** |

Baseline full regression ERP-CERT-001 V2 tetap tercatat 408 tests dan 3116
assertions PASS. ERP-CON-001 menunjukkan bahwa serial regression tersebut tidak
mencakup adversarial concurrent execution dan tidak dapat digunakan sebagai bukti
bahwa race condition bernilai nol.

Validation impact:

- Product source code changed by ERP-CON-001: none.
- Migration/database structure changed: none.
- Active database changed: none.
- Business rule/workflow/financial formula/inventory rule changed: none.
- API contract/controller/service signature/engine changed: none.
- Temporary test harness and disposable database are not release artifacts and are
  removed after evidence capture.
- Existing dirty worktree from prior implementation remains untouched; certification
  changes official documentation only.

## 8. Final Recommendation

### Final Decision

**FAIL**

### Production Status

**GO-LIVE HOLD / NO-GO FOR PRODUCTION TRAFFIC**

Enterprise ERP v2.0.0 tetap menjadi historical approved application baseline, tetapi
traffic activation recommendation ERP-OPS-TEST-001 ditangguhkan oleh evidence terbaru
ERP-CON-001. Concurrency certification adalah latest safety gate dan harus
diselesaikan sebelum production traffic.

### Required Remediation Before Recertification

1. Tutup seluruh 11 High findings dan verifikasi ulang 1 Medium finding.
2. Terapkan idempotency pada PR create, POS checkout, expense, dan command retry lain
   yang mewakili satu business intent.
3. Lock dan re-check `ApprovalRequest`, source sale/receipt item, PO/item receive, dan
   Credit Note balance dalam deterministic outer transaction.
4. Tambahkan optimistic concurrency conflict pada editable PR.
5. Tambahkan bounded deadlock retry/backoff pada outermost command, bukan hanya nested
   helper transaction.
6. Tambahkan MySQL parallel tests untuk duplicate, lost update, deadlock, rollback,
   negative stock/outstanding, allocation, dan exact-once side effects.
7. Ulangi ERP-CON-001 sampai Critical 0, High 0, duplicate 0, unhandled exception 0,
   negative 0, orphan 0, dan logical corruption 0.

### Certification Conclusion

**Concurrency Safe: NO**

**Transaction Atomicity: YES, WITH CONCURRENCY GAPS**

**Architecture Stable: YES, REMEDIATION CAN REUSE EXISTING SERVICES**

**Enterprise Ready: NO**

**Production Ready: NO**
