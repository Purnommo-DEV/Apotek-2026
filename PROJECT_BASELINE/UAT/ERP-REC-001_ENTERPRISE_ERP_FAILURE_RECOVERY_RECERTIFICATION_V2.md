# ERP-REC-001 - Enterprise ERP Failure Recovery Recertification V2

## Document Control

| Field | Value |
| --- | --- |
| Certification ID | ERP-REC-001 |
| Version | 2.0 |
| Status | OFFICIAL RECERTIFICATION |
| Execution Date | 2026-07-15 |
| Previous Decision | FAIL, version 1.0 dated 2026-07-14 |
| Remediation Baseline | `../PATCH/ERP-REC-PATCH-001_ENTERPRISE_ERP_DISASTER_RECOVERY_HARDENING.md` |
| Final Decision | **FAIL** |
| Production Recommendation | **GO-LIVE HOLD FOR DISASTER RECOVERY** |
| Critical Recovery Bug | 0 |
| High Recovery Bug | 1 open |
| Medium Recovery Bug | 0 open |
| Validation Type | Independent source audit, fault injection, concurrent MySQL rehearsal, restore reconciliation, large dataset, and regression |
| Source / Migration / API / UI / Workflow / Business Rule Change | None |

## Evidence Boundary

Recertification ini bersifat validation-only. Tidak ada source code, migration,
database aktif, API, UI, workflow, atau business rule yang diubah. Seluruh MySQL
rehearsal memakai database disposable dengan prefix `apotek_rec_cert_`. Database
aktif `apotek_2026_db` tidak menjadi target migration, seed, backup mutation, atau
restore. Seluruh database disposable, archive, storage root, journal, dan harness
temporer telah dihapus setelah evidence diambil.

Audit keamanan siber khusus tidak termasuk scope final berdasarkan instruksi
operator pada saat eksekusi. Satu test keamanan existing sempat ikut dalam PHPUnit
auto-discovery dan lulus, tetapi hasil itu tidak dinyatakan sebagai cyber security
certification.

Environment dan evidence utama:

| Component | Evidence |
| --- | --- |
| PHP | 8.3.31 CLI, memory limit 128 MiB |
| Framework | Laravel 12.62.0 |
| Database | MySQL 8.4.9, isolation `REPEATABLE-READ` |
| Focused recovery suite | 29 tests, 232 assertions, 0 failure, 101.83 seconds |
| Full regression | 429 passed, 1 failed, 3,266 assertions, 708.59 seconds |
| Isolated regression confirmation | 1 failed, 3 assertions; date-sensitive expectation reproduced |
| Large dataset | 100 MiB, 500 MiB, and 1 GiB backup/restore all PASS |
| Concurrent create race | Valid recovery set restored with 1 orphan file |
| Concurrent delete race | Valid recovery set restored with 1 broken attachment |
| Source/worktree baseline | 403 pre-existing dirty entries; status SHA-256 `065fba074c42a36ac92f37d6afd7a09770250f2aac08db9f47b0e22761695d5d` |
| Source/worktree after validation cleanup | 403 entries; SHA-256 identical to baseline before this document was added |
| Disposable cleanup | 0 `apotek_rec_cert_*` database; 0 recovery work directory |

## 1. Executive Summary

ERP-REC-001 version 2.0 menghasilkan keputusan **FAIL**. Patch berhasil menutup
sebagian besar temuan versi 1.0: database memakai consistent snapshot, archive
memiliki UUID immutable, manifest v2 dan HMAC-SHA256, tampered archive ditolak,
restore menggunakan streaming dan chunk insert, storage memiliki rollback journal,
serta dataset sampai 1 GiB dapat dipulihkan dengan peak memory 50 MiB.

Namun recertification independen membuktikan bahwa database dan storage belum
menjadi satu recovery point atomik. Pipeline menyelesaikan
`exportDatabaseSnapshot()` lebih dahulu, kemudian baru memanggil
`collectStorageFiles()`. Attachment lifecycle tidak mengikuti recovery lock.
Akibatnya attachment yang publish atau delete di antara dua tahap tersebut dapat
menghasilkan archive yang valid secara UUID, checksum, manifest, HMAC, dan database
snapshot, tetapi tidak merepresentasikan satu state sistem yang pernah konsisten.

Dua MySQL race rehearsal yang terpisah membuktikan dampaknya:

1. Attachment dibuat setelah snapshot DB dimulai dan sebelum storage dipindai.
   Restore mengembalikan DB lama tetapi mempertahankan file baru, menghasilkan
   orphan file tanpa recovery journal.
2. Attachment yang sudah direferensikan DB dihapus setelah snapshot DB dimulai dan
   sebelum storage dipindai. Restore mengembalikan referensi DB tetapi tidak binary,
   menghasilkan broken attachment tanpa recovery journal.

Kedua restore selesai tanpa exception. Karena hasil post-restore tidak identik dan
restore melaporkan keberhasilan, finding diklasifikasikan High.

Full regression juga tidak hijau. Fixture Patient Receivable memakai due date tetap
`2026-07-14` tetapi mengharapkan `unpaid`. Pada tanggal eksekusi `2026-07-15`,
business service secara benar menghasilkan `overdue`. Ini adalah defect
reliabilitas test yang date-sensitive, bukan bukti perubahan business rule.

### Quality Gate

| Gate | Required | Actual | Result |
| --- | ---: | ---: | --- |
| Critical Recovery Bug | 0 | 0 | PASS |
| High Recovery Bug | 0 | 1 open | **FAIL** |
| Medium Recovery Bug | 0 | 0 | PASS |
| Restore Failure | 0 | 2 semantic recovery failures | **FAIL** |
| Backup Failure | 0 | 0 | PASS |
| Snapshot Inconsistency | 0 | 2 reproduced scenarios, 1 root cause | **FAIL** |
| Manifest Failure | 0 | 0 accepted invalid manifest | PASS |
| Checksum Failure | 0 | 0 accepted corruption | PASS |
| Orphan File | 0 | 1 | **FAIL** |
| Recovery Integrity Failure | 0 | 2 | **FAIL** |
| Partial Restore | 0 | 2 logically incomplete states | **FAIL** |
| Broken Attachment | 0 | 1 | **FAIL** |
| Data Corruption | 0 | 1 broken DB-to-binary reference | **FAIL** |
| Unhandled Exception | 0 | 0 | PASS |
| Full Regression Failure | 0 | 1 date-sensitive test failure | **FAIL** |

## 2. Recovery Certification Matrix

| Domain | Certification Requirement | Evidence | Status |
| --- | --- | --- | --- |
| Database snapshot | One consistent transactional snapshot | MySQL manifest reports `repeatable-read-consistent-snapshot`; concurrent DB value remains isolated | PASS |
| Recovery set identity | UUID, immutable path, no overwrite | Same-second focused test creates two independently verified paths | PASS |
| Authenticity | Signed manifest and known key | HMAC-SHA256, manifest digest, key ID, and tamper rejection verified | PASS |
| Entry integrity | Exact entry set, size, and SHA-256 | Focused tamper and restore tests PASS | PASS |
| Database restore | Stream, chunk, count, fingerprint | MySQL and focused tests restore DB values and row fingerprints | PASS |
| Storage restore | Exact path, size, and hash | Stable-state private/public restore and 100/500/1024 MiB tests PASS | PASS |
| Attachment lifecycle | Stage, after-commit publish, rollback cleanup, deferred delete | Focused fault suite PASS | PASS in isolated lifecycle |
| Cross-resource recovery point | DB and storage must represent the same instant | Concurrent create and delete race both restore inconsistent state | **FAIL** |
| Interrupted restore | Durable journal rollback/commit reconciliation | Pre-commit rolls back; post-commit preserves committed storage | PASS |
| Capacity | Large valid recovery set must remain restorable | 100 MiB, 500 MiB, and 1 GiB PASS under 128 MiB limit | PASS |
| Business consistency | Financial, inventory, dashboard, audit, and documents consistent | Most regression green; broken attachment and one stale test expectation remain | **FAIL** |
| Cleanup | No disposable DB, archive, journal, or harness remains | Final cleanup query and directory checks return zero | PASS |

## 3. Backup Certification Matrix

| Control | Expected | Actual Evidence | Status |
| --- | --- | --- | --- |
| Consistent database snapshot | All tables from one logical DB point | MySQL REPEATABLE READ consistent snapshot | PASS |
| Database and storage snapshot | One coordinated ERP recovery point | DB export completes before storage scan; concurrent attachment mutation crosses the boundary | **FAIL** |
| Immutable backup | Existing recovery point cannot be overwritten | UUID path and same-second uniqueness test | PASS |
| Manifest version | Explicit supported contract | Version 2 | PASS |
| HMAC signature | Manifest authenticity verified before mutation | HMAC-SHA256 and key ID verified | PASS |
| Archive checksum | Archive bound to catalog record | SHA-256 verification PASS | PASS |
| Entry checksum | Every DB/storage entry verified | Streamed SHA-256 and exact size PASS | PASS |
| Metadata | Snapshot, schema, FK, row, disk, and file metadata present | Manifest inspection PASS | PASS |
| Recovery set completeness | DB plus configured private/public storage | Stable-state test PASS; concurrent cross-resource state FAIL | **FAIL** |
| Backup failure handling | No partial archive publication | Fault paths return controlled validation | PASS |

The cryptographic controls prove that an archive has not changed after creation.
They do not prove that the DB and storage content inside that correctly signed
archive came from the same system instant.

## 4. Restore Certification Matrix

| Control | Evidence | Status |
| --- | --- | --- |
| Source validation | Invalid path and malformed archive rejected | PASS |
| Schema compatibility | Schema fingerprint checked before active mutation | PASS |
| Capacity preflight | Free-space check executes before extraction | PASS with risk boundary |
| Dry run | NDJSON shape, columns, and row count checked | PASS |
| Streaming extraction | 1 MiB stream chunks | PASS |
| Chunk restore | 250-row DB insert chunks | PASS |
| Dependency order | FK metadata determines parent/child restore order | PASS |
| Rollback journal | Storage current/incoming plan persisted | PASS |
| Post-restore DB validation | Row count and order-independent fingerprint | PASS |
| Post-restore storage validation | Exact path set, size, and SHA-256 | PASS against manifest |
| State equality to real ERP point | DB and storage must be mutually consistent | **FAIL** |
| Restart reconciliation | Prepared operation rolls back; committed operation completes | PASS for logical restart simulation |
| Physical daemon/OS restart | Crash infrastructure during active restore | NOT EXECUTED |

Restore faithfully reproduces the signed manifest. The defect is that the manifest
itself may encode a mixed-time DB/storage state. Post-restore validation compares
against that manifest and therefore cannot detect the semantic mismatch.

## 5. Attachment Certification Matrix

| Scenario | Expected | Actual | Status |
| --- | --- | --- | --- |
| Temporary upload | Verified pending binary plus durable journal | Verified | PASS |
| DB rollback after stage | Pending binary and journal removed | Removed | PASS |
| After-commit publish | DB reference moves from pending to final | Published and verified | PASS |
| Temporary read failure | Journal retained and retry publishes | Reconciled | PASS |
| Temporary delete failure | Binary and journal retained until retry | Reconciled | PASS |
| Permission denied | Controlled validation, no business commit | Controlled | PASS |
| Disk full write | Controlled validation, no orphan journal | Controlled | PASS |
| Interrupted pre-commit restore | Old binary restored from rollback journal | Restored | PASS |
| Interrupted post-commit restore | New committed binary retained | Retained | PASS |
| Create during backup | New DB reference and file must be wholly included or excluded | DB excluded, file included; orphan created | **FAIL** |
| Delete during backup | Old DB reference and file must be wholly included or excluded | DB reference included, file excluded; broken attachment | **FAIL** |
| Binary integrity | Restored file size and SHA-256 identical | PASS when file is present in manifest | PASS |

## 6. Integrity Verification Summary

| Integrity Layer | Evidence | Result |
| --- | --- | --- |
| Archive SHA-256 | Verified against `database_backups.checksum` | VALID |
| Manifest digest | Canonical JSON SHA-256 | VALID |
| Manifest authenticity | HMAC-SHA256 and key ID | VALID |
| Database entry hash | Compressed NDJSON SHA-256 | VALID |
| Database row fingerprint | Count plus order-independent XOR/sum digest | VALID |
| Storage binary hash | SHA-256 and exact byte size | VALID |
| Exact archive entries | Missing, extra, duplicate, and traversal entry rejected | VALID |
| Tampered manifest | Rejected before active DB/storage mutation | PASS |
| Semantic recovery-point integrity | Cross-check DB references against same-time storage state | **INVALID / NOT ENFORCED** |

## 7. Recovery Consistency Summary

### Concurrent Create Rehearsal

| Metric | Actual |
| --- | --- |
| DB | Disposable MySQL, active database untouched |
| Snapshot mode | `repeatable-read-consistent-snapshot` |
| Manifest | Version 2, HMAC-SHA256 |
| Backup / restore | 4.108 / 5.805 seconds |
| Before backup | `logo = null`; public files empty |
| Concurrent operation | Publish `branding/cross-resource-race.txt` after DB snapshot begins |
| Manifest storage | Concurrent file included |
| After restore | `logo = null`; concurrent file exists |
| Journal after restore | Empty |
| Result | 1 orphan file; state not identical |

### Concurrent Delete Rehearsal

| Metric | Actual |
| --- | --- |
| DB | Disposable MySQL, active database untouched |
| Snapshot mode | `repeatable-read-consistent-snapshot` |
| Manifest | Version 2, HMAC-SHA256 |
| Backup / restore | 3.312 / 4.825 seconds |
| Before backup | `logo` references binary; binary exists |
| Concurrent operation | Delete attachment after DB snapshot begins |
| Manifest storage | Deleted file omitted |
| After restore | `logo` reference restored; binary absent |
| Journal after restore | Empty |
| Result | 1 broken attachment; state not identical |

### Large Dataset Matrix

| Dataset | Archive Bytes | Generate | Backup | Restore | Peak Memory | DB | Size | SHA-256 | Status |
| ---: | ---: | ---: | ---: | ---: | ---: | --- | --- | --- | --- |
| 100 MiB | 104,920,757 | 7.349 s | 20.984 s | 10.826 s | 50 MiB | Identical | Identical | Identical | PASS |
| 500 MiB | 524,419,259 | 31.403 s | 68.747 s | 32.731 s | 50 MiB | Identical | Identical | Identical | PASS |
| 1 GiB | 1,073,962,154 | 63.006 s | 140.258 s | 71.246 s | 50 MiB | Identical | Identical | Identical | PASS |

Dataset menggunakan binary incompressible dan dijalankan dengan PHP memory limit
128 MiB. Tidak ditemukan timeout atau memory exhaustion.

### Business State

| Area | Evidence | Result |
| --- | --- | --- |
| Database table values | Fingerprint and stable-state restore | IDENTICAL to manifest |
| Financial and receivable | Regression mostly green; one stale fixed-date test expectation | NOT FULLY GREEN |
| Inventory | Stock, purchase, sale, return, and movement regressions green | PASS |
| Dashboard / analytics | Regression green | PASS |
| Audit trail | Included in DB snapshot and regression green | PASS |
| Document registry | Metadata and stable binary restore green | PASS in stable state |
| Attachment | Concurrent DB/storage state mismatch reproduced | **FAIL** |
| Overall ERP state | Must be identical across all resources | **NOT IDENTICAL** |

## 8. Bug Register

| ID | Severity | Module | Scenario | Expected | Actual | Root Cause | Impact | Status |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| ERP-REC-V2-BUG-001 | High | Backup / Attachment / Storage | Attachment publish or delete while backup is between DB export and storage scan | DB and storage are wholly included or excluded from one recovery point | Signed archive restores orphan file or broken DB reference | `createRecoverySet()` calls `exportDatabaseSnapshot()` and then `collectStorageFiles()` without a shared write barrier; attachment lifecycle does not acquire recovery lock | Recovery reports success while document state is incomplete; audit, clinical, procurement, and financial supporting evidence may be missing or orphaned | OPEN |
| ERP-REC-V2-REG-001 | Medium, test reliability | Patient Receivable regression | Test executed one day after fixed due date | Fixture freezes time or derives a future due date | Expected `unpaid`, actual correct status `overdue` | Hard-coded `due_date = 2026-07-14` with no clock freeze | Full regression cannot remain deterministic across calendar dates | OPEN, non-recovery |

## 9. Risk Register

| Risk ID | Severity | Risk | Evidence / Boundary | Required Control |
| --- | --- | --- | --- | --- |
| ERP-REC-V2-RISK-001 | High | Other DB-backed attachment modules share the same mixed-time backup window | Lifecycle service is reused across procurement, clinical, document, return, and system modules | Coordinate backup with attachment publish/delete writers, then recertify every integrated module |
| ERP-REC-V2-RISK-002 | High | Physical daemon, OS, VM, and power restart remain uncertified | Logical process interruption and journal replay tested; infrastructure restart not executed | Isolated staging host/replica chaos drill during backup and each restore phase |
| ERP-REC-V2-RISK-003 | High | Local archive is not proof of site-level disaster survival | Recovery set publication targets local disk | Encrypted offsite immutable replication, retention verification, and offsite restore drill |
| ERP-REC-V2-RISK-004 | Medium | Capacity preflight estimates payload staging but does not certify every rollback/current-storage combination | Large datasets pass with ample disk; constrained restore volume not destructively filled | Dedicated constrained-volume test with measured archive, extraction, rollback, and reserve requirements |
| ERP-REC-V2-RISK-005 | Medium | Six-hour cache lock has no demonstrated renewal for very large production datasets | 1 GiB completes well within lock; multi-terabyte duration not tested | Define supported maximum duration, lock renewal, and operation heartbeat |
| ERP-REC-V2-RISK-006 | Medium | Signing-key rotation can make historical recovery sets unavailable if key retention is not managed | Manifest requires current configured signing key | Document signing-key escrow and rotation compatibility policy |
| ERP-REC-V2-RISK-007 | Medium | Full regression has a calendar-dependent fixture | Failure reproduced on 2026-07-15 | Freeze test clock or derive due date from test time in a separate authorized change |

## 10. Architecture Review

### Strengths

- Existing `DatabaseBackupService` is reused; no generic RecoveryEngine was added.
- MySQL consistent snapshot, schema/FK metadata, streamed gzip NDJSON, UUID archive,
  HMAC manifest, entry hash, and post-restore row fingerprint are sound controls.
- `AttachmentLifecycleService` provides verified staging, after-commit publish,
  deferred delete, durable journal, and retry reconciliation.
- Restore verifies archive, schema, capacity, entries, and DB payload before active
  mutation, then uses a durable operation journal and maintenance gate.
- Large dataset execution demonstrates bounded memory behavior through 1 GiB.

### Blocking Weakness

The database and filesystem controls are individually strong but their backup
boundaries are not coordinated. The implementation serializes backup against other
backup/restore operations, but not against application attachment writes. A valid
cryptographic manifest therefore authenticates a mixed-time recovery point.

HMAC, checksum, and exact post-restore validation cannot close this gap because they
only prove fidelity to the generated manifest, not semantic consistency between DB
references and binary storage.

### Architecture Decision

| Decision | Result |
| --- | --- |
| Database snapshot architecture stable | YES |
| Archive integrity architecture stable | YES |
| Stable-state restore architecture stable | YES |
| Cross-resource recovery architecture stable | **NO** |
| Attachment recovery enterprise-safe under concurrent writes | **NO** |
| Overall disaster recovery architecture production-ready | **NO** |

## 11. Production Readiness

| Gate | Decision |
| --- | --- |
| Backup cryptographically valid | YES |
| Restore stable state | YES |
| Large dataset through 1 GiB | YES |
| Tampered backup rejected | YES |
| Concurrent DB/storage state identical | **NO** |
| Orphan file zero | **NO** |
| Broken attachment zero | **NO** |
| Full regression PASS | **NO** |
| Critical open zero | YES |
| High recovery open zero | **NO** |
| Production Ready | **NO** |
| Enterprise Disaster Recovery Certified | **NO** |

Quality tooling evidence:

| Check | Result |
| --- | --- |
| Recovery PHP lint | PASS |
| Composer validation | PASS |
| Recovery-scope Pint | PASS |
| Global Pint | Baseline FAIL in `bootstrap/app.php` and two factory files outside recovery scope; no auto-fix performed |
| Vite production build | PASS, 88 modules; non-blocking large-chunk warning |
| Route smoke | PASS |
| Backup/reconcile scheduler smoke | PASS |
| `git diff --check` | PASS; only pre-existing CRLF normalization warnings |
| Cyber security audit | SKIPPED by operator instruction |

## 12. Final Recommendation

### Final Decision

**FAIL**

ERP-REC-001 version 2.0 is:

- **NOT CLOSED**
- **NOT VERIFIED AS ENTERPRISE DISASTER RECOVERY**
- **NOT CERTIFIED**
- **NOT READY FOR PRODUCTION DISASTER RECOVERY**

### Required Closure Before Recertification

1. Coordinate the backup boundary with attachment publish and delete operations so
   database references, pending journals, and configured storage are captured as one
   recovery point.
2. Add deterministic concurrent-create and concurrent-delete recovery tests that
   require full pre-backup versus post-restore state equality.
3. Validate orphan count, broken-reference count, exact storage paths, and binary
   hashes after every restore, not only against manifest but also against DB-owned
   attachment references.
4. Make the Patient Receivable test clock deterministic in a separate authorized
   task, then obtain a zero-failure full regression.
5. Re-run this recertification on MySQL with the 100 MiB, 500 MiB, and 1 GiB matrix,
   followed by an isolated physical infrastructure restart drill.

Until these controls pass, ERP-REC-PATCH-001 cannot be considered fully recertified
and the official recovery recommendation remains **GO-LIVE HOLD**.
