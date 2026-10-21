# ERP-V23-001A Enterprise Document Platform UI Integration

> **Superseded routing notice, 5 Agustus 2026:** narasi pada dokumen ini yang
> menyatakan action `Cetak Surat Pesanan` memanggil Regulatory Resolver dan
> membentuk Regulatory Package telah digantikan oleh keputusan
> `ERP-V23-003_ENTERPRISE_DOCUMENT_ROUTING_REFACTOR.md`. UI, permission,
> template, artifact, visual QA, dan no-business-mutation evidence tetap
> berlaku. Routing aktif adalah Purchase Order -> Operational Adapter ->
> Existing Template Resolver -> Existing Document Platform.

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V23-001A |
| Produk | Enterprise ERP v2.3 |
| Bagian | Part 1A - Official Document Platform UI Integration |
| Status | VERIFIED |
| Tanggal | 1 Agustus 2026 |
| Modul sumber | Purchase Order |
| Platform | Existing Regulatory Engine dan Enterprise Document Platform |
| Output | Browser Preview, PDF, XLSX, Browser Print |
| Database / migration | NONE |
| API / route | UNCHANGED |
| Workflow / business rule | UNCHANGED |
| Financial / inventory | UNCHANGED |

## 1. Executive Summary

ERP-V23-001A menghubungkan UI Purchase Order dengan endpoint Document
Platform yang telah tersedia. Pengguna berizin sekarang dapat membuka bagian
`Surat Pesanan Resmi`, menjalankan `Cetak Surat Pesanan`, melihat hasil
Regulatory Resolver, memilih setiap dokumen pada package, melakukan preview,
mengunduh PDF atau Excel, dan mencetak melalui browser.

UI tidak memilih jenis dokumen secara manual. Purchase Order tetap menjadi
sumber canonical; Existing Regulatory Resolver menentukan klasifikasi dan
memecah PO campuran menjadi dokumen yang diperlukan. Existing Document
Platform tetap menangani template, artifact, lifecycle, nomor, registry,
authorization, dan audit.

Validasi browser nyata membuktikan alur PO sampai dokumen resmi bernomor dapat
ditampilkan dan dicetak. Regression end-to-end juga membuktikan bahwa proses
tersebut tidak mengubah Purchase Order, item, stok, stock movement, maupun
financial record.

## 2. UI Integration

### 2.1 Entry point Purchase Order

Detail Purchase Order memiliki bagian khusus yang mudah ditemukan:

- label `Surat Pesanan Resmi`;
- helper text bahwa jenis dokumen ditentukan otomatis;
- tombol utama `Cetak Surat Pesanan`;
- row action `Surat Pesanan` pada daftar Purchase Order;
- modal document package yang tetap berada dalam halaman Purchase Order.

Tombol hanya dirender untuk user dengan permission `regulatory.resolve`.
Download dan print dipisahkan melalui permission `regulatory.download` dan
`regulatory.print`. UI tidak memperluas hak akses existing.

Bukti: [Purchase Order print action](../EVIDENCE/ERP-V23-001A/purchase-order-print-action.png).

### 2.2 Action yang tersedia

| Action UI | Existing capability | Permission |
| --- | --- | --- |
| Preview Surat | Prepare package dan artifact `print_html` | `regulatory.resolve` + `regulatory.download` |
| Download PDF | Existing artifact download | `regulatory.download` |
| Download Excel | Existing artifact download | `regulatory.download` |
| Cetak Browser | Existing print endpoint dan `window.print()` | `regulatory.print` |

Seluruh URL dibentuk dari named route existing dan diteruskan melalui
`window.PurchaseModule`. Tidak ada URL business baru atau hardcode endpoint.

## 3. Workflow Integration

```mermaid
flowchart LR
    PO["Purchase Order"] --> Prepare["Existing prepare endpoint"]
    Prepare --> Resolver["Enterprise Regulatory Resolver"]
    Resolver --> Package["Regulatory Document Package"]
    Package --> Platform["Enterprise Document Platform"]
    Platform --> Preview["Preview Surat"]
    Platform --> PDF["Download PDF"]
    Platform --> XLSX["Download Excel"]
    Platform --> Print["Cetak Browser"]
```

Alur UI tidak membuat shortcut terhadap lifecycle Document Platform. Preview
tidak mengalokasikan nomor resmi. Nomor tetap dialokasikan hanya oleh lifecycle
existing saat dokumen diterbitkan. Dokumen issued yang dibuka dari Purchase
Order menampilkan nomor resmi dan artifact registry yang sama.

## 4. Template Resolution

UI mengirim Purchase Order ke endpoint existing
`document-platform.purchase-orders.prepare` dengan format `pdf`, `xlsx`, dan
`print_html`. Controller memanggil `EnterpriseRegulatoryGateway`; frontend
hanya menampilkan array `documents` yang dihasilkan.

Konsekuensinya:

- PO Obat Reguler menggunakan template resmi Obat Reguler;
- PO Prekursor menggunakan template resmi Prekursor;
- PO Alkes menggunakan template resmi Alkes;
- PO BMHP menggunakan template resmi BMHP;
- PO campuran menghasilkan beberapa pilihan dokumen sesuai package resolver;
- assignment atau master yang tidak lengkap tetap fail-closed dan blocker
  existing ditampilkan kepada user.

Regression resolver memverifikasi PO campuran sepuluh line menjadi tujuh
dokumen: Reguler, Prekursor, Psikotropika, dua Narkotika, Alkes, dan BMHP,
dengan exact line coverage tanpa duplikasi. UI merender seluruh hasil secara
dinamis dan tidak memiliki daftar kategori hardcode.

## 5. Preview

Modal menampilkan jumlah dokumen, tipe, nomor atau status belum bernomor,
status lifecycle, serta tombol `Preview Surat` untuk setiap dokumen. Preview
mengambil artifact Print Friendly existing dan menaruhnya pada sandboxed
iframe melalui `srcdoc`; navigasi utama tidak berpindah dan HTML tidak diambil
dari input user.

Request sebelumnya dibatalkan saat user memilih dokumen lain atau menutup
modal. Kondisi blocker, permission, kegagalan request, dan artifact yang tidak
tersedia ditampilkan sebagai pesan operasional berbahasa Indonesia.

Bukti: [Document preview modal](../EVIDENCE/ERP-V23-001A/document-preview-modal.png).

## 6. PDF

`Download PDF` menggunakan artifact PDF existing yang dibangun dari canonical
snapshot dan template immutable versi `2.3.1` / layout `atlas-farma-official-v1.1`.
Tidak ada PDF renderer baru.

Artifact validasi:

- signature file `%PDF-` tervalidasi oleh feature test;
- MIME `application/pdf` tervalidasi;
- satu halaman per official order; Folio portrait untuk Reguler/Alkes/BMHP dan
  Letter landscape untuk Prekursor;
- ukuran page mengikuti variant: Folio portrait untuk Reguler/Alkes/BMHP dan
  Letter landscape untuk Prekursor;
- satu dokumen tidak memuat salinan kedua master dua-up;
- nomor resmi, supplier, item, APJ, dan SIPA tampil;
- tidak ada blank trailing page.

Bukti: [PDF artifact](../EVIDENCE/ERP-V23-001A/official-regulatory-order.pdf)
dan [PDF render](../EVIDENCE/ERP-V23-001A/official-pdf-render.png).

## 7. Excel

`Download Excel` menggunakan existing PhpSpreadsheet renderer dan official
layout-only workbook. MIME OpenXML dan ZIP signature `PK` diverifikasi oleh
feature test. Workbook mempertahankan merge, drawing logo, column width, row
height, border, print area, paper size, dan data canonical yang sama dengan
PDF/Print.

Bukti: [XLSX artifact](../EVIDENCE/ERP-V23-001A/official-regulatory-order.xlsx)
dan [refinement matrix](../EVIDENCE/ERP-V23-001-REFINEMENT/artifact-matrix.json).

## 8. Print

`Cetak Browser` membuka window baru langsung dari user gesture untuk memenuhi
aturan popup browser, memuat existing print endpoint melalui request
terautentikasi, lalu memanggil `window.print()`. Jika popup diblokir atau
request gagal, window ditutup dan user menerima pesan yang jelas.

Print Friendly HTML menggunakan official Blade template dan media print CSS
Document Platform existing. Endpoint mengembalikan `text/html; charset=UTF-8`
serta memuat nomor resmi, APJ, dan SIPA yang sama dengan artifact lain.

Bukti: [Browser print preview](../EVIDENCE/ERP-V23-001A/browser-print-preview.png)
dan [Print HTML artifact](../EVIDENCE/ERP-V23-001A/official-regulatory-order.html).

## 9. Visual QA

Visual QA dilakukan pada browser desktop terhadap fixture terisolasi yang
menjalankan stack Laravel aktual. Skenario membuka Purchase Order, menekan
`Cetak Surat Pesanan`, menunggu resolver dan renderer, memilih dokumen issued,
memeriksa preview, lalu membuka print endpoint.

| Aspek | Referensi resmi | Hasil UI / Print | Status |
| --- | --- | --- | --- |
| Struktur Regular/Alkes/BMHP | Master dua-up | Formulir pertama saja | PASS |
| Kop dan logo | Posisi resmi | Posisi dipertahankan | PASS |
| Judul dan nomor | Di atas tabel | Posisi dipertahankan | PASS |
| Tabel dan border | Lima kolom | Lima kolom | PASS |
| Supplier dan tujuan | Blok resmi | Data canonical terisi | PASS |
| Tanggal dan signature | Kanan bawah | Posisi dipertahankan | PASS |
| Halaman | Satu halaman | Satu halaman | PASS |
| Blank page | Tidak ada | Tidak ada | PASS |
| Signature digital APJ | PNG transparan existing | Otomatis atau area kosong | PASS |

Perbandingan berlabel:
[Master resmi vs Browser Print](../EVIDENCE/ERP-V23-001A/official-template-vs-browser-print-labeled.png).

## 10. End To End Testing

Feature test baru menjalankan chain berikut menggunakan database test:

1. Seed Regulatory Master, Document Platform, role, dan permission existing.
2. Buat verified Purchase Order dan simpan fingerprint business state.
3. Buka halaman Purchase Order dan verifikasi action UI.
4. Prepare `pdf`, `xlsx`, dan `print_html` melalui route existing.
5. Verifikasi resolver, template `2.3.1`, preview, dan tiga artifact.
6. Ulang prepare dan pastikan hanya satu registry document terbentuk.
7. Generate, submit review, approve, dan issue melalui lifecycle existing.
8. Download PDF/XLSX dan buka browser print.
9. Verifikasi nomor resmi, APJ, SIPA, MIME, dan file signature.
10. Bandingkan fingerprint Purchase Order, item, stok, movement, dan financial.

Hasil baseline UI: 1 test, 52 assertion, PASS. Refinement one-page/signature
coverage tercatat pada focused regression dan evidence matrix terbaru.

## 11. Regression

| Gate | Cakupan | Hasil |
| --- | --- | --- |
| UI feature | action, modal, config, permission, wording | PASS |
| Regulatory E2E | PO sampai issued PDF/XLSX/Print dan APJ signature | PASS |
| Focused combined | Purchase, Regulatory, Document Platform, architecture, renderer | Superseded by 83 test, 667 assertion PASS pada refinement |
| Mixed PO resolver | exact coverage dan automatic split | PASS |
| Scale | 100, 500, dan 1.000 document generation | PASS |
| Focused refinement | One-page, signature, four document types | 83 test, 667 assertion PASS |
| Full regression PHP 8.3 | Seluruh repository dengan clock legacy selektif | 633 test, 5.256 assertion PASS |
| JavaScript syntax | `node --check` | PASS |
| Blade compile | `php artisan view:cache` | PASS |
| Frontend production build | Vite, 88 module | PASS |

Regression juga mengunci bahwa action dokumen tidak menghasilkan stock
movement, tidak mengubah nilai financial, dan tidak mengubah status atau nilai
Purchase Order.

Run pertama pada clock host 1-2 Agustus 2026 menghasilkan 630 test lulus dan
tiga kegagalan pada test lama yang mengunci asumsi Juli 2026: nomor Purchase
Request `/07/`, rentang bulanan Procurement Dashboard, dan status due date
Supplier Debt 30 Juli. Ketiga file menghasilkan 19 test dan 215 assertion PASS
ketika hanya tiga method terkait dipin ke baseline repository 19 Juli 2026.
Full regression kemudian PASS pada 633 test dengan pin selektif yang sama. Hook sementara
telah dihapus dan tidak menjadi bagian change set.

## 12. Bug Fix

| ID | Temuan | Root Cause | Perbaikan | Status |
| --- | --- | --- | --- | --- |
| V23-UI-001 | Prepare dari UI mengembalikan HTTP 500 | Adapter controller mengirim intent preview/generate yang ditolak oleh `PurchaseOrderSnapshotProvider` | Gunakan canonical intent constant milik provider pada kedua adapter action | CLOSED |
| V23-UI-002 | Preview berulang atau preview lalu generate mengembalikan HTTP 409 | Request/correlation metadata membuat hash snapshot baru sementara document UID stabil; immutable guard membaca kombinasi itu sebagai konflik | Reuse canonical snapshot tersimpan hanya bila source type, ID, dan source version identik; perubahan source version tetap fail-closed | CLOSED |

Perbaikan berada pada adapter controller existing. Resolver, package builder,
snapshot contract, numbering, registry, renderer, dan lifecycle tidak diubah.
Tidak ada audit palsu atau bypass immutability.

## 13. Final Recommendation

Gunakan action `Cetak Surat Pesanan` pada detail Purchase Order sebagai jalur
operasional utama. Pastikan Regulatory Master, supplier qualification,
facility, APJ/SIPA, assignment produk, dan template effective-date telah aktif
sebelum penerbitan. Production operator tetap harus memiliki permission sesuai
tugasnya; APJ tetap melakukan review/approval melalui lifecycle existing.

Penerimaan legal oleh APJ, manajemen, atau distributor tetap merupakan
external operational sign-off dan tidak digantikan oleh technical regression.

## 14. Final Decision

| Keputusan | Status |
| --- | --- |
| Enterprise Regulatory Document Templates | FULLY IMPLEMENTED |
| Document Platform UI Integration | VERIFIED |
| Purchase Order Integration | VERIFIED |
| End-to-End Printing Workflow | VERIFIED |
| Official Regulatory Printing | READY |
| ERP v2.3 Part 1 | COMPLETE |

Keputusan ini berlaku untuk scope teknis ERP-V23-001A. Tidak ada perubahan
database, migration, route, API contract, procurement workflow, business rule,
financial recording, inventory recording, atau Regulatory Engine.
