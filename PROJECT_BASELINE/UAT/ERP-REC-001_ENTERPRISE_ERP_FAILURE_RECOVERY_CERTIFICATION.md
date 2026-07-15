# ERP-REC-001 - Enterprise ERP Failure Recovery Certification

## Document Control

| Field | Value |
| --- | --- |
| Certification ID | ERP-REC-001 |
| Version | 1.0 |
| Status | FINAL RECOVERY CERTIFICATION |
| Execution Date | 2026-07-14 |
| Decision | **FAIL** |
| Production Recommendation | **GO-LIVE HOLD FOR DISASTER RECOVERY REMEDIATION** |
| Critical Open | 0 |
| High Open | 7 |
| Medium Open | 1 |
| Validation Type | Failure injection, recovery rehearsal, integrity reconciliation, and regression |
| Source / Migration / API / Business Rule Change | None |

## Evidence Boundary

ERP-REC-001 adalah validation-only certification. Tidak ada bug yang diperbaiki dan
tidak ada source, migration, database production, API, UI, workflow, atau business
rule yang diubah. Fault injection dijalankan pada database MySQL disposable
`apotek_rec_001_validation_20260714`. Siklus migration memakai dua database
disposable lain. Stress concurrency memakai database disposable
`apotek_con_patch_20260714_160016_499008`. Seluruh database tersebut telah dihapus.

Environment dan kontrol evidence:

| Component | Evidence |
| --- | --- |
| PHP | 8.3.31 CLI |
| Framework | Laravel 12.62.0 |
| Database | MySQL 8.4.9, isolation `REPEATABLE-READ` |
| Queue / cache | Database; tidak ditemukan business job `ShouldQueue` |
| Mail | Log transport; tidak ada mail/webhook pada critical transaction path |
| Storage | Local private disk |
| Full regression | 417 tests, 3,152 assertions, 0 failure, 486.16 seconds |
| Concurrent recovery regression | 1,994 attempts, 0 unhandled exception, all integrity counters 0 |
| Source baseline | 751 files, SHA256 `c562a362390caa516a661ff0f363ddf71d6c568f40656a67b4b01505483681a5` |
| Source after validation | 751 files, SHA256 identik dengan baseline |
| Active database | `apotek_2026_db`; read-only with respect to this certification |
| Physical restart boundary | MySQL daemon, OS, VM, and container restart tidak dilakukan pada shared workstation |

Source fingerprint memakai file SHA256 lowercase, path relatif dengan slash, satu
tab sebagai separator, urutan full path, dan LF antarbaris. Harness temporer,
backup file uji, dan database disposable telah dibersihkan sebelum fingerprint
akhir diambil.

## 1. Executive Summary

ERP-REC-001 menghasilkan keputusan **FAIL**. Transaction boundary MySQL terbukti
kuat: 12 critical business operation melakukan rollback sempurna ketika kegagalan
dipicu pada tahap akhir, connection kill dan process kill tidak meninggalkan data
uncommitted, deadlock victim tidak meninggalkan side effect, dan seluruh invariant
financial/inventory tetap bersih.

Kegagalan sertifikasi berada pada recovery lintas resource dan disaster recovery:

- Satu forced database rollback meninggalkan orphan attachment file.
- Storage outage saat upload attachment menggagalkan Purchase Request dan
  mengeluarkan exception storage tanpa recovery pada service boundary.
- Backup database tidak menyertakan document/attachment binary.
- Restore menerima payload yang telah dimodifikasi tanpa validasi checksum.
- Dua backup dengan timestamp detik yang sama memakai path yang sama dan saling
  menimpa, sementara record pertama tetap dinyatakan verified.
- Backup yang berjalan saat transaction lain commit menghasilkan parent dan child
  dari dua snapshot waktu berbeda.
- Restore menolak payload 53,477,489 byte, sementara create tidak menjamin backup
  akan selalu berada di bawah batas 50 MB.
- Migration rollback dan re-run meninggalkan satu redundant index.

### Quality Gate

| Gate | Required | Actual | Result |
| --- | ---: | ---: | --- |
| Critical Recovery Bug | 0 | 0 | PASS |
| High Recovery Bug | 0 | 7 open | **FAIL** |
| Half Commit | 0 | 0 database half commit | PASS |
| Partial Transaction | 0 | 0 database partial transaction | PASS |
| Duplicate Transaction | 0 | 0 in 1,994-attempt stress | PASS |
| Duplicate Financial | 0 | 0 | PASS |
| Duplicate Stock Movement | 0 | 0 | PASS |
| Rollback Failure | 0 | 0 unresolved; killed connection was rolled back by MySQL | PASS |
| Commit Failure | 0 | 0 corrupted result after injected commit failure | PASS |
| Recovery Failure | 0 | 7 High recovery findings | **FAIL** |
| Data Corruption | 0 | Tampered restore accepted and inconsistent backup snapshot observed | **FAIL** |
| Orphan | 0 | 1 orphan attachment file observed and cleaned | **FAIL** |
| Negative Stock | 0 | 0 | PASS |
| Negative Outstanding | 0 | 0 | PASS |
| HTTP 500 | 0 | 0 directly observed; raw storage exception creates HTTP 500 risk | BOUNDARY |
| Unhandled Exception | 0 | 1 storage exception on attachment path | **FAIL** |

## 2. Recovery Matrix

| Section | Failure Domain | Evidence | Final Status |
| --- | --- | --- | --- |
| A | Transaction rollback | 12/12 database states identical after late fault injection | PASS DB / FAIL filesystem |
| B | Database crash | Connection kill, transaction abort, timeout, and deadlock victim passed; daemon restart not executed | PARTIAL |
| C | Application crash | PHP fatal exit and direct process kill left 0 uncommitted marker | PASS |
| D | Network failure | Connection loss plus idempotent replay/stress produced no duplicate side effect; packet loss appliance not used | PASS WITH BOUNDARY |
| E | Commit failure | Commit and explicit rollback call failed on killed connection; server removed uncommitted row | PASS |
| F | Queue/background job | No critical queued business job exists | N/A |
| G | Scheduler failure | Two runners at the same minute created exactly one backup | PASS |
| H | Filesystem failure | PDF/Excel in-memory valid, but attachment outage aborted PR and DB rollback left an orphan file | FAIL |
| I | Email/notification | No email, push, or webhook side effect on listed critical transaction path | N/A |
| J | Backup/restore | DB restore exact; file restore, tamper control, collision, consistency, and large restore failed | FAIL |
| K | Migration safety | Up/down/re-run completed and seed counts stable; one redundant index remained | WARNING |
| L | Power failure | Client/process loss simulated; daemon/OS/VM/container restart not physically executed | NOT CERTIFIED |
| M | Transaction consistency | Financial, stock, audit, dashboard, and report DB state passed; document binary state failed | FAIL |
| N | Exploratory recovery | 7 High and 1 Medium finding registered | FAIL |

Queue stop/restart/delay is N/A for business transactions because no `app/Jobs`,
`ShouldQueue`, queued notification, or queued domain event was found. Scheduler hanya
menjalankan backup create dan prune. Missed daily execution tidak mempunyai catch-up
policy dan dicatat sebagai operational risk, bukan duplicate business side effect.

## 3. Rollback Matrix

Fault database dipicu setelah hampir seluruh callback selesai: pada idempotent
command melalui `BEFORE UPDATE` registry saat status akan menjadi `completed`, dan
pada service non-idempotent melalui `BEFORE INSERT` audit terakhir. Seluruh tabel
bisnis di-hash sebelum dan sesudah setiap failure.

| Operation | Failure Point | Database Changed Tables | Duration | Result |
| --- | --- | ---: | ---: | --- |
| Purchase Request + attachment | Idempotency completion | 0 | 473.347 ms | DB PASS; 1 orphan file |
| Purchase Order | Idempotency completion | 0 | 598.528 ms | PASS |
| Goods Receiving | Setelah stock, movement, status, financial, dan audit callback | 0 | 1,081.946 ms | PASS |
| Supplier Invoice | Final audit insert | 0 | 237.259 ms | PASS |
| Supplier Payment settlement | Audit setelah debt/payment/outstanding processing | 0 | 219.578 ms | PASS |
| Supplier Return | Idempotency completion | 0 | 1,027.865 ms | PASS |
| Credit Note registration | Audit setelah ledger dan financial record | 0 | 571.636 ms | PASS |
| Sale checkout | Idempotency completion setelah stock dan financial posting | 0 | 1,000.499 ms | PASS |
| Customer Return | Idempotency completion setelah eligibility/settlement | 0 | 637.959 ms | PASS |
| Stock Adjustment | Idempotency completion setelah stock movement | 0 | 207.000 ms | PASS |
| Stock Opname | Idempotency completion setelah document/item | 0 | 303.267 ms | PASS |
| Operational Expense | Idempotency completion setelah financial record | 0 | 260.608 ms | PASS |

Average rollback probe adalah 551.624 ms. Database rollback mengembalikan business,
financial, inventory, audit, document numbering, dan idempotency rows ke state awal.
Auto-increment gap tidak dinilai sebagai data corruption karena tidak mengubah
official business number atau referential integrity.

## 4. Crash Recovery Matrix

| Scenario | Injection | Actual Recovery | Integrity | Result |
| --- | --- | --- | --- | --- |
| Connection lost | `KILL CONNECTION` saat transaction terbuka | Commit gagal, rollback call gagal, MySQL menghapus marker | Marker 0 | PASS |
| PHP process kill | Direct PHP child process dihentikan saat transaction terbuka | Connection close memicu server rollback | Marker 0 | PASS |
| PHP fatal error | Undefined function setelah uncommitted insert | Process keluar tanpa result file; server rollback | Marker 0 | PASS |
| Lock wait timeout | Row ditahan; contender timeout 1 detik | MySQL code 1205; update contender tidak committed | Row identik | PASS |
| Deadlock abort | Dua worker mengunci dua row dengan urutan berlawanan | Satu commit, satu code 1213 rollback | Survivor side effect 1, victim 0 | PASS |
| Commit failure | Connection dibunuh sebelum `commit()` | Tidak ada ambiguous committed row | Marker 0 | PASS |
| Rollback failure | `rollBack()` dipanggil pada connection mati | Client call gagal, server transaction tetap rollback | Marker 0 | PASS |
| MySQL daemon restart | Tidak dijalankan pada shared MySQL service | Connection-kill evidence tidak membuktikan redo/undo daemon restart | Not certified | BOUNDARY |
| DB disk full | Physical ENOSPC tidak dijalankan pada shared disk | Storage write failure dan large-file boundary diuji terpisah | Not certified | BOUNDARY |
| OS/VM/container restart | Docker tidak tersedia dan workstation tidak di-restart | Process loss diuji, infrastructure restart belum | Not certified | BOUNDARY |

Connection-loss duration 3,034.107 ms, process-kill 705.748 ms, fatal-exit 817.678
ms, timeout 2,740.721 ms, dan deadlock 888.134 ms. Tidak ada process worker atau
temporary marker yang tersisa setelah pengujian.

## 5. Transaction Integrity Summary

### Concurrency and Retry Regression

| Workload | Attempts | Success / Controlled / Unhandled | Recovery Result |
| --- | ---: | --- | --- |
| Purchase Request create | 150 | 150 / 0 / 0 | 150 unique results |
| New stock row | 300 | 300 / 0 / 0 | One stock identity, 300 valid increments |
| Expense idempotency replay | 500 | 500 / 0 / 0 | One financial result ID |
| Document sequence | 1,000 | 1,000 / 0 / 0 | 1,000 unique numbers |
| POS stock contention | 10 | 5 / 5 / 0 | Stock ended at 0, controlled losers |
| POS response/retry replay | 20 | 20 / 0 / 0 | One Sale result ID |
| Approval exact once | 4 | 1 / 3 / 0 | One side effect |
| PR optimistic conflict | 2 | 1 / 1 / 0 | One winner, one controlled conflict |
| PO receive | 2 | 1 / 1 / 0 | One receipt |
| Supplier Return | 2 | 1 / 1 / 0 | Allocation did not exceed source |
| Customer Return | 2 | 1 / 1 / 0 | One source allocation |
| Credit Note allocation | 2 | 1 / 1 / 0 | Balance non-negative |

Final MySQL reconciliation checked 298 foreign keys and found 0 orphan group.
Unfinished idempotency, duplicate PR/PO/Sale/financial number, and duplicate stock
identity were all 0. Browser close/refresh/retry is represented by response replay
with the same idempotency identity; no duplicate transaction was created.

## 6. Financial Integrity Summary

| Verification | Actual | Status |
| --- | ---: | --- |
| Negative Supplier Invoice outstanding | 0 | PASS |
| Supplier Invoice equation mismatch | 0 | PASS |
| Negative Supplier Debt remaining | 0 | PASS |
| Supplier Debt equation mismatch | 0 | PASS |
| Negative Credit Note ledger balance | 0 | PASS |
| Duplicate financial record number | 0 | PASS |
| Duplicate expense under 500 replays | 0 surplus | PASS |
| Sale/payment/return rollback partial financial row | 0 | PASS |
| Tampered backup able to change a setting | 1 accepted payload | FAIL control |

Financial formulas dan posting transaction tetap konsisten pada live state
disposable. Risiko financial berada pada recovery source: payload backup yang telah
diubah dapat diterapkan, dan snapshot lintas tabel dapat mewakili waktu berbeda.
Kedua fault state dipulihkan kembali sebelum database disposable dihapus.

## 7. Inventory Integrity Summary

| Verification | Actual | Status |
| --- | ---: | --- |
| Negative medicine stock | 0 | PASS |
| Stock movement arithmetic mismatch | 0 | PASS |
| Duplicate stock identity | 0 | PASS |
| Duplicate stock movement in replay | 0 surplus | PASS |
| Supplier Return overallocation | 0 | PASS |
| Rollback Receiving/Sale/Return/Adjustment | State database identik | PASS |
| Foreign-key orphan involving inventory | 0 | PASS |

Inventory ACID behavior lulus untuk operasi yang dijalankan. Recovery backup tetap
blocker karena export tanpa consistent snapshot dapat menyimpan aggregate parent dan
child pada dua waktu berbeda, termasuk aggregate inventory/financial lain yang
dibaca secara berurutan.

## 8. Backup & Restore Summary

### Valid Database Restore

| Metric | Evidence |
| --- | --- |
| Backup size | 607,810 bytes |
| Backup duration | 110.927 ms |
| Restore duration | 594.638 ms |
| Database table state | Identik untuk seluruh recoverable table |
| Backup structural verify | True |
| Document metadata | Restored |
| Document binary | Missing after restore |

### Failure Findings

1. Backup hanya mengekspor tabel database. File pada local/private storage tidak
   masuk payload, sehingga Document Registry kembali tetapi binary tidak tersedia.
2. Payload structurally valid yang diubah dari backup original diterima tanpa
   exception dan nilai modifikasi diterapkan.
3. Dua create pada `2026-07-14 18:00:00` menghasilkan path yang sama. Hash file
   pertama `ea8ca30b...` berubah menjadi `e216f821...`; checksum record pertama
   tidak lagi cocok, tetapi `verify(first)` tetap true.
4. Concurrent snapshot diuji dengan barrier table sementara yang dihapus setelah
   test. Backup membaca `purchase_order_items` sebelum commit dan
   `purchase_orders` sesudah commit. Live parent/child sama-sama `NEW`, sedangkan
   backup berisi parent `NEW` dan child `OLD`.
5. Stream-constructed JSON 53,477,489 byte ditolak dengan pesan batas 50 MB.
   Create tidak memiliki size guard, compression, atau guarantee bahwa outputnya
   selalu dapat di-restore.
6. Dua scheduler runner pada menit yang sama menghasilkan tepat satu backup;
   `withoutOverlapping()` dan `onOneServer()` bekerja saat database cache sehat.

Backup database yang kecil dan tanpa concurrent write dapat dipulihkan dengan benar,
tetapi mekanisme saat ini belum dapat dianggap disaster-recovery-safe.

## 9. Performance Impact

| Operation | Size / Load | Duration / Throughput | Assessment |
| --- | --- | --- | --- |
| PDF generation | 24,684 bytes | 584.001 ms | PASS |
| XLSX generation | 7,770 bytes, valid ZIP | 233.419 ms | PASS |
| Backup | 607,810 bytes | 110.927 ms | PASS for small dataset |
| Restore | Same payload | 594.638 ms | PASS for database-only small dataset |
| Rollback probes | 12 operations | Average 551.624 ms; max 1,081.946 ms | Acceptable for fault test |
| PR create stress | 150 | 10.94 operations/s; p95 673.843 ms | PASS |
| Stock contention | 300 | 22.81 operations/s; p95 411.141 ms | PASS |
| Expense replay | 500 | 66.39 operations/s; p95 157.731 ms | PASS |
| Sequence contention | 1,000 | 83.02 operations/s; p95 82.407 ms | PASS |
| Full concurrent suite | 1,994 attempts | 183.7 seconds, 0 unhandled | PASS |
| Full PHPUnit | 417 tests | 486.16 seconds | PASS |
| Large restore | 53,477,489 bytes | Rejected before restore | **FAIL** |

Tidak ada source performance overhead karena task tidak mengubah runtime code.
Dataset besar tidak tersertifikasi: restore berhenti pada hard limit sebelum aspek
throughput, lock duration, dan memory dapat dinilai.

## 10. Bug Register

| ID | Severity | Module | Scenario | Expected | Actual | Root Cause | Recovery Impact | Business Impact | Financial Impact | Inventory Impact | Recommendation | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| ERP-REC-BUG-001 | High | Attachment / transaction | Late DB failure setelah attachment tersimpan | DB dan file kembali ke state awal | DB identik, 1 file orphan | Filesystem write berada di dalam DB transaction tanpa compensation | Restore/rollback tidak atomic lintas resource | Storage leak dan retention/privacy risk | None direct | None direct | Stage file lalu finalize after commit; compensating delete on rollback; orphan sweeper with audit | OPEN |
| ERP-REC-BUG-002 | High | Purchase Request attachment | Local disk tidak dapat membuat directory | Business transaction tetap tersedia atau failure terkontrol/retriable | PR tidak committed; raw `UnableToCreateDirectory` keluar | Attachment availability dikopel langsung ke command transaction | Storage outage menghentikan command | Procurement request unavailable; HTTP 500 risk | Downstream procurement tertunda | No partial stock | Pisahkan optional attachment lifecycle atau map failure ke controlled response/retry without losing command intent | OPEN |
| ERP-REC-BUG-003 | High | Backup / documents | Delete document binary lalu restore database backup | Metadata dan binary identik | Metadata restored, binary missing | Backup scope hanya database tables | Disaster restore tidak lengkap | Dokumen audit/print/download hilang | Supporting financial evidence dapat hilang | Supporting inventory evidence dapat hilang | Coordinated DB plus storage archive, manifest, and restore verification | OPEN |
| ERP-REC-BUG-004 | High | Backup integrity | Ubah setting pada payload backup tanpa memperbarui checksum | Restore menolak payload | Payload diterima dan perubahan diterapkan | `verifyPayload()` hanya memeriksa shape/version; checksum hanya notes | Corrupted/tampered backup dianggap valid | Unauthorized logical data change by privileged restore path | Financial fields dapat dimodifikasi | Stock fields dapat dimodifikasi | Embed and verify cryptographic digest/signature before any delete/insert | OPEN |
| ERP-REC-BUG-005 | High | Backup identity | Dua backup pada timestamp detik yang sama | Immutable path per recovery point | Path sama, file pertama overwritten, old record tetap verified | Filename resolution satu detik dan verify tidak membandingkan checksum record | Recovery point hilang/ambigu | Operator memilih record yang bukan lagi snapshot aslinya | Wrong financial recovery point | Wrong inventory recovery point | UUID/microsecond path, atomic create-no-overwrite, checksum verification | OPEN |
| ERP-REC-BUG-006 | High | Backup consistency | Commit parent/child di tengah sequential export | Satu consistent database snapshot | Parent `NEW`, child `OLD` pada file backup | Setiap table dibaca terpisah tanpa consistent snapshot transaction | Restore dapat menghasilkan cross-table inconsistency | PO/transaction aggregate tidak representatif | Posting/outstanding dapat beda waktu | Stock/movement dapat beda waktu | Consistent snapshot or database-native dump; quiesce writes; post-backup invariant validation | OPEN |
| ERP-REC-BUG-007 | High | Large restore | Restore valid JSON 53,477,489 bytes | Setiap backup yang dibuat sistem dapat dipulihkan | Ditolak karena hard limit 50 MB | Create tidak mempunyai matching size contract; restore upload dibatasi | Large production backup unusable | Recovery gagal ketika volume tumbuh | Financial history tidak recoverable | Inventory history tidak recoverable | Streaming/compressed restore, chunking, documented capacity, create-time recoverability gate | OPEN |
| ERP-REC-BUG-008 | Medium | Migration | Up, rollback last, lalu up lagi | Schema fingerprint identik | Redundant non-unique index tetap ada | `down()` menambah supporting index, `up()` tidak melepasnya setelah unique index kembali | Repeated rollback menambah schema drift | Maintenance overhead | Extra write/storage cost | Extra write/storage cost | Remove temporary supporting index safely after unique index is recreated; recertify down/up | OPEN |

## 11. Risk Register

| Risk ID | Severity | Risk | Evidence / Boundary | Required Control |
| --- | --- | --- | --- | --- |
| ERP-REC-RISK-001 | High | MySQL redo/undo setelah daemon/power restart belum tersertifikasi | Shared MySQL tidak dihentikan | Isolated staging replica; crash VM/container during active transactions; compare full state |
| ERP-REC-RISK-002 | High | Restore berjalan tanpa maintenance/quiesce gate | Service langsung disable FK dan delete/insert | Maintenance mode, writer drain, restore lock, pre/post snapshot, rollback plan |
| ERP-REC-RISK-003 | High | Backup berada pada local application disk | Database failure plus disk/server loss dapat menghilangkan backup | Encrypted offsite copy, retention, immutable object storage, restore drill |
| ERP-REC-RISK-004 | Medium | Missed scheduler execution tidak otomatis catch up | Cron daily only | Monitor last successful backup, startup catch-up policy, alert on RPO breach |
| ERP-REC-RISK-005 | Medium | Physical DB disk-full behavior belum diuji | Shared disk memiliki sekitar 71.24 GB free; destructive ENOSPC avoided | Dedicated volume/DB replica fault injection with alert and write fencing |
| ERP-REC-RISK-006 | Medium | Packet loss/slow network appliance belum diuji | Connection kill dan replay tested, not network shaping | Proxy-based latency, disconnect, packet loss, and response-loss test in staging |
| ERP-REC-RISK-007 | Medium | SMTP/password-reset failure outside business transaction not rehearsed | Critical paths do not send mail | Separate identity-notification recovery test and user-facing controlled error |

## 12. Root Cause Analysis

### RC-001 - Database and Filesystem Have Different Transaction Boundaries

`DB::transaction()` dapat rollback row, tetapi `UploadedFile::store()`,
`Storage::put()`, dan `Storage::delete()` langsung mengubah disk. Tidak ada staging,
after-commit finalize, rollback compensation, atau durable file operation journal.
Akibatnya failure setelah write menghasilkan orphan; pola delete dapat menghasilkan
inverse problem, yaitu metadata kembali tetapi file sudah terhapus.

### RC-002 - Backup Is a Sequential Logical Export, Not a Snapshot

`DatabaseBackupService::exportTables()` menjalankan query table per table tanpa
consistent snapshot. Transaction yang commit di antara dua query akan terlihat
sebagian. MySQL ACID melindungi setiap query, bukan konsistensi seluruh rangkaian
query pada connection autocommit yang berbeda snapshot.

### RC-003 - Integrity Verification Is Structural Only

Checksum dibuat sebagai text pada notes record setelah file ditulis. Checksum tidak
menjadi bagian manifest yang diverifikasi, tidak dibandingkan saat `verify()`, dan
tidak diperiksa saat `restore()`. Karena itu tamper dan overwrite tetap lolos selama
JSON memiliki version, metadata, dan tables berbentuk array.

### RC-004 - Recovery Artifact Identity Is Not Immutable

Filename menggunakan timestamp hingga detik. Duplicate runner/manual request pada
detik sama menulis path yang sama. Storage write memperbolehkan overwrite, dan
database tidak memiliki unique path guard atau content-addressed identity.

### RC-005 - Backup and Restore Capacity Contracts Are Asymmetric

Create mengekspor seluruh row ke satu JSON in-memory/file tanpa maximum recoverable
size. Restore menolak file lebih besar dari 50 MB. Sistem dapat menghasilkan
artifact yang kemudian ditolak oleh mekanisme recovery miliknya sendiri.

### RC-006 - Migration Supporting Index Is Not Symmetric

`down()` perlu menambah non-unique supporting index sebelum unique index dilepas
agar foreign key MySQL tetap valid. Ketika `up()` dijalankan lagi, unique index
dibuat tetapi supporting index tidak dibuang, sehingga fingerprint berubah.

## 13. Architecture Decision

| ADR | Decision | Rationale |
| --- | --- | --- |
| ADR-REC-001 | Pertahankan FAIL sebagai official baseline | Validation-only task tidak boleh memperbaiki finding atau mengubah architecture |
| ADR-REC-002 | MySQL transaction architecture dinilai stable untuk tested command | 12/12 rollback exact dan crash victim tidak meninggalkan partial DB state |
| ADR-REC-003 | Recovery architecture belum production-ready | DB-only atomicity tidak menutup filesystem dan backup failure domain |
| ADR-REC-004 | Jangan membuat RecoveryEngine generik | Remediation harus memakai DB snapshot capability, storage transaction pattern, dan existing service ownership |
| ADR-REC-005 | Backup harus immutable, authenticated, and consistent | Mencegah overwrite, tamper acceptance, dan mixed-time snapshot |
| ADR-REC-006 | Restore harus menjadi controlled operational workflow | Quiesce writer, verify manifest, dry-run, capacity check, restore DB plus files, reconcile, then reopen traffic |
| ADR-REC-007 | Attachment write perlu staged lifecycle | File temporary, DB intent, after-commit publish, and compensating cleanup provide observable recovery |
| ADR-REC-008 | Physical restart certification wajib di isolated environment | Shared workstation evidence tidak cukup untuk daemon redo/undo, OS, VM, atau container recovery |

Tidak ada engine, queue, migration, schema, atau service baru dibuat dalam
ERP-REC-001. Tabel barrier pada concurrent backup test hanya fixture pada database
disposable dan telah dihapus sebelum database dijatuhkan.

## 14. Recovery Readiness

| Readiness Area | Decision | Evidence |
| --- | --- | --- |
| MySQL transaction atomicity | YES for tested operations | 12 exact rollback, crash/timeout/deadlock PASS |
| Idempotent retry | YES for covered commands | 1,994 attempts, no duplicate/unfinished registry |
| Financial integrity | YES for live DB state | All counters and equations 0 |
| Inventory integrity | YES for live DB state | Negative/mismatch/duplicate counters 0 |
| Database-only small restore | YES | Table state identical |
| Filesystem recovery | NO | Orphan file and missing restored document |
| Backup authenticity | NO | Tampered payload accepted |
| Backup immutability | NO | Same-second overwrite |
| Backup consistency under writes | NO | Mixed parent/child snapshot |
| Large dataset recovery | NO | 53,477,489-byte payload rejected |
| Physical power/daemon recovery | NOT CERTIFIED | Infrastructure restart not executed |
| Migration reversibility | WARNING | Redundant index after down/up |
| Regression stability | YES | 417 tests and 3,152 assertions PASS |
| Documentation complete | YES | This certification records method, evidence, bugs, risks, and decision |

Overall recovery readiness: **NOT READY FOR PRODUCTION DISASTER RECOVERY**.

## 15. Final Recommendation

### Final Decision

**FAIL**

### Production Recommendation

**GO-LIVE HOLD FOR RECOVERY REMEDIATION AND RECERTIFICATION**

Core transaction processing tidak menunjukkan half commit, duplicate financial,
duplicate stock movement, negative stock, negative outstanding, atau foreign-key
orphan pada database. Namun strict quality gate meminta 0 High recovery bug, sedangkan
7 High finding masih OPEN. Backup saat ini tidak dapat menjadi authoritative
production recovery point pada concurrent workload, tidak memulihkan file, tidak
memverifikasi authenticity, dan tidak menjamin recoverability untuk dataset besar.

Minimum closure sequence:

1. Remediasi ERP-REC-BUG-001 sampai ERP-REC-BUG-007 tanpa mengubah business rule.
2. Tambahkan consistent and immutable backup plus authenticated manifest.
3. Gabungkan database dan private storage dalam satu recovery set yang dapat
   diverifikasi.
4. Uji restore di isolated staging dengan concurrent writers, daemon crash, disk
   failure, OS/VM/container restart, dan network shaping.
5. Ulangi migration down/up fingerprint dan large dataset restore.
6. Jalankan kembali seluruh ERP-REC-001; keputusan PASS hanya boleh diterbitkan
   ketika Critical 0, High 0, orphan 0, corruption 0, dan seluruh physical recovery
   boundary telah memiliki evidence.

### Validation Closure

| Verification | Result |
| --- | --- |
| Source code changed by ERP-REC-001 | No |
| Migration changed by ERP-REC-001 | No |
| Business rule/workflow/API/UI changed | No |
| Active database modified | No |
| Temporary harness remaining | 0 |
| Disposable database remaining | 0 |
| Source fingerprint identical | Yes |
| Full regression | PASS |
| `git diff --check` | PASS |

Dokumen ini adalah official recovery baseline. Finding sengaja tidak diperbaiki pada
task ini dan harus ditutup melalui patch terpisah sebelum recertification.
