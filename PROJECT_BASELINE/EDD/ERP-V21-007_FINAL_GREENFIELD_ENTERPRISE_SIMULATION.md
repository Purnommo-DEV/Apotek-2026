# ERP-V21-007 Final Greenfield Enterprise Simulation

Version: Enterprise ERP v2.1  
Certification date: 2026-07-22  
Runtime: PHP 8.3.31  
Database: isolated MySQL greenfield database  
Final decision: PASS WITH RECOMMENDATION

## 1. Executive Summary

Enterprise ERP v2.1 telah disimulasikan dari database kosong melalui `migrate:fresh --seed`, dilanjutkan setup customer baru, transaksi operasional berantai, high-volume business matrix, concurrency, failure injection, rekonsiliasi, backup, restore, dan full regression.

Simulasi menyelesaikan 6.537 business-case operation yang saling berhubungan, termasuk 17 controlled negative/failure case dan 13.890 assertion pada business matrix. Database akhir mempertahankan seluruh data simulasi. Rekonsiliasi final meluluskan 28 dari 28 gate inventory, financial, document, approval, report, analytics, dashboard, FEFO, dan audit.

Selama sertifikasi ditemukan delapan defect pada jalur bootstrap test, audit worker, policy simulation, batch concurrency, backup/restore, dan verifier. Seluruh defect diperbaiki dan diberi regression coverage. Full PHPUnit pada PHP 8.3.31 meluluskan 557 test dengan 4.731 assertion. Vite production build juga lulus.

Tidak tersisa defect Critical, High, atau Medium. Keputusan akhir adalah `PASS WITH RECOMMENDATION` karena terdapat dua catatan non-blocking: bundle JavaScript utama melebihi warning threshold Vite dan restore besar menambah physical footprint InnoDB walaupun seluruh logical fingerprint identik.

## 2. Certification Scope

Sertifikasi membuktikan kemampuan customer baru untuk menjalankan alur berikut dari nol:

| Area | Business flow yang diverifikasi | Status |
| --- | --- | --- |
| Foundation | Login, System Setting, Branch, Role, Permission, User | PASS |
| Operations | Shift, Cash Session, Warehouse, Supplier | PASS |
| Clinical master | Doctor, Pharmacist, Membership, Customer Type | PASS |
| Product master | Medicine Category, Medicine, Opening Stock | PASS |
| Procurement | Purchase Request, Approval, Purchase Order, Receiving | PASS |
| Payable | Supplier Invoice, Supplier Payment, Financial Recording | PASS |
| Inventory | Stock Movement, transfer, adjustment, stock opname, batch, FEFO | PASS |
| Commercial | Pricing, Promotion, POS, Split Payment, Dynamic Pricing | PASS |
| Governance | Approval Engine, Policy Engine, Document Registry, Audit Trail | PASS |
| Output | Receipt Printing, Analytics, Reports, Export, Dashboard | PASS |
| Resilience | Backup, Restore, Recovery, retry, concurrency, failure injection | PASS |
| Integration | API, Notification, History, Queue, Scheduler, Logout | PASS |

Seluruh 45 area pada certification brief tercakup oleh live simulation, business matrix, concurrency suite, focused regression, atau full regression.

## 3. Greenfield Method

1. Membuat database MySQL sertifikasi yang terisolasi dari database lama.
2. Mengarahkan storage Laravel ke root sertifikasi terpisah.
3. Menjalankan `migrate:fresh --seed` pada PHP 8.3.31.
4. Menjalankan bootstrap login dan mandatory password rotation.
5. Membentuk master data dan transaksi melalui controller/service existing.
6. Menjalankan Enterprise Business Simulation Matrix sampai volume minimum terpenuhi.
7. Menjalankan policy, dynamic pricing, batch lifecycle, audit, dan read-only simulation validation.
8. Menjalankan concurrency burst 20, 50, dan 100 serta paired-operation race cases.
9. Membuat recovery set, menambah sentinel setelah backup, melakukan restore, lalu membuktikan sentinel hilang.
10. Menjalankan rekonsiliasi final, audit dry-run, full PHPUnit, Vite build, route list, dan schedule list.

Database sertifikasi dan artefak runtime dipertahankan secara lokal di
`storage/greenfield-certification/20260719-001`, tetapi dikecualikan dari source
release RC1. Bukti resmi yang harus ikut release ditempatkan di
`PROJECT_BASELINE`.

## 4. Actor Simulation

Actor operasional yang disimulasikan meliputi Owner, Supervisor, Purchasing, Gudang, Kasir, Apoteker, Dokter, Branch Admin, Operator, System, Automation, Replay, dan Simulation.

Enterprise Actor Context pada database live menghasilkan distribusi berikut:

| Actor type | Audit rows | Evidence source |
| --- | ---: | --- |
| Human | 1.831 | Authenticated dan explicit service actor |
| Simulation | 92.462 | Enterprise Business Simulation Matrix |
| System | 2 | System process dan background job certification event |
| Automation | 1 | Transparent automation certification event |
| Replay | 1 | Transparent replay certification event |

Empat certification event tambahan diberi identifier, reason, source, dan timestamp aktual. Event tersebut bukan historical reconstruction dan tidak mengaku sebagai transaksi bisnis.

## 5. Business Scenario Result

### Executed scenarios

| Metric | Result |
| --- | ---: |
| Business-case operations | 6.537 |
| Controlled negative/failure cases | 17 |
| Business-matrix assertions | 13.890 |
| Business-matrix issues after remediation | 0 |
| Final reconciliation gates | 28/28 |
| Live simulation verification gates | 29/29 |

### Persistent business data

| Entity | Final count |
| --- | ---: |
| Purchase Request | 304 |
| Purchase Order | 503 |
| Goods Receiving | 504 |
| Supplier Invoice | 503 |
| Supplier Payment | 705 |
| Supplier Return | 153 |
| Credit Note | 153 |
| Sales/POS | 2.543 |
| Sales Invoice classification | 800 |
| Customer Return | 302 |
| Warehouse Transfer | 502 |
| Stock Adjustment | 300 |
| Stock Opname | 302 |
| Stock Movement | 5.362 |
| Financial Record | 4.722 |
| Approval Request | 840 |
| Audit Log after final actor evidence | 94.298 |

`Sales Invoice classification` merupakan subset klasifikasi Sales dan tidak dijumlahkan kembali sebagai transaksi independen.

## 6. Negative And Failure Scenarios

Negative coverage memverifikasi invalid data, duplicate request, refresh/retry, permission violation, invalid role, invalid branch, invalid warehouse, invalid payment, invalid supplier, invalid stock, invalid prescription, invalid invoice, invalid attachment, dan invalid upload.

Failure matrix juga mencakup:

| Failure | Verification mechanism | Result |
| --- | --- | --- |
| Browser refresh/reopen | Idempotency dan browser smoke workflow | PASS |
| Session/token expired | Authentication, session, dan CSRF regression | PASS |
| Timeout/lost connection | Worker timeout control dan DB reconnect | PASS |
| Duplicate submit/double click | Idempotency key dan unique document | PASS |
| Storage/file failure | Attachment lifecycle fault injection | PASS |
| PDF/export/import failure | Export/import validation regression | PASS |
| Queue/scheduler delay | Queue dan schedule monitoring regression | PASS |
| Invalid permission/role | Authorization dan policy matrix | PASS |

Semua failure bersifat controlled; tidak ditemukan orphan row, stock mutation, financial mutation, atau duplicate document akibat failure tersebut.

## 7. Concurrency Result

Concurrency suite menjalankan 21 phase dengan lebih dari 2.674 attempt.

| Scenario | Result |
| --- | --- |
| Concurrent burst 20, 50, 100 | PASS |
| Nomor dokumen | 0 duplikat |
| POS stock contention | 5 sukses, 5 controlled shortage, final stock 0 |
| Idempotency replay 20 worker | Satu hasil bisnis, tanpa side effect ulang |
| Approval race | Exact-once transition |
| PR/PO/return/credit note race | Exact-once transition |
| Receiving bersamaan invoice | Konsisten |
| Sales bersamaan stock opname | Konsisten |
| Transfer bersamaan sales | Konsisten |
| Supplier return bersamaan credit note | Konsisten |
| Receiving bersamaan backup | Recovery point konsisten |
| Restore bersamaan active transaction | Guardrail bekerja |

Delapan integrity check setelah concurrency seluruhnya bernilai 0 mismatch.

## 8. Bugs Found

| ID | Severity saat ditemukan | Root cause | Dampak |
| --- | --- | --- | --- |
| GF-001 | Medium | Bootstrap simulation belum menuntaskan mandatory password rotation secara konsisten | Customer baru dapat tertahan setelah login awal |
| GF-002 | Medium | Audit table readiness dan service lifecycle tidak aman untuk long-running worker | Audit dapat dilewati setelah transient schema miss |
| GF-003 | Medium | Historical batch evidence diproyeksikan dengan payload JSON penuh | Memory meningkat pada data lifecycle besar |
| GF-004 | Medium | Policy Simulation fingerprint memuat dataset besar sekaligus | Out-of-memory pada live policy simulation |
| GF-005 | High | Batch snapshot lookup memakai consistent-read lama saat lock contention | Sequence lifecycle dapat duplikat dan sales contention gagal berlebihan |
| GF-006 | High | PDO MySQL cursor tetap memakai buffered query | Backup database besar blank/fatal karena memory exhaustion |
| GF-007 | High | Restore mengumpulkan 250 row tanpa batas serialized byte | Row snapshot besar dapat membuat restore kehabisan memori |
| GF-008 | Medium | Verifier cash variance memakai tanggal `now()` | Recovery lintas hari dilaporkan gagal walau data benar |

Bug found: 8. Bug fixed: 8. Remaining Critical/High/Medium: 0.

## 9. Fix Applied

| Bug | Perbaikan |
| --- | --- |
| GF-001 | Menambahkan alur forced password update pada simulation dan authentication regression. |
| GF-002 | Menjadikan audit service scoped dan readiness cache dapat retry sampai schema tersedia. |
| GF-003 | Membatasi evidence projection pada field yang dibutuhkan dan snapshot terbaru. |
| GF-004 | Mengubah read-only fingerprint menjadi streaming/chunked dengan hash yang tetap kompatibel. |
| GF-005 | Menggunakan current locking read untuk event existence, latest sequence, dan latest snapshot di dalam transaction. |
| GF-006 | Menggunakan unbuffered MySQL query pada export dan post-restore fingerprint validation. |
| GF-007 | Membatasi restore batch dengan maksimum 250 row dan 8 MiB serialized input; row besar diproses sendiri. |
| GF-008 | Mengidentifikasi sesi kas utama melalui business marker deterministik, bukan tanggal runtime. |

Tidak ada Business Rule, workflow, route, API contract, atau database migration baru yang ditambahkan oleh perbaikan ERP-V21-007.

## 10. Regression Added

Regression baru atau diperluas mencakup:

- Forced password bootstrap dan reuse restriction.
- Audit readiness retry pada long-running worker.
- Human, System, Simulation, Automation, Replay, dan background actor context.
- Policy simulation dengan lebih dari 1.200 audit row dan read-only hash parity.
- Batch lifecycle lock contention dan immutable sequence.
- Backup streaming tanpa offset dan tanpa buffered accumulation.
- Restore dengan row multi-megabyte dan batas serialized byte.
- Concurrency worker error evidence.
- Cash variance verification lintas tanggal sertifikasi.

Focused Sales Audit regression: 5 test, 65 assertion, PASS.

Full regression: 557 test, 4.731 assertion, PASS.

## 11. Integrity Evidence

Final reconciliation menghasilkan:

| Gate | Result |
| --- | --- |
| Negative stock | 0 |
| Stock ledger mismatch | 0 |
| Sales financial mismatch | 0 |
| Supplier invoice outstanding mismatch | 0 |
| Patient receivable mismatch | 0 |
| Duplicate business document | 0 |
| Pending approval | 0 |
| FEFO ordering | PASS |
| Expired batch allocation | 0 invalid allocation |
| Sales report vs source | MATCH |
| Customer return report vs source | MATCH |
| Analytics vs source | MATCH |
| Procurement dashboard sections | COMPLETE |

Audit dry-run sesudah seluruh evidence menghasilkan `selected=0`, `missing_after=0`, `duplicate_reconciliations=0`, `failed=0`, dan `business_data_unchanged=true`.

## 12. Backup, Restore, And Recovery Evidence

| Evidence | Result |
| --- | --- |
| Recovery set | `ad0dd60d-dfe8-4366-9335-cc316b0ddc6a` |
| Archive size | 407.875.907 bytes |
| SHA-256 | `d2636c1d2fcda9e1c062f97d3fb3934a9944b4a5be7dad6c08d9b518c6708752` |
| Manifest version | 2 |
| ZIP entries | 105 |
| Backup status | completed dan verified |
| Restore duration | 625,3 seconds |
| Recovery operation | 1 completed, 0 pending |
| Attachment reconciliation | publish 0, delete 0, pending 0 |
| Restore sentinel before | 1 financial record, Rp12.345 |
| Restore sentinel after | 0 |
| Post-restore final reconciliation | 28/28 PASS |
| Post-restore live verification | 29/29 PASS |

Sentinel dibuat setelah backup melalui `FinancialRecordingService` dengan Human Finance actor. Hilangnya sentinel membuktikan restore benar-benar kembali ke recovery point, bukan sekadar menjalankan verify terhadap state aktif.

## 13. Runtime And Build Evidence

| Gate | Result |
| --- | --- |
| PHP runtime | 8.3.31 |
| Fresh migration | PASS, 70 migration |
| Full PHPUnit | PASS, 557 test, 4.731 assertion |
| PHPUnit duration | 884,47 seconds |
| Vite production build | PASS, 88 module |
| Vite build duration | 53,42 seconds |
| Route registry | PASS, 442 route, 440 named |
| Middleware-bearing routes | 439 |
| Scheduler registry | PASS, 3 scheduled command |
| `git diff --check` | PASS |

Scheduled command yang terdaftar adalah daily backup, daily backup prune, dan recovery reconciliation setiap lima menit.

## 14. Performance Summary

- Live policy validation: 17 scenario, sekitar 5,25 detik.
- Live batch lifecycle validation: sekitar 11,92 detik.
- Live policy simulation: 16 scenario, sekitar 6,88 detik, 0 write query.
- Final reconciliation: sekitar 9,58 detik untuk 28 gate.
- Restore recovery set 407,88 MB: 625,3 detik.
- Full regression: 884,47 detik.
- Vite production build: 53,42 detik.
- Main JavaScript bundle: 817,87 kB minified, 250,71 kB gzip.

Backup dan restore large payload terbukti bounded; peak worker memory saat restore tercatat sekitar 469 MB dan kembali turun setelah row besar diproses.

## 15. Backward Compatibility

| Contract | Verification |
| --- | --- |
| Business Rule | Tidak diubah oleh ERP-V21-007 |
| Workflow | Tidak diubah |
| API dan route | Tidak diubah; route list PASS |
| Database schema | Tidak ada migration baru untuk patch sertifikasi |
| Financial Recording | Rekonsiliasi 0 mismatch |
| Inventory | Rekonsiliasi 0 mismatch |
| Audit history | Tidak dipalsukan; actor evidence transparan |
| Existing regression | 557 test PASS |

## 16. Risk Register

| Risk | Level akhir | Evidence | Mitigation/Recommendation |
| --- | --- | --- | --- |
| Main JS bundle 817,87 kB | Low | Vite warning, build tetap PASS | Rencanakan route-level dynamic import tanpa menunda go-live |
| InnoDB physical footprint setelah full restore | Low | Logical DB size report naik dari sekitar 2,81 GB menjadi 6,12 GB | Sediakan disk headroom dan jadwalkan reclaim/optimization pada maintenance window |
| Recovery duration untuk dataset besar | Low | Restore 625,3 detik | Tetapkan RTO operasional di atas hasil rehearsal dan ulangi pada hardware production |
| Certification audit probe | Informational | Empat event transparan dengan module `certification` | Pertahankan sebagai evidence; jangan klasifikasikan sebagai transaksi bisnis |

Tidak ada risiko Critical, High, atau Medium yang terbuka.

## 17. Recommendation

1. Gunakan recovery set dan database sertifikasi ini sebagai evidence baseline, bukan sebagai backup production customer.
2. Siapkan disk capacity minimal dua kali active database size ditambah staging archive sebelum restore besar.
3. Jalankan restore rehearsal pada hardware production untuk menetapkan RTO resmi.
4. Masukkan code splitting bundle JavaScript ke backlog performa non-blocking.
5. Pertahankan full regression PHP 8.3 dan final reconciliation sebagai release gate berikutnya.

## 18. Certification Decision

| Declaration | Decision |
| --- | --- |
| Greenfield customer onboarding | VERIFIED |
| Complete business operation | VERIFIED |
| Financial integrity | VERIFIED |
| Inventory integrity | VERIFIED |
| Audit completeness | VERIFIED |
| Actor context | ACTIVE |
| Concurrency and idempotency | VERIFIED |
| Backup, restore, recovery | VERIFIED |
| Full regression PHP 8.3 | PASS |
| Critical/High/Medium open issue | NONE |
| Ready for Sprint 2 Recovery Point v2.1 | YES |
| Final decision | PASS WITH RECOMMENDATION |

Enterprise ERP v2.1 dapat dipasang dari database kosong dan menjalankan operasional enterprise yang diuji tanpa data corruption, inventory mismatch, financial mismatch, audit gap, duplicate document, atau workflow blocker.
