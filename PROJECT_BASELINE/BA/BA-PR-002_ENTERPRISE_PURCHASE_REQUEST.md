# BA-PR-002 - Enterprise Purchase Request

## Document Control

| Item | Value |
| --- | --- |
| BA | BA-PR-002 |
| Version | 1.0 |
| Date | 2026-07-13 |
| Module | Procurement / Purchase Request |
| Status | IMPLEMENTED / PASS |
| Foundation For | BA-PO-002 and BA-PI-001 |

## Context

Procurement sebelumnya dimulai langsung dari Purchase Order. Sistem membutuhkan dokumen internal sebelum PO untuk mencatat kebutuhan produk, pemohon, cabang, gudang tujuan, prioritas, estimasi tanggal dibutuhkan, dan alasan permintaan.

## Problem

- Kebutuhan pembelian belum memiliki dokumen perencanaan formal.
- Pemohon belum dapat melihat konteks stok, penjualan, PO aktif, dan referensi pembelian saat menyusun kebutuhan.
- Approval kebutuhan belum terpisah dari transaksi Purchase Order.
- Relasi sumber untuk konversi PR ke PO belum tersedia.

## Expected Behavior

1. User berizin membuat Draft Permintaan Pembelian dengan satu atau lebih produk.
2. Sistem membuat nomor PR otomatis melalui `DocumentNumberService`.
3. PR dapat disimpan, diperbarui, diajukan, disetujui, ditolak, dibatalkan, dihapus saat Draft, dicetak, dan diekspor.
4. Submit memakai `ApprovalEngine` dan Approval Matrix existing.
5. Jika `purchase_request_requires_approval` nonaktif atau Approval Matrix tidak tersedia, PR langsung menjadi Approved.
6. PR Approved menampilkan kesiapan konversi tanpa membuat Purchase Order. Konversi diaktifkan oleh BA-PO-002.

## Business Rules

- Purchase Request bukan transaksi pembelian.
- Supplier tidak dipilih pada PR.
- Harga transaksi, diskon, pajak, biaya, dan termin pembayaran tidak ditentukan pada PR.
- Nilai estimasi hanya snapshot referensi biaya dari `CostReferenceEngine`.
- PR tidak mengubah stok, stock movement, hutang supplier, pencatatan keuangan, atau rekonsiliasi procurement.
- Gudang tujuan harus terhubung dengan cabang yang dipilih.
- Produk tidak boleh duplikat dalam satu PR dan quantity harus lebih besar dari nol.
- Hanya Draft yang dapat diedit atau dihapus.
- Pemohon tidak dapat menyetujui PR miliknya sendiri melalui Approval Center.

## Lifecycle

    Draft
      -> Submitted
      -> Waiting Approval -> Approved
                          -> Rejected
      -> Approved (approval disabled / matrix unavailable)
      -> Cancelled
      -> Converted to Purchase Order (reserved for BA-PO-002)
      -> Completed (reserved for downstream completion)

Transisi Submitted dicatat sebelum Waiting Approval atau Approved sehingga audit lifecycle tetap lengkap.

## Implementation

### Data

- `purchase_requests`
- `purchase_request_items`
- `purchase_request_attachments`
- `purchase_request_status_histories`

Kolom `converted_purchase_order_id` bersifat nullable dan hanya menyiapkan relasi BA-PO-002.

### Architecture

- `PurchaseRequestService` mengelola lifecycle dan agregasi dokumen PR.
- `ApprovalEngine` existing membuat approval request.
- `ApprovalController` existing memproses approve/reject.
- `CostReferenceEngine` existing menyediakan referensi nilai estimasi.
- `DocumentNumberService` existing membuat nomor PR.
- `AuditTrailService` existing mencatat seluruh aksi.
- `DocumentRegistryService` existing mengelola metadata, versi, PDF, dan print history.
- `ImportExportService` existing menghasilkan XLSX dan PDF berbasis PhpSpreadsheet.

Tidak dibuat ApprovalEngine, ExportEngine, DocumentEngine, AuditEngine, StockEngine, atau workflow engine baru.

### Smart Information

Form menampilkan informasi readonly:

- Identitas produk, kategori, SKU, satuan, dan rak.
- Stok saat ini, minimum, maksimum, stok dalam PO, estimasi tiba, dan stok tersedia.
- Rata-rata penjualan, penjualan bulan berjalan, dan estimasi stockout.
- Supplier utama sebagai informasi, harga/tanggal pembelian terakhir, dan lead time.
- Peringatan nonblocking untuk stok di atas minimum, PO aktif, proses receiving, dan pembelian terbaru.

Supplier yang tampil pada insight tidak disimpan sebagai supplier PR.

### User Interface

- Menu Pembelian menampilkan Permintaan Pembelian sebelum Purchase Order.
- DataTable menyediakan pencarian dan filter cabang, gudang, status, prioritas, tanggal, serta pemohon.
- Form mendukung multi-produk dan lampiran PDF, Excel, Word, atau gambar.
- Detail menampilkan produk, ringkasan, timeline, approval, lampiran, dokumen, dan status kesiapan konversi.
- Tombol Buat Purchase Order ditampilkan dalam keadaan belum aktif sampai BA-PO-002.

### Document and Export

- Preview dan Print A4 tersedia.
- Excel dan PDF memakai mekanisme PhpSpreadsheet existing.
- PDF detail disimpan melalui Document Registry.
- Perubahan isi menghasilkan versi Document Registry baru melalui content hash existing.
- Print activity dan export tercatat pada audit.

## Impact

### Additive Changes

- Satu migration baru dengan empat tabel PR.
- Permission module `purchase-requests`.
- Approval Matrix `procurement.purchase-request`.
- System Setting `purchase_request_requires_approval`.
- Document number type `purchase-request`.
- Route, controller, policy, view, JavaScript, test, dan menu PR.

### Existing Modules

- Purchase Order workflow tidak berubah.
- Goods Receiving, Supplier Return, Credit Note, Financial Recording, reporting, analytics, dan existing API tidak berubah.
- Existing services hanya menerima registrasi target/type/action baru yang additive.

## Out Of Scope

- Konversi PR menjadi Purchase Order.
- Pemilihan supplier dan supplier comparison sebagai keputusan transaksi.
- Harga PO, pajak, diskon, biaya, pembayaran, dan termin.
- Mutasi stok atau reservasi stok dari PR.
- Integrasi Purchase Invoice.

## Acceptance Criteria

- [x] Menu Permintaan Pembelian tersedia sebelum Purchase Order.
- [x] DataTable dan seluruh filter tersedia.
- [x] Nomor PR otomatis dan lifecycle lengkap tersedia.
- [x] Form multi-produk, attachment, helper, relation label, dan summary tersedia.
- [x] Smart stock, sales, purchase information, dan warning tersedia.
- [x] Approval memakai ApprovalEngine existing.
- [x] Approval dapat dinonaktifkan melalui System Setting.
- [x] Detail, timeline, approval, audit, print, PDF, Excel, dan Document Registry tersedia.
- [x] Relasi konversi PO disiapkan tanpa membuat PO.
- [x] Tidak ada perubahan business rule Purchase Order atau transaksi existing.

## Regression Evidence

    PurchaseRequestTest: 7 passed, 77 assertions
    Cross-module focused regression: 66 passed, 520 assertions
    Scope: Purchase Request, Approval, Import/Export, Purchase Order,
           Role/Permission, System Setting, Document Registry, Audit Trail
    Blade view cache: PASS
    JavaScript syntax: PASS
    Vite production build: PASS
    Migration actual: PASS
    Server health: HTTP 200
    Full suite: 353 passed, 2442 assertions; 1 unrelated date-sensitive failure

## Final Status

| Gate | Status |
| --- | --- |
| Implementation | PASS |
| Business Rule Isolation | PASS |
| Approval Integration | PASS |
| Export and Print | PASS |
| Document Registry | PASS |
| Audit Trail | PASS |
| Backward Compatibility | PASS |
| Foundation for BA-PO-002 / BA-PI-001 | READY |
