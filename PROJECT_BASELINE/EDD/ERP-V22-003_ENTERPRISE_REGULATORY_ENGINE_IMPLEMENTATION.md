# ERP-V22-003 Enterprise Regulatory Engine Implementation

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V22-003 |
| Produk | Enterprise ERP v2.2 |
| Bagian | Part 3 - Enterprise Regulatory Engine |
| Status implementasi | IMPLEMENTED |
| Tanggal verifikasi | 25 Juli 2026 |
| Runtime verifikasi | PHP 8.3.31, Laravel 12.62.0, PHPUnit 11.5.55 |
| Baseline wajib | ERP-V22-001 dan ERP-V22-002 |
| ADR implementasi | ADR-ERP-V22-003-01 |
| Mode authoritative | OFF |
| Mode shadow | ON |
| Dampak workflow existing | NONE |
| Dampak business rule existing | NONE |
| Dampak API/route/controller existing | NONE |

## 1. Architecture Review

Implementasi ini membaca dan mengikuti:

- `PROJECT_BASELINE/EDD/ERP-V22-001_ENTERPRISE_REGULATORY_REQUIREMENT_ANALYSIS.md`
- `PROJECT_BASELINE/EDD/ERP-V22-002_ENTERPRISE_REGULATORY_ARCHITECTURE.md`
- `PROJECT_BASELINE/EDD/ADR-ERP-V22-003-01_PART3_SCOPE_CONSOLIDATION.md`

Keputusan arsitektur yang diverifikasi:

1. Regulatory Compliance tetap menjadi bounded context logis/shared service di
   dalam modular monolith Laravel.
2. Core menerima immutable contract/DTO dan tidak menerima Eloquent model,
   HTTP request, controller, route, query builder, atau renderer.
3. Regulatory rule bersifat declarative, versioned, effective-dated,
   explainable, dan fail-closed.
4. Product Type, nama bebas, substring, dan category switch bukan sumber
   keputusan regulatory.
5. Purchase Order menjadi source transaction resmi melalui
   `CanonicalSourceSnapshot`.
6. Satu source snapshot dapat menghasilkan satu package dengan banyak document
   plan; setiap line harus tercakup tepat satu kali dan quantity tidak berubah.
7. Renderer dan template tetap berada di Document Platform, di luar core.
8. Existing Document Registry, numbering, audit, actor context, dan telemetry
   digunakan melalui adapter/port.
9. Shadow mode tidak menerbitkan nomor resmi dan tidak membuat artifact resmi.
10. Source domain bersifat read-only bagi Regulatory Engine.

Perbedaan urutan roadmap Part 3, Part 4, dan Part 5 telah dicatat secara
eksplisit dalam ADR. Tidak ada keputusan desain baru yang diam-diam
bertentangan dengan SSOT.

## 2. Implementation Summary

Implementasi additive terdiri dari:

| Layer | Implementasi |
| --- | --- |
| Configuration | `config/regulatory.php` |
| Enum | `RegulatoryMasterStatus`, `RegulatoryPackageStatus`, `RegulatoryShadowStatus` |
| Immutable contract | Canonical source, operation context, rule, decision, resolution, package, canonical snapshot, planning, shadow result |
| Core | Snapshot validator, declarative evaluator, resolver, coverage validator, package builder, canonical snapshot factory |
| Application | Gateway, authorization, operation context factory, master lifecycle, shadow compare, live shadow validation |
| Infrastructure | PO snapshot provider, Eloquent rule provider, numbering adapter, Document Registry adapter, legacy adapter, audit adapter, telemetry adapter, package repository |
| Persistence | Satu migration additive dengan 15 tabel regulatory/registry/observability |
| Seed | `RegulatoryMasterSeeder`, dipanggil oleh `DatabaseSeeder` |
| Console | `regulatory:shadow-validate` |
| Permission | Permission regulatory granular dan role matrix additive |
| Logging | Channel `regulatory` dengan retention 365 hari |
| Regression | Unit, feature, architecture contract, integration, full suite |

Tidak dibuat class god object seperti `RegulatoryEngine`, `PdfEngine`,
`ExcelEngine`, atau `ExportEngine`. Bounded context dipecah menurut ownership
dan contract.

## 3. Master Structure

### 3.1 Persistence

Migration:

`database/migrations/2026_07_24_000001_create_enterprise_regulatory_foundation.php`

Tabel baru:

1. `regulatory_legal_sources`
2. `regulatory_categories`
3. `regulatory_product_profiles`
4. `regulatory_assignments`
5. `regulatory_supplier_qualifications`
6. `regulatory_facility_profiles`
7. `regulatory_authority_assignments`
8. `regulatory_rules`
9. `regulatory_document_packages`
10. `regulatory_document_instances`
11. `document_registry_artifacts`
12. `document_registry_activities`
13. `document_registry_evidence`
14. `regulatory_shadow_comparisons`
15. `regulatory_operation_metrics`

Migration hanya membuat dan menghapus tabel additive milik Part 3. Tidak ada
`Schema::table()` pada tabel transaksi existing dan tidak ada kolom existing
yang diubah.

### 3.2 Baseline Master

`RegulatoryMasterSeeder` bersifat idempotent dan dijalankan dua kali pada
validasi tanpa membuat duplikasi. Baseline yang terpasang:

| Master | Jumlah live |
| --- | ---: |
| Legal source | 5 |
| Regulatory category | 12 |
| Regulatory rule | 13 |
| Regulatory document type | 8 |
| Independent numbering setting | 8 |

Legal source baseline mencakup `PERMENKES_5_2023`, `PERMENKES_5_2026`,
`PERBPOM_12_2025`, `PERBPOM_5_2026`, dan baseline ERP-V22 yang disetujui.

Category dipisahkan dari Product Category. Category baseline mencakup:

- `regular_drug`
- `oot`
- `precursor`
- `psychotropic`
- `narcotic`
- `medical_device`
- `natural_medicine`
- `cosmetic`
- `health_supplement`
- `quasi_drug`
- `pkrt`
- `non_regulated_procurement`

`BMHP` tetap ditangani sebagai operational Product Category; routing regulatory
memerlukan identity dan rule yang eksplisit, sesuai keputusan ERP-V22-001.

Tidak ada assignment produk live yang dibuat otomatis oleh seeder. Ini
disengaja untuk mencegah fakta regulatory palsu.

## 4. Rule Catalog

Rule catalog menggunakan `RegulatoryRuleDefinition` dan
`EloquentRegulatoryRuleProvider`.

Setiap rule memiliki:

- rule ID, code, dan version;
- effective from/until;
- regulatory category dan document type;
- legal source;
- declarative predicate;
- grouping fields;
- separation key;
- quantity/cardinality constraint;
- required facts;
- authority requirement;
- supplier qualification requirement;
- reason code, message key, severity;
- immutable rule hash;
- approval metadata.

Operator yang diizinkan:

`equals`, `not_equals`, `in`, `not_in`, `exists`, `not_exists`,
`greater_than`, `greater_or_equal`, `less_than`, `less_or_equal`,
`contains_value`.

Logical node yang diizinkan: `all`, `any`, dan `none`.

Evaluator menolak operator di luar allowlist. Perbandingan string adalah
perbandingan exact setelah normalisasi case/whitespace; tidak ada pencarian
substring. Resolver tidak mengimpor `ProductType`, tidak membaca nama surat
untuk menentukan category, dan tidak menggunakan `switch` category.

Rule baseline memetakan:

| Regulatory category | Document type |
| --- | --- |
| Obat reguler | `REGULAR_DRUG_ORDER` |
| OOT | `OOT_ORDER` |
| Prekursor | `PRECURSOR_ORDER` |
| Psikotropika | `PSYCHOTROPIC_ORDER` |
| Narkotika | `NARCOTIC_ORDER` |
| Alkes | `MEDICAL_DEVICE_ORDER` |
| BMHP operational route | `BMHP_ORDER` |
| Barang standard/non-special | `STANDARD_PURCHASE_ORDER` |

Aturan legal campuran dan cardinality berasal dari rule fields. Narkotika
memakai batas satu regulatory identity per document plan; tidak ada hardcode
category di core.

## 5. Resolver

Alur runtime:

```text
Approved Purchase Order
    -> PurchaseOrderSnapshotProvider
    -> Canonical Source Snapshot
    -> SnapshotContractValidator
    -> Effective Rule Provider
    -> DeclarativeRuleEvaluator
    -> EnterpriseRegulatoryResolver
    -> Coverage Validator
    -> RegulatoryPackageBuilder
    -> CanonicalRegulatorySnapshotFactory
```

Resolver melakukan:

1. Validasi source eligibility dan snapshot hash.
2. Pemilihan rule berdasarkan intent, status active, dan effective date.
3. Pencocokan assignment terverifikasi dengan predicate rule.
4. Validasi required facts.
5. Validasi supplier qualification.
6. Validasi APJ/authority bila rule memerlukannya.
7. Penolakan tie/conflict pada rule atau assignment.
8. Pembentukan decision yang berisi rule, fact, evidence, reason code, dan
   decision ID.
9. Grouping line berdasarkan document type, separation key, dan grouping facts.
10. Validasi setiap source line tercakup tepat satu kali dengan quantity sama.

Blocker penting:

- `REG.SOURCE.NOT_ELIGIBLE`
- `REG.SNAPSHOT.INTEGRITY_FAILED`
- `REG.PRODUCT.ASSIGNMENT_MISSING`
- `REG.MASTER.REQUIRED_MISSING`
- `REG.SUPPLIER.NOT_QUALIFIED`
- `REG.AUTHORITY.INVALID`
- `REG.CLASSIFICATION.CONFLICT`
- `REG.CLASSIFICATION.ASSIGNMENT_CONFLICT`
- `REG.COVERAGE.MISMATCH`

Semua blocker menghentikan package generation dan tidak menghasilkan dokumen
resmi.

## 6. Package Builder

`RegulatoryPackageBuilder` membuat package immutable secara logis dengan:

- package UID;
- source snapshot ID/hash;
- resolution ID/hash;
- rule set hash;
- actor dan evidence;
- document plan 1:N;
- coverage result;
- package hash;
- mode dan idempotency key.

Package tidak mengubah `purchase_orders`, `purchase_order_items`, approval,
inventory, financial records, atau status workflow.

Repository menggunakan idempotency key hash + intent + mode. Retry tidak
membuat package duplikat pada mode yang sama.

## 7. Canonical Regulatory Snapshot

`CanonicalRegulatorySnapshotFactory` menghasilkan satu snapshot self-contained
yang memuat:

- source lineage;
- resolution lineage;
- rule versions dan hash;
- facility, supplier, authority;
- document plans dan item line;
- regulatory identity;
- reason code dan decision ID;
- evidence;
- content hash setiap document;
- integrity map;
- snapshot hash.

Snapshot factory telah diuji dengan round-trip integrity. PDF, Excel, dan Print
Friendly belum melakukan rendering pada Part 3; seluruh renderer Part 4 wajib
membaca snapshot ini dan dilarang melakukan query atau recalculation baru.

Bug nyata yang ditemukan selama regression adalah `$package` tidak tertangkap
oleh closure pada snapshot factory. Bug diperbaiki dan dikunci oleh test
`test_package_and_canonical_snapshot_are_immutable_replay_inputs`.

## 8. Registry and Numbering

Adapter yang tersedia:

- `ExistingDocumentNumberAdapter` membungkus `DocumentNumberService`.
- `ExistingDocumentRegistryAdapter` membungkus `DocumentRegistryService`.
- `DocumentRegistryArtifact`, `DocumentRegistryActivity`, dan
  `DocumentRegistryEvidence` menambah metadata artifact/activity/evidence secara
  additive.

Setiap Document Type regulatory mempunyai numbering setting independen dengan
namespace `regulatory.<document-code>`. Source PO number tidak dipakai sebagai
nomor Surat Pesanan regulatory.

Shadow/preview tidak mengalokasikan nomor resmi, tidak membuat artifact resmi,
dan tidak memanggil lifecycle publish/issue. Implementasi registry/numbering
siap dikonsumsi oleh Document Platform setelah authority cutover disetujui.

## 9. Compatibility

Backward compatibility dijaga melalui:

- port untuk source, rule, audit, telemetry, numbering, dan registry;
- adapter Purchase Order snapshot read-only;
- `LegacyProcurementLetterAdapter` yang hanya membaca mapping legacy exact;
- existing `ProcurementLetterService` tetap menjadi current engine selama shadow;
- existing routes, controllers, service signatures, API, workflow, approval,
  finance, inventory, dashboard, dan export tetap tersedia.

Relasi model baru pada `Medicine`, `Supplier`, `Branch`, `Pharmacist`,
`PurchaseOrder`, `DocumentType`, dan `DocumentRegistry` hanya navigation/read
relation. Tidak ada caller existing yang diganti.

Permission baru bersifat granular:

`regulatory.view`, `regulatory.resolve`, `regulatory.generate`,
`regulatory.issue`, `regulatory.download`, `regulatory.print`,
`regulatory.reprint`, `regulatory.regenerate`, `regulatory.archive`,
`regulatory.supersede`, `regulatory.cancel`, `regulatory.sign`,
`regulatory.rules.manage`, `regulatory.templates.manage`,
`regulatory.audit.view`.

Role Purchasing menerima hanya permission regulatory planning/read/print yang
diperlukan; issue/lifecycle/rule/template governance tetap dibatasi.

## 10. Shadow Mode

Command:

```text
php artisan regulatory:shadow-validate
php artisan regulatory:shadow-validate --commit
php artisan regulatory:shadow-validate --limit=50
php artisan regulatory:shadow-validate --purchase=<purchase-order-id>
```

Shadow membandingkan:

- status;
- category;
- document type;
- line route;
- document count;
- line identity;
- resolution blocker;
- coverage;
- package/snapshot identity.

Shadow comparison bersifat non-authoritative dan menyimpan actor, correlation
ID, duration, result, legacy fingerprint, target fingerprint, dan differences.

### 10.1 Live Evidence

Validasi dilakukan pada local live business database tanpa
`migrate:fresh`, truncate, atau reset.

| Metric | Hasil |
| --- | ---: |
| Eligible Purchase Order | 502 |
| Processed | 502 |
| Match | 0 |
| Mismatch | 0 |
| Blocked | 502 |
| Error | 0 |
| Business fingerprint unchanged | true |
| Parity complete | false |
| Official package persisted | 0 |
| Persisted comparison evidence | 3 |

Distribusi blocker adalah `REG.PRODUCT.ASSIGNMENT_MISSING` sebanyak 504
blocker line pada 502 PO. Master live menunjukkan:

| Master onboarding | Jumlah |
| --- | ---: |
| Verified product profile | 0 |
| Verified product assignment | 0 |
| Verified supplier qualification | 0 |
| Verified facility profile | 0 |
| Verified authority assignment | 0 |

Interpretasi:

- Shadow pipeline PASS berarti seluruh proses berjalan, tidak error, dan
  business fingerprint tidak berubah.
- `parity_complete=false` adalah hasil data readiness, bukan mismatch engine.
- Engine sengaja fail-closed; tidak ada assignment yang diinferensikan dari
  Product Type atau legacy letter.
- Tidak ada official package/number/artifact karena seluruh source tertahan
  sebelum resolusi.

Live audit dan telemetry additive tercatat pada tabel regulatory. Tabel
transaksi Purchase, Inventory, Finance, Registry existing, dan numbering
existing tidak berubah selama validasi.

## 11. Explainability and Audit

Setiap decision menyimpan:

- `rule`;
- `fact`;
- `evidence`;
- `reason_code`;
- `decision_id`.

Setiap operation context menyimpan:

- actor type;
- actor identifier;
- optional human user ID;
- request ID;
- correlation ID;
- idempotency key;
- mode;
- scope;
- effective date.

Actor berasal dari `EnterpriseActorContext`, sehingga mendukung human, system,
simulation, automation, dan replay tanpa ketergantungan langsung pada
`Auth::user()`.

Audit event minimum:

- `regulatory.resolution.blocked`;
- `regulatory.package.planned`;
- `regulatory.operation.failed`;
- `regulatory.shadow.compared`;
- `regulatory.master.created`;
- `regulatory.master.review_requested`;
- `regulatory.master.activated`;
- `regulatory.master.suspended`.

Master active/generated/issued/archived/superseded/cancelled immutable terhadap
isi definition. Lifecycle status hanya boleh berubah melalui service governance.

## 12. Observability

`LaravelRegulatoryTelemetryAdapter` menyimpan:

- operation;
- result;
- duration;
- source;
- package/document count;
- line count;
- error code;
- correlation ID;
- actor type;
- threshold warning;
- metadata.

Structured log channel:

`storage/logs/regulatory.log`

Retention channel: 365 hari.

Metric operation yang tersedia:

- resolve/package/snapshot;
- shadow compare;
- success;
- blocked;
- mismatch;
- error;
- duration.

## 13. Security

Security controls:

1. Permission granular per mode dan lifecycle.
2. Branch scope pada operation context.
3. Trusted system operation hanya memberi permission mode yang diminta,
   registry, dan audit; tidak otomatis memberi authoritative issue.
4. Issue selalu ditolak saat `regulatory.authoritative_enabled=false`.
5. Aktivasi master membutuhkan human approver.
6. Rule/legal source author tidak boleh self-approve.
7. Evidence wajib untuk verified assignment/profile/qualification/facility/
   authority.
8. Active master tidak dapat diubah atau dihapus melalui model guard.
9. Shadow tidak dapat membuat official artifact.
10. Semua regulatory action dicatat melalui existing audit service dan actor
    metadata.

## 14. Performance

Target konfigurasi Part 3:

| Operation | Target |
| --- | ---: |
| Resolver p95 | 250 ms |
| Package + snapshot p95 | 500 ms |
| Warning threshold | 500 ms |

Regression integration pada SQLite membuat satu verified PO menjadi canonical
package/snapshot tanpa mutation. Live shadow memproses 502 PO dalam satu run
dengan `error=0`; runtime wall-clock validation sekitar 28 detik pada local
environment. Angka ini adalah evidence planning/shadow, bukan benchmark
renderer artifact Part 4.

## 15. Regression Summary

### 15.1 Focused Regulatory Regression

| Suite | Test | Assertion | Result |
| --- | ---: | ---: | --- |
| Regulatory unit + architecture | 12 | 61 | PASS |
| Regulatory feature/integration | 5 | 21 | PASS |
| Full PHPUnit suite | 579 | 4,856 | PASS |

Full suite:

- errors: 0
- failures: 0
- skipped: 0
- runtime PHP: 8.3.31

Coverage regression mencakup:

- hash integrity dan tamper rejection;
- exact declarative evaluation;
- invalid operator rejection;
- missing assignment blocker;
- assignment conflict;
- mixed standard grouping;
- quantity/line coverage;
- package/snapshot integrity;
- master idempotency;
- master draft/review/activation lifecycle with separation of duties;
- active master immutability;
- authoritative guard;
- verified PO integration;
- additive migration boundary;
- port binding and architecture dependency boundary;
- existing full ERP feature suite.

### 15.2 Defect Register

| ID | Temuan | Akar masalah | Perbaikan | Regression |
| --- | --- | --- | --- | --- |
| REG-BUG-001 | Canonical snapshot gagal dibuat | Closure factory tidak menangkap `$package` | Capture dependency closure diperbaiki | PASS |
| REG-BUG-002 | Provider dapat fatal/null pada relasi source nonaktif/terhapus | Eager-load filter tidak menghasilkan error domain eksplisit | Null guard, active legal source, verified authority/profile filter | PASS |
| REG-TEST-001 | Full test POST menerima 419 pada PHP-CGI runner | Runner tidak menandai console test | Harness sementara disesuaikan; bukan perubahan aplikasi | PASS |
| REG-TEST-002 | Role Purchasing assertion lama belum memuat permission regulatory additive | Test baseline belum mengetahui permission baru | Expected contract diperbarui secara eksplisit | PASS |

Tidak ada defect business rule, financial, inventory, workflow, API, atau
database existing yang ditemukan atau diubah.

## 16. Known Limitation

1. PDF, Excel, dan Print Friendly renderer regulatory belum diaktifkan pada
   Part 3. Renderer/template/artifact publication adalah Part 4.
2. Official numbering allocation, signature issuance, delivery, dan supplier
   acknowledgement belum authoritative.
3. Live database belum memiliki verified regulatory product assignment,
   product profile, supplier qualification, facility profile, atau authority
   assignment. Karena itu 502 PO live belum mencapai parity.
4. Baseline seeder tidak mengisi assignment historis secara otomatis. Pengisian
   harus melalui master governance, evidence, effective date, dan approval.
5. Performance benchmark PDF/Excel 100 dan 1.000 artifact menunggu Document
   Platform.

Limitasi tersebut adalah guardrail yang disetujui, bukan alasan untuk
mengaktifkan issuance secara paksa.

## 17. ADR

ADR yang berlaku:

`PROJECT_BASELINE/EDD/ADR-ERP-V22-003-01_PART3_SCOPE_CONSOLIDATION.md`

Keputusan ADR:

- scope Part 3 dikonsolidasikan sesuai mandat implementasi;
- core dan adapter boleh tersedia sekarang;
- renderer, template, official artifact, dan authoritative cutover tetap Part
  4;
- shadow tetap non-authoritative;
- source transaction tidak dimutasi;
- live master gap harus terlihat sebagai blocker;
- Product Type inference ditolak.

## 18. Final Recommendation

Sebelum mengaktifkan `REGULATORY_AUTHORITATIVE_ENABLED=true`, lakukan urutan
berikut:

1. Lengkapi regulatory master per product, supplier, facility, dan APJ dengan
   evidence yang dapat diaudit.
2. Jalankan approval/verification melalui `RegulatoryMasterService`; jangan
   melakukan update langsung pada tabel master active.
3. Ulangi shadow validation sampai `blocked=0`, `mismatch=0`, dan
   `parity_complete=true` pada scope yang akan diaktifkan.
4. Implementasikan Part 4 Document Platform: template resolver, PDF/Excel/
   print adapter, artifact hash, signature, download, print, archive, dan
   delivery evidence.
5. Jalankan output parity dan document governance review per Document Type dan
   branch.
6. Aktifkan authority secara bertahap per Document Type/branch dengan rollback
   flag dan audit approval.

## 19. Final Decision

### Implementation Decision

| Gate | Decision |
| --- | --- |
| Regulatory Master implementation | PASS |
| Regulatory Assignment capability | PASS |
| Declarative Rule Catalog | PASS |
| Resolver | PASS |
| Package Builder | PASS |
| Canonical Snapshot | PASS |
| Registry/numbering adapter | PASS |
| Shadow pipeline | PASS |
| Audit and actor context | PASS |
| Observability | PASS |
| Security guardrail | PASS |
| Backward compatibility | PASS |
| Full regression | PASS |
| Source transaction mutation | NONE |

### Activation Decision

| Gate | Decision |
| --- | --- |
| Live master onboarding | NOT READY |
| Live parity complete | NO |
| Authoritative issuance | DISABLED BY DESIGN |
| Part 4 entry | READY |

### Required Enterprise Declarations

```text
Enterprise Regulatory Engine = IMPLEMENTED
Enterprise Regulatory Resolver = ACTIVE
Enterprise Regulatory Package = ACTIVE
Canonical Regulatory Snapshot = VERIFIED
Shadow Mode = PASS
Backward Compatibility = PASS
Architecture Stability = PASS
Ready for ERP v2.2 Part 4 (Enterprise Document Platform) = YES
```

Status akhir Part 3 adalah **IMPLEMENTED / SHADOW-READY /
NON-AUTHORITATIVE**. Pernyataan ini berarti engine dan kontrak telah aktif dan
terverifikasi, bukan bahwa dokumen regulatory resmi sudah boleh diterbitkan
untuk seluruh histori live.
