# EXPORT-PATCH-001 Enterprise Export Stabilization

## Patch Identity

| Item | Value |
| --- | --- |
| Issue ID | EXPORT-PATCH-001 |
| Version | v1.3.27 |
| Release Date | 2026-07-13 |
| Priority | HIGH |
| Status | CLOSED / PASS |

## Problem

Export PDF dapat dipanggil dan menghasilkan file, tetapi halaman tampil putih atau tidak memuat data. Export Excel juga belum konsisten karena sebagian endpoint mengirim HTML atau CSV dengan nama file Excel.

## Root Cause

1. Generator PDF universal menulis object PDF manual. Stream tidak dipisahkan newline sesuai struktur PDF sehingga parser melaporkan `PdfStreamError`.
2. Posisi baris memakai translasi relatif `Td` secara kumulatif sehingga isi bergerak keluar area halaman.
3. Generator tersebut membatasi output ke 40 baris, sehingga dataset lebih besar kehilangan data.
4. Export Excel universal hanya berupa tabel HTML ber-ekstensi `.xls`; Auto Filter dan metadata workbook tidak tersedia.
5. Credit Note dan Supplier Account Statement memiliki jalur khusus yang tidak konsisten: endpoint Excel sebenarnya mengirim CSV dan PDF dirender langsung dari Blade.

## Fix Strategy

- Mempertahankan `ImportExportService` sebagai service existing dan mengganti implementasi writer internalnya dengan PHPOffice PhpSpreadsheet.
- Menghasilkan satu Spreadsheet terstruktur sebagai sumber layout Excel dan PDF.
- Menggunakan `Writer\Xlsx` untuk Excel dan writer PDF resmi PhpSpreadsheet dengan adapter TCPDF 6.10.
- Memakai dataset dan metadata yang sama untuk universal export, Credit Note, Supplier Account Statement, dan Customer Return report.
- Mempertahankan route, permission, filter, query, controller action, audit, dan service entry point existing.
- Tidak membuat `ExportEngine`, `PdfEngine`, `ExcelEngine`, atau `ReportEngine`.

## Format Standard

- Header aplikasi, judul laporan, tanggal export, dan filter aktif.
- Header tabel tebal, background teal, border, alignment, dan alternate row fill.
- Tanggal Indonesia `dd/mm/yyyy` dan angka/Rupiah Indonesia.
- Angka di kanan, kode/dokumen dipertahankan sebagai teks.
- Summary jumlah data dan total kolom yang relevan.
- Auto Filter, freeze pane, Auto Size/minimum numeric width, A4, print area, repeated header, dan landscape otomatis untuk tabel lebar.
- Footer PDF `Halaman X dari Y`; footer print Excel memakai `Halaman &P dari &N`.

## Large Dataset Stability

Writer Dompdf existing terbukti melewati 512 MB pada 2.000 baris. Adapter diganti ke TCPDF yang didukung PhpSpreadsheet. Untuk PDF minimal 500 baris, service memberi guard sementara 384 MB dan 120 detik, lalu mengembalikan konfigurasi awal setelah render.

| Dataset | Format | Result | Time | Peak Memory | Output |
| --- | --- | --- | ---: | ---: | ---: |
| 120 rows | PDF | PASS | 2.83 s | 54 MB | 3 pages |
| 2,000 rows | PDF | PASS | 31.84 s | 256 MB | 45 pages |
| 2,000 rows | XLSX | PASS | 12.10 s | 56 MB | 72,713 bytes |

PDF 2.000 baris diverifikasi memiliki baris pertama dan terakhir, header pada setiap halaman, summary, footer 45/45, format tanggal/Rupiah, serta tidak memiliki halaman kosong tambahan.

## Files Changed

- `composer.json`
- `composer.lock`
- `app/Services/Master/ImportExportService.php`
- `app/Http/Controllers/Master/ImportExportController.php`
- `app/Http/Controllers/Master/ReportController.php`
- `app/Http/Controllers/Master/CreditNoteController.php`
- `app/Http/Controllers/Master/SupplierAccountStatementController.php`
- `tests/Feature/ImportExportTest.php`
- `tests/Feature/ReportTest.php`
- `tests/Feature/CreditNoteTest.php`
- `tests/Feature/SupplierAccountStatementTest.php`
- `tests/Feature/AnalyticsTest.php`
- Dokumentasi baseline patch v1.3.27.

## Regression Evidence

Focused export regression:

    28 passed (305 assertions)
    Duration: 24.22s

Full project regression:

    346 passed (2371 assertions)
    1 unrelated date-sensitive assertion failed
    Duration: 209.08s

Kegagalan eksternal berada di `PatientReceivableTest`: due date `2026-07-10` secara benar menjadi `overdue` pada tanggal sistem `2026-07-13`, sedangkan assertion lama masih mengharapkan `unpaid`. Business rule piutang tidak diubah oleh patch ini.

## Compatibility Verification

- Business Rule: unchanged.
- Workflow: unchanged.
- Database schema: unchanged.
- Migration: none added by EXPORT-PATCH-001.
- API and route contract: unchanged.
- Controller action and permission contract: unchanged.
- CSV endpoints: unchanged.
- Print receipt dan document template: unchanged karena merupakan document/print flow, bukan tabular export.

## Deployment Note

- Jalankan `composer install` agar PhpSpreadsheet dan TCPDF 6.10 tersedia.
- PHP harus mengizinkan perubahan `memory_limit` per request untuk PDF dataset besar; jika tidak, siapkan minimal 384 MB pada runtime worker export.
- Tidak diperlukan migration, seed, atau database change.

## Final Status

EXPORT-PATCH-001: **PASS**. PDF tidak blank, Excel berupa workbook XLSX valid, seluruh data terjaga, layout konsisten, dan patch tidak mengubah business rule maupun workflow.
