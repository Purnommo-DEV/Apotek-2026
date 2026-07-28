# ERP-V22-005B Enterprise Regulatory Sandbox Dataset and Full Live Simulation

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V22-005B |
| Produk | Enterprise ERP v2.2 |
| Bagian | Regulatory Sandbox Dataset and Full Live Simulation |
| Tanggal validasi | 28 Juli 2026 |
| Status dokumen | FINAL |
| Keputusan | PASS untuk sandbox dan technical readiness |
| Database sumber | `apotek_2026_db` |
| Database sandbox | `apotek_2026_db_regulatory_sandbox` |
| Runtime | PHP 8.3.31, Laravel 12.62.0 |
| Dataset | `ERP-V22-005B`, version `1.0` |
| Baseline wajib | ERP-V22-001 sampai ERP-V22-005A |
| Batas legal | Dummy, sandbox-only, tidak sah untuk produksi |

Dokumen ini mencatat pembangunan dataset regulatory dummy yang terisolasi,
shadow replay seluruh Purchase Order sandbox, simulasi Document Platform,
stress test, concurrency test, negative test, dan full regression.

Marker berikut wajib terdapat secara bersama-sama pada master, snapshot,
package, document, registry, artifact evidence, dan output yang dibuat oleh
simulasi:

```text
environment=sandbox
status=dummy
verified=sandbox
```

Dataset juga menyimpan `production_eligible=false`. Jika marker tidak lengkap,
snapshot provider menolak proses secara fail-closed. Sandbox dinonaktifkan
secara default dan hanya dapat dijalankan pada environment non-production
dengan nama database bersufiks `_regulatory_sandbox`.

Ringkasan keputusan:

```text
Enterprise Regulatory Sandbox Dataset = VERIFIED
Shadow Replay = PASS
Shadow Parity = COMPLETE
Enterprise Regulatory Platform = FULLY VALIDATED (SANDBOX)
Production Technical Readiness = PASS
Production Legal Readiness = PENDING REAL REGULATORY DATA
Ready for Part 6 = YES
```

## 1. Sandbox Dataset Design

### 1.1 Isolation Boundary

Dataset dibangun dari clone database lokal untuk mempertahankan bentuk data dan
relasi aktual tanpa mengubah database sumber. Prosedurnya:

1. Memverifikasi sandbox feature flag aktif dan environment bukan production.
2. Memastikan database target berbeda dari database sumber dan memiliki suffix
   `_regulatory_sandbox`.
3. Mengambil fingerprint seluruh base table database sumber.
4. Membuat ulang database target dan menyalin schema serta data 131 tabel.
5. Mengambil kembali fingerprint sumber; target dibatalkan jika sumber berubah.
6. Mengalihkan koneksi proses ke database sandbox.
7. Menghapus hanya runtime Regulatory dan Document Platform di dalam clone.
8. Melakukan anonimisasi master operasional di sandbox.
9. Membuat dataset dummy, menjalankan simulasi, dan mempertahankan hasilnya
   untuk audit, QA, training, serta reproduksi.

Hasil clone:

| Pemeriksaan | Hasil |
| --- | ---: |
| Base table tersalin | 131 |
| Row awal tersalin | 91.293 |
| Purchase Order sumber | 502 |
| Purchase Order tambahan sandbox | 498 |
| Purchase Order akhir sandbox | 1.000 |
| Source changed saat clone | Tidak |

Database sumber diverifikasi kembali setelah seluruh simulasi. Fingerprint
sebelum dan sesudah tetap:

```text
8a367a85054b8ca1a16daec3e6408c4da3acfa14b1cf0e3b655c9573c12de13a
```

Database sumber tetap memiliki 131 tabel, 91.293 row, 502 Purchase Order, dan
masing-masing nol record pada operational Regulatory Product Profile,
Assignment, Supplier Qualification, Facility Profile, serta APJ Authority.

### 1.2 Dummy Data Boundary

Nama, kode, kontak, identitas produk, supplier, branch, pharmacist, doctor,
patient, manufacturer, nomor bukti, dan legal source yang dipakai simulasi
bersifat dummy. Nilai legal source menyatakan secara eksplisit:

```text
SANDBOX QA Authority - Not a Regulator
SANDBOX-LEGAL-ERP-V22-005B
```

Tidak ada identitas nyata, nomor izin nyata, regulator nyata, atau bukti legal
produksi yang dibuat. Purchase Order sandbox dan procurement letter diberi
penanda sandbox. Dataset tidak mengubah transaksi Procurement, Inventory, atau
Finance database sumber.

### 1.3 Actor and Persona

Dataset menyediakan actor terpisah untuk separation of duties dan simulasi:

| Persona | Aktivitas yang diverifikasi |
| --- | --- |
| Regulatory author | Menyusun draft master |
| Regulatory approver | Review dan aktivasi master |
| Purchasing | Generate regulatory package dan document |
| Warehouse | Review isi penerimaan/dokumen |
| Finance | Approve dan archive |
| APJ | Issue dokumen |
| Owner | Read authorization |
| Auditor | Trace, audit, dan evidence review |

Seluruh actor adalah user sandbox dan tidak menjadi bukti human approval.

## 2. Regulatory Master

Regulatory Master dibuat melalui lifecycle service aktual:

```text
Draft -> Review -> Active
```

Author dan approver dipisahkan. Master yang diaktifkan:

| Master | Jumlah | Status |
| --- | ---: | --- |
| Dummy legal source | 1 | Active |
| Regulatory category | 12 | Active |
| Declarative regulatory rule | 13 | Active |
| Product profile | 20 | Complete |
| Assignment | 20 | Complete |
| Supplier qualification | 132 | Complete |
| Facility profile | 2 | Complete |
| APJ authority assignment | 2 branch assignment | Complete |

Kategori sandbox:

| Category code | Kegunaan simulasi |
| --- | --- |
| `regular_drug` | Obat reguler |
| `oot` | Obat-obat tertentu |
| `precursor` | Prekursor |
| `psychotropic` | Psikotropika |
| `narcotic` | Narkotika |
| `medical_device` | Alkes dan BMHP |
| `natural_medicine` | Obat bahan alam |
| `cosmetic` | Kosmetik |
| `health_supplement` | Suplemen kesehatan |
| `quasi_drug` | Obat kuasi |
| `pkrt` | PKRT |
| `non_regulated_procurement` | Procurement non-regulasi khusus |

Rule tetap declarative, versioned, effective-dated, immutable setelah aktif,
dan memiliki reason code, legal source dummy, evidence, serta grouping rule.
Engine tidak menggunakan Product Type, substring, `switch category`, atau
hardcode category untuk mengambil keputusan.

## 3. Regulatory Assignment

Seluruh 20 produk sandbox memiliki tepat satu Product Profile aktif dan
Assignment aktif yang sesuai dengan route uji eksplisit. Assignment menyimpan:

- category dan expected document type;
- version dan effective date;
- regulatory identity untuk kebutuhan grouping;
- legal source dummy;
- evidence reference sandbox;
- marker lengkap ERP-V22-005B.

Route fixture hanya membentuk data uji. Resolver tetap membaca canonical
snapshot, assignment, dan declarative Rule Catalog. Tidak ada Product Type yang
dipakai sebagai sumber keputusan engine.

Distribusi 1.000 Purchase Order:

| Route | Purchase Order |
| --- | ---: |
| Regular | 91 |
| OOT | 108 |
| Precursor | 108 |
| Psychotropic | 108 |
| Narcotic | 88 |
| Medical device | 87 |
| BMHP | 107 |
| Natural medicine | 88 |
| Cosmetic | 107 |
| Health supplement | 108 |
| Total | 1.000 |

## 4. Supplier Qualification

Sebanyak 11 supplier sandbox masing-masing dikualifikasi untuk 12 regulatory
category, sehingga terdapat 132 qualification aktif. Setiap qualification:

- memiliki effective date dan version;
- menunjuk evidence dummy yang eksplisit;
- mengikuti lifecycle draft, review, active;
- diberi marker sandbox lengkap;
- tidak mengklaim validitas distributor/PBF aktual.

Coverage supplier adalah 11 dari 11. Missing supplier atau qualification
menyebabkan resolusi gagal tertutup, bukan fallback ke data yang tidak
terverifikasi.

## 5. Facility Profile

Dua branch sandbox memiliki Facility Profile aktif. Profile memuat identitas
fasilitas dummy, alamat/kontak sandbox, license reference dummy, scope
`sandbox_only`, evidence, version, dan effective date.

Coverage facility adalah 2 dari 2. Missing Facility Profile diuji dan
menghasilkan penolakan fail-closed. Tidak ada fasilitas sandbox yang dapat
dianggap sebagai fasilitas produksi terverifikasi.

## 6. APJ Sandbox

APJ dummy dibuat dari pharmacist yang telah dianonimkan di database sandbox.
Authority role `APJ` diberikan untuk dua branch sandbox dengan:

- nomor otoritas dan evidence reference dummy;
- effective date dan version;
- authority scope `sandbox_only`;
- marker sandbox lengkap;
- lifecycle dan separation of duties yang sama dengan master lain.

Coverage authority adalah 2 dari 2 branch. Missing APJ menyebabkan dokumen yang
mensyaratkan APJ ditolak. Issue oleh APJ berhasil pada seluruh dokumen yang
dihasilkan, tetapi hasil tersebut bukan legal sign-off manusia.

## 7. Shadow Replay

Seluruh 1.000 Purchase Order eligible diproses melalui gateway shadow yang sama
dengan implementasi Regulatory Engine:

```text
Purchase Order
-> Canonical Purchase Snapshot
-> Current Compatibility Resolution
-> Target Regulatory Resolution
-> Comparison
-> Audit and Metrics
```

Hasil replay:

| Metrik | Nilai |
| --- | ---: |
| Processed | 1.000 |
| Match | 1.000 |
| Blocked | 0 |
| Mismatch | 0 |
| Error | 0 |
| `parity_complete` | `true` |
| Business data unchanged | `true` |

## 8. Parity Result

Parity dinyatakan COMPLETE karena setiap PO memiliki hasil Current dan Target
yang dapat dibandingkan, seluruh pasangan cocok, dan tidak ada blocked, mismatch,
atau error.

Compatibility route sandbox dibuat secara eksplisit untuk corpus uji agar
Current Resolution memiliki expected result yang dapat diaudit. Route tersebut
tidak menjadikan current engine authoritative dan tidak mengubah workflow
Procurement. Target resolver tetap menggunakan Regulatory Master sebagai SSOT.

Fingerprint transaksi bisnis sandbox sebelum dan sesudah full simulation sama:

```text
ec1134808c45dc07e3901f0f43f0663fda22ee5c19ef587d979a29656a5de51a
```

Fakta yang tetap sama:

| Data | Sebelum | Sesudah |
| --- | ---: | ---: |
| Purchase Order | 1.000 | 1.000 |
| Purchase Order Item | 1.004 | 1.004 |
| Total PO grand total | Rp251.251.326,80 | Rp251.251.326,80 |
| Medicine stock row | 552 | 552 |
| Total stock quantity | 58.750 | 58.750 |
| Stock movement | 5.360 | 5.360 |
| Financial record | 4.722 | 4.722 |
| Financial grand total | Rp268.027.329,95 | Rp268.027.329,95 |

## 9. Document Generation

Setiap PO menjalani alur lengkap:

```text
Resolve -> Package -> Snapshot -> Prepare -> Generate PDF/XLSX/Print
-> Review -> Approve -> Issue -> Registry -> Download -> Print Event
-> Archive -> Audit
```

Hasil:

| Document type | Jumlah |
| --- | ---: |
| `REGULAR_DRUG_ORDER` | 91 |
| `PRECURSOR_ORDER` | 108 |
| `PSYCHOTROPIC_ORDER` | 108 |
| `NARCOTIC_ORDER` | 88 |
| `MEDICAL_DEVICE_ORDER` | 87 |
| `BMHP_ORDER` | 107 |
| `OOT_ORDER` | 108 |
| `STANDARD_PURCHASE_ORDER` | 303 |
| Total | 1.000 |

Seluruh kategori minimum, yaitu obat reguler, alkes, BMHP, prekursor,
psikotropika, dan narkotika, memiliki artifact PDF, XLSX, dan print HTML.

| Format | Artifact diverifikasi | Total byte |
| --- | ---: | ---: |
| PDF | 1.000 | 1.155.349.875 |
| XLSX | 1.000 | 10.826.971 |
| Print HTML | 1.000 | 5.030.677 |

Setiap format membaca canonical snapshot yang sama. Content hash dan snapshot
reference konsisten; checksum artifact tetap unik per format dan diverifikasi
saat download. Seluruh document, registry, artifact, dan evidence memiliki
marker sandbox. Hasil integrity scan:

| Pemeriksaan | Mismatch/orphan |
| --- | ---: |
| Document count | 0 |
| Archived document | 0 |
| Registry | 0 |
| Artifact | 0 |
| Registry artifact | 0 |
| Sandbox evidence | 0 |
| Duplicate document number | 0 |
| Duplicate registry source | 0 |
| Orphan platform artifact | 0 |
| Orphan registry artifact/evidence | 0 |
| Unmarked platform document | 0 |
| Unmarked registry | 0 |

Contoh visual narkotika diverifikasi sebagai PDF A4 landscape satu halaman.
Header `[SANDBOX - DUMMY]`, nomor dokumen, QR, tabel, summary, signature, footer
warning, marker dataset, dan nomor halaman tampil tanpa overlap atau clipping.
XLSX contoh memiliki sheet `NARCOTIC ORDER`, range `A1:I30`, freeze pane `A9`,
auto-filter `A8:I9`, header marker, serta footer marker.

Evidence mesin:

- `storage/app/private/regulatory-sandbox/erp-v22-005b-full-live-simulation.json`
- `storage/app/private/document-platform/issued/RDI-A51C4F6104DD3F7592E5DE27/r1/pdf-v1.pdf`
- `storage/app/private/document-platform/issued/RDI-A51C4F6104DD3F7592E5DE27/r1/xlsx-v1.xlsx`
- `PROJECT_BASELINE/EVIDENCE/ERP-V22-005B/erp-v22-005b-narcotic.png`

## 10. Stress Test

Stress test dilakukan secara bertahap pada dataset dan database sandbox yang
sama. Semua checkpoint mencakup PDF, XLSX, print HTML, registry, dan archive.

| Volume | Durasi | Peak memory | PDF/XLSX/Print | Registry/Archive | Hasil |
| ---: | ---: | ---: | ---: | ---: | --- |
| 100 | 203,844 detik | 94 MB | 100/100/100 | 100/100 | PASS |
| 500 | 698,601 detik | 94 MB | 500/500/500 | 500/500 | PASS |
| 1.000 | 1.248,723 detik | 94 MB | 1.000/1.000/1.000 | 1.000/1.000 | PASS |

Full simulation selesai dalam 1.249,914 detik. Tidak ada timeout, memory error,
artifact kosong, data hilang, atau integrity mismatch. Hasil ini menjadi
baseline lokal, bukan kapasitas final server production.

## 11. Concurrency Test

Concurrency validation memakai database MySQL sementara yang terisolasi.
Database tersebut dihapus otomatis setelah pemeriksaan.

### 11.1 Same Document Exact-Once Issue

| Worker | Success | Failure | Unique official number | Registry | Durasi | Hasil |
| ---: | ---: | ---: | ---: | ---: | ---: | --- |
| 10 | 10 | 0 | 1 | 1 | 12,958 detik | PASS |
| 25 | 25 | 0 | 1 | 1 | 17,295 detik | PASS |
| 50 | 50 | 0 | 1 | 1 | 28,767 detik | PASS |
| 100 | 100 | 0 | 1 | 1 | 34,253 detik | PASS |

Permintaan bersamaan terhadap dokumen yang sama menghasilkan satu nomor resmi
dan satu registry. Worker lain menerima hasil idempotent, bukan membuat issue
duplikat.

### 11.2 Distinct Document Numbering

Seratus worker untuk seratus dokumen berbeda menghasilkan 100 success, 100
official number unik, dan 100 registry ID unik dalam 25,414 detik. Duplicate
official number, checksum mismatch, source snapshot mismatch, content hash
mismatch, registry hash mismatch, data corruption, dan orphan record semuanya
nol.

## 12. Negative Test

| Skenario | Expected behavior | Hasil |
| --- | --- | --- |
| Missing assignment | Resolution blocked | PASS |
| Missing APJ | Required authority blocked | PASS |
| Missing supplier/qualification | Resolution blocked | PASS |
| Invalid category | Rule tidak dapat diselesaikan | PASS |
| Missing facility | Canonical snapshot ditolak | PASS |
| Missing template | Generation ditolak | PASS |
| Duplicate issue | Exactly-once/idempotent, tanpa registry baru | PASS |
| Unauthorized access | Authorization ditolak | PASS |
| Marker sandbox parsial | Snapshot ditolak fail-closed | PASS |
| Sandbox disabled | Command/service ditolak | PASS |

Setiap mutation untuk negative test dijalankan dalam transaction dan di-rollback
setelah assertion. Dataset akhir tetap konsisten.

## 13. Regression

Seluruh command memakai:

```text
C:\Users\Kelascom\.config\herd\bin\php83\php.exe
PHP 8.3.31
```

| Gate | Hasil |
| --- | --- |
| Existing focused Regulatory + Document Platform | 21 test, 154 assertion, PASS |
| New sandbox/marker/rule regression | 4 test, 10 assertion, PASS |
| Full PHPUnit | 619 test, 5.105 assertion, PASS |
| Regulatory concurrency validation | PASS |
| Vite production build | PASS, 88 module |
| Laravel Pint | PASS |
| `git diff --check` | PASS |

Vite mencatat warning non-blocking bahwa bundle aplikasi sekitar 817,87 kB
melewati rekomendasi chunk 500 kB. Build tetap sukses dan warning tidak berasal
dari Regulatory Document Platform.

Regression membuktikan:

- existing API, route web, controller, workflow, Approval, Procurement,
  Inventory, dan Finance tetap kompatibel;
- tidak ada migration baru untuk ERP-V22-005B;
- sandbox disabled secara default;
- marker lengkap diteruskan sampai registry dan artifact;
- marker parsial ditolak;
- rule JSON tetap valid setelah record dibaca ulang dari database.

## 14. Defect Register

| ID | Severity | Root cause | Perbaikan | Regression | Status |
| --- | --- | --- | --- | --- | --- |
| ERP-V22-005B-DEF-001 | Medium | Aktivasi rule memvalidasi raw JSON dari `getAttributes()` sebagai string, sehingga predicate dan grouping dianggap array kosong setelah database reload. | Normalisasi raw JSON predicate dan grouping sebelum immutable activation validation. | `RegulatoryEngineTest::test_rule_lifecycle_validates_json_columns_after_database_reload` | FIXED |

Tidak ada defect Critical, High, atau Medium yang masih terbuka. Dua kegagalan
awal pada smoke runner, yaitu urutan format generation dan waktu duplicate issue
check, merupakan defect harness validasi dan diperbaiki pada runner; keduanya
tidak mengubah product behavior.

## 15. Known Limitation

1. Seluruh legal source, license, qualification, APJ authority, evidence, dan
   approval adalah dummy. Dataset tidak boleh dipromosikan ke production.
2. Legal acceptance oleh APA/APJ nyata, Procurement, Owner, dan Distributor/PBF
   belum dilakukan.
3. Pixel comparison terhadap template resmi distributor belum dapat menggantikan
   pemeriksaan manusia karena contoh legal yang telah disahkan tidak tersedia.
4. Angka performance adalah baseline workstation lokal, bukan SLA kapasitas
   production.
5. Concurrency burst memvalidasi exact-once issue dan registry pada isolated
   MySQL harness. Full three-format lifecycle divalidasi terpisah untuk 1.000
   dokumen.
6. Database sandbox dipertahankan untuk reproduksi QA/training dan harus tetap
   diperlakukan sebagai data non-production.

Limitasi tersebut tidak menggagalkan technical sandbox validation, tetapi
mencegah pernyataan Production Legal Readiness.

## 16. ADR

### ADR-005B-01: Isolated Database Clone

**Keputusan:** Semua dummy onboarding dan full simulation dijalankan pada clone
`apotek_2026_db_regulatory_sandbox`.

**Alasan:** Menjaga histori dan fingerprint database sumber sekaligus memberi
dataset dengan relasi aktual.

**Konsekuensi:** Sandbox dapat diulang tanpa mengubah live business database.

### ADR-005B-02: Exact Marker and Visible Watermark

**Keputusan:** Tiga marker wajib disimpan sebagai metadata/evidence dan
ditampilkan sebagai `[SANDBOX - DUMMY]` pada output.

**Alasan:** Mencegah artifact dummy tampak seperti dokumen legal.

**Konsekuensi:** Marker parsial atau mixed dataset ditolak fail-closed.

### ADR-005B-03: Disabled-by-Default Guard

**Keputusan:** Sandbox feature flag default `false`, hanya berlaku pada
environment local/testing dan database dengan suffix khusus.

**Alasan:** Mencegah command sandbox dijalankan tanpa sengaja pada production.

**Konsekuensi:** Operator harus mengaktifkan flag secara eksplisit pada proses
QA yang terkontrol.

### ADR-005B-04: Declarative Assignment, Explicit Test Fixture

**Keputusan:** Fixture menentukan route produk secara eksplisit untuk membuat
coverage, sedangkan resolver tetap membaca Assignment dan Rule Catalog.

**Alasan:** Coverage sandbox tidak boleh mengubah prinsip SSOT atau memakai
Product Type sebagai keputusan engine.

**Konsekuensi:** Data fixture dapat diperluas tanpa mengubah resolver inti.

### ADR-005B-05: No Migration

**Keputusan:** ERP-V22-005B tidak menambah migration atau schema baru.

**Alasan:** Struktur Part 3 dan Part 4 sudah memadai untuk marker, evidence,
master, snapshot, registry, serta observability.

**Konsekuensi:** Patch tetap additive pada service, configuration, console
command, test, dan dokumentasi.

## 17. Final Recommendation

1. Pertahankan database sandbox dan evidence JSON sebagai baseline reproduksi
   Part 6.
2. Jangan menyalin record sandbox ke database production.
3. Lakukan onboarding production hanya dari dokumen legal nyata yang
   diverifikasi APA/APJ dan pemilik proses.
4. Jalankan shadow mode pada master production terverifikasi sebelum
   authoritative activation.
5. Wajibkan sign-off APA/APJ, Procurement, Owner/Manajemen, dan bila tersedia
   Distributor/PBF terhadap format final.
6. Tetapkan SLA production melalui load test pada topologi server final; jangan
   memakai hasil workstation ini sebagai jaminan kapasitas.
7. Pertahankan marker fail-closed, separation of duties, immutable lifecycle,
   exact-once issue, checksum verification, dan audit evidence sebagai release
   gate.

## 18. Final Decision

Seluruh quality gate sandbox terpenuhi:

| Quality gate | Keputusan |
| --- | --- |
| Regulatory Master dummy lengkap | PASS |
| Product Assignment 20/20 | PASS |
| Supplier Qualification 11/11 | PASS |
| Facility Profile 2/2 | PASS |
| APJ authority coverage 2/2 branch | PASS |
| Shadow blocked | 0 |
| Shadow mismatch | 0 |
| Shadow error | 0 |
| Shadow parity complete | YES |
| PDF/XLSX/Print | PASS |
| Stress 100/500/1.000 | PASS |
| Concurrency 10/25/50/100 | PASS |
| Negative test | PASS |
| Data integrity | VERIFIED |
| Source database unchanged | VERIFIED |
| Full regression | PASS |
| Open Critical/High/Medium defect | 0 |

Keputusan resmi:

```text
Enterprise Regulatory Sandbox Dataset = VERIFIED
Shadow Replay = PASS
Shadow Parity = COMPLETE
Enterprise Regulatory Platform = FULLY VALIDATED (SANDBOX)
Production Technical Readiness = PASS
Production Legal Readiness = PENDING REAL REGULATORY DATA
Ready for Part 6 = YES
```

Status `Ready for Part 6 = YES` mengizinkan proses Enterprise Production
Certification dimulai. Status tersebut tidak mengizinkan authoritative
production issue sebelum master regulatory nyata, evidence legal, human UAT,
dan sign-off yang diwajibkan ERP-V22-005 serta ERP-V22-005A terpenuhi.
