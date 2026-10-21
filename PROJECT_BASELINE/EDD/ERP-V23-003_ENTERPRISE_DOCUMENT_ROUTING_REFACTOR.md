# ERP-V23-003 Enterprise Document Routing Refactor

> **Current architecture notice:** Pemisahan Operational Document dari
> Regulatory Platform pada dokumen ini tetap berlaku. Pemilihan template
> berdasarkan kategori Procurement Letter telah digantikan oleh ERP-V23-004;
> sumber keputusan current adalah `PurchaseOrder.procurement_letter_type`.

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V23-003 |
| Produk | Enterprise ERP v2.3 |
| Status | IMPLEMENTED AND VERIFIED |
| Tanggal | 5 Agustus 2026 |
| Modul sumber | Purchase Order |
| Klasifikasi dokumen | Operational Document |
| Platform tujuan | Existing Enterprise Document Platform |
| Regulatory Platform | PRESERVED |
| Database / migration | NONE |
| Route / API URL | UNCHANGED |
| Workflow / business rule | UNCHANGED |
| Financial / inventory | UNCHANGED |

## 1. Executive Summary

Action `Cetak Surat Pesanan` pada Purchase Order sekarang diproses sebagai
Operational Document internal Apotek Atlas Farma. Controller tidak lagi
memanggil Enterprise Regulatory Gateway, Regulatory Resolver, Regulatory Rule,
Regulatory Assignment, Regulatory Package, atau Regulatory Document Instance.

Purchase Order langsung diadaptasi menjadi snapshot presentasi immutable untuk
Document Platform. Existing Template Resolver memilih template aktif, lalu
renderer existing menghasilkan PDF, XLSX, dan Print Friendly HTML. Perubahan
ini menghilangkan blocker `REG.RULE.ACTIVE_SET_MISSING` dan
`REG.PRODUCT.ASSIGNMENT_MISSING` dari alur cetak operasional tanpa melemahkan
validasi pada dokumen compliance yang tetap menggunakan Regulatory Platform.

## 2. Business Decision

Empat format berikut merupakan dokumen operasional internal apotek:

- Surat Pesanan Obat Reguler;
- Surat Pesanan Obat Tertentu / Prekursor;
- Surat Pesanan Alat Kesehatan;
- Surat Pesanan BMHP.

Dokumen tersebut bukan bukti compliance pemerintah dan tidak membutuhkan
Regulatory Rule, Product Assignment, supplier qualification, facility profile,
atau Regulatory Package sebelum dapat dicetak. Dokumen legal/compliance di luar
empat format tersebut tetap mengikuti arsitektur Regulatory Platform existing.

## 3. Root Cause

Sebelum refactor, method `preparePurchaseOrder` dan `generatePurchaseOrder`
memanggil `EnterpriseRegulatoryGateway::planPurchaseOrder()`. Gateway menjalankan
resolver fail-closed sehingga Purchase Order operasional ikut membutuhkan active
rule set dan verified product assignment. Coupling ini menghasilkan dua blocker
yang benar untuk dokumen compliance, tetapi salah untuk Surat Pesanan internal.

Lokasi masalah berada pada routing controller, bukan pada template, renderer,
master produk, workflow Purchase Order, atau implementasi Regulatory Engine.

## 4. Architecture

### 4.1 Sebelum

```mermaid
flowchart LR
    PO["Purchase Order"] --> GW["Enterprise Regulatory Gateway"]
    GW --> RR["Regulatory Resolver"]
    RR --> RP["Regulatory Package"]
    RP --> DP["Document Platform"]
    DP --> OUT["Preview / PDF / XLSX / Print"]
```

### 4.2 Sesudah

```mermaid
flowchart LR
    PO["Purchase Order"] --> OA["Operational Purchase Order Adapter"]
    OA --> TR["Existing Template Resolver"]
    TR --> OT["Official Atlas Farma Template"]
    OT --> DP["Existing Document Platform"]
    DP --> OUT["Preview / PDF / XLSX / Print"]
```

Jalur compliance tetap terpisah dan tidak berubah:

```mermaid
flowchart LR
    SRC["Compliance Source"] --> GW["Enterprise Regulatory Gateway"]
    GW --> RR["Regulatory Resolver"]
    RR --> PKG["Regulatory Package and Snapshot"]
    PKG --> DP["Existing Document Platform"]
```

## 5. Implementation

`OperationalPurchaseOrderDocumentAdapter` membaca data existing berikut:

- Purchase Order, nomor, tanggal, cabang, supplier, dan Procurement Letter;
- item, produk, product type, bentuk sediaan, unit, quantity, dan conversion;
- Master Apoteker aktif yang terhubung ke cabang, jika tersedia;
- Document Signature PNG existing, jika tersedia dan efektif.

Adapter membentuk UID, source version, source hash, document content hash, dan
snapshot hash secara deterministik. Snapshot diberi klasifikasi eksplisit
`operational`, memiliki exact line coverage, tidak memiliki `rule_references`
atau `regulatory_routes`, dan tidak membuat record package/instance regulatory.

Document Platform tetap menggunakan canonical snapshot DTO existing sebagai
compatibility contract. Pemakaian DTO tersebut tidak menjalankan Regulatory
Engine; lineage snapshot membedakan operational dan regulatory secara eksplisit.

## 6. Template Routing

| Procurement Letter category | Template document type | Template scope |
| --- | --- | --- |
| `regular`, `obat-reguler`, atau fallback kompatibilitas | `REGULAR_DRUG_ORDER` | `regular_drug` |
| `prekursor`, `precursor`, `obat-tertentu`, `oot` | `PRECURSOR_ORDER` | `precursor` |
| `alkes`, `alat-kesehatan` | `MEDICAL_DEVICE_ORDER` | `medical_device` |
| `bmhp` | `BMHP_ORDER` | `medical_device` |
| `alkes-bmhp` | Dipisah berdasarkan existing `Medicine.product_type` | Alkes dan BMHP |

Pemetaan berada pada konfigurasi Document Platform dan menggunakan kategori
Procurement Letter yang sudah dipilih oleh workflow existing. Adapter tidak
menebak kategori dari nama produk, substring produk, atau Regulatory Assignment.

Existing Template Resolver menerima `template_scope_code` untuk dokumen
operasional dan tetap menerima `regulatory_category_code` serta
`regulatory_identity` untuk snapshot regulatory lama. Perubahan ini additive dan
backward compatible.

## 7. End-to-End Flow

1. User menekan `Cetak Surat Pesanan` pada Purchase Order.
2. Named route dan kontrak request existing menerima daftar format.
3. Operation Context existing memverifikasi permission dan branch scope.
4. Operational adapter mengambil snapshot Purchase Order tanpa regulatory query.
5. Document Type aktif diselesaikan dari kategori Procurement Letter.
6. Existing Template Resolver memilih template Atlas Farma aktif/effective.
7. Existing renderers membuat PDF, XLSX, dan Print Friendly HTML.
8. Modal menampilkan preview dan menyediakan download serta browser print.
9. Audit dan telemetry Document Platform tetap dicatat.

## 8. Regulatory Platform Preservation

Tidak ada file Regulatory Resolver, rule evaluator, package builder, Regulatory
Master, assignment lifecycle, migration, route, atau API yang dihapus atau
diubah oleh refactor routing ini. Direct regulatory regression tetap menguji
bahwa assignment Draft -> Under Review -> Active benar-benar membuka resolver
compliance. Hanya action Purchase Order operational yang tidak lagi menjadi
consumer Regulatory Engine.

Validasi signer compliance pada lifecycle Document Platform tetap berlaku untuk
snapshot regulatory. Snapshot dengan klasifikasi `operational` tidak menjalankan
validasi authority assignment compliance, tetapi tetap membutuhkan permission,
human actor sesuai lifecycle, separation of duty, authoritative flag untuk
issue, dan branch authorization existing.

## 9. Backward Compatibility

| Contract | Hasil |
| --- | --- |
| Named route prepare/generate/download/print | UNCHANGED |
| Request formats | UNCHANGED |
| Response `data.documents` dan `data.resolution` | COMPATIBLE |
| Document Platform renderer/template/registry | REUSED |
| Permission identifier existing | PRESERVED |
| Purchase workflow/status | UNCHANGED |
| Numbering/lifecycle existing | UNCHANGED |
| Database schema/migration | NONE |
| Financial/inventory mutation | NONE |

Permission identifier `regulatory.*` pada konfigurasi backend tetap dipertahankan
sebagai kontrak RBAC existing agar tidak memerlukan migration atau perubahan hak
akses. Nama variabel frontend diubah menjadi operational untuk mencegah coupling
semantik baru. Perubahan nama permission merupakan scope terpisah dan tidak
diperlukan untuk correctness routing.

## 10. Regression Evidence

Regresi operasional membuat empat Purchase Order pada database test dengan:

- `regulatory_rules = 0`;
- `regulatory_assignments = 0`;
- `regulatory_document_packages = 0`;
- `regulatory_document_instances = 0`.

Keempat tipe menghasilkan PDF nonblank, XLSX valid, dan Print Friendly HTML
dengan judul, supplier, serta produk yang benar. Query log membuktikan action
tidak membaca tabel rule, assignment, profile, package, atau instance regulatory.

| Gate | Hasil |
| --- | --- |
| Four-template operational routing | 2 test, 126 assertion, PASS |
| Document Platform + Purchase + Regulatory + architecture combined | 88 test, 832 assertion, PASS |
| Full regression PHP 8.3 | 638 test, 5.421 assertion, PASS |
| PDF / XLSX / Print HTML | PASS untuk empat tipe |
| Combined Alkes-BMHP split | PASS, dua dokumen |
| Regulatory package/instance mutation | ZERO |
| Business mutation | ZERO by architecture and regression |
| PHP lint / JavaScript syntax / Blade cache / Vite build | PASS |

Run diagnostik pada clock host 5 Agustus 2026 menghasilkan 635 test PASS dan
tiga kegagalan fixture yang mengunci data Juli 2026: periode Procurement
Dashboard, nomor Purchase Request, dan status jatuh tempo Supplier Debt. Full
regression kemudian dijalankan ulang dengan clock pin per-method pada baseline
19 Juli 2026 dan menghasilkan 638 test serta 5.421 assertion PASS. Tiga clock
pin sementara telah dihapus dan bukan bagian dari change set.

## 11. ADR

### ADR-ERP-V23-003-01 Operational Purchase Order Document Routing

**Status:** ACCEPTED.

**Decision:** Surat Pesanan internal dari Purchase Order memakai operational
adapter dan Existing Document Platform secara langsung. Regulatory Engine hanya
dipakai untuk dokumen compliance.

**Rationale:** Klasifikasi ini sesuai keputusan Product Owner, menghapus false
blocker, mempertahankan template dan renderer existing, serta memberi pemisahan
yang dapat diuji tanpa mengubah workflow atau schema.

**Consequence:** Regulatory onboarding tidak lagi menjadi prasyarat cetak Surat
Pesanan internal. Dokumen compliance tetap fail-closed dan auditable.

## 12. Final Decision

| Keputusan | Status |
| --- | --- |
| Operational Document Routing | VERIFIED |
| Regulatory Platform | PRESERVED |
| Purchase Order Printing | VERIFIED |
| Regular Template | PASS |
| Precursor / Obat Tertentu Template | PASS |
| Alkes Template | PASS |
| BMHP Template | PASS |
| Preview / PDF / XLSX / Browser Print | PASS |
| Business Rule Change | NONE |
| Workflow Change | NONE |
| Database / Migration Change | NONE |
| API / Route Contract Change | NONE |
| ERP v2.3 Document Routing | COMPLETE |
