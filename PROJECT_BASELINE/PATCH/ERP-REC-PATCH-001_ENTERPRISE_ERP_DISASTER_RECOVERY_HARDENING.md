# ERP-REC-PATCH-001 - Enterprise ERP Disaster Recovery Hardening

## Document Control

| Item | Value |
| --- | --- |
| Patch ID | ERP-REC-PATCH-001 |
| Version | 2.0 |
| Date | 2026-07-14 |
| Baseline Finding | `../UAT/ERP-REC-001_ENTERPRISE_ERP_FAILURE_RECOVERY_CERTIFICATION.md` |
| Scope | Backup, restore, attachment lifecycle, storage failure, migration recovery safety |
| Implementation Type | Additive recovery hardening |
| Final Decision | **PASS** |
| Critical Open | **0** |
| High Open | **0** |
| Medium Open | **0** |
| Next Gate | **READY TO RE-RUN ERP-REC-001 CERTIFICATION** |

## Evidence Boundary

Patch divalidasi dengan SQLite in-memory untuk full regression dan MySQL disposable
untuk migration/recovery rehearsal. Database aktif `apotek_2026_db` tidak dimigrasi
atau dimutasi. Database disposable `apotek_rec_patch_001_validation`,
`apotek_rec_patch_001_snapshot`, dan `apotek_rec_patch_001_final` beserta seluruh
root storage uji telah dihapus setelah validasi.

Evidence final:

| Evidence | Result |
| --- | --- |
| Full regression | 430 tests, 3,279 assertions, 0 failure, 455.42 seconds |
| Recovery fault suite | 13 scenarios, 125 assertions, PASS |
| MySQL final rehearsal | Consistent snapshot, concurrent mutation isolation, DB/private/public restore, post-restore fingerprint, FK metadata, operation journal, archive checksum: PASS |
| Large dataset | 52 MiB incompressible binary; recovery archive larger than 50 MiB; restore PASS |
| Same-second backup | Two immutable UUID paths, both independently verified |
| Tamper | Modified manifest rejected before active DB/storage mutation |
| Storage faults | Directory unavailable, disk full, permission denied, read failure, delete failure: controlled/deferred and reconciled |
| Crash journal | Pre-commit interruption rolled back; post-commit interruption preserved committed state |
| Migration cycle | MySQL `up -> down -> up`; final index/schema state identical |
| PHP lint / Pint | PASS |
| Composer validation | PASS |
| Vite production build | PASS |
| Route and scheduler smoke check | PASS |

Patch tidak menjalankan physical MySQL daemon, OS, VM, atau power restart pada
workstation bersama. Boundary tersebut tetap menjadi skenario infrastructure chaos
pada pengulangan ERP-REC-001, bukan finding implementasi terbuka pada patch ini.

## 1. Executive Summary

ERP-REC-PATCH-001 menutup seluruh 7 High dan 1 Medium finding ERP-REC-001. Backup
database-only diganti dengan Recovery Set v2 yang menyatukan database, private/public
storage yang dikonfigurasi, document binary, attachment, manifest, checksum,
recovery metadata, schema fingerprint, foreign-key metadata, dan HMAC authenticity.

Attachment mutation sekarang memakai lifecycle `temporary -> database reference ->
after-commit publish -> cleanup`. Delete memakai durable journal dan dijalankan
setelah commit. Restore memverifikasi seluruh payload sebelum mutation, menjalankan
maintenance gate, memulihkan DB dan storage sebagai satu operation, menghitung ulang
fingerprint setiap tabel dan file sebelum commit, lalu merekonsiliasi attachment.

Exploratory audit juga menutup tiga hidden recovery defects: scheduler reconcile
dapat bertabrakan dengan restore panjang, rollback storage parsial dapat salah
menghapus file disk yang belum disentuh, dan urutan delete/insert table dapat
memicu cascade pada driver yang tidak dapat menonaktifkan FK di transaksi luar.

### Quality Gate

| Gate | Required | Final Actual | Result |
| --- | ---: | ---: | --- |
| Critical Recovery Bug | 0 | 0 open | PASS |
| High Recovery Bug | 0 | 0 open | PASS |
| Medium Recovery Bug | 0 | 0 open | PASS |
| Orphan File | 0 | 0 unresolved | PASS |
| Tampered Backup Accepted | 0 | 0 | PASS |
| Backup Overwrite | 0 | 0 | PASS |
| Snapshot Inconsistency | 0 | 0 | PASS |
| Restore Failure | 0 | 0 unresolved | PASS |
| Large Dataset Restore Failure | 0 | 0 | PASS |
| Checksum Failure | 0 | 0 accepted corruption | PASS |
| Manifest Failure | 0 | 0 accepted invalid manifest | PASS |
| Migration Drift | 0 | 0 | PASS |
| Unhandled Exception | 0 | 0 | PASS |

## 2. Root Cause Analysis

### Baseline Finding Impact

| ID | Root Cause | Affected Service / Storage / Database | Transaction and Recovery Impact | Backup / Restore / Security / Audit Impact |
| --- | --- | --- | --- | --- |
| ERP-REC-BUG-001 | File permanen ditulis di dalam DB transaction tanpa compensation. | `PurchaseRequestService`; local attachment disk; PR attachment row. Pola yang sama ditemukan pada receipt, return, medical, signature, template, registry, pharmacist, invoice, payment, dan setting. | DB rollback tidak mengembalikan filesystem; orphan tertinggal. | Binary tidak memiliki durable publish journal; privacy/retention exposure tidak tercatat. |
| ERP-REC-BUG-002 | Raw filesystem exception melewati service boundary. | `PurchaseRequestService`; local disk; PR aggregate transaction. | Transaction DB rollback, tetapi command menghasilkan raw storage exception/HTTP 500 risk. | Tidak ada controlled error atau retry journal; audit business tidak committed. |
| ERP-REC-BUG-003 | Backup hanya mengekspor table. | `DatabaseBackupService`; local/private/public storage; seluruh metadata document/attachment. | DB dapat kembali sementara binary hilang. | Recovery point tidak lengkap dan tidak storage-aware. |
| ERP-REC-BUG-004 | Verification hanya memeriksa bentuk JSON; checksum berada di notes dan tidak dipakai saat restore. | `DatabaseBackupService`; uploaded payload; seluruh recoverable table. | Payload modifikasi dapat diterapkan setelah active rows dihapus. | Privileged tamper/corruption tidak ditolak dan evidence audit tidak authoritative. |
| ERP-REC-BUG-005 | Filename menggunakan timestamp hingga detik dan write memperbolehkan overwrite. | `DatabaseBackupService`; `local/backups`; `database_backups`. | Recovery point pertama hilang tetapi record tetap terlihat valid. | Identitas snapshot ambigu; checksum record tidak mengikat file aktif. |
| ERP-REC-BUG-006 | Table diekspor berurutan pada autocommit snapshot berbeda. | `DatabaseBackupService`; seluruh transactional DB aggregate. | Parent dan child dapat berasal dari waktu berbeda. | Restore dapat menghasilkan financial/inventory aggregate yang tidak pernah committed bersama. |
| ERP-REC-BUG-007 | Create dan restore memiliki capacity contract berbeda; request membatasi 50 MB. | Restore request dan `DatabaseBackupService`; backup archive. | Backup valid yang dibuat sistem sendiri dapat ditolak. | History besar tidak recoverable; tidak ada server-side path restore. |
| ERP-REC-BUG-008 | `down()` membuat support index, tetapi `up()` tidak melepasnya setelah unique index kembali. | Migration concurrency; `product_price_histories`. | Re-run menghasilkan schema fingerprint berbeda. | Extra write/storage cost dan recovery migration drift. |

### Root Cause Categories

1. Database dan filesystem memiliki transaction boundary berbeda.
2. Backup artifact tidak memiliki logical snapshot, immutable identity, atau signed
   manifest yang authoritative.
3. Restore memulai mutation sebelum memiliki complete recovery contract.
4. Capacity, integrity, dan migration contracts tidak simetris.
5. Recovery background work belum diserialisasi dengan backup/restore operation.

### Closure Strategy

| Root Cause | Closure |
| --- | --- |
| Cross-resource transaction | `AttachmentLifecycleService` melakukan verified staging, durable bind journal, after-commit publish, compensating discard, dan deferred delete. |
| Sequential snapshot | MySQL `REPEATABLE READ` plus `START TRANSACTION WITH CONSISTENT SNAPSHOT`; SQLite memakai transactional snapshot. |
| Weak artifact integrity | Manifest v2 ditandatangani HMAC-SHA256; archive, entry, row multiset, size, schema, dan storage file hash diverifikasi. |
| Mutable identity | UUID recovery-set ID, UUID filename/path, create-no-overwrite, unique DB metadata, dan archive checksum binding. |
| Asymmetric capacity | Hard limit aplikasi dihapus; ZIP, gzip NDJSON, 1 MiB stream, 250-row insert chunk, capacity preflight, dan CLI path restore. |
| Migration drift | `up()` melepas support index setelah unique index tersedia; `down()` hanya membuat support index bila belum ada. |

## 3. Recovery Architecture Review

### Architecture Principles

| Principle | Implementation |
| --- | --- |
| Atomicity | DB restore dan storage swap berada dalam satu controlled operation. DB rollback ditambah filesystem rollback journal menutup cross-resource failure. |
| Consistency | One logical DB snapshot, schema/FK fingerprint, dependency-ordered restore, exact storage set, dan post-restore row/file reconciliation. |
| Durability | Recovery operation table dan filesystem journal membedakan `prepared`, `committed`, `completed`, `rolled_back`, dan `recovery_required`. |
| Authenticity | HMAC-SHA256 mengikat seluruh canonical manifest ke deployment signing key. |
| Immutability | Setiap archive memiliki UUID path dan publikasi menolak target existing. |
| Auditability | `database_backups` menyimpan set ID, archive checksum, manifest version, metadata, verification time, creator, dan completion time. |
| Maintainability | Existing `DatabaseBackupService` diperkuat; hanya satu focused attachment lifecycle service ditambahkan. Tidak ada generic RecoveryEngine. |
| Operational Simplicity | Backup/restore/reconcile memakai satu lock, scheduler existing, maintenance mode, dan command server-side. |

### Recovery Set v2

```text
Recovery Set UUID
|-- manifest.json (version, timestamp, schema, FK, checksums, HMAC)
|-- database/*.ndjson.gz (streamed logical snapshot)
|-- storage/local/* (private files, journals, document binary)
`-- storage/public/* (configured public assets/attachments)
```

Control-plane table seperti cache, jobs, sessions, migrations, `database_backups`,
dan `database_recovery_operations` dikecualikan agar restore tidak menghapus katalog
recovery point atau operation journal yang sedang mengendalikan recovery.

### Service Dependency

```text
Controller / Console
        |
DatabaseBackupService ---- Cache recovery lock
        |                  MaintenanceMode
        |                  DB / Schema / ZipArchive
        |                  Storage local/public
        `---- AttachmentLifecycleService ---- durable attachment journals
```

### RPO and RTO

- RPO mengikuti recovery set terakhir yang selesai dan terverifikasi. Default
  scheduler harian berarti operational RPO maksimum satu interval schedule; tidak
  ada klaim point-in-time log shipping pada patch ini.
- RTO bergantung jumlah row, total binary, throughput disk, dan DB insert rate.
  Restore streaming menghilangkan hard size limit aplikasi, tetapi maintenance mode
  tetap aktif sampai full post-restore validation selesai.
- Backup tidak mengambil table write lock. Long-lived consistent read dapat menahan
  undo history MySQL, sehingga duration dan free space harus dimonitor pada data
  production besar.

## 4. Backup Architecture Review

### Pipeline

1. Ambil global recovery lock berdurasi enam jam.
2. Rekonsiliasi interrupted restore dan attachment journal lama.
3. Buat recovery-set UUID dan isolated work directory.
4. Ambil schema descriptor termasuk columns, indexes, dan foreign keys.
5. Mulai one logical database snapshot.
6. Stream setiap table sebagai UTF-8 NDJSON gzip tanpa materialisasi seluruh table.
7. Hitung compressed SHA-256, sequential content digest, order-independent row
   fingerprint, row count, dan compressed size.
8. Enumerasi configured local/public disk; exclude only local backup directory agar
   archive tidak mereplikasi dirinya sendiri.
9. Hitung hash dan size setiap binary.
10. Bentuk canonical manifest dan HMAC-SHA256 signature.
11. Bangun ZIP, publish ke UUID path dengan create-no-overwrite, lalu inspect ulang.
12. Simpan verified recovery metadata ke `database_backups`.

### Manifest Contract

Manifest memuat version, recovery-set ID, created time, app/environment metadata,
DB connection/driver/snapshot mode, schema fingerprint, table schema/FK metadata,
row count/fingerprint, storage disk/path/hash/size, archive entry path, recovery
format, digest, signature, dan key ID. Invalid, duplicate, missing, extra, traversing,
tampered, atau unknown-version entry ditolak.

### Consistent Snapshot Evidence

MySQL fault rehearsal menyuntikkan update melalui connection kedua setelah snapshot
dimulai tetapi sebelum `system_settings` diekspor. Live value menjadi
`Concurrent During Backup`, sedangkan archive tetap menyimpan `Snapshot Before`.
Restore mengembalikan `Snapshot Before`; manifest mencatat
`repeatable-read-consistent-snapshot`.

### Immutable and Verifiable Evidence

- Dua create pada detik yang sama menghasilkan UUID/path berbeda.
- Kedua archive tetap ada dan `verify()` true terhadap checksum record masing-masing.
- Manifest yang `created_at`-nya dimodifikasi ditolak sebelum DB/storage mutation.
- Entry hash, archive checksum, HMAC, key ID, version, schema, count, dan size harus
  seluruhnya cocok.

## 5. Restore Architecture Review

### Pipeline

1. Ambil global recovery lock dan reconcile interrupted operation.
2. Stream-copy source ke isolated staging path.
3. Buka ZIP dengan consistency check.
4. Parse dan verifikasi signed manifest serta exact entry set.
5. Stream-hash seluruh database/storage entry.
6. Verifikasi schema fingerprint dan version compatibility.
7. Jalankan free-capacity check.
8. Extract ke staging dan dry-run seluruh NDJSON row/column/count.
9. Aktifkan maintenance mode sebelum active storage plan dibuat.
10. Persist operation `prepared` dan durable storage rollback journal.
11. Kosongkan table child-to-parent, lalu isi parent-to-child berdasarkan FK graph.
12. Hitung ulang row count dan order-independent fingerprint setiap table.
13. Swap storage ke recovery set, verify setiap file, lalu cocokkan exact path set.
14. Tandai operation `committed` di transaction yang sama.
15. Commit, reconcile attachment lifecycle, cleanup work directory, tandai
    `completed`, lalu buka sistem.

Tidak ada active row atau file yang dihapus sebelum archive, manifest, schema,
capacity, entry hash, dan dry-run selesai.

### Crash State Matrix

| Failure Window | Durable State | Automatic Action | Result |
| --- | --- | --- | --- |
| Before journal | No active mutation | Delete staging | Active state unchanged |
| `prepared`, before DB commit | Old DB transaction remains/rolls back; storage may partial | Infer published files, remove incoming, move rollback files back | `rolled_back` |
| DB and storage committed | Operation status commits with DB | Keep new storage; cleanup journal only | `completed` |
| Rollback storage temporarily fails | Journal retained | Mark `recovery_required`, scheduler retries under lock | Controlled, auditable |
| Housekeeping fails after commit | `committed` retained | Scheduler completes cleanup; never undo committed restore | No false failure rollback |

### Large and Legacy Restore

- HTTP request tidak lagi mempunyai application-level 50 MB rule.
- `system:backup-restore {path}` menyediakan server-side streaming restore yang
  tidak bergantung PHP upload limit.
- Legacy JSON hanya diterima bila original `DatabaseBackup` record dan checksum
  SHA-256 masih tersedia. Unregistered legacy payload ditolak.

## 6. Attachment Recovery Review

### Lifecycle

```text
Verified temporary write
        |
DB row references temporary path + durable bind journal
        |
Database commit
        |
After-commit verified publish to final path
        |
Atomic DB reference switch
        |
Temporary file and journal cleanup
```

Rollback memanggil `discardAll`; bila storage belum tersedia, journal tetap ada.
Reconcile mengenali model hilang, reference rollback, reference final, pending read,
dan deferred delete. Journal tidak dihapus sebelum cleanup benar-benar berhasil.

### Integrated Modules

| Area | Integration |
| --- | --- |
| Procurement | Purchase Request, Supplier Invoice, Supplier Payment |
| Transaction | Purchase receipt, Customer/Supplier Return, inspection attachment |
| Clinical | Medical Record attachment |
| Document | Registry PDF, template, signature, pharmacist document |
| System | Logo/favicon setting |
| Legacy private relocation | Purchase receipt, Return attachment, Medical Record download, security relocation command |

### Storage Failure Matrix

| Scenario | Expected Recovery | Evidence | Result |
| --- | --- | --- | --- |
| Directory missing/unavailable | Controlled validation; no DB commit | Root-as-file fault | PASS |
| Permission denied | Controlled validation; no orphan journal | Fault adapter write denial | PASS |
| Disk full/write failure | Controlled validation; no business state | Fault adapter ENOSPC-equivalent | PASS |
| Temporary read failure | Keep DB pending reference and journal; retry | Publish deferred, later reconcile success | PASS |
| Temporary delete failure | Preserve binary and journal; retry | Delete deferred, later reconcile success | PASS |
| DB rollback after staging | Delete pending and journal | Forced transaction exception | PASS |
| Process interruption | Scheduler reconciles durable journal | Bound/unbound and crash journal tests | PASS |

## 7. Consistency Matrix

| State Area | Recovery Verification | Final Result |
| --- | --- | --- |
| Database tables | Payload row/column/count dry-run; post-insert count and signed multiset fingerprint for every recoverable table | IDENTICAL |
| Foreign keys | Schema fingerprint includes FK metadata; two-phase dependency order; full regression and MySQL restore pass | VALID |
| Stock / movement | Recoverable rows use the same all-table fingerprint gate; stock business regressions remain green | IDENTICAL TO RECOVERY POINT |
| Financial / outstanding | Financial, debt, receivable, invoice, ledger, and payment rows use the same gate; full business regressions pass | IDENTICAL TO RECOVERY POINT |
| Audit trail | Audit tables are included in database set and row fingerprint validation | IDENTICAL TO RECOVERY POINT |
| Document Registry | Metadata is in DB set; generated binary is in configured storage set | IDENTICAL |
| Attachment / binary | Exact disk path list plus SHA-256 and size validation; pending journal reconciliation after commit | IDENTICAL OR VALIDLY FINALIZED |
| Private/public storage | Newer files absent from selected recovery point are removed; selected files restored and rehashed | IDENTICAL |
| Backup archive | Archive checksum, manifest digest/HMAC, entry hash/size, version, and schema compatibility | VERIFIED |
| Dashboard / analytics / reports | Derived from restored authoritative tables; full dashboard/report regression passes | CONSISTENT |
| Recovery metadata | Backup catalog stores version/checksum/set metadata; catalog dan operation control plane tetap di luar restored business snapshot | AUDITABLE |

Post-restore validation berlangsung sebelum transaction commit. Satu row, duplicate,
missing row, changed value, missing file, extra file, changed size, atau changed hash
menggagalkan gate dan memicu rollback.

## 8. Performance Impact

| Dimension | Design / Evidence | Impact |
| --- | --- | --- |
| Memory | Cursor export, gzip stream, ZIP stream, 1 MiB hashing, 250-row restore chunks | Tidak memuat seluruh DB atau archive ke memory |
| Large payload | 52 MiB incompressible binary menghasilkan archive >50 MiB dan berhasil dipulihkan | Hard limit aplikasi ditutup |
| CPU | SHA-256/HMAC plus row multiset fingerprint dan post-restore rehash | Tambahan CPU linear; dipilih untuk integrity guarantee |
| Disk I/O | Staging, archive, extraction, rollback path, dan final full read verification | Membutuhkan capacity preflight dan reserve 16 MiB |
| Database | Backup memakai consistent read; restore memakai satu controlled write transaction | Backup tidak memblokir writer, tetapi undo retention perlu monitoring; restore memerlukan maintenance window |
| Storage lock | Global backup/restore/reconcile lock, TTL enam jam | Mencegah overlap/race; backup kedua mendapat controlled error |
| Throughput | Single recovery operation, sequential table/file stream | Predictable dan auditable; tidak menambah parallel I/O complexity |
| Storage cost | Full immutable recovery set; default retention 30 hari | Biaya linear terhadap DB + selected storage; prune existing tetap dipakai |
| Full regression | 430 tests / 3,279 assertions / 455.42 seconds | 0 functional regression |
| MySQL rehearsal | Final end-to-end command 19 seconds pada fresh disposable schema dan seeded control data | Small-environment proof; production RTO tetap harus diukur dengan production-sized clone |

Patch tidak mengklaim incremental backup, deduplication, point-in-time binlog replay,
atau cross-region replication. Hal tersebut merupakan pilihan deployment/DR tier,
bukan syarat untuk menutup defect implementasi Recovery Set v2.

## 9. Architecture Decision Record

| ADR | Decision | Alternatives Considered | Rationale |
| --- | --- | --- | --- |
| ADR-REC-P-001 | Perkuat `DatabaseBackupService` existing. | Generic RecoveryEngine baru. | Scope tetap dekat ownership existing dan lebih mudah diaudit. |
| ADR-REC-P-002 | Tambah focused `AttachmentLifecycleService`. | Direct store/delete; queue engine generik. | Menutup transaction gap tanpa mengubah synchronous workflow/API. |
| ADR-REC-P-003 | ZIP + gzip NDJSON streaming. | One giant JSON; DB-native binary dump. | Portable Laravel implementation, chunkable, verifiable, dan memory-safe. |
| ADR-REC-P-004 | MySQL consistent snapshot. | Pause all writers saat backup. | Menjaga one logical point tanpa mengubah business availability. |
| ADR-REC-P-005 | HMAC-SHA256 canonical manifest. | Shape-only check; unsigned checksum. | Menjamin authenticity dan integrity dengan dependency existing. |
| ADR-REC-P-006 | UUID immutable path plus create-no-overwrite. | Timestamp filename. | Menghilangkan collision dan ambiguous recovery point. |
| ADR-REC-P-007 | Full DB + configured storage recovery set. | Database-only backup. | Metadata dan binary harus pulih bersama. |
| ADR-REC-P-008 | Durable filesystem rollback journal plus DB operation status. | Best-effort catch cleanup. | Memungkinkan recovery setelah process interruption di setiap commit window. |
| ADR-REC-P-009 | FK dependency-order two-phase restore. | Mengandalkan FK disable saja. | Portabel saat FK toggle tidak berlaku di outer transaction dan mencegah cascade loss. |
| ADR-REC-P-010 | Signed order-independent row fingerprint. | Sequential hash atau in-memory row sort. | Mendeteksi changed/missing/duplicate row tanpa false positive order dan tanpa memory spike. |
| ADR-REC-P-011 | Restore local-driver disks secara atomic. | Menjanjikan atomic swap pada remote object store. | Rename/copy rollback semantics dapat diaudit; remote tier memerlukan adapter-specific strategy terpisah. |
| ADR-REC-P-012 | Dedicated stable signing key direkomendasikan; app key menjadi fallback. | Menyimpan key di archive. | Secret tidak boleh ikut backup; rotasi key harus direncanakan agar archive lama tetap verifiable. |

## 10. Bug Register

| ID | Severity | Module / Scenario | Baseline Actual | Recovery Strategy and Fix | Regression Evidence | Status |
| --- | --- | --- | --- | --- | --- | --- |
| ERP-REC-BUG-001 | High | Attachment rollback | DB rollback, one orphan file | Staging, bind journal, after-commit publish, discard on rollback | Forced DB rollback leaves 0 pending/journal | **CLOSED** |
| ERP-REC-BUG-002 | High | Storage outage | Raw directory exception | Catch/map storage failure to validation error; retain retry journal only when needed | Directory, permission, disk-full/write faults controlled | **CLOSED** |
| ERP-REC-BUG-003 | High | Backup completeness | DB metadata restored, binary missing | Recovery Set includes configured private/public storage and document binary | DB plus private/public exact restore | **CLOSED** |
| ERP-REC-BUG-004 | High | Tamper restore | Modified payload accepted | Canonical HMAC manifest, archive/entry/schema/row/file validation before mutation | Tampered manifest rejected; live state unchanged | **CLOSED** |
| ERP-REC-BUG-005 | High | Same-second create | First backup overwritten | UUID set/path, unique metadata, create-no-overwrite, record checksum binding | Two same-second sets remain independently verified | **CLOSED** |
| ERP-REC-BUG-006 | High | Concurrent export | Parent/child mixed snapshot | Repeatable-read consistent snapshot | Mutation injected after snapshot start; archive/restore retain old logical point | **CLOSED** |
| ERP-REC-BUG-007 | High | >50 MB restore | Valid 53 MB payload rejected | Remove request max; stream/compress/chunk; add server-side path command | 52 MiB random binary archive >50 MiB restored | **CLOSED** |
| ERP-REC-BUG-008 | Medium | Migration down/up | Redundant support index | Conditional support index in down; remove after unique recreated in up | MySQL up/down/up index list identical | **CLOSED** |
| ERP-REC-HIDDEN-009 | High | Scheduler vs long restore | Reconcile could rollback active `prepared` operation after five minutes | Shared six-hour lock around backup, restore, DB recovery, and attachment reconcile | Held-lock command defers; concurrent backup controlled | **CLOSED** |
| ERP-REC-HIDDEN-010 | High | Partial storage swap rollback | Untouched destination could be deleted by broad rollback | Journal records whether path existed and staged/rollback evidence; rollback is idempotent | Pre/post-commit crash journal fault tests | **CLOSED** |
| ERP-REC-HIDDEN-011 | High | FK cascade during restore | Parent delete could remove child already restored when FK toggle ineffective | Delete all child-to-parent, insert parent-to-child using signed FK graph | SQLite and MySQL full restore pass; post-row fingerprint exact | **CLOSED** |
| ERP-REC-HIDDEN-012 | Medium | Journal cleanup outage | Journal could be removed while pending cleanup failed | Delete journal only after verified cleanup; unreferenced bound pending is discarded on reconcile | Read/delete outage defer and later reconcile | **CLOSED** |

Final bug count: Critical 0, High 0 open, Medium 0 open.

## 11. Recovery Readiness

### Readiness Matrix

| Area | Status | Evidence |
| --- | --- | --- |
| Transaction rollback compatibility | READY | Existing 12-operation ACID baseline plus 430-test regression remains green |
| Attachment recovery | READY | Staged lifecycle, durable journal, fault/reconcile suite |
| Backup consistency | READY | Injected concurrent MySQL mutation isolated |
| Backup immutability/authenticity | READY | UUID, no overwrite, checksum, HMAC, signed manifest |
| Database + binary completeness | READY | Unified recovery set and exact post-restore validation |
| Large dataset application path | READY | >50 MiB recovery set restored; CLI path available |
| Migration safety | READY | MySQL up/down/up no drift |
| Operational audit | READY | Backup metadata, recovery operation status, journals, logs |
| Physical daemon/OS/power chaos | RE-CERTIFICATION SCENARIO | Must run on isolated staging/replica; not an open source finding |
| Off-host/WORM replication | DEPLOYMENT CONTROL | Configure outside local application host according to production DR tier |

### Backward Compatibility

- Business Rule: unchanged.
- Workflow and Approval: unchanged.
- Financial and Inventory logic: unchanged.
- API route, request field, and response contract: unchanged.
- Permission names and authorization flow: unchanged.
- UI flow: unchanged.
- Existing controller/service ownership: retained.
- Database change: additive recovery metadata/control-plane migration only.
- Legacy JSON restore: retained only with original checksum record; unsafe
  unregistered payload intentionally rejected.

### Deployment Notes

1. Jalankan migration recovery metadata sebelum backup/restore production.
2. Set `BACKUP_SIGNING_KEY` minimal 32 byte dan simpan stabil di secret manager.
3. Set `BACKUP_STORAGE_DISKS` ke seluruh local-driver disk yang wajib dipulihkan.
4. Pastikan staging/rollback free space, scheduler, cache lock, dan maintenance mode
   berfungsi pada setiap application node.
5. Salin recovery set terverifikasi ke off-host immutable storage sesuai policy.
6. Jalankan restore drill pada clone production-sized untuk menetapkan RTO aktual.
7. Ulangi ERP-REC-001 termasuk daemon/OS/power/network fault pada environment
   isolated sebelum mengubah official certification decision.

### Files Changed by This Patch

Recovery core/config/migration:

- `.env.example`
- `config/production.php`
- `app/Models/DatabaseBackup.php`
- `app/Http/Requests/System/RestoreDatabaseBackupRequest.php`
- `app/Services/System/DatabaseBackupService.php`
- `app/Services/Foundation/AttachmentLifecycleService.php`
- `database/migrations/2026_07_14_000001_add_transaction_concurrency_guardrails.php`
- `database/migrations/2026_07_14_000002_add_recovery_metadata_to_database_backups.php`
- `routes/console.php`

Attachment integration:

- `app/Services/Master/PurchaseRequestService.php`
- `app/Services/Master/SupplierInvoiceService.php`
- `app/Services/Master/SupplierPaymentService.php`
- `app/Services/Master/PurchaseService.php`
- `app/Services/Master/ReturnOrderService.php`
- `app/Services/Master/MedicalRecordService.php`
- `app/Services/Master/DocumentRegistryService.php`
- `app/Services/Master/DocumentSignatureService.php`
- `app/Services/Master/DocumentTemplateService.php`
- `app/Services/Master/PharmacistService.php`
- `app/Services/System/SystemSettingService.php`
- `app/Http/Controllers/Master/PurchaseController.php`
- `app/Http/Controllers/Master/ReturnOrderController.php`
- `app/Http/Controllers/Master/MedicalRecordController.php`

Regression/documentation:

- `tests/Feature/RecoveryHardeningTest.php`
- `tests/Support/FaultInjectingFilesystemAdapter.php`
- `tests/Feature/ProductionReadinessTest.php`
- `tests/Feature/SystemSettingTest.php`
- `PROJECT_BASELINE/PATCH/ERP-REC-PATCH-001_ENTERPRISE_ERP_DISASTER_RECOVERY_HARDENING.md`
- `PROJECT_BASELINE/PATCH/README.md`
- `PROJECT_BASELINE/UAT/README.md`

## 12. Final Recommendation

### Final Decision

**PASS**

### Recommendation

Seluruh 7 High dan 1 Medium baseline finding serta 4 hidden recovery defect telah
ditutup. Recovery Set v2 memenuhi consistent, immutable, authenticated,
recoverable, verifiable, atomic, auditable, dan storage-aware contract pada evidence
boundary patch. Tidak ada business rule, workflow, approval, API, permission, UI,
financial, atau inventory behavior yang berubah.

ERP-REC-PATCH-001 dinyatakan **CLOSED / PASS** dan ERP siap mengulang
**ERP-REC-001 Enterprise ERP Failure Recovery Certification**. Official decision
ERP-REC-001 tetap historis FAIL sampai recertification terpisah selesai; patch ini
tidak mengganti certification artifact secara sepihak.

### Final Verification

| Verification | Result |
| --- | --- |
| Critical/High/Medium recovery finding open | 0 / 0 / 0 |
| Orphan/tamper/overwrite/snapshot inconsistency | 0 unresolved |
| Large restore / checksum / manifest / migration drift failure | 0 |
| Unhandled storage/recovery exception | 0 |
| Full regression | PASS, 430 tests / 3,279 assertions |
| PHP lint / Pint / Composer / Vite | PASS |
| Active database modified | NO |
| Disposable database/storage remaining | 0 |
| Business/API/UI/permission rule changed | NO |
