# ERP-V23-001 Enterprise Regulatory Document Templates

> **Routing clarification, 5 Agustus 2026:** berdasarkan keputusan Product
> Owner yang dicatat pada `ERP-V23-003_ENTERPRISE_DOCUMENT_ROUTING_REFACTOR.md`,
> empat template Atlas Farma pada dokumen ini diklasifikasikan sebagai
> Operational Document internal apotek. Seluruh analisis dan visual compliance
> template tetap berlaku, tetapi action `Cetak Surat Pesanan` tidak lagi melalui
> Regulatory Resolver atau membutuhkan Regulatory Assignment.

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V23-001 |
| Produk | Enterprise ERP v2.3 |
| Bagian | Part 1 - Official Document Template Implementation dan Refinement 1A |
| Status | IMPLEMENTED |
| Tanggal | 1 Agustus 2026 |
| Pemilik template | Apotek Atlas Farma |
| Platform | Existing Enterprise Document Platform ERP v2.2 |
| Template efektif | `2.3.1` |
| Layout efektif | `atlas-farma-official-v1.1` |
| Sumber isi | Canonical Regulatory Snapshot |
| Output | PDF, XLSX, Print Friendly HTML, Browser Print |
| Database schema / migration | NONE |
| API / route contract | UNCHANGED |
| Controller | Existing adapter extended additively; no business action change |
| Workflow / business rule | UNCHANGED |
| Regulatory Engine | UNCHANGED |

Dokumen ini mencatat implementasi dan refinement empat template presentasi regulatory. Dua
workbook Excel yang diberikan Apotek Atlas Farma merupakan satu-satunya sumber
desain. Implementasi tidak memperkenalkan format bebas, engine baru, field
database, atau keputusan regulatory baru.

## 1. Analisis Kedua Template Excel

### 1.1 Integritas sumber

| Master resmi | SHA-256 | Pemakaian |
| --- | --- | --- |
| `1. surat pesanan obat reguler atau utk alkes-bmhp kurng lbih sama.xlsx` | `87830EA87BAD424016BF4C9833A4C00C663748324829268334094F19F3831D1F` | Obat Reguler, Alkes, BMHP |
| `2. pesanansp obat - obat tertentu.xlsx` | `C16379B8DD05B3834C6986814172398CAAC42AF95CCE71AF7ABCE95009CEE50F` | Prekursor |

Workbook asli tidak dimasukkan ke repository karena mengandung data historis
supplier dan produk. Repository menyimpan turunan layout-only yang menghapus
seluruh contoh data, tetapi mempertahankan style, merge, ukuran kolom, tinggi
baris, drawing logo, border, page setup, dan print geometry.

| Aset layout-only | SHA-256 |
| --- | --- |
| `resources/document-platform/templates/atlas-farma-regular-order-v1.xlsx` | `7BECA694FF589354EE841BA7CFE5B9F80C245B271383671BAAD1A8138823C386` |
| `resources/document-platform/templates/atlas-farma-precursor-order-v1.xlsx` | `E4A3C51B98F161ADA8BBC2DB073478BFFC2FAD102E9FB78652165CAE6A343CE0` |
| `resources/document-platform/templates/atlas-farma-logo.jpg` | `0F7883B9C709F5FFB96092D1F8C90B796860302E8F19C1612FABD8EC67033864` |

### 1.2 Template reguler, Alkes, dan BMHP

| Elemen | Hasil analisis |
| --- | --- |
| Workbook | 22 sheet manual untuk kelanjutan daftar item |
| Rentang layout | `A1:M44` |
| Salinan per halaman | Satu, menggunakan formulir pertama master dua-up |
| Kapasitas | 13 item per halaman |
| Kertas | Folio, portrait pada output satu surat |
| Skala / fit | 100%, fit width 1, fit height 1 |
| Margin | 0 pada semua sisi |
| Font | Times New Roman, dominan 9-11 pt |
| Logo | Satu drawing, dari formulir pertama |
| Struktur | Kop, identitas APJ, supplier, judul, nomor, tabel, tujuan, tanda tangan |
| Tabel | No., Nama Obat, Satuan, Jumlah, Terbilang |
| Print gridline | Aktif sesuai master pada area pertama |

Merge utama pada kop, judul, nomor, header tabel, tanggal, dan area tanda
tangan dipertahankan dari formulir pertama. Teks statis sumber `Homat saya,`
juga dipertahankan karena kebijakan tugas melarang perubahan redaksional pada
master. Kolom formulir kedua tidak diisi dan tidak ikut print area runtime.

### 1.3 Template Prekursor

| Elemen | Hasil analisis |
| --- | --- |
| Workbook | Dua sheet manual untuk kelanjutan item |
| Rentang layout | `A1:G32` |
| Salinan per halaman | Satu |
| Kapasitas | Dua item per halaman |
| Kertas | Letter, landscape |
| Skala / fit | 90%, fit width 1, fit height 1 |
| Margin | Kiri 1,3 inci; atas, kanan, bawah 1 inci |
| Font | Times New Roman, dominan 9-12 pt |
| Logo | Satu drawing |
| Struktur | Kop, judul, nomor, identitas APJ, supplier, tabel, tujuan, tanda tangan |
| Tabel | No, Nama Obat, Zat Aktif Prekursor, Bentuk/Kekuatan, Satuan, Jumlah, Terbilang |

Header tabel dua baris `A19:G20`, area tanggal `E26:G26`, dan area tanda
tangan `E30:G32` dipertahankan pada XLSX. Adapter PDF hanya menormalisasi
representasi merge yang tidak dipahami TCPDF, tanpa mengubah workbook output.

### 1.4 Area statis dan dinamis

Area statis meliputi nama kolom, urutan blok, border, ukuran ruang kosong,
redaksi jenis surat, posisi tanda tangan, dan identitas visual. Area dinamis
hanya berisi facility, APJ, supplier, nomor, tanggal, item, quantity, unit,
terbilang, zat aktif, serta bentuk/kekuatan yang berasal dari projection.

## 2. Mapping Placeholder ERP

| Placeholder konseptual | Sumber canonical existing | Aturan presentasi |
| --- | --- | --- |
| `pharmacy_name` | `facility.legal_name` lalu `facility.name` | Nama diubah ke huruf besar pada kop; kata `APOTEK` dan tanda petik mengikuti master |
| `pharmacy_address` | `facility.legal_address` lalu `facility.address` | Dipakai pada kop dan tujuan penggunaan |
| `pharmacy_city` | `facility.city` lalu `facility.legal_city` | Dipakai pada header dan tanggal tanda tangan |
| `pharmacy_phone` | `facility.phone` | Format label mengikuti master |
| `apj_name` | `authority.name` | Identitas dan tanda tangan |
| `sipa_number` | `authority.license_number` | Identitas dan tanda tangan |
| `apj_phone` | `authority.phone`, fallback `facility.phone` | Tidak menambah field baru |
| `apj_position` | Label resmi template | `Apoteker Pengelola Apotek` |
| `supplier_name` | `supplier.legal_name` lalu `supplier.name` | Tidak query database dari renderer |
| `supplier_address` | `supplier.legal_address` lalu `supplier.address` | Tidak query database dari renderer |
| `supplier_phone` | `supplier.phone` | Tidak query database dari renderer |
| `document_number` | `DocumentProjection.documentNumber` | Tetap memakai numbering existing; template tidak mengalokasikan nomor |
| `document_date` | `DocumentRenderContext.generatedAt` | Nama bulan Bahasa Indonesia |
| `items` | `document.items[]` | Urutan canonical dipertahankan |
| `product_name` | `items[].product.name` | Label berubah hanya sesuai Document Type |
| `active_ingredient` | `items[].active_ingredients`, lalu `product.generic_name` | Dipakai pada Prekursor |
| `form_strength` | `items[].dosage_form` dan `items[].strength` | Dipakai pada Prekursor |
| `unit` | `items[].unit` | Posisi dan alignment mengikuti master |
| `quantity` | `items[].quantity` | Nilai tidak diubah; decimal ditampilkan dengan koma Indonesia |
| `terbilang` | Representasi Bahasa Indonesia dari quantity canonical | Presentasi saja, bukan business rule |
| `signature` | `authority.digital_signature` pada canonical snapshot | PNG transparan terverifikasi; fallback area kosong |

Placeholder `total` tidak ditambahkan karena kedua master tidak memiliki area
total. Tidak ada field baru dibuat hanya untuk memenuhi tampilan.

## 3. Implementasi Template

### 3.1 Alur existing yang digunakan

```mermaid
flowchart LR
    Snapshot["Canonical Regulatory Snapshot"] --> Projection["Canonical Document Projection"]
    Projection --> Resolver["Existing Effective-Dated Template Resolver"]
    Resolver --> Presenter["Atlas Farma Template Presenter"]
    Presenter --> Layout["Sanitized Official Workbook / Blade"]
    Layout --> XLSX["Existing PhpSpreadsheet XLSX Renderer"]
    Layout --> PDF["Existing PhpSpreadsheet TCPDF Writer"]
    Layout --> Print["Existing Print Friendly Renderer"]
```

Tidak dibuat `DocumentEngine`, `PdfEngine`, `ExcelEngine`, atau resolver baru.
Implementasi hanya menambahkan presenter dan layout adapter di infrastructure
layer, lalu mendaftarkannya pada builder dan renderer existing.

### 3.2 Template registry

Empat template immutable versi `2.3.1` ditambahkan dengan effective date
`2026-08-01`, layout `atlas-farma-official-v1.1`, dan priority `231`:

| Document Type | Varian master | Output |
| --- | --- | --- |
| `REGULAR_DRUG_ORDER` | Regular | PDF, XLSX, Print HTML |
| `MEDICAL_DEVICE_ORDER` | Regular | PDF, XLSX, Print HTML |
| `BMHP_ORDER` | Regular | PDF, XLSX, Print HTML |
| `PRECURSOR_ORDER` | Prekursor | PDF, XLSX, Print HTML |

Versi `1.0` dan `1.1` tidak ditimpa. Dokumen sebelum effective date tetap
diselesaikan ke versi historis, sedangkan dokumen pada atau setelah 1 Agustus
2026 otomatis memakai versi `2.3.1`. Versi `2.3.0` tetap dapat direplay untuk
dokumen historis.

### 3.3 Pagination

- Regular, Alkes, BMHP: 13 item per sheet/page dan hanya satu salinan, yaitu
  formulir pertama dari master dua-up.
- Prekursor: dua item per sheet/page dan satu salinan.
- Item berikutnya membuat clone sheet dari layout resmi.
- XLSX dan PDF menulis satu sheet/page per page set; Print HTML membuat satu
  section per page set.
- Nomor urut tidak diulang atau hilang pada pergantian halaman.

Setiap output normal (satu page set) memenuhi invariant `1 PDF = 1 page = 1
official order`. Pagination hanya menambah page set ketika jumlah item melebihi
kapasitas master.

### 3.4 Snapshot tanda tangan APJ

`PurchaseOrderSnapshotProvider` menggunakan `DocumentSignature` dan public
storage existing. Pemilihan dibatasi pada user APJ, signature aktif, effective
date, file PNG valid, dan background transparan. Snapshot menyimpan content hash,
data URI, dimensi, validity, dan waktu update sehingga PDF, XLSX, Print, dan
registry membaca evidence yang sama. Presenter menolak data URI/hash yang tidak
sesuai. Drawing di workbook serta image di Blade mempertahankan rasio asli.
Jika syarat tidak terpenuhi, signature tidak disisipkan dan ruang signature
resmi tetap tersedia.

### 3.5 Adapter PDF

PhpSpreadsheet tetap menjadi sumber workbook PDF dan TCPDF tetap menjadi
writer yang didukung. Adapter PDF melakukan tiga normalisasi media:

1. Menggabungkan area teks yang pada Excel memanfaatkan overflow ke sel kosong.
2. Meratakan header merge vertikal Prekursor hanya pada salinan PDF agar TCPDF
   tidak menghasilkan warning indeks kolom.
3. Menggunakan rasio tinggi baris PDF `0.8` dan skala cetak template agar satu
   sheet menghasilkan tepat satu page tanpa blank trailing page.

Workbook XLSX tidak menerima normalisasi PDF tersebut.

## 4. Visual Comparison

| Aspek | Master | Hasil ERP | Status |
| --- | --- | --- | --- |
| Kop dan logo | Posisi kiri, judul terpusat | Drawing resmi dan posisi dipertahankan | PASS |
| Font | Times New Roman | Times New Roman / TCPDF Times | PASS |
| Judul dan nomor | Posisi serta alignment master | Sel/range yang sama | PASS |
| Border dan merge | Mengikuti workbook | Workbook asli dipertahankan; PDF memakai adapter kompatibilitas | PASS |
| Tabel Regular | Lima kolom, 13 baris | Identik | PASS |
| Tabel Prekursor | Tujuh kolom, dua baris | Identik | PASS |
| Salinan Regular / Alkes / BMHP | Formulir pertama master dua-up | Satu formulir, geometri pertama dipertahankan | PASS |
| Tanda tangan APJ | Area resmi kanan bawah | PNG transparan proporsional atau area kosong | PASS |
| Print area | `A1:M44` / `A1:G32` | `A1:E44` / `A1:G32` sesuai master variant | PASS |
| Paper | Folio / Letter sesuai variant | Folio portrait / Letter landscape | PASS |
| Blank page | Tidak diharapkan | Nol blank trailing page | PASS |

Bukti visual:

- [Refinement evidence matrix](../EVIDENCE/ERP-V23-001-REFINEMENT/artifact-matrix.json)
- [Regular PDF after refinement](../EVIDENCE/ERP-V23-001-REFINEMENT/regular.pdf)
- [Alkes PDF after refinement](../EVIDENCE/ERP-V23-001-REFINEMENT/medical-device.pdf)
- [BMHP PDF after refinement](../EVIDENCE/ERP-V23-001-REFINEMENT/bmhp.pdf)
- [Prekursor PDF after refinement](../EVIDENCE/ERP-V23-001-REFINEMENT/precursor.pdf)
- [Browser Document Platform preview](../EVIDENCE/ERP-V23-001-REFINEMENT/browser-document-platform-preview.png)
- [OpenXML inspection](../EVIDENCE/ERP-V23-001-REFINEMENT/official-regulatory-order-xlsx-inspection.json)
- [Refinement evidence manifest](../EVIDENCE/ERP-V23-001-REFINEMENT/README.md)

## 5. Sebelum vs Sesudah

| Kondisi | Sebelum ERP-V23-001 | Sesudah ERP-V23-001 |
| --- | --- | --- |
| Desain | Template generic Document Platform | Template resmi Atlas Farma |
| Pemilihan | Existing effective-dated resolver | Resolver yang sama, versi `2.3.1` otomatis |
| Regular / Alkes / BMHP | Dua formulir ikut tercetak | Hanya salinan pertama, satu surat per halaman |
| Prekursor | Layout generik | Layout tujuh kolom resmi, satu surat per halaman |
| Signature APJ | Tidak ada bitmap pada output | PNG transparan dari upload existing atau ruang kosong |
| PDF | Spreadsheet generic | Spreadsheet layout resmi, satu sheet satu page |
| Excel | Workbook generated generic | Workbook layout-only dari master resmi |
| Print | HTML generic | Blade khusus yang mereplikasi struktur master |
| Data source | Canonical projection | Tetap canonical projection |
| Numbering | Existing service | Tidak berubah |

## 6. Bug yang Ditemukan

| ID | Temuan | Root cause | Perbaikan | Status |
| --- | --- | --- | --- | --- |
| V23-TPL-001 | PDF awal pecah menjadi 2-4 halaman dan tampak kosong | Excel mengizinkan teks overflow ke sel kosong, TCPDF membungkusnya di sel asal | Merge overflow area pada salinan PDF saja | CLOSED |
| V23-TPL-002 | Trailing blank page | `fitToHeight` Excel tidak diterapkan oleh TCPDF HTML adapter | Skala row/drawing dan cell-height ratio per template | CLOSED |
| V23-TPL-003 | Warning header Prekursor | Merge vertikal `A19:G20` tidak stabil pada TCPDF | Header diratakan menjadi satu row hanya untuk PDF | CLOSED |
| V23-TPL-004 | Quantity integer tampil dengan titik sisa pada renderer tertentu | Format decimal dipakai untuk semua nilai | Integer memakai format `0`; decimal tetap presisi | CLOSED |
| V23-TPL-005 | Address continuation kosong dapat terlihat sebagai `0` | Sel berisi spasi untuk indentasi | Sel benar-benar kosong jika tidak ada baris kedua | CLOSED |
| V23-001A-001 | Regular/Alkes/BMHP mencetak dua surat dalam satu output | Master dua-up diteruskan utuh ke renderer | Pertahankan formulir pertama dan print area A:E | CLOSED |
| V23-001A-002 | Signature APJ tidak tampil pada output resmi | Snapshot hanya membawa identitas teks authority | Enrich snapshot dari DocumentSignature existing dengan PNG transparan | CLOSED |
| V23-001A-003 | Signature invalid berisiko tampil sebagai gambar yang tidak sah | File dapat hilang, opaque, atau bukan PNG | Fail closed ke area signature kosong | CLOSED |

Tidak ada bug yang memerlukan perubahan workflow, regulatory resolution,
financial recording, inventory recording, database, API, route, atau
controller business workflow. Controller changes are limited to the existing
Document Platform adapter path.

## 7. Regression

Regression terarah mencakup:

- semantic parity PDF/XLSX/Print;
- struktur Folio dan Letter;
- logo, merge, print area, margin, title, nomor, dan kolom;
- empat Document Type scope Part 1;
- exact one-page guard untuk satu sheet;
- pagination 14 item Regular menjadi tepat dua sheet/page;
- registry 40 template, idempotence, dan immutability;
- effective-date compatibility versi historis dan `2.3.1`;
- architecture query-free untuk projection dan renderer;
- feature lifecycle, issue, registry, branch scope, dan batch generation.

| Gate | Hasil | Status |
| --- | --- | --- |
| Document Platform, Regulatory, Purchase, architecture, dan renderer | 83 test, 667 assertion | PASS |
| Full regression PHP 8.3 dengan clock legacy selektif | 633 test, 5.256 assertion, 320,98 detik | PASS |
| Host-clock diagnostic | 630 PASS, 3 legacy calendar failures, 5.201 assertion | DIAGNOSTIC ONLY |
| Blade compile | `php artisan view:cache` | PASS |
| PHP formatting | `vendor/bin/pint --dirty` | PASS |
| Frontend production build | 88 module ditransformasi | PASS |
| `git diff --check` | Clean | PASS |

Run pada clock host 1-2 Agustus 2026 menghasilkan tiga kegagalan pada test lama
yang mengunci asumsi Juli 2026: nomor Purchase Request, rentang Procurement
Dashboard, dan status jatuh tempo Supplier Debt. Ketiganya lulus ketika clock
hanya dipatok pada tiga method tersebut selama regression run. Pin bersifat
sementara, telah dihapus, dan tidak masuk change set. Tidak ada kegagalan yang
berasal dari implementasi template atau signature.

## 8. Final Visual QA

| Gate | Evidence | Status |
| --- | --- | --- |
| Master dianalisis | Struktur, merge, ukuran, margin, drawing, dan hash tercatat | PASS |
| XLSX Regular / Alkes / BMHP | `A1:E44`, satu logo, satu salinan, 13 item | PASS |
| PDF Regular / Alkes / BMHP | Folio portrait, satu page per surat | PASS |
| XLSX Prekursor | `A1:G32`, tujuh kolom, dua item | PASS |
| PDF Prekursor | Letter landscape, satu page per surat | PASS |
| Digital APJ signature | PNG transparan pada empat tipe; fallback area kosong | PASS |
| Browser preview / print | Modal Purchase Order, iframe preview, Cetak Browser | PASS |
| Print Friendly | Blade compile, page CSS, content parity, page-section count | PASS |
| Mapping data | Fixture canonical mengganti seluruh contoh master | PASS |
| Data leakage | Tidak ada nama produk/supplier contoh master pada aset layout | PASS |
| Numbering | Existing projection / numbering dipakai | PASS |
| Blank page | Exact PDF page-count regression | PASS |

## 9. Final Recommendation

1. Gunakan template `2.3.1` dengan layout `atlas-farma-official-v1.1` untuk
   dokumen efektif mulai 1 Agustus 2026.
2. Gunakan opsi print `Actual size` atau `100%`; nonaktifkan header/footer browser.
3. Pertahankan hash master pada metadata template untuk audit perubahan berikutnya.
4. Bila pemilik template mengganti workbook, buat versi template baru dan
   effective date baru; jangan menimpa versi immutable `2.3.1` atau historis.
5. Kalibrasi printer fisik per perangkat hanya pada level driver. Jangan
   mengubah layout canonical untuk mengompensasi margin printer tertentu.

Keterbatasan yang diterima:

- Canonical authority saat ini tidak selalu membawa nomor telepon APJ; template
  memakai telepon facility sebagai fallback existing.
- Canonical item saat ini dapat tidak membawa array zat aktif; Prekursor memakai
  `product.generic_name` sebagai fallback existing.
- Persetujuan legal atas isi data tetap berada pada APJ dan bukan fungsi renderer.
- Tiga test legacy masih sensitif terhadap pergantian bulan. Stabilisasi clock
  pada test tersebut direkomendasikan sebagai test-maintenance terpisah agar
  tidak memperluas scope template ini.

## 10. Final Decision

Seluruh scope template Part 1 telah diimplementasikan dengan existing Document
Platform dan mengikuti dua workbook resmi sebagai satu-satunya referensi desain.

| Keputusan | Status |
| --- | --- |
| Enterprise Regulatory Document Templates | IMPLEMENTED |
| Official Template Compliance | VERIFIED |
| Visual Compliance | PASS |
| Print Compliance | PASS |
| PDF Compliance | PASS |
| Business Rule Change | NONE |
| Workflow Change | NONE |
| Database schema / Migration Change | NONE |
| API / Route contract Change | NONE |
| Controller business workflow Change | NONE; adapter-only extension |
| Regulatory Engine Change | NONE |
| ERP v2.3 Part 1 | COMPLETE |
