# ERP-V22-004 Enterprise Document Platform

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V22-004 |
| Produk | Enterprise ERP v2.2 |
| Bagian | Part 4 - Enterprise Document Platform |
| Status implementasi | IMPLEMENTED |
| Tanggal verifikasi | 27 Juli 2026 |
| Runtime verifikasi | PHP 8.3.31, Laravel 12.62.0, PHPUnit 11.5.55 |
| Library renderer | PhpSpreadsheet 5.9.0, TCPDF 6.10.0 |
| Library QR | endroid/qr-code 6.0.9 |
| Baseline wajib | ERP-V22-001, ERP-V22-002, ERP-V22-003 |
| ADR implementasi | ADR-ERP-V22-004-01 |
| Mode preview | ON |
| Mode authoritative | OFF |
| Dampak workflow existing | NONE |
| Dampak business rule existing | NONE |
| Dampak API existing | NONE |

Dokumen ini adalah baseline resmi implementasi Part 4. Status `IMPLEMENTED`
menyatakan platform, renderer, template resolver, lifecycle, registry, dan
guardrail telah tersedia dan lulus regression. Status ini tidak mengizinkan
penerbitan live sebelum regulatory master dan parity Part 3 dinyatakan lengkap.

## 1. Architecture Review

Implementasi membaca dan mengikuti Single Source of Truth berikut:

- `PROJECT_BASELINE/EDD/ERP-V22-001_ENTERPRISE_REGULATORY_REQUIREMENT_ANALYSIS.md`
- `PROJECT_BASELINE/EDD/ERP-V22-002_ENTERPRISE_REGULATORY_ARCHITECTURE.md`
- `PROJECT_BASELINE/EDD/ERP-V22-003_ENTERPRISE_REGULATORY_ENGINE_IMPLEMENTATION.md`
- `PROJECT_BASELINE/EDD/ADR-ERP-V22-004-01_PART4_DOCUMENT_PLATFORM_SCOPE.md`

Keputusan arsitektur yang dipertahankan:

1. Document Platform adalah shared service terpisah dari Regulatory Engine,
   Procurement, Inventory, Finance, dan Approval.
2. `CanonicalRegulatorySnapshot` adalah satu-satunya sumber isi dokumen.
3. Renderer menerima immutable projection dan tidak melakukan query database,
   klasifikasi regulatory, atau perhitungan business rule.
4. Regulatory Engine tetap menentukan package dan document plan. Document
   Platform hanya menentukan template presentasi dan media output.
5. Existing numbering, Document Registry, actor context, audit, storage, dan
   telemetry digunakan melalui adapter.
6. Template bersifat versioned, effective-dated, immutable setelah aktif, dan
   diselesaikan otomatis.
7. Nomor resmi hanya dialokasikan pada `Issue`.
8. Preview tidak membuat nomor resmi, registry resmi, atau artifact resmi.
9. Source transaction dibaca tanpa mutasi.
10. Kegagalan snapshot, template, permission, branch scope, atau authoritative
    flag menghasilkan fail-closed.

```mermaid
flowchart LR
    Snapshot["Canonical Regulatory Snapshot"] --> Projection["Canonical Document Projection"]
    Projection --> Resolver["Template Resolver"]
    Resolver --> Registry["Versioned Template Registry"]
    Projection --> PDF["PDF Renderer"]
    Projection --> XLSX["XLSX Renderer"]
    Projection --> Print["Print HTML Renderer"]
    Registry --> PDF
    Registry --> XLSX
    Registry --> Print
    PDF --> Artifact["Artifact Storage"]
    XLSX --> Artifact
    Print --> Artifact
    Artifact --> Lifecycle["Review, Approve, Issue"]
    Lifecycle --> Numbering["Part 3 Numbering Adapter"]
    Lifecycle --> ExistingRegistry["Existing Document Registry"]
    ExistingRegistry --> Evidence["Hash, QR, Actor Evidence, History"]
```

Architecture contract diuji dengan source inspection yang melarang dependency
database pada projection builder dan seluruh renderer.

## 2. Implementation Summary

| Layer | Implementasi |
| --- | --- |
| Configuration | `config/document_platform.php` |
| Enum | Output format, lifecycle status, template status |
| Contract | Projection, render context, template profile, artifact result, batch result |
| Core | `CanonicalDocumentProjectionBuilder` |
| Application | Authorization, renderer registry, document lifecycle, batch generation |
| Port | Template resolver, renderer, artifact storage, registry, telemetry |
| Infrastructure | Eloquent resolver, PhpSpreadsheet workbook, PDF/TCPDF, XLSX, print HTML, storage, registry, signature evidence, telemetry |
| Persistence | Enam tabel additive Document Platform |
| Seed | 32 immutable baseline template records |
| HTTP | 12 route additive dengan permission existing regulatory |
| Regression | Unit, architecture, renderer, feature, integration, scale, live shadow, full suite |

Tidak dibuat `DocumentEngine`, `PdfEngine`, `ExcelEngine`, atau rule engine baru.
Komponen dipisahkan berdasarkan contract dan tanggung jawab.

## 3. Document Platform

### 3.1 Input

Platform menerima `CanonicalRegulatorySnapshot` Part 3 yang telah lolos:

- snapshot integrity;
- canonical document content hash;
- source lineage;
- resolution lineage;
- package lineage;
- facility, supplier, dan authority snapshot;
- exact item coverage dan quantity.

Platform menolak snapshot atau document hash yang telah berubah.

### 3.2 Projection

`CanonicalDocumentProjectionBuilder` membuat satu projection netral media:

- identity dokumen;
- nomor atau label belum bernomor;
- title dan label localized;
- facility, supplier, dan authority;
- item table;
- summary;
- terbilang;
- snapshot/content/package hash.

PDF, XLSX, dan Print Friendly HTML membaca projection yang sama. Ketiganya
memiliki `content_hash` semantik yang sama; checksum file boleh berbeda karena
format biner dan media presentasi berbeda.

### 3.3 Persistence

Migration:

`database/migrations/2026_07_25_000001_create_enterprise_document_platform.php`

Tabel additive:

1. `document_platform_templates`
2. `document_platform_documents`
3. `document_platform_artifacts`
4. `document_platform_activities`
5. `document_platform_batches`
6. `document_platform_batch_items`

Migration tidak menggunakan `Schema::table()` terhadap tabel transaksi existing.
Rollback Part 4 hanya menghapus tabel milik Document Platform.

## 4. Template Registry

Registry menyimpan:

| Capability | Field |
| --- | --- |
| Identity | `template_code`, `template_name`, `template_version`, `template_type` |
| Lifecycle | `status`, `active`, `approved_by`, `approved_at` |
| Effective date | `effective_from`, `effective_until` |
| Scope | `branch_scope`, `distributor_scope`, `regulatory_scope` |
| Layout | `layout_version`, `paper_size`, `orientation`, `layout_profile` |
| Format | `supported_formats` |
| Compatibility | `existing_template_key`, `existing_template_id`, `mapping` |
| Integrity | `template_hash`, `provenance`, `metadata` |

Baseline live berjumlah 32 template:

- 8 Document Type;
- 2 locale, yaitu `id-ID` dan `en-US`;
- 2 versi immutable, yaitu `1.0` dan `1.1`.

Versi `1.1` mempunyai priority lebih tinggi dan layout landscape yang telah
lulus visual QA. Versi `1.0` tetap disimpan sebagai histori dan tidak ditimpa.
Seeder idempotent menolak code/version yang sama bila hash berbeda.

Baseline Document Type:

1. Surat Pesanan Obat Reguler
2. Surat Pesanan OOT
3. Surat Pesanan Prekursor
4. Surat Pesanan Psikotropika
5. Surat Pesanan Narkotika
6. Surat Pesanan Alat Kesehatan
7. Surat Pesanan BMHP
8. Purchase Order Standar

## 5. Template Resolver

`EloquentDocumentTemplateResolver` menyaring kandidat berdasarkan:

1. Document Type;
2. active status;
3. effective date;
4. output format;
5. branch scope;
6. distributor ID/code scope;
7. locale;
8. regulatory category scope.

Scoring deterministic memprioritaskan:

1. branch dan distributor specific;
2. distributor specific;
3. branch specific;
4. locale specific;
5. generic baseline;
6. explicit metadata priority sebagai tie-break policy.

User tidak memilih template. Konflik pada skor tertinggi menghasilkan
`DOC.TEMPLATE.RESOLUTION_CONFLICT`; tidak ada fallback acak. Setelah content
dikunci, code/version/hash disimpan sebagai template pin. Render ulang membaca
pin tersebut, bukan current template.

Regression membuktikan template branch dan distributor specific menang ketika
scope cocok, sedangkan snapshot di branch lain kembali ke baseline generik.

## 6. Renderer

### 6.1 Shared Contract

Ketiga renderer mengimplementasikan `DocumentRendererPort`:

| Format | Adapter | Output |
| --- | --- | --- |
| PDF | `SpreadsheetPdfDocumentRenderer` | `application/pdf` |
| Excel | `SpreadsheetDocumentRenderer` | `.xlsx` |
| Print | `PrintFriendlyDocumentRenderer` | HTML UTF-8 |

### 6.2 PDF

PDF dibangun dari workbook PhpSpreadsheet yang sama dengan XLSX, lalu dirender
melalui custom TCPDF writer. Validasi runtime memastikan:

- signature `%PDF-`;
- file tidak kosong;
- minimal satu page;
- A4 dan orientation dari template;
- dynamic footer `Halaman X dari Y`;
- QR PNG embedded;
- seluruh kolom, quantity, unit, summary, dan signature block terlihat.

Visual QA representatif memverifikasi tidak ada blank page, clipping kolom, atau
quantity enam desimal yang tidak semestinya.

### 6.3 Excel

XLSX menggunakan PhpSpreadsheet dan mempertahankan:

- heading tebal dan background;
- border dan alternating row;
- fixed column width;
- wrap text;
- number cell untuk quantity;
- localized summary;
- QR drawing;
- print area, orientation, dan page setup.

Regression membuka kembali workbook melalui `IOFactory`, memverifikasi QR
drawing, dan memastikan quantity `20` tetap bertipe numeric.

### 6.4 Print Friendly HTML

Print output adalah HTML UTF-8 mandiri dengan:

- A4 orientation dari template;
- brand/header;
- metadata facility, supplier, APJ, waktu, PO, dan template;
- table, summary, signature, QR, dan integrity footer;
- print CSS dan page-break protection.

Renderer tidak memuat JavaScript dan tidak melakukan query.

### 6.5 Output Parity

Untuk projection yang sama:

- jumlah item identik;
- quantity identik;
- regulatory identity identik;
- snapshot hash identik;
- canonical content hash identik;
- source business data identik.

Perbedaan hanya pada encoding dan media presentasi.

## 7. Layout Engine

Layout bukan business rule engine. Layout profile mengontrol:

- brand name dan optional snapshot logo;
- primary, header, dan accent color;
- title dan document number;
- A4 paper size dan orientation;
- column width dan alignment;
- summary;
- authority/signature block;
- QR evidence;
- integrity footer;
- PDF page number.

Facility, address, authority, supplier, dan logo berasal dari canonical snapshot,
bukan query master current. Karena itu dokumen historis tidak ikut berubah saat
master diubah.

Template khusus cabang atau distributor ditambahkan sebagai registry record
baru dengan scope dan version baru. Core renderer tidak perlu diubah.

## 8. Preview

Preview tersedia untuk ketiga format. Guardrail preview:

- `DOCUMENT_PLATFORM_PREVIEW_ENABLED` harus aktif;
- permission resolve harus terpenuhi;
- branch scope harus sesuai;
- artifact diberi `is_preview=true`;
- nomor tampil sebagai belum bernomor;
- tidak membuat authoritative registry;
- tidak mengubah PO, inventory, finance, atau approval;
- template pins dan content hash dipertahankan untuk review.

Generate tanpa preview tetap menghasilkan pre-issue artifact dan dapat
di-download oleh actor berizin. Artifact tersebut tidak diperlakukan sebagai
dokumen resmi.

## 9. Issuance Workflow

Lifecycle yang diimplementasikan:

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Previewed: Preview
    Draft --> Generated: Generate
    Previewed --> Generated: Generate
    Generated --> InReview: Submit Review
    InReview --> Approved: Approve
    Approved --> Issued: Issue
    Issued --> Archived: Archive
```

| Tahap | Nomor resmi | Artifact resmi | Registry resmi |
| --- | --- | --- | --- |
| Draft | Tidak | Tidak | Tidak |
| Preview | Tidak | Tidak | Tidak |
| Generated | Tidak | Tidak | Tidak |
| In Review | Tidak | Tidak | Tidak |
| Approved | Tidak | Tidak | Tidak |
| Issued | Ya | Ya | Ya |
| Archived | Dipertahankan | Dipertahankan | Diarsipkan |

Issue:

1. memerlukan human approver dan human issuer;
2. memerlukan authoritative flag;
3. memakai atomic cache lock;
4. melakukan row lock sebelum alokasi nomor;
5. memakai numbering adapter Part 3;
6. merender pinned template;
7. mempublikasikan artifact dan registry;
8. menyimpan signature evidence dan audit.

Retry Issue bersifat idempotent dan mengembalikan nomor/registry yang sama.
Concurrent prepare memakai unique document UID dan mengambil race winner yang
hash-nya cocok.

## 10. Registry

`ExistingDocumentPlatformRegistryAdapter` memakai existing
`DocumentRegistry` sebagai authoritative registry.

Pada Issue, adapter menyimpan:

- document number;
- source reference;
- revision;
- branch;
- generated/published actor dan waktu;
- PDF primary path;
- canonical content hash;
- template pins;
- semua PDF/XLSX/HTML artifact;
- checksum, size, MIME type, template hash;
- signature evidence;
- issuance activity.

Download, print, reprint, archive, dan history dicatat sebagai activity.
Print/reprint menambah `print_count` setelah artifact dan permission berhasil
divalidasi. Archived document tetap dapat di-download sesuai permission dan
retention.

## 11. Digital Signature

Implementasi menyediakan digital signature evidence metadata:

- SHA-256 canonical content hash;
- canonical snapshot hash;
- source snapshot hash;
- document UID dan official number;
- revision;
- generated/signed actor;
- generated/signed time;
- signature evidence hash;
- QR payload dan QR SHA-256;
- PNG QR data URI;
- Document Registry evidence.

Istilah ini tidak mengklaim tanda tangan elektronik tersertifikasi atau PKI.
Tidak ada private key, certificate, atau certificate authority. Status evidence
ditandai `metadata_only` agar tidak menyesatkan auditor.

## 12. Localization

Localization mendukung:

- Bahasa Indonesia `id-ID` dan variasi input `id_ID`;
- English `en-US` dan variasi input `en_US`;
- title, heading, summary, footer, signature label, dan page label;
- format decimal Indonesia menggunakan koma;
- format decimal English menggunakan titik;
- terbilang Indonesia dan English;
- localized date display;
- locale-specific template resolution.

Nomor dokumen tetap berasal dari numbering adapter dan tidak diformat ulang oleh
renderer.

## 13. Performance

Hasil benchmark regression pada PHP 8.3.31:

| Skenario | Format | Hasil | Waktu | Peak memory |
| --- | --- | --- | ---: | ---: |
| 1 lifecycle lengkap | PDF, XLSX, HTML | PASS, 3 official artifacts | 6,275 detik | 88 MB |
| 100 dokumen | PDF, XLSX, HTML | PASS, 300 artifacts dalam 1 ZIP | 46,416 detik | 286 MB |
| 1.000 dokumen | Print HTML | PASS, 1.000 artifacts dalam 1 ZIP | 41,265 detik | 74 MB |
| 80 line satu dokumen | PDF, XLSX, HTML | PASS, PDF multi-page dan parity | 1,812 detik | 82 MB |

ZIP dibuat pada temporary file dan dipublikasikan ke storage melalui stream.
Setiap document item mempunyai status, duration, error, dan artifact IDs.
Kegagalan satu item tidak menghapus hasil item lain.

HTTP synchronous bulk dibatasi 100 dokumen untuk menjaga request timeout.
Service coordinator telah diuji sampai 1.000 dokumen. Orkestrasi queue untuk
1.000 dokumen multi-format production tetap menjadi activation hardening,
bukan alasan menaikkan batas HTTP secara tidak aman.

## 14. Observability

Observability menggunakan:

- `RegulatoryOperationMetric`;
- structured log channel `regulatory`;
- correlation ID;
- request ID;
- actor type dan identifier;
- operation, result, duration, error code;
- source, package, Document Type;
- document/line count;
- format list;
- template code/version/hash pada artifact;
- artifact size, page count, sheet count;
- preview/download/print/reprint/archive activities;
- batch total, success, failure, per-item duration, dan ZIP checksum.

Metric ditulis untuk success dan error. Failure renderer tidak disembunyikan
sebagai file kosong.

## 15. Security

Permission additive:

| Aksi | Permission |
| --- | --- |
| View | `regulatory.view` |
| Resolve/preview | `regulatory.resolve` |
| Generate/bulk | `regulatory.generate` |
| Issue/approve | `regulatory.issue` |
| Download | `regulatory.download` |
| Print | `regulatory.print` |
| Reprint | `regulatory.reprint` |
| Archive | `regulatory.archive` |
| Template management | `regulatory.templates.manage` |
| Audit | `regulatory.audit.view` |

Guardrail:

- branch global scope pada platform document;
- branch validation pada service dan bulk download;
- least privilege middleware pada 12 route additive;
- self-approval ditolak;
- reviewer dan approver harus berbeda;
- Issue membutuhkan actor manusia;
- authoritative issuance membutuhkan explicit feature flag;
- unsupported format ditolak;
- snapshot/template pin mismatch ditolak;
- model active template dan official artifact bersifat immutable;
- exception domain dipetakan ke response 403/409/422 yang sesuai.

## 16. Regression

### 16.1 Automated Result

| Gate | Result |
| --- | --- |
| Document Platform targeted | PASS, 30 tests, 184 assertions |
| Regulatory Engine targeted | PASS, 17 tests, 82 assertions |
| Full ERP regression | PASS, 609 tests, 5.040 assertions |
| Error | 0 |
| Failure | 0 |
| Skipped | 0 |
| PHP lint | PASS, 48 Part 4 related files |
| Laravel Pint | PASS |
| Vite production build | PASS, 88 modules |
| Route validation | PASS, 12 additive routes |
| Migration status | PASS, Part 3 dan Part 4 `Ran` |
| `git diff --check` | PASS |

Regression mencakup:

- architecture/query-free contract;
- three renderer shared port;
- all 8 Document Type;
- PDF validity/page count;
- XLSX validity/numeric cell/QR drawing;
- print content;
- semantic cross-format parity;
- snapshot/document tamper rejection;
- multi-page rendering;
- template immutability/idempotent seed;
- effective version and locale;
- branch/distributor scope;
- template resolution conflict;
- preview/generate/review/approve/issue/archive;
- separation of duties;
- number-at-issue only;
- issue retry idempotency;
- pre-issue download;
- registry/artifact/evidence/activity;
- branch route and bulk archive isolation;
- bulk 100 all-format;
- batch 1.000;
- existing Regulatory Engine;
- existing full ERP behavior.

### 16.2 Visual and Artifact Evidence

Representative PDF was rendered to bitmap and inspected. Evidence verified:

- content is not blank;
- all nine columns fit;
- quantity displays `20` and `12,5`, not six-decimal noise;
- unit is visually separated;
- QR is visible;
- title, facility, supplier, APJ, summary, hashes, signature, and page number are
  visible;
- no overlap or clipping.

Print HTML source contains the same two item rows, snapshot hash, QR, summary,
and signature. XLSX was reopened programmatically and retained one QR drawing
and numeric quantity data type.

### 16.3 Live Validation

Validation menggunakan local live business database tanpa `migrate:fresh`,
truncate, reset, atau source mutation.

| Metric | Result |
| --- | ---: |
| Eligible live Purchase Order | 502 |
| Match | 0 |
| Mismatch | 0 |
| Blocked | 502 |
| Error | 0 |
| Business data unchanged | true |
| Regulatory assignment | 0 |
| Regulatory product profile | 0 |
| Regulatory facility profile | 0 |
| Live platform document | 0 |
| Live platform artifact | 0 |
| Live template | 32 |
| Preview flag | true |
| Authoritative flag | false |

Blocker dominan adalah `REG.PRODUCT.ASSIGNMENT_MISSING`. Ini adalah perilaku
fail-closed yang benar. Karena Part 3 belum memiliki verified live master,
platform tidak memalsukan snapshot, template decision, actor, atau official
document hanya untuk memenuhi demo.

### 16.4 Defect Register

| ID | Temuan | Root Cause | Perbaikan | Result |
| --- | --- | --- | --- | --- |
| DOC-BUG-001 | Pre-issue generate dapat terlihat seperti official artifact | Flag artifact belum membedakan content lock dan issuance | Semua artifact sebelum Issue disimpan sebagai preview/pre-issue | PASS |
| DOC-BUG-002 | Signature evidence memakai source hash sebagai snapshot hash | Dua jenis hash belum dipisahkan | Canonical snapshot hash dan source snapshot hash disimpan terpisah | PASS |
| DOC-BUG-003 | Issue/prepare berisiko duplicate pada retry/concurrency | Atomic lock dan race winner belum lengkap | Cache lock, row lock, unique identity, idempotent retry | PASS |
| DOC-BUG-004 | Bulk download dapat melewati branch scope | Batch archive belum memverifikasi seluruh document IDs | Seluruh item diverifikasi melalui branch-scoped query | PASS |
| DOC-BUG-005 | Archived document memakai preview permission | Permission dipilih dari lifecycle terlalu kasar | Archived/superseded memakai download permission | PASS |
| DOC-BUG-006 | Locale underscore tidak menemukan template | Resolver hanya menerima separator hyphen | Locale dinormalisasi sebelum matching | PASS |
| DOC-BUG-007 | PDF sempat memotong kolom dan menampilkan quantity enam desimal | Portrait width dan numeric writer presentation | Layout 1.1 landscape, width stabil, PDF-localized numeric text | PASS |
| DOC-BUG-008 | Quantity dan unit tampak menempel | PDF writer tidak menerapkan spreadsheet indent | Unit alignment dipusatkan secara konsisten | PASS |
| DOC-BUG-009 | Page footer statis tidak menampilkan total page | Workbook footer tidak cukup untuk writer PDF | Custom TCPDF footer `X dari Y` | PASS |

Tidak ditemukan atau dilakukan perubahan pada business rule, financial,
inventory, procurement approval, existing API, atau source transaction.

## 17. Known Limitation

1. Live regulatory assignment, product profile, supplier qualification,
   facility profile, dan authority assignment belum di-onboard dan diverifikasi.
   Akibatnya 502 PO tetap blocked dan tidak boleh diterbitkan.
2. `DOCUMENT_PLATFORM_AUTHORITATIVE_ENABLED=false`. Preview tersedia, tetapi
   official Issue live sengaja dinonaktifkan.
3. Baseline layout telah lulus renderer dan visual QA, tetapi legal owner serta
   distributor owner tetap harus menyetujui format per Document Type/branch
   sebelum activation Part 5.
4. Signature adalah SHA-256, QR, actor, dan timestamp evidence. PKI/certificate
   signature belum diimplementasikan dan tidak diklaim.
5. Template management permission dan persistence tersedia; UI governance untuk
   upload/approve template baru belum menjadi authoritative surface.
6. Bulk 100 telah diuji untuk semua format. Batch 1.000 telah diuji untuk Print
   HTML. Queue worker untuk 1.000 dokumen multi-format production belum dibuka
   melalui HTTP synchronous endpoint.
7. Delivery ke distributor, acknowledgement, resend, dan external portal/API
   evidence berada di Part 5.
8. Vite build lulus dengan warning existing bahwa main JavaScript chunk lebih
   dari 500 kB. Part 4 tidak mengubah frontend bundle.

Semua limitasi mempunyai guardrail dan tidak menghasilkan silent fallback.

## 18. ADR

ADR berlaku:

`PROJECT_BASELINE/EDD/ADR-ERP-V22-004-01_PART4_DOCUMENT_PLATFORM_SCOPE.md`

Keputusan:

- mandat terbaru menempatkan Document Platform pada Part 4;
- Regulatory Engine tetap producer canonical snapshot;
- Document Platform tetap consumer/shared service;
- renderer, template, artifact, lifecycle, registry, dan evidence termasuk
  Part 4;
- delivery/acknowledgement dan validation breadth tetap Part 5;
- existing workflow dan source domain tidak diubah;
- authoritative activation tidak dipaksakan ketika live master belum lengkap.

Tidak ada keputusan implementasi yang bertentangan dengan ERP-V22-001 atau
ERP-V22-002 tanpa ADR.

## 19. Final Recommendation

Urutan menuju authoritative activation:

1. Onboard dan approve regulatory assignment, product profile, supplier
   qualification, facility profile, serta APJ authority dengan evidence.
2. Jalankan shadow validation sampai `blocked=0`, `mismatch=0`, `error=0`, dan
   `parity_complete=true` pada scope activation.
3. Lakukan legal/distributor sign-off untuk layout 8 Document Type pada setiap
   variasi branch/distributor yang digunakan.
4. Jalankan Part 5 validation untuk preview, PDF, XLSX, print, numbering,
   registry, delivery, acknowledgement, multi-page, dan high volume.
5. Siapkan queue worker dan storage monitoring sebelum batch 1.000 multi-format
   digunakan secara rutin.
6. Aktifkan authoritative flag bertahap per branch/Document Type, bukan secara
   global tanpa evidence.
7. Pantau rendering error, duration, artifact size, queue, storage, download,
   print, dan reprint selama hypercare.

## 20. Final Decision

### Implementation Decision

| Gate | Decision |
| --- | --- |
| Document Platform core | PASS |
| Canonical snapshot consumption | PASS |
| Template Registry | PASS |
| Deterministic Template Resolver | PASS |
| PDF Renderer | PASS |
| Excel Renderer | PASS |
| Print Renderer | PASS |
| Layout and multi-page | PASS |
| Preview | PASS |
| Lifecycle and number-at-issue | PASS |
| Existing Registry integration | PASS |
| Signature evidence | PASS |
| Bulk 100 all-format | PASS |
| Batch 1.000 | PASS |
| Localization | PASS |
| Observability | PASS |
| Security and branch scope | PASS |
| Backward compatibility | PASS |
| Full regression | PASS |
| Source business mutation | NONE |

### Activation Decision

| Gate | Decision |
| --- | --- |
| Platform implementation | READY |
| Live master onboarding | NOT READY |
| Live parity complete | NO |
| Preview | ENABLED |
| Authoritative production issuance | DISABLED BY DESIGN |
| Part 5 entry | READY |

### Required Enterprise Declarations

```text
Enterprise Document Platform = IMPLEMENTED
Template Registry = ACTIVE
Template Resolver = ACTIVE
PDF Renderer = ACTIVE
Excel Renderer = ACTIVE
Print Renderer = ACTIVE
Document Preview = ACTIVE
Enterprise Registry = VERIFIED
Backward Compatibility = PASS
Architecture Stability = PASS
Ready for ERP v2.2 Part 5 (Enterprise Regulatory Validation) = YES
```

Status akhir Part 4 adalah **IMPLEMENTED / PREVIEW-READY /
AUTHORITATIVE-GUARDED**. Aktivasi produksi tetap `NO` sampai Part 5 menutup
live master onboarding, parity, legal layout sign-off, dan operational cutover.
