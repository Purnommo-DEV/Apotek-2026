# ERP-CON-PATCH-001 - Enterprise ERP Transaction Atomicity and Concurrency Hardening

## Document Control

| Item | Value |
| --- | --- |
| Patch ID | ERP-CON-PATCH-001 |
| Version | 2.0 |
| Date | 2026-07-14 |
| Baseline Finding | `../UAT/ERP-CON-001_CONCURRENCY_RACE_CONDITION_TRANSACTION_CONSISTENCY_CERTIFICATION.md` |
| Scope | Transaction atomicity, concurrency hardening, race-condition remediation |
| Implementation Type | Additive |
| Final Decision | **PASS** |
| Critical Open | **0** |
| High Open | **0** |
| Medium Open | **0** |
| Next Gate | **READY TO RE-RUN ERP-CON-001 CERTIFICATION** |

## Evidence Boundary

Patch diuji pada Laravel application path yang sama dengan controller web dan pada
MySQL disposable. Final stress run memakai database
`apotek_con_patch_20260714_110434_3c929a`; database tersebut berhasil dihapus setelah
seluruh assertion selesai. Siklus migration `up` dan `down` diuji lagi pada database
disposable berbeda dan database uji juga berhasil dihapus.

Database aktif pada `.env` tidak dimigrasikan dan tidak dipakai untuk mutation test.
Final read-only check pada `apotek_2026_db` memastikan migration patch belum tercatat,
tabel/kolom patch belum ada, dan preflight legacy menemukan 0 duplicate canonical
stock identity serta 0 duplicate purchase-item price history.
Public API v1 tetap read-only untuk transaction mutation, sehingga tidak ada route,
request, atau response contract API existing yang diubah. Idempotency key adalah
field opsional untuk kompatibilitas; UI existing mengirim key stabil untuk satu
command dan menggantinya hanya setelah command sukses atau form di-reset.

## 1. Executive Summary

ERP-CON-PATCH-001 menutup seluruh 11 High dan 1 Medium finding ERP-CON-001. Patch
menggunakan kombinasi strategi sesuai karakter transaksi, bukan satu jenis locking
untuk semua operasi:

- Idempotency registry untuk command tanpa natural business identity.
- Pessimistic row lock untuk aggregate dan source allocation yang harus dibaca lalu
  dimutasi dalam satu transaksi.
- Optimistic `lock_version` untuk mendeteksi stale Purchase Request edit.
- Atomic upsert dan unique identity untuk absent stock row serta supplier-price link.
- Deterministic lock order untuk Return source dan Credit Note allocation.
- Bounded retry dengan exponential backoff dan jitter pada outer transaction.
- Controlled validation conflict untuk integrity error dan exhausted transient
  database failure.

Final evidence:

- MySQL concurrency: **1.994 attempts**, 1.981 success/replay, 13 controlled conflict,
  0 unhandled exception.
- Full regression: **417 tests, 3.152 assertions, 0 failure**.
- Integrity: 0 negative stock, 0 arithmetic mismatch, 0 unfinished idempotency,
  0 duplicate document number, 0 duplicate financial number, 0 negative Credit Note
  balance, dan 0 Supplier Return over-allocation.
- Migration install/rollback: PASS; database disposable terhapus.
- PHP lint/Pint, JavaScript syntax, Blade compile, Vite production build, dan
  `git diff --check`: PASS.

### Quality Gate

| Gate | Required | Final Actual | Result |
| --- | ---: | ---: | --- |
| Critical Race Condition | 0 | 0 | PASS |
| High Race Condition | 0 | 0 open | PASS |
| Unhandled Database Exception | 0 | 0 / 1.994 attempts | PASS |
| Duplicate Transaction | 0 | 0 | PASS |
| Duplicate Payment | 0 | 0 | PASS |
| Duplicate Financial Recording | 0 | 0 | PASS |
| Duplicate Stock Movement | 0 | 0 | PASS |
| Duplicate Approval | 0 | 0 | PASS |
| Duplicate Return | 0 | 0 | PASS |
| Duplicate Stock Opname | 0 | 0 for one command identity | PASS |
| Negative Stock | 0 | 0 | PASS |
| Negative Outstanding / Credit Balance | 0 | 0 | PASS |
| Lost Update | 0 | 0; stale PR update rejected | PASS |
| Dirty Read | 0 | 0; isolation control unchanged | PASS |
| Deadlock Without Recovery | 0 | 0 | PASS |
| Rollback Failure | 0 | 0 after final migration-cycle retest | PASS |
| Performance Regression | 0 | 0 observed | PASS |

## 2. Root Cause Analysis

Application tidak memiliki repository classes terpisah; seluruh affected repository
boundary adalah Eloquent query di service existing. Semua mutation yang dibahas
bersifat synchronous. Tidak ada queue atau asynchronous domain event pada jalur
finding, sehingga queue serialization tidak dipilih. Audit event ditulis melalui
`AuditTrailService` di transaksi yang sama, kecuali audit validation failure yang
secara sengaja dipersist setelah business rollback.

### RCA and Affected Application Surface

| Finding | Root Cause | Controller / Request | Service / Model / Database Operation |
| --- | --- | --- | --- |
| BUG-001 Document sequence | Initial sequence row dibuat bersamaan dan retry berada di nested transaction, sehingga outer PR transaction tetap menjadi deadlock victim. | `PurchaseRequestController::store`; `PurchaseRequest/StorePurchaseRequest` | `DocumentNumberService`, `PurchaseRequestService`; `DocumentNumberSetting`, `DocumentNumberSequence`; initialize/upsert, row lock, increment. |
| BUG-002 Duplicate PR | Official number uniqueness membedakan nomor, bukan command intent. Tidak ada idempotency identity. | `PurchaseRequestController::store`; `PurchaseRequest/StorePurchaseRequest` | `PurchaseRequestService`, `IdempotencyService`; `PurchaseRequest`, `TransactionIdempotency`; command registry plus aggregate create. |
| BUG-003 PR lost update | Row lock men-serialisasi write tetapi tidak membuktikan payload masih memakai versi terbaru. | `PurchaseRequestController::update`; `PurchaseRequest/UpdatePurchaseRequest` | `PurchaseRequestService`; `PurchaseRequest.lock_version`; lock, compare-and-swap, item replacement. |
| BUG-004 Duplicate POS | Retry checkout dianggap sale baru; auto-number menghasilkan nomor valid berbeda. | `SaleController::store`; `Sale/StoreSaleRequest` | `SaleService`, `FinancialRecordingService`, `InventoryEngine`; `Sale`, `SalePayment`, `FinancialRecord`, `StockMovement`; multi-write checkout. |
| BUG-005 Receive race | PO dibaca dari stale model dan concurrent supplier-link insert memakai check-then-insert. | `PurchaseController::receive`; `Purchase/ReceivePurchaseRequest` | `PurchaseService`, `PricingEngine`, `InventoryEngine`; `PurchaseOrder`, `GoodsReceipt`, `ProductSupplier`, `ProductPriceHistory`; PO lock, atomic supplier link, price history. |
| BUG-006 Customer Return deadlock | Sale/source allocation belum dikunci sebelum eligibility check dan financial sequence lock order tidak memiliki outer retry. | `ReturnOrderController::store`; `ReturnOrder/StoreReturnOrderRequest` | `ReturnOrderService`, `FinancialRecordingService`, `DocumentNumberService`; `Sale`, `SaleItem`, `ReturnOrder`, `FinancialRecord`; sorted source lock and settlement posting. |
| BUG-007 Absent stock row | Concurrent find-or-create tidak memiliki deterministic identity; nullable warehouse melemahkan composite uniqueness. | `StockController::storeAdjustment`; `Stock/StoreStockAdjustmentRequest` | `StockService`, `InventoryEngine`; `MedicineStock`, `StockMovement`; identity upsert followed by row lock. |
| BUG-008 Duplicate expense | Payload identik selalu membuat financial record baru dan tidak memiliki command identity. | `FinancialRecordController::storeOperationalExpense`; `Financial/StoreOperationalExpenseRequest` | `FinancialRecordingService`, `IdempotencyService`; `FinancialRecord`, `TransactionIdempotency`; expense create and numbering. |
| BUG-009 Double approval | Status approval dicek sebelum transaction; dua worker sama-sama melihat `pending` sebelum side effect. | `ApprovalController`; approval action payload | `StockService`, `SaleService`, `ApprovalEngine`; `ApprovalRequest`, `Sale`, `MedicineStock`; approval lock, pending recheck, side effect. |
| BUG-010 Supplier Return over-allocation | Remaining quantity dihitung tanpa mengunci Goods Receipt source item. Dua valid local reads dapat committed bersamaan. | `ReturnOrderController::store`; `ReturnOrder/StoreReturnOrderRequest` | `ReturnOrderService`; `GoodsReceiptItem`, `ReturnOrder`, `ReturnOrderItem`; source lock plus active allocation sum. |
| BUG-011 Duplicate Stock Opname | Stock row lock menjaga quantity, tetapi command tidak memiliki session/intent identity. | `StockController::storeOpname`; `Stock/StoreStockOpnameRequest` | `StockService`, `IdempotencyService`; `StockOpname`, `StockOpnameItem`, `TransactionIdempotency`; command registry and stock lock. |
| BUG-012 Credit Note deadlock | Purchase/debt dan Credit Note dapat dikunci dalam urutan berbeda; loser tidak memiliki outer retry. | Purchase and Supplier Debt settlement controllers; existing request payload | `CreditNoteService`; `PurchaseOrder`, `SupplierDebt`, `CreditNote`, `CreditNoteLedger`; deterministic note lock and ledger update. |

### Cross-Layer Impact

| Finding | Repository / Transaction | Event / Queue / Observer | Financial | Inventory | Dashboard / Reporting |
| --- | --- | --- | --- | --- | --- |
| BUG-001 | Eloquent; outer PR create transaction | Explicit audit; no queue/event/observer | None | None | PR KPI could undercount failed intent |
| BUG-002 | Eloquent; PR aggregate create | Explicit audit; no queue/event/observer | Downstream PO exposure only | Downstream demand exposure only | PR KPI and demand duplicate |
| BUG-003 | Eloquent; locked PR update | Explicit history/audit; no queue/event/observer | Estimated value could be stale | Requested quantity could be stale | PR detail/KPI stale |
| BUG-004 | Eloquent; sale, payment, posting, movement atomic unit | Explicit audit; no queue/event/observer | Duplicate income/payment | Duplicate movement/stock decrement | Sales and cash overstated |
| BUG-005 | Eloquent; PO receive atomic unit | Explicit audit; no queue/event/observer | Purchase posting ambiguity | Goods Receipt, stock, movement | Receiving KPI ambiguity |
| BUG-006 | Eloquent; Return and settlement atomic unit | Explicit audit; no queue/event/observer | Duplicate reversal/settlement risk | Return disposition risk | Return/net-sales overstatement |
| BUG-007 | Eloquent; stock adjustment atomic unit | `MedicineStock::saving` sets identity; no queue | None | Absent-row insert and movement | Operational stock temporarily undercounted |
| BUG-008 | Eloquent; financial record create | Explicit audit; no queue/event/observer | Duplicate expense | None | Expense/cash report overstated |
| BUG-009 | Eloquent; approval plus side effect transaction | Explicit approval/audit; no queue/event/observer | Duplicate sale posting | Duplicate approval movement | Approval and sales KPI overstated |
| BUG-010 | Eloquent; Return allocation transaction | Explicit audit; no queue/event/observer | Future Credit Note exposure | Future double stock-out exposure | Supplier Return overcount |
| BUG-011 | Eloquent; opname aggregate transaction | Explicit audit; no queue/event/observer | None | Duplicate operational document | Opname count duplicate |
| BUG-012 | Eloquent; Credit Note settlement transaction | Explicit ledger/audit; no queue/event/observer | Ledger retry ambiguity | None | Credit Note balance/report ambiguity |

## 3. High Finding Closure

| Finding | Closure | Regression Evidence | Status |
| --- | --- | --- | --- |
| BUG-001 | No-op upsert initializes setting/sequence, current row is locked, and outermost command retries deadlock/timeout with bounded jitter. | 1.000 concurrent numbers, 1.000 unique, 0 unhandled | **CLOSED** |
| BUG-002 | Actor/scope/key unique idempotency registry stores request hash and original model result atomically. | PR replay returns same ID; 1 record; mismatched payload rejected | **CLOSED** |
| BUG-003 | `lock_version` is returned to UI, submitted on update, compared after row lock, and incremented on success. | 1 update success, 1 stale conflict; winner payload retained | **CLOSED** |
| BUG-004 | Checkout uses `sale:create` key; key persists through failed/slow response and is regenerated after successful reset. | 20 replays, 1 Sale ID, one stock decrement, one posting | **CLOSED** |
| BUG-005 | Receive reloads and locks PO before state validation; supplier link uses atomic insert-or-ignore then lock; price history has source uniqueness. | 2 concurrent receive attempts: 1 success, 1 controlled, no duplicate receipt/movement | **CLOSED** |
| BUG-006 | Source Sale IDs and item IDs are sorted and locked before eligibility/allocation; full Return and financial sequence run under outer retry. | 2 concurrent Customer Returns: 1 success, 1 controlled, 0 unhandled | **CLOSED** |
| BUG-007 | Canonical `stock_identity`, unique index, no-op upsert, and row lock serialize absent-row creation. | 300/300 success, 1 stock row, quantity 300, 300 movements | **CLOSED** |
| BUG-008 | Operational expense uses `financial:operational-expense` idempotency scope. | 500 replays, 1 result ID, 1 Financial Record | **CLOSED** |
| BUG-009 | `ApprovalRequest` is locked and `pending` is rechecked inside retryable transaction before any side effect. | 4 attempts: 1 success, 3 controlled, exactly one movement | **CLOSED** |
| BUG-010 | Sale/Goods Receipt source items are locked before `returnedQuantityForSource()` and quantity is revalidated in the same transaction. | 2 attempts: 1 success, 1 controlled; over-allocation counter 0 | **CLOSED** |
| BUG-011 | Stock Opname uses one command key and locks the source stock row. | Same key replays original result; unfinished registry 0 | **CLOSED** |
| BUG-012 | Credit Notes are selected in deterministic ID order, locked before balance reads, and usage has outer retry. | 2 allocations: 1 success, 1 controlled; negative balance 0 | **CLOSED** |

Exploratory review juga menutup check-before-lock pada PO/Return lifecycle, audit
Customer Return validation yang sempat ikut rollback, serta rollback migration yang
memerlukan non-unique foreign-key support index sebelum unique index dilepas.

## 4. Concurrency Architecture Review

### ACID Assessment

| Principle | Implementation |
| --- | --- |
| Atomicity | Business aggregate, child rows, audit, financial posting, stock movement, dan idempotency result disimpan atau di-rollback sebagai satu outer transaction. |
| Consistency | Unique command/source identities, quantity recheck under source lock, non-negative guards, dan source-scoped financial uniqueness menjaga invariant. |
| Isolation | Row-level pessimistic lock dipakai hanya saat read-before-write; PR editable draft memakai optimistic version untuk stale payload. |
| Durability | Commit tetap ditangani database; replay memperoleh persisted original result dari idempotency registry. |

### Strategy Selection

- **Database transaction** dipakai untuk aggregate multi-write dan rollback.
- **Pessimistic lock** dipakai pada mutable source balance/status yang harus dibaca
  lalu diubah, seperti PO receive, ApprovalRequest, Return source, stock, dan Credit
  Note.
- **Optimistic lock** hanya dipakai pada PR draft edit karena user perlu menerima
  conflict, bukan menunggu lalu menimpa data stale.
- **Unique constraint** dipakai untuk command registry, canonical stock identity, dan
  purchase-item price history karena invariant tersebut merupakan physical identity.
- **Atomic upsert** dipakai untuk absent stock row, document sequence initialization,
  dan ProductSupplier link agar check-then-insert race hilang.
- **Retry** hanya untuk deadlock, lock timeout, serialization failure, dan known
  connection loss. Retry tidak digunakan untuk business validation.
- **Queue serialization** tidak dipilih karena mutation existing synchronous,
  memindahkannya ke queue akan mengubah workflow/response contract dan menambah
  latency tanpa kebutuhan setelah row-level control tersedia.
- **Table lock** tidak digunakan.

## 5. Lock Strategy Matrix

| Module / Operation | Strategy | Locked / Unique Resource | Technical Reason |
| --- | --- | --- | --- |
| Purchase Request create | Transaction + idempotency + retry | `(scope, actor, key)`; document sequence row | Intent identity dan sequence hotspot berbeda, sehingga memerlukan kombinasi. |
| Purchase Request update | Row lock + optimistic CAS | PR row and `lock_version` | Row lock mencegah interleaving; version mencegah stale overwrite. |
| PR approval / conversion | Row lock + state recheck | PR, ApprovalRequest, converted source | One-shot lifecycle side effect tanpa mengubah workflow. |
| Purchase Order lifecycle | Retryable transaction + row lock | PO row; source PR for conversion | Status transition ditentukan dari current committed state. |
| Receiving | Idempotency + PO lock + upsert + unique source | PO, ProductSupplier, purchase item price history | Satu receipt intent dan race-free supplier/history linkage. |
| Supplier Invoice | Existing transaction + source lock + unique | Goods Receipt; unique `goods_receipt_id` | Natural source identity sudah cukup; tidak perlu generic lock tambahan. |
| Supplier Payment | Existing transaction + row lock + source guard | Payment, invoice, debt payment unique source | Outstanding harus dihitung dari locked invoice/payment state. |
| Supplier Return | Idempotency + sorted source lock + allocation recheck | Purchase/receipt/item IDs | Aggregate SUM tidak dapat dijaga oleh document-number uniqueness. |
| Credit Note | Deterministic lock order + retry + source unique | Return, Credit Note IDs, ledger | Menjaga balance dan menghindari cycle lock antar purchase/debt. |
| POS Sale | Idempotency + stock row lock + retry | Sale command key and stock rows | Mencegah duplicate checkout sekaligus menjaga stock non-negative. |
| Customer Return | Idempotency + sorted Sale/item lock + retry | Source Sale, exchange Sale, SaleItem | Eligibility dan returned quantity harus memakai snapshot terkunci. |
| Stock Adjustment | Idempotency + canonical upsert + row lock | `stock_identity` unique | Menangani existing dan absent row dengan jalur konsisten. |
| Stock Opname | Idempotency + stock row lock | Opname command key and stock row | Satu session intent menghasilkan satu document. |
| Financial Recording | Source uniqueness + idempotency for manual expense + sequence retry | Business source or command key; financial sequence | Auto posting memiliki natural source; manual expense memerlukan command key. |

## 6. Transaction Matrix

| Operation | Atomic Commit Set | Rollback / Conflict Behavior | Result |
| --- | --- | --- | --- |
| Create PR | PR, items, history, audit, idempotency result | Semua hilang bila child/audit gagal; replay returns original | PASS |
| Update PR | PR fields, items, history, audit, version | Stale version rejected before replacement | PASS |
| Create/Convert PO | PO, items, PR conversion relation/status/history/audit | Source PR locked; loser controlled | PASS |
| Receive PO | PO quantities/status, receipt/items, stock/movements, pricing, financial/audit | Any failure rolls back all; second receive controlled | PASS |
| Supplier Invoice | Invoice/items, reconciliation snapshot, audit | Receipt lock and source uniqueness prevent second invoice | PASS |
| Supplier Payment | Payment, debt/financial settlement, invoice outstanding, audit | Locked outstanding; excess/replay rejected | PASS |
| Supplier Return | Return/items and source allocation snapshot | Source item locked; excess allocation rejected before commit | PASS |
| Credit Note usage | Note balance/status, ledger, purchase/debt allocation, audit | Locked notes; loser controlled and balance non-negative | PASS |
| Sale | Sale/items/payments, stock/movements, financial record, audit, idempotency result | Failed stock/payment/posting rolls back complete checkout | PASS |
| Customer Return | Return/items, eligibility/settlement, financial reversal, audit, idempotency result | Source locked; duplicate/excess loser controlled | PASS |
| Stock Adjustment | Stock quantity, movement, approval/audit, idempotency result | Invalid/failed mutation leaves no partial movement | PASS |
| Stock Opname | Opname/items, optional approval movement, audit, idempotency result | One command identity; approval side effect one time | PASS |
| Operational Expense | Financial record, number, audit, idempotency result | Failure removes registry and record together | PASS |

## 7. Idempotency Matrix

| Business Intent | Identity / Guard | Replay Result | Coverage |
| --- | --- | --- | --- |
| Create PR | `purchase-request:create` + actor + key | Original PR model | Double click, refresh, timeout, network replay |
| Approve PR | Locked ApprovalRequest pending state | One side effect; later request controlled | Concurrent approval/retry |
| Convert PR | Locked PR + `converted_purchase_order_id` + PO command key | One PO; later conversion controlled | Double conversion |
| Create PO | `purchase:create` + actor + key | Original PO | Double click/replay |
| Receive | `purchase:receive:{po}` + actor + key + locked PO | Original received PO | Retry/slow network |
| Supplier Invoice | Locked Goods Receipt + unique source identity | Existing source cannot create second invoice | Replay/concurrent create |
| Supplier Payment | Locked invoice/payment + active/source uniqueness | One active payment/settlement | Concurrent payment |
| Sale | `sale:create` + actor + key | Original Sale | Double click/back/refresh/timeout |
| Customer/Supplier Return | `return-order:create` + actor + key + source allocation lock | Original Return or controlled allocation conflict | Duplicate return/retry |
| Credit Note registration | Unique Return source + locked Return | Existing Credit Note | Concurrent registration |
| Credit Note usage/refund/settlement | Locked note/status/source financial uniqueness | One ledger/settlement effect | Concurrent usage/replay |
| Stock Adjustment | `stock-adjustment:create` + actor + key | Original stock result | Duplicate movement prevention |
| Stock Opname | `stock-opname:create` + actor + key | Original opname | Duplicate document prevention |
| Operational Expense | `financial:operational-expense` + actor + key | Original Financial Record | Duplicate financial prevention |

Request hash dinormalisasi dan disimpan. Reuse key dengan payload berbeda ditolak.
Registry dan business result berada dalam transaksi yang sama, sehingga failure tidak
meninggalkan row `processing`. Key opsional mempertahankan backward compatibility;
tanpa key, invocation dianggap business intent baru. Web UI existing selalu mengirim
key untuk operation di atas yang memerlukan command identity.

## 8. Performance Impact Analysis

### Final MySQL Stress Metrics

| Phase | Attempts | Success / Controlled / Unhandled | Throughput/s | p50 ms | p95 ms | Max ms |
| --- | ---: | --- | ---: | ---: | ---: | ---: |
| PR create | 150 | 150 / 0 / 0 | 13.96 | 345.323 | 479.894 | 1,405.577 |
| New stock row | 300 | 300 / 0 / 0 | 25.86 | 236.256 | 328.414 | 678.418 |
| Expense replay | 500 | 500 / 0 / 0 | 73.96 | 5.832 | 139.725 | 806.172 |
| Document sequence | 1.000 | 1.000 / 0 / 0 | 101.32 | 45.349 | 59.932 | 177.566 |
| POS stock contention | 10 | 5 / 5 / 0 | 1.18 | 2,164.753 | 3,434.458 | 3,434.458 |
| POS replay | 20 | 20 / 0 / 0 | 3.47 | 25.330 | 640.816 | 720.765 |
| Stock approval | 4 | 1 / 3 / 0 | 0.78 | 89.178 | 117.627 | 117.627 |
| PR optimistic conflict | 2 | 1 / 1 / 0 | 0.39 | 84.361 | 101.750 | 101.750 |
| PO receive | 2 | 1 / 1 / 0 | 0.37 | 427.963 | 430.251 | 430.251 |
| Supplier Return | 2 | 1 / 1 / 0 | 0.37 | 362.957 | 395.835 | 395.835 |
| Customer Return | 2 | 1 / 1 / 0 | 0.36 | 436.879 | 603.665 | 603.665 |
| Credit Note allocation | 2 | 1 / 1 / 0 | 0.39 | 116.336 | 137.152 | 137.152 |

POS stock contention sengaja membuat seluruh worker berebut satu stock row dengan
stok hanya 5. Latency lebih tinggi adalah serialization cost yang diharapkan pada
hot row, bukan table lock. Lima transaksi valid committed dan lima ditolak secara
terkontrol; stock akhir 0. Operasi normal tidak memperoleh lock tambahan pada table
atau unrelated branch/product.

Database cost dibatasi melalui row-level lock, indexed command lookup, deterministic
identity, dan migration backfill per 500 row. Tidak ada queue, table lock, polling,
atau long-running lock setelah response. Final run lebih cepat daripada stabilized
reference run pada seluruh empat burst besar, sehingga tidak ditemukan throughput
drop atau response-time regression pada environment uji.

## 9. Concurrency Regression Summary

### Final Concurrent Outcomes

| Scenario | Expected | Actual | Status |
| --- | --- | --- | --- |
| 150 PR create | 150 valid unique transactions | 150 success, 150 result IDs, 0 error | PASS |
| 300 adjustments on absent stock | One stock row, 300 increments/movements | 300 success, quantity 300, 300 movements | PASS |
| 500 expense replays | One expense | 500 replay success, 1 result ID, 1 record | PASS |
| 1.000 sequence calls | 1.000 unique numbers | 1.000 unique, 0 duplicate | PASS |
| POS against stock 5 | 5 commit, remainder controlled | 5 success, 5 controlled, stock 0 | PASS |
| POS same command replay | One checkout effect | 20 success/replay, 1 Sale ID | PASS |
| Stock approval race | One movement | 1 success, 3 controlled | PASS |
| PR stale edit | One winner, one conflict | 1 success, 1 controlled | PASS |
| PO receive race | One receipt | 1 success, 1 controlled | PASS |
| Supplier Return allocation | Total return <= source | 1 success, 1 controlled, over-allocation 0 | PASS |
| Customer Return race | One source allocation | 1 success, 1 controlled | PASS |
| Credit Note allocation | Balance never negative | 1 success, 1 controlled, negative 0 | PASS |

### Verification Register

| Verification | Result |
| --- | --- |
| Full PHPUnit | **417 tests, 3.152 assertions, 0 failure, 468.36 s** |
| Retry/idempotency focused | 9 tests, 36 assertions, 0 failure |
| MySQL concurrency | 1.994 attempts, 0 unhandled, all integrity counters 0 |
| Migration install and rollback | PASS on disposable MySQL; database dropped |
| Active database read-only check | Patch migration absent; both legacy duplicate preflights clean |
| PHP lint | PASS on patch PHP surface |
| Laravel Pint | PASS |
| JavaScript syntax | PASS on 6 changed modules |
| Blade compile | PASS; compiled views cleared afterward |
| Vite production build | PASS; 88 modules transformed |
| `git diff --check` | PASS |

Vite tetap menampilkan existing nonblocking warning bahwa main chunk lebih besar
dari 500 kB. Warning tersebut bukan akibat concurrency patch dan tidak memengaruhi
transaction correctness atau runtime database throughput.

## 10. Architecture Decision

| ADR | Decision | Reason |
| --- | --- | --- |
| ADR-CON-001 | Reuse service dan engine existing | Business rule tetap berada pada service existing; helper hanya mengatur command identity dan transaction retry. |
| ADR-CON-002 | Tidak membuat ConcurrencyEngine/LockEngine | Abstraksi engine baru tidak menambah domain value dan berisiko memusatkan lock secara berlebihan. |
| ADR-CON-003 | Generic idempotency registry hanya untuk command tanpa natural identity | Invoice/Credit Note source uniqueness tetap menggunakan guard existing; tidak semua operation dipaksa memakai key. |
| ADR-CON-004 | Pessimistic lock untuk mutable balance/status | Current state harus authoritative pada approval, receive, allocation, stock, dan Credit Note. |
| ADR-CON-005 | Optimistic version untuk editable PR | User menerima stale conflict yang jelas dan tidak kehilangan perubahan pengguna lain. |
| ADR-CON-006 | Upsert plus unique identity untuk absent row | Row yang belum ada tidak dapat dikunci; database identity harus dibuat atomically. |
| ADR-CON-007 | Retry hanya pada outer transaction dan transient DB classes | Nested retry tidak dapat memulihkan outer deadlock victim. Unknown programming/query error tetap tidak disembunyikan. |
| ADR-CON-008 | Known connection loss melakukan reconnect terbatas | Menghindari raw database exception; command idempotency/state guard melindungi replay ambiguity. |
| ADR-CON-009 | Tidak memakai queue serialization atau table lock | Menjaga synchronous workflow, throughput antar aggregate, dan API/UI behavior existing. |

### Database Changes and Compatibility

Satu additive migration diperlukan:

- Membuat `transaction_idempotencies` dengan unique `(scope, actor_id,
  idempotency_key)` dan result lookup index.
- Menambah `purchase_requests.lock_version` default `0`.
- Menambah/backfill `medicine_stocks.stock_identity` dan unique index.
- Menambah unique `product_price_histories.purchase_order_item_id`.

Migration melakukan preflight duplicate check sebelum DDL. Bila legacy data belum
memenuhi invariant, migration berhenti dengan pesan eksplisit sebelum schema patch
dibuat. `down()` mengembalikan supporting non-unique purchase-item index sebelum
melepas unique index agar foreign key MySQL tetap valid. Install dan rollback final
telah diuji.

Tidak ada perubahan business rule, workflow, approval matrix, financial formula,
inventory formula, permission, route, public API contract, atau visible UI flow.

## 11. Bug Register

| ID | Sev | Module / Scenario | Reproduction, Expected, Before Actual | Strategy and Fix | Regression | Status |
| --- | --- | --- | --- | --- | --- | --- |
| ERP-CON-BUG-001 | High | PR sequence | 10 parallel PR; expected valid/controlled; before 3 deadlocks escaped. | Upsert current sequence row, lock, outer retry/backoff. | 150 PR + 1.000 numbers, 0 unhandled. | **CLOSED** |
| ERP-CON-BUG-002 | High | PR replay | Two same commands; expected one PR; before two PR. | Command key/hash registry and original-result replay. | Same key returns same ID; mismatched hash rejected. | **CLOSED** |
| ERP-CON-BUG-003 | High | PR stale update | Two stale edits; expected conflict; before last writer silently won. | Row lock plus `lock_version` compare-and-swap. | 1 winner, 1 controlled stale conflict. | **CLOSED** |
| ERP-CON-BUG-004 | High | POS replay | Two same checkouts; expected one; before two sales/postings/movements. | Stable UI key and `sale:create` atomic registry. | 20 replays, one Sale ID/effect. | **CLOSED** |
| ERP-CON-BUG-005 | High | PO receive | Two receive calls; expected one; before loser unique exception. | Lock/reload PO; atomic supplier link; price-source unique. | 1 success, 1 controlled. | **CLOSED** |
| ERP-CON-BUG-006 | High | Customer Return | Two source returns; expected one allocation; before loser deadlock escaped. | Sorted Sale/item locks and outer retry including financial sequence. | 1 success, 1 controlled, 0 unhandled. | **CLOSED** |
| ERP-CON-BUG-007 | High | New stock batch | Parallel absent-row adjustment; expected one row/all valid increments; before deadlock failures. | Canonical identity, unique index, no-op upsert, row lock. | 300 success, one row, 300 movements. | **CLOSED** |
| ERP-CON-BUG-008 | High | Expense replay | Ten same submits; expected one; before ten expenses. | `financial:operational-expense` command identity. | 500 replays, one record. | **CLOSED** |
| ERP-CON-BUG-009 | High | Approval race | Same approval in parallel; expected one side effect; before duplicates. | Lock ApprovalRequest, recheck pending, then execute side effect. | 1 success, 3 controlled, one movement. | **CLOSED** |
| ERP-CON-BUG-010 | High | Supplier Return | Two returns of source qty 5; expected total <=5; before total 10. | Lock source item and re-sum active allocation in transaction. | Over-allocation counter 0. | **CLOSED** |
| ERP-CON-BUG-011 | Medium | Stock Opname replay | Same opname command twice; expected one document; before two completed. | Stock-opname command key and locked stock source. | Original result replay; unfinished registry 0. | **CLOSED** |
| ERP-CON-BUG-012 | High | Credit Note usage | Two consumers; expected controlled loser; before loser deadlock. | Deterministic note order/lock and outer retry. | 1 success, 1 controlled, balance non-negative. | **CLOSED** |
| ERP-CON-PATCH-BUG-013 | High | PO/Return lifecycle exploratory | Concurrent transitions could pass pre-transaction status check. | Lock aggregate and recheck status inside retryable transaction for submit/approve/send/receive/reject/cancel/complete paths. | Full Purchase/Return regression PASS. | **CLOSED** |
| ERP-CON-PATCH-BUG-014 | Medium | Customer Return validation audit | Idempotency rollback also removed failure audit; expected no partial business data but retained governance evidence. | Persist mapped validation audit after business transaction rollback. | ReturnOrder 16 tests / 164 assertions PASS. | **CLOSED** |
| ERP-CON-PATCH-BUG-015 | High | Migration rollback exploratory | MySQL could not drop unique price-history index used by FK. | Restore non-unique supporting index before dropping unique; preflight before DDL. | Final migration up/down cycle PASS. | **CLOSED** |

### Final Defect Count

| Severity | Open Before Patch | Exploratory Found | Open After Patch |
| --- | ---: | ---: | ---: |
| Critical | 0 | 0 | **0** |
| High | 11 | 2 | **0** |
| Medium | 1 | 1 | **0** |

## 12. Final Recommendation

### Final Decision

**PASS**

Seluruh concurrency finding ERP-CON-001 telah ditutup pada patch scope. Tidak ada
Critical atau High finding terbuka, duplicate side effect, negative balance, lost
update, unhandled database exception, deadlock tanpa recovery, rollback failure,
atau performance regression pada final evidence.

### Certification Status

| Decision | Status |
| --- | --- |
| Concurrency Patch Complete | **YES** |
| Transaction Atomicity | **YES** |
| Architecture Stable | **YES** |
| Backward Compatible | **YES** |
| Ready to Re-run ERP-CON-001 | **YES** |
| Production Activation | Setelah ERP-CON-001 recertification dan deployment environment checks |

Patch ini adalah remediation closure, bukan pengganti dokumen recertification.
Dokumen ERP-CON-001 tetap dipertahankan sebagai historical FAIL evidence. Setelah
migration diterapkan pada deployment yang terkontrol, ERP-CON-001 harus dijalankan
ulang untuk menerbitkan production concurrency certification baru.

### Deployment Notes

1. Backup database dan jalankan duplicate preflight yang sama dengan migration.
2. Jalankan migration sebelum mengaktifkan asset/UI baru yang mengirim idempotency
   key.
3. Deploy application dan Vite assets sebagai satu release.
4. Monitor deadlock, lock-wait timeout, connection-loss retry, registry growth, dan
   p95 hot-stock contention.
5. Jalankan smoke test PR, receive, POS, Return, Stock Opname, expense, dan Credit
   Note, lalu ulangi ERP-CON-001.

## Files Changed by ERP-CON-PATCH-001

### Foundation, Model, and Database

- `app/Support/TransactionRetry.php`
- `app/Models/TransactionIdempotency.php`
- `app/Models/MedicineStock.php`
- `app/Models/PurchaseRequest.php`
- `app/Services/Foundation/IdempotencyService.php`
- `app/Services/Foundation/ApprovalEngine.php`
- `app/Services/Foundation/DocumentNumberService.php`
- `app/Services/Foundation/FinancialRecordingService.php`
- `app/Services/Foundation/InventoryEngine.php`
- `app/Services/Foundation/PricingEngine.php`
- `database/migrations/2026_07_14_000001_add_transaction_concurrency_guardrails.php`

### Business Services and HTTP Boundary

- `app/Services/Master/CreditNoteService.php`
- `app/Services/Master/PurchaseRequestService.php`
- `app/Services/Master/PurchaseService.php`
- `app/Services/Master/ReturnOrderService.php`
- `app/Services/Master/SaleService.php`
- `app/Services/Master/StockService.php`
- `app/Http/Controllers/Master/PurchaseController.php`
- `app/Http/Controllers/Master/PurchaseRequestController.php`
- Form Requests untuk PR, PO/receive, Sale, Return, Stock adjustment/opname, dan
  operational expense.

### UI Command Identity

- Purchase Request, Purchase/Receiving, Sale/POS, Return, Stock, dan Financial
  Record Blade forms.
- `public/js/modules/purchase-request.js`
- `public/js/modules/purchase.js`
- `public/js/modules/sale.js`
- `public/js/modules/return.js`
- `public/js/modules/stock.js`
- `public/js/modules/financial-record.js`

### Verification and Documentation

- `tests/Unit/TransactionRetryTest.php`
- `tests/Feature/ConcurrencyHardeningTest.php`
- `tests/Concurrency/erp_con_patch_worker.php`
- `tests/Concurrency/run_erp_con_patch.php`
- `PROJECT_BASELINE/PATCH/ERP-CON-PATCH-001_ENTERPRISE_ERP_TRANSACTION_ATOMICITY_CONCURRENCY_HARDENING.md`
- `PROJECT_BASELINE/PATCH/README.md`
