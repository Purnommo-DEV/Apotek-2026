# ERP-RI-PATCH-002 - Enterprise ERP Recovery Point Consistency

## Document Control

| Field | Value |
| --- | --- |
| Patch ID | ERP-RI-PATCH-002 |
| Version | 1.0 |
| Status | CLOSED / PASS |
| Execution Date | 2026-07-15 |
| Previous Finding | ERP-REC-V2-BUG-001, High |
| Previous Evidence | `../UAT/ERP-REC-001_ENTERPRISE_ERP_FAILURE_RECOVERY_RECERTIFICATION_V2.md` |
| Final Decision | **PASS** |
| Recommendation | **READY FOR ERP-REC-001 RECERTIFICATION** |
| Change Type | Additive recovery-point consistency hardening |
| Business Rule / Workflow / API / Permission / UI Change | None |
| Financial / Inventory Logic Change | None |
| Migration / Database Schema Change | None |
| New Engine / Framework | None |

## Evidence Boundary

Patch menggunakan `DatabaseBackupService` dan `AttachmentLifecycleService` yang
sudah ada. Validasi race dan performa menggunakan database MySQL disposable dengan
prefix `apotek_ri_patch_` dan `apotek_ri_perf_`; database aktif tidak menjadi target
migration, seed, restore, atau mutasi rehearsal. Seluruh database, storage root,
archive, journal, lock, dan harness sementara telah dihapus setelah pengujian.

Environment evidence:

| Component | Evidence |
| --- | --- |
| PHP | 8.3.31 CLI; large-data run memakai `memory_limit=128M` |
| Framework | Laravel 12.62.0 |
| Database | MySQL 8.4.9, `REPEATABLE-READ` |
| Focused recovery | 20 tests, 182 assertions, 0 failure |
| Full regression | 437 tests, 3,335 assertions, 0 failure |
| MySQL race | Concurrent create PASS; concurrent delete PASS |
| Capacity | 1 MiB, 100 MiB, dan 1 GiB PASS |
| Build / lint | Composer, PHP, Pint, routes, Vite, dan `git diff --check` PASS |

Worktree telah berisi perubahan tidak terkait pada route, migration, view, dan
JavaScript dari implementasi sebelumnya. Perubahan tersebut tidak disentuh atau
dikembalikan oleh task ini. Pernyataan "unchanged" dalam dokumen ini mengacu pada
delta ERP-RI-PATCH-002 yang tercantum pada bagian Files Changed.

## 1. Executive Summary

Temuan High sebelumnya telah ditutup. Sebelum patch, database diekspor terlebih
dahulu, lalu storage dipindai tanpa write barrier yang juga dipatuhi attachment
lifecycle. Attachment yang publish atau delete di antara dua tahap tersebut dapat
membentuk recovery set valid secara checksum dan HMAC, tetapi berisi state dari dua
waktu berbeda. Restore dapat menghasilkan orphan file atau broken attachment.

Patch menambahkan satu recovery-point consistency gate pada service existing.
Attachment create, update, delete, discard, dan relocate menahan gate dari sebelum
storage berubah sampai publish, delete, atau kompensasi selesai. Backup dan restore
menahan gate yang sama selama rekonsiliasi, snapshot database, scan storage,
pembentukan manifest, publikasi archive, restore, dan validasi akhir.

Gate menggunakan cache store `recovery` dan koneksi PDO terpisah dari transaksi
bisnis. Pemisahan ini wajib: lock pada koneksi database bisnis yang sama dapat ikut
menjadi bagian dari transaksi dan belum terlihat proses lain sampai commit. Tidak
ada migration baru; store tetap memakai tabel `cache` dan `cache_locks` existing.

Hasil akhir:

| Quality Gate | Required | Actual | Result |
| --- | ---: | ---: | --- |
| Recovery Point Consistency | 100% | 100% pada seluruh skenario tervalidasi | PASS |
| Database Consistency | 100% | 100% | PASS |
| Attachment Consistency | 100% | 100% | PASS |
| Manifest Consistency | 100% | 100% | PASS |
| Restore Consistency | 100% | 100% | PASS |
| Broken Attachment | 0 | 0 | PASS |
| Missing Attachment | 0 | 0 | PASS |
| Unexpected Attachment | 0 | 0 | PASS |
| Orphan Attachment | 0 | 0 | PASS |
| Recovery Point Mismatch | 0 | 0 | PASS |

## 2. Root Cause Review

### Primary Root Cause

Alur lama membentuk recovery set secara berurutan:

1. `exportDatabaseSnapshot()` membuka consistent snapshot database.
2. Seluruh tabel diekspor.
3. Transaksi snapshot selesai.
4. `collectStorageFiles()` baru memindai private dan public storage.
5. Manifest dibentuk dari hasil kedua proses.

Attachment lifecycle tidak memakai lock yang sama dengan backup. Dua race dapat
terjadi:

| Race | Database Snapshot | Storage Scan | Restore Result Sebelum Patch |
| --- | --- | --- | --- |
| Create | Reference baru belum ada | File baru sudah ada | Orphan file |
| Delete | Reference lama masih ada | File lama sudah hilang | Broken attachment |

Manifest HMAC, archive checksum, entry checksum, dan post-restore validation tidak
dapat mendeteksi masalah ini karena semuanya membuktikan kesetiaan terhadap
manifest, bukan membuktikan bahwa database dan storage berasal dari waktu yang sama.

### Secondary Root Cause Found During Patch

Default cache store memakai database. Banyak attachment di-stage di dalam transaksi
bisnis. Jika lock juga memakai koneksi PDO bisnis yang sama, insert/update row lock
cache ikut transaksi dan tidak terlihat oleh proses backup sebelum commit. Karena
itu sekadar memanggil `Cache::lock()` pada store default tidak cukup.

### Closed Data Flow

| Layer | Closed Control |
| --- | --- |
| Attachment | Lease diperoleh sebelum staging/deletion/relocation dan dilepas setelah finalisasi atau kompensasi. |
| Database | MySQL tetap memakai `START TRANSACTION WITH CONSISTENT SNAPSHOT`. |
| Storage | Private/public scan dilakukan saat attachment mutation gate masih ditahan. |
| Manifest | Dibentuk hanya dari DB dan storage yang dikumpulkan di dalam gate yang sama. |
| Restore | Gate ditahan sampai DB, storage, validation, dan rekonsiliasi selesai. |
| Cache lock | Store `recovery` memakai koneksi PDO terpisah sehingga lock autocommit terlihat lintas proses. |

Root cause status: **CLOSED**.

## 3. Recovery Point Review

### Backup Lifecycle Setelah Patch

1. Ambil lock existing `system:database-recovery`.
2. Ambil gate `system:attachment-recovery-point` melalui cache store `recovery`.
3. Jalankan attachment reconciliation dalam mode quiesced.
4. Hentikan backup secara terkontrol jika journal masih `pending`.
5. Bentuk consistent database snapshot.
6. Scan private storage dan public storage saat gate tetap ditahan.
7. Bentuk metadata serta manifest v2 dari hasil yang identik.
8. Sign manifest, build archive, publish immutable UUID path, lalu verifikasi ulang.
9. Lepas gate dan lock pada blok `finally`.

### Restore Lifecycle Setelah Patch

1. Ambil recovery lock dan attachment gate.
2. Rekonsiliasi interrupted restore existing.
3. Verifikasi archive, manifest HMAC, entry set, checksum, schema, dan capacity.
4. Extract dan dry-run database sebelum active mutation.
5. Restore database dan swap storage melalui durable restore journal.
6. Validasi fingerprint seluruh tabel serta exact storage paths, size, dan SHA-256.
7. Rekonsiliasi attachment dalam mode quiesced.
8. Finalisasi operation journal dan lepaskan seluruh lock.

### Component Alignment

| Component | Recovery Boundary | Status |
| --- | --- | --- |
| Database | Consistent transactional snapshot di dalam gate | PASS |
| Private Storage | Scan dan archive di dalam gate | PASS |
| Public Storage | Scan dan archive di dalam gate | PASS |
| Attachment | Mutation lease memakai gate yang sama | PASS |
| Metadata | Dihitung dari entry yang dikumpulkan di dalam gate | PASS |
| Manifest | Dibentuk dan ditandatangani sebelum gate dilepas | PASS |
| Recovery Set | Archive immutable diverifikasi sebelum publikasi selesai | PASS |

Health-check probe pada path `health/*` bersifat runtime/ephemeral dan tidak memiliki
business reference. Path tersebut sekarang dikecualikan secara eksplisit agar probe
yang terjadi saat backup tidak menjadi unexpected recovery file.

## 4. Attachment Consistency Review

| Operation | Consistency Control | Recovery Result |
| --- | --- | --- |
| Create | Gate diambil sebelum pending binary/journal ditulis; ditahan melewati DB commit sampai final publish. | Reference dan binary selalu wholly included atau wholly excluded. |
| Update | Staged replacement dan deferred deletion berbagi gate reentrant sampai seluruh publish/delete selesai. | Old/new attachment tidak dapat melintasi snapshot boundary secara parsial. |
| Delete | Gate diambil sebelum delete journal; ditahan sampai DB reference berubah dan binary terhapus atau deletion dibatalkan. | Reference dan binary lama selalu wholly included atau wholly excluded. |
| Rename / relocate | `relocateVerified()` memakai gate dan durable journal untuk copy, checksum, serta source delete. | Relocation tidak dapat dipindai di tengah proses; cleanup failure memblokir backup sampai reconcile. |
| Rollback | `discardAll()` dan `cancelDeletions()` menyelesaikan kompensasi sebelum lease dilepas. | Pending binary/journal tidak menjadi recovery point diam-diam. |
| Restart reconciliation | Quiesced reconciliation dijalankan saat gate ditahan. | Journal crash lama diselesaikan sebelum snapshot; unresolved journal membatalkan backup. |

Service pengguna attachment tetap service existing, termasuk system setting,
document registry/template/signature, medical record, purchase request/purchase,
supplier invoice/payment, dan return order. Tidak ada attachment engine baru.

### Concurrent MySQL Evidence

| Metric | Concurrent Create | Concurrent Delete |
| --- | ---: | ---: |
| Barrier | 12,000 rows x 2,048 bytes | 12,000 rows x 2,048 bytes |
| Snapshot | Repeatable-read consistent snapshot | Repeatable-read consistent snapshot |
| Backup duration | 7.641 s | 9.471 s |
| Attachment mutation wait | 6.614 s | 8.630 s |
| Manifest contains file | No, mutation occurred after backup gate released | Yes, deletion occurred after backup gate released |
| Restored DB reference | `null` | `branding/concurrent-delete.txt` |
| Restored files | Empty | Exact expected file and hash |
| Orphan | 0 | 0 |
| Broken attachment | 0 | 0 |
| Unexpected attachment | 0 | 0 |
| Pending journal / lock | 0 / 0 | 0 / 0 |
| Result | PASS | PASS |

## 5. Manifest Review

Manifest v2 existing tetap digunakan. Patch tidak membuat format atau manifest
engine baru. Kontrol existing yang dipertahankan:

- Immutable recovery-set UUID and path.
- Canonical manifest digest.
- HMAC-SHA256 signature dan key identifier.
- Exact archive entry set.
- SHA-256 dan byte size per database/storage entry.
- Database schema fingerprint, row count, dan order-independent row fingerprint.
- Storage disk, path, size, content hash, dan archive path.

Perbaikan konsistensinya adalah boundary pembentukan, bukan format baru. Manifest
baru dibentuk setelah database dan storage selesai dikumpulkan sambil gate yang sama
masih aktif. Quiesced reconciliation wajib menghasilkan `pending = 0`; jika tidak,
backup gagal terkontrol dan tidak ada archive parsial yang dipublikasikan.

Race evidence membuktikan manifest create tidak memuat file yang baru dibuat setelah
snapshot dimulai, sedangkan manifest delete tetap memuat DB reference dan file lama.
Kedua archive lolos verifikasi HMAC/checksum dan dipulihkan tanpa mismatch.

Manifest consistency status: **100% / PASS**.

## 6. Restore Validation Summary

| Area | Validation | Result |
| --- | --- | --- |
| Database | Count, schema, and row fingerprint seluruh included table | IDENTICAL / PASS |
| Attachment | Exact path, size, SHA-256, dan DB reference | IDENTICAL / PASS |
| Document Registry | Metadata berada dalam DB snapshot; binary berada dalam gated storage set | IDENTICAL / PASS |
| Audit Trail | Included database tables dan full regression | PASS |
| Financial | Included database tables, fingerprint validation, dan full regression | PASS |
| Inventory | Included database tables, fingerprint validation, dan full regression | PASS |
| Dashboard | Query behavior full regression terhadap restored-compatible schema/state | PASS |
| Analytics | Query/export behavior full regression | PASS |
| Private Storage | Exact post-restore path set dan hash | PASS |
| Public Storage | Exact post-restore path set dan hash | PASS |
| Interrupted Restore | Durable journal pre-commit rollback dan post-commit completion tests | PASS |

Final recovery counters:

| Counter | Actual |
| --- | ---: |
| Broken Attachment | 0 |
| Missing Attachment | 0 |
| Unexpected Attachment | 0 |
| Orphan Attachment | 0 |
| Recovery Point Mismatch | 0 |
| Unresolved Journal | 0 |
| Residual Recovery Lock | 0 |

## 7. Performance Impact

Large-data rehearsal memakai incompressible binary, MySQL disposable, dan PHP
`memory_limit=128M`.

| Dataset | Source Bytes | Archive Bytes | Generate | Backup | Restore | Peak Memory | Size | SHA-256 | Status |
| ---: | ---: | ---: | ---: | ---: | ---: | ---: | --- | --- | --- |
| 1 MiB | 1,048,576 | 1,090,875 | 0.016 s | 3.204 s | 2.145 s | 48 MiB | Identical | Identical | PASS |
| 100 MiB | 104,857,600 | 104,916,537 | 1.497 s | 17.172 s | 12.566 s | 50 MiB | Identical | Identical | PASS |
| 1 GiB | 1,073,741,824 | 1,073,957,508 | 18.217 s | 179.847 s | 87.608 s | 50 MiB | Identical | Identical | PASS |

Performance assessment:

- Streaming, gzip, chunk insert, dan memory profile existing tidak berubah.
- DB-only writers tidak mengambil attachment gate dan tetap memakai MVCC consistent
  snapshot; tidak ada global table lock baru.
- Attachment mutation diserialisasi hanya terhadap backup/restore atau attachment
  mutation lain yang memakai lifecycle service.
- Default attachment wait adalah 3 detik. Saat backup panjang sedang aktif, request
  menerima validation error terkontrol untuk retry, bukan menahan worker selama
  seluruh durasi backup.
- Backup dapat menunggu attachment aktif maksimal 30 detik sebelum gagal terkontrol.
- Satu recovery operation memakai dua short cache-lock row identities; setelah
  operasi seluruh row lock terbukti berjumlah nol.
- Dedicated PDO mencegah lock query masuk ke transaksi bisnis dan tidak menambah
  query pada tabel domain.

Performance impact: **ACCEPTABLE / PASS**.

## 8. Architecture Decision

### Decisions

| ID | Decision | Reason |
| --- | --- | --- |
| ADR-RI-001 | Reuse `DatabaseBackupService` dan `AttachmentLifecycleService`. | Menjaga ownership dan menghindari engine baru. |
| ADR-RI-002 | Gunakan satu distributed recovery-point gate. | Menutup mixed-time DB/storage boundary secara sederhana. |
| ADR-RI-003 | Gunakan cache store `recovery` dengan PDO terpisah. | Lock tetap visible walaupun attachment di-stage di dalam transaksi bisnis. |
| ADR-RI-004 | Jalankan reconciliation quiesced sebelum snapshot. | Menyelesaikan crash journal sebelum recovery point dibentuk. |
| ADR-RI-005 | Abort backup bila reconciliation masih pending. | Lebih aman gagal terkontrol daripada menandatangani state transisional. |
| ADR-RI-006 | Exclude `health/*`. | Health probe ephemeral bukan business attachment. |

### Rejected Alternatives

| Alternative | Reason Rejected |
| --- | --- |
| New RecoveryEngine / AttachmentEngine | Duplikasi service existing dan over-engineering. |
| Lock pada default DB cache connection | Tidak visible lintas proses sebelum transaksi bisnis commit. |
| Post-hoc DB/file scan saja | Referensi attachment tersebar dan scan tidak membuktikan satu temporal point. |
| Filesystem snapshot khusus OS | Tidak portable dan tidak sesuai arsitektur aplikasi existing. |
| Freeze seluruh business database | Locking terlalu luas; MVCC database existing sudah konsisten. |

### Backward Compatibility

| Contract | Change | Result |
| --- | --- | --- |
| Business rule | None | COMPATIBLE |
| Workflow / approval | None | COMPATIBLE |
| API / controller / route | None | COMPATIBLE |
| Permission | None | COMPATIBLE |
| Financial / inventory | None | COMPATIBLE |
| Database schema / migration | None | COMPATIBLE |
| UI / Blade / JavaScript | None | COMPATIBLE |
| Recovery manifest v2 | Format unchanged | COMPATIBLE |
| Legacy backup restore | Existing guarded path retained | COMPATIBLE |

### Deployment Preconditions

- Tabel existing `cache` dan `cache_locks` harus tersedia.
- Gunakan `RECOVERY_LOCK_STORE=database` dan
  `RECOVERY_LOCK_CONNECTION=recovery_lock`, atau store distributed equivalent yang
  dikonfigurasi secara eksplisit.
- Koneksi `recovery_lock` dibuat otomatis dari konfigurasi default database ketika
  belum didefinisikan.
- Restart queue workers / long-running workers setelah deployment agar konfigurasi
  cache store baru dimuat.
- Monitor controlled retry message saat backup/restore aktif dan sesuaikan wait
  settings hanya berdasarkan SLA operasional.

Architecture decision: **STABLE / MAINTAINABLE / PASS**.

## 9. Regression Summary

| Validation | Result |
| --- | --- |
| Focused `RecoveryHardeningTest` | 20 passed, 182 assertions |
| Date-stable `PatientReceivableTest` | 7 passed, 38 assertions |
| Full PHPUnit regression | 437 passed, 3,335 assertions, 0 failure, 807.89 s |
| MySQL concurrent create | PASS; orphan 0, mismatch 0 |
| MySQL concurrent delete | PASS; broken 0, unexpected 0 |
| MySQL 1/100/1024 MiB | PASS; peak memory 50 MiB |
| Composer validation | PASS |
| PHP syntax | PASS |
| Laravel route loading | PASS |
| Pint scoped style | PASS |
| Vite production build | PASS |
| `git diff --check` | PASS |
| Disposable database cleanup | PASS; 0 residual database |
| Storage/work directory cleanup | PASS; 0 residual harness artifact |

Vite tetap memberi informational warning bahwa bundle JavaScript existing lebih
besar dari 500 kB. Build exit code 0 dan patch tidak mengubah asset/UI.

Full regression run awal mereproduksi satu test-reliability defect: due date tetap
`2026-07-14` menghasilkan status `overdue` ketika suite dijalankan pada
`2026-07-15`. Test tersebut sekarang membekukan waktu ke `2026-07-01`; production
service dan rule overdue tidak diubah. Full run berikutnya lulus seluruhnya.

## 10. Bug Register

| ID | Severity | Finding | Resolution | Evidence | Status |
| --- | --- | --- | --- | --- | --- |
| ERP-REC-V2-BUG-001 | High | DB snapshot dan storage scan tidak memiliki shared mutation barrier. | Gate mencakup attachment lifecycle, backup, restore, reconciliation, dan manifest publication. | Concurrent create/delete MySQL PASS; 0 orphan/broken/mismatch. | **CLOSED** |
| ERP-RI-PATCH-BUG-001 | High | DB-backed cache lock pada koneksi transaksi yang sama belum visible sebelum commit. | Dedicated recovery cache store memakai koneksi PDO terpisah. | PDO identity berbeda; real transaction-contained mutation menunggu child backup 6.614/8.630 s. | **CLOSED** |
| ERP-RI-PATCH-BUG-002 | High | Backup dapat mengesahkan unresolved attachment journal. | Quiesced reconcile dan abort ketika `pending > 0`. | Focused pending-journal guard test PASS. | **CLOSED** |
| ERP-RI-PATCH-BUG-003 | Medium | Health probe dapat terbaca sebagai unexpected storage file. | Exclude `health` dan `health/*` dari recovery set. | Manifest exclusion assertion PASS. | **CLOSED** |
| ERP-RI-PATCH-BUG-004 | High | Final binary dapat terhapus ketika DB reference sudah committed tetapi pending-file cleanup gagal. | Final compensation hanya dijalankan sebelum reference commit; journal dipertahankan sampai cleanup sukses. | Fault injection mempertahankan final file/reference, memblokir backup, lalu reconcile PASS. | **CLOSED** |
| ERP-RI-PATCH-BUG-005 | High | Relokasi legacy dapat menyisakan source dan target ketika source cleanup gagal. | Durable relocation journal, verified replay, dan pending backup guard. | Fault injection menghasilkan controlled failure, backup block, lalu exact source cleanup PASS. | **CLOSED** |
| ERP-RI-PATCH-BUG-006 | High | Main operation dapat dianggap selesai walaupun attachment journal belum terhapus. | Journal cleanup menjadi fail-closed; unresolved journal tetap `pending` dan memblokir backup. | Local journal delete fault mempertahankan final state, backup block, lalu reconcile PASS. | **CLOSED** |
| ERP-REC-V2-REG-001 | Medium, test reliability | Fixed due date berubah makna setelah kalender melewati 14 Juli 2026. | Freeze clock pada scenario test; business rule tetap. | Isolated 7/38 dan full 437/3,335 PASS. | **CLOSED** |

Open Critical bug: **0**. Open High recovery bug: **0**. Open Medium patch bug:
**0**.

Operational boundaries yang tidak diubah oleh patch ini tetap memerlukan runbook
terpisah: offsite immutable replication, signing-key escrow/rotation, serta physical
OS/VM/database-daemon crash drill pada isolated staging. Boundary tersebut bukan
reproduksi recovery-point mismatch dan tidak menurunkan keputusan patch ini.

## 11. Final Recommendation

### Final Decision

**PASS**

ERP-RI-PATCH-002 menutup temuan mixed-time recovery point. Pada skenario yang diuji,
database, private/public storage, attachment, metadata, manifest, dan recovery set
berasal dari satu boundary yang sama. Concurrent data baru, DB-only update,
attachment create, dan attachment delete tidak lagi menghasilkan state parsial.

Patch direkomendasikan untuk:

1. Deployment ke isolated staging dengan environment recovery lock terverifikasi.
2. Smoke backup/restore setelah worker restart.
3. Re-run resmi ERP-REC-001 menggunakan patch ini sebagai remediation baseline.
4. Promosi production setelah precondition deployment dan runbook operasional
   dipenuhi.

### Files Changed

| File | Purpose |
| --- | --- |
| `.env.example` | Recovery lock store/connection dan wait configuration. |
| `app/Providers/AppServiceProvider.php` | Membentuk named recovery-lock connection dari default DB config. |
| `app/Services/Foundation/AttachmentLifecycleService.php` | Shared gate, operation lease, quiesced reconciliation, gated relocation. |
| `app/Services/System/DatabaseBackupService.php` | Gate backup/restore, pending-journal guard, health exclusion. |
| `config/cache.php` | Dedicated `recovery` cache store. |
| `config/production.php` | Configurable recovery/attachment wait limits. |
| `phpunit.xml` | Isolated in-memory recovery lock store untuk PHPUnit. |
| `tests/Feature/RecoveryHardeningTest.php` | Gate, pending journal, health, restore, fault, dan recovery regressions. |
| `tests/Feature/PatientReceivableTest.php` | Deterministic clock untuk regression fixture existing. |
| `PROJECT_BASELINE/PATCH/ERP-RI-PATCH-002_ENTERPRISE_ERP_RECOVERY_POINT_CONSISTENCY.md` | Official patch closure evidence. |
| `PROJECT_BASELINE/PATCH/README.md` | Official patch index. |
| `PROJECT_BASELINE/UAT/README.md` | Menautkan remediation PASS tanpa menimpa keputusan recertification historis. |

### Final Verification

| Verification | Decision |
| --- | --- |
| Business Rule Unchanged | YES |
| Workflow Unchanged | YES |
| API Contract Unchanged | YES |
| Permission Unchanged | YES |
| Financial Logic Unchanged | YES |
| Inventory Logic Unchanged | YES |
| UI Unchanged | YES |
| Migration Added | NO |
| New Engine / Framework Added | NO |
| Backward Compatible | YES |
| Recovery Point Consistent | YES |
| Ready for Recertification | **YES** |
