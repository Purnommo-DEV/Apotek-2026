# ERP-V23-004 Procurement Letter Type Architecture

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V23-004 |
| Produk | Enterprise ERP v2.3 |
| Status | IMPLEMENTED AND VERIFIED |
| Tanggal | 5 Agustus 2026 |
| Modul sumber | Purchase Order |
| Klasifikasi dokumen | Operational Document |
| Regulatory Platform | PRESERVED |
| Migration | ADDITIVE |
| Route / API URL | UNCHANGED |
| Approval workflow | UNCHANGED |
| Financial / inventory | UNCHANGED |

## 1. Background

Empat Surat Pesanan Apotek Atlas Farma, yaitu Obat Reguler, Obat Tertentu atau
Prekursor, Alkes, dan BMHP, merupakan dokumen operasional internal apotek.
Dokumen ini bukan Regulatory Document dan tidak membutuhkan Regulatory Rule,
Regulatory Assignment, evidence compliance, atau Regulatory Package untuk
menentukan template cetaknya.

ERP-V23-003 telah memisahkan jalur cetak operasional dari Regulatory Engine.
ERP-V23-004 menyelesaikan pemisahan tersebut pada sumber keputusan template:
template sekarang ditentukan secara eksplisit oleh Purchase Order.

## 2. Architecture Decision

`PurchaseOrder.procurement_letter_type` adalah Single Source of Truth untuk
resolusi template Surat Pesanan operasional.

Resolver tidak menggunakan:

- Regulatory Assignment;
- Regulatory Rule;
- Regulatory Product Profile;
- nama atau substring produk;
- Product Category atau Product Type;
- `ProcurementLetter.letter_category`.

`procurement_letter_id` tetap dipertahankan untuk mekanisme penomoran Purchase
Order existing. Field tersebut tidak menentukan template. Pemisahan tanggung
jawab ini mencegah perubahan master penomoran mengubah format dokumen secara
tidak disengaja.

```mermaid
flowchart LR
    PO["Purchase Order"] --> TYPE["procurement_letter_type"]
    TYPE --> ADAPTER["Operational Document Adapter"]
    ADAPTER --> RESOLVER["Existing Template Resolver"]
    RESOLVER --> TEMPLATE["Official Atlas Farma Template"]
    TEMPLATE --> OUTPUT["Preview / PDF / XLSX / Print"]
```

## 3. Business Flow

1. User membuat atau mengubah Purchase Order berstatus Draf.
2. User memilih Jenis Surat Pesanan.
3. ERP menyimpan pilihan pada Purchase Order.
4. ERP menampilkan warning jika komposisi produk didominasi kategori yang tidak
   lazim untuk jenis surat tersebut.
5. Warning bersifat advisory dan tidak memblokir penyimpanan atau approval.
6. Purchase Order tanpa Jenis Surat tidak dapat diajukan, disetujui, atau
   dicetak.
7. Setelah approved, aturan edit Purchase Order existing tetap berlaku.
8. Action `Cetak Surat Pesanan` membaca field yang tersimpan dan memilih satu
   template yang sesuai.

Urutan status, permission approval, separation of duty, dan audit workflow
existing tidak diubah.

## 4. Data Model

### 4.1 Enum

`ProcurementLetterType` menyediakan satu katalog terpusat:

| Value | Label | Document Type | Template Scope |
| --- | --- | --- | --- |
| `regular` | Obat Reguler | `REGULAR_DRUG_ORDER` | `regular_drug` |
| `precursor` | Obat Tertentu / Prekursor | `PRECURSOR_ORDER` | `precursor` |
| `alkes` | Alkes | `MEDICAL_DEVICE_ORDER` | `medical_device` |
| `bmhp` | BMHP | `BMHP_ORDER` | `medical_device` |

Enum juga menyediakan short label badge, tone presentasi, dan klasifikasi
produk yang lazim hanya untuk menghasilkan warning.

### 4.2 Column

Migration additive menambahkan string nullable
`purchase_orders.procurement_letter_type`. Nullable diperlukan agar deployment
tidak merusak data atau transaksi historis sebelum backfill selesai.

Migration melakukan backfill satu kali dari kategori Procurement Letter lama:

| Kategori lama | Nilai baru |
| --- | --- |
| Reguler atau tidak dikenal | `regular` |
| Prekursor / precursor / obat-tertentu / OOT | `precursor` |
| Alkes / alat-kesehatan / alkes-bmhp | `alkes` |
| BMHP | `bmhp` |

Backfill hanya menginisialisasi data historis saat migration. Runtime resolver
tidak membaca kategori lama setelah migration.

## 5. Purchase Order Integration

Store dan Update Request menerima value enum secara additive. Form UI menjadikan
field wajib dipilih dan menampilkan helper text:

> Menentukan template Surat Pesanan yang akan digunakan saat proses cetak.

Purchase Service menyimpan field saat create dan update Draf. Sebelum submit
dan approve, service melakukan validasi ulang di dalam transaksi dan row lock.
Purchase Order dengan nilai kosong menerima pesan:

> Silakan pilih Jenis Surat Pesanan terlebih dahulu.

Validasi yang sama dijalankan adapter sebelum preview atau generation sehingga
request cetak langsung tidak dapat melewati guardrail.

## 6. Template Resolution

Operational adapter membaca enum dari Purchase Order dan menghasilkan tepat
satu document plan untuk seluruh item Purchase Order.

```mermaid
flowchart TD
    A["PurchaseOrder.procurement_letter_type"] --> B{"Enum value"}
    B -->|regular| C["Template Reguler"]
    B -->|precursor| D["Template Obat Tertentu"]
    B -->|alkes| E["Template Alkes"]
    B -->|bmhp| F["Template BMHP"]
```

Product Type tetap tersedia di canonical item payload sebagai informasi
presentasi dan audit, tetapi tidak ikut menentukan document type, template
scope, grouping, atau jumlah dokumen.

## 7. UX Improvement

- Field Jenis Surat Pesanan berada pada Informasi Pembelian.
- Helper text menjelaskan dampaknya terhadap template cetak.
- List Purchase Order menampilkan badge `REGULER`, `PREKURSOR`, `ALKES`, atau
  `BMHP` dengan warna berbeda.
- Detail Purchase Order menampilkan jenis surat dan Procurement Letter
  penomoran sebagai dua informasi terpisah.
- Warning komposisi produk muncul pada form dan detail.
- Warning tidak mengubah pilihan user dan tidak memblokir workflow.
- Error field tampil melalui pola validasi form existing.

Contoh warning:

> Produk pada Purchase Order didominasi kategori Obat. Pastikan Jenis Surat
> Pesanan yang dipilih sudah benar.

## 8. Regression

Regression mencakup:

- create dan update menyimpan enum;
- submit dan approve gagal jelas saat field kosong;
- mismatch kategori menghasilkan warning dan tetap dapat di-approve;
- field Purchase Order mengalahkan kategori Procurement Letter dan komposisi
  Product Type;
- Reguler menghasilkan template Reguler;
- Prekursor menghasilkan template Prekursor;
- Alkes menghasilkan template Alkes;
- BMHP menghasilkan template BMHP;
- Preview, PDF, XLSX, dan Print Friendly tetap valid;
- query Regulatory Rule dan Assignment tetap nol pada jalur operasional;
- Regulatory package dan instance tidak dibuat;
- approval, inventory, financial, API URL, dan route existing tetap sama.

## 9. Evidence

| Gate | Hasil |
| --- | --- |
| Purchase dan operational routing regression | 33 test, 455 assertion, PASS |
| Document Platform regression | 45 test, 300 assertion, PASS |
| Full PHP 8.3 regression | 642 test, 5.486 assertion, PASS |
| Four template route | PASS |
| Explicit SSOT over product/category | PASS |
| Missing type validation | PASS |
| Warning remains nonblocking | PASS |
| PDF / XLSX / Print Friendly | PASS |
| Desktop dan mobile browser QA | PASS, console error/warning ZERO |
| Blade cache dan Vite production build | PASS |
| Regulatory query and mutation | ZERO |
| Migration | ADDITIVE, Ran; 505 PO backfilled, missing 0 |
| Financial / inventory mutation | NONE |

QA browser menemukan wording lama yang masih menyebut klasifikasi regulasi pada
panel cetak Purchase Order. Wording diperbaiki menjadi `Surat Pesanan
Operasional` dan menjelaskan bahwa pilihan pada Purchase Order langsung
menentukan template. Perbaikan dilindungi assertion halaman dan tidak mengubah
alur dokumen.

## 10. Final Operational Acceptance

Final acceptance dilakukan sebagai user Purchasing pada local live business
database. Empat Purchase Order dibuat melalui UI, kemudian action `Surat
Pesanan`, preview, download PDF, dan `Cetak Browser` dijalankan dari halaman
Purchase Order. Transaksi tidak dibuat melalui database atau pemanggilan service
langsung.

| Jenis | Purchase Order | Nomor Surat final | Supplier | Item | PDF | Print | Tanda tangan |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Obat Reguler | `PO-20260805-000001` | `SP-OBT-202608-000002` | PT Kimia Farma Trading & Distribution | Paracetamol 500 mg Tablet, 12 tablet | 1 halaman, 24.230 byte | PASS | PASS |
| Obat Tertentu / Prekursor | `PO-20260805-000002` | `SP-PRE-202608-000002` | PT Enseval Putera Megatrading Tbk | Obat Keras Matrix, 8 tablet | 1 halaman, 22.595 byte | PASS | PASS |
| Alkes | `PO-20260805-000003` | `SP-ALK-202608-000002` | PT Anugerah Pharmindo Lestari | Alat Kesehatan Matrix, 5 pcs | 1 halaman, 24.229 byte | PASS | PASS |
| BMHP | `PO-20260805-000004` | `SP-BMHP-202608-000002` | PT Farmasi Nusantara | BMHP Matrix, 20 unit | 1 halaman, 24.155 byte | PASS | PASS |

PNG tanda tangan APJ diunggah melalui UI dari:

`storage/app/public/document-signatures/b29ad7fd-5e00-4e53-878f-580bb1407300.png`

Keempat preview menampilkan `apt. Sari Puspitasari, S.Farm.`, nomor SIPA,
signature PNG, supplier, item, dan nomor surat. Semua PDF memiliki `page_count =
1`, `blank_page_guard = true`, ukuran file lebih dari 22 KB, dan hasil render
visual tidak blank. Print Browser menghasilkan satu activity `printed` sukses
untuk setiap dokumen final. Browser console error dan warning berjumlah nol.

PDF, XLSX, dan Print Friendly setiap dokumen memiliki `content_hash` dan
`semantic_parity_hash` yang sama. Checksum file tetap berbeda karena format
binary berbeda. Hal ini membuktikan data, quantity, nomor, dan isi semantik
identik di ketiga renderer.

Nomor akhir menggunakan sequence `000002` karena snapshot pertama dibuat saat
master signature belum tersedia. Setelah signature ditambahkan, Document
Platform membuat snapshot immutable baru dan mempertahankan snapshot pertama
sebagai evidence historis. Tidak ada overwrite atau nomor duplikat.

### Defect dan Perbaikan

| Finding | Root Cause | Perbaikan | Hasil replay |
| --- | --- | --- | --- |
| Preview menampilkan `BELUM BERNOMOR` | Jalur operational preview belum memanggil numbering port existing | Alokasi nomor idempotent dengan row lock sebelum preview | Nomor otomatis muncul dan stabil pada repeated preview |
| Snapshot lama dipakai ulang setelah master APJ/signature berubah | Fingerprint hanya memuat ID sumber dan item | Facility, supplier, APJ, dan hash signature dimasukkan ke source fingerprint | Snapshot baru dibuat tanpa mengubah evidence lama |
| Tombol submit tetap `Menyimpan...` saat modal dibuka ulang | Loading state tidak dipulihkan oleh reset form | Reset mengembalikan text dan disabled state tombol | Replay create dan reopen modal PASS |
| Document Type dan permission operasional tidak tersedia pada local baseline | Seeder v2.3 belum dijalankan pada live database | Seeder existing dijalankan idempotent | Empat template aktif; role Purchasing tetap least privilege |

Perbaikan tidak mengubah status Purchase Order, approval, financial, inventory,
route, URL API, Regulatory Engine, atau aturan bisnis existing.

## 11. Final UX Review

| Area | Hasil |
| --- | --- |
| Label dan badge | Jenis Surat tampil konsisten sebagai REGULER, PREKURSOR, ALKES, dan BMHP |
| Helper text | Menjelaskan bahwa pilihan langsung menentukan template cetak |
| Warning | Mismatch komposisi produk bersifat advisory dan tidak mengambil alih pilihan user |
| Preview | Judul, nomor, supplier, item, APJ, signature, PDF, XLSX, dan Print terlihat pada satu modal |
| Error handling | Missing Jenis Surat dan master dokumen menghasilkan pesan spesifik, bukan error generik |
| Loading state | Tombol kembali ke label awal setelah response atau modal di-reset |
| Console | Error 0, warning 0 pada empat replay final |

Tidak ditemukan Critical, High, atau Medium UX issue setelah replay. Purchasing
dapat membuat PO, mengenali jenis surat dari badge, membuka preview, mengunduh
PDF, dan menjalankan Browser Print tanpa memilih template kedua kali.

## 12. Known Limitation

1. Thumbnail signature pada halaman master mengikuti `APP_URL`. Konfigurasi
   local yang masih menunjuk URL tunnel dapat membuat thumbnail tidak tampil,
   tetapi renderer membaca file dari Storage dan signature tetap muncul pada
   preview, PDF, XLSX, dan Print.
2. Alamat PT Farmasi Nusantara belum lengkap pada master supplier sehingga
   template BMHP menampilkan fallback `Alamat supplier belum diatur`. Ini adalah
   data readiness, bukan defect template atau routing.
3. Browser Print dan print preview telah diverifikasi. Uji keluaran ke printer
   fisik tertentu tetap menjadi bagian commissioning perangkat di lokasi.
4. Build Vite memberi warning ukuran chunk JavaScript 817,87 KB. Build selesai
   dan tidak ada dampak fungsional pada Purchase Order; optimasi bundle berada di
   luar scope acceptance ini.
5. Tiga regression fixture lama menggunakan tanggal bisnis Juli 2026. Clock
   test dipin ke 19 Juli 2026 agar hasil dashboard, nomor PR, dan aging supplier
   debt deterministik pada tanggal eksekusi mana pun.

## 13. ADR

### ADR-ERP-V23-004-01 Purchase Order Owns Operational Letter Type

**Status:** ACCEPTED.

**Decision:** Purchase Order menyimpan jenis Surat Pesanan secara eksplisit dan
field tersebut menjadi satu-satunya input resolusi template operasional.

**Rationale:** Pilihan dokumen adalah keputusan bisnis pada transaksi Purchase
Order. Menurunkannya dari produk atau Regulatory Assignment menghasilkan
coupling, ambiguity, dan false blocker.

**Consequence:** User bertanggung jawab memilih jenis surat. ERP membantu dengan
warning komposisi tanpa mengambil alih keputusan atau memblokir mismatch.

## 14. Final Decision

| Keputusan | Status |
| --- | --- |
| Procurement Letter Type | IMPLEMENTED |
| Purchase Order Document Resolution | VERIFIED |
| Operational Document Architecture | VERIFIED |
| Enterprise Document Platform | VERIFIED |
| Regulatory Platform | PRESERVED |
| Approval Workflow | UNCHANGED |
| Financial / Inventory | UNCHANGED |
| Purchase Order Operational Workflow | VERIFIED |
| Operational Document Printing | VERIFIED |
| Official Template Implementation | VERIFIED |
| Enterprise User Acceptance | PASS |
| ERP v2.3 Procurement Letter Type | COMPLETE |
| ERP v2.3 Purchase Module | COMPLETE |
