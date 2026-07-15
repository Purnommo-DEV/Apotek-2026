# BA-PI-001 - Enterprise Supplier Invoice Management

## Document Control

| Item | Value |
| --- | --- |
| BA | BA-PI-001 |
| Version | 1.0 |
| Date | 2026-07-13 |
| Project Version | v1.6.0 |
| Module | Procurement / Supplier Invoice |
| Status | IMPLEMENTED / PASS |
| Depends On | BA-PO-002 Enterprise Purchase Order Integration |
| Foundation For | BA-PI-002 Supplier Invoice Payment |

## Context

Purchase Order dan Goods Receiving existing telah menangani pemesanan serta penerimaan barang, tetapi nomor invoice pada kedua dokumen tersebut hanya berupa metadata. Belum tersedia dokumen operasional resmi untuk registrasi, verifikasi, monitoring jatuh tempo, three-way matching, lampiran, dan penelusuran invoice supplier.

BA-PI-001 menambahkan Supplier Invoice sebagai dokumen procurement tersendiri setelah Goods Receiving. Implementasi bersifat additive dan tidak mengubah lifecycle Purchase Order, Goods Receiving, Supplier Return, Credit Note, pembayaran, financial recording, ataupun inventory.

## Business Objective

- Menyediakan registrasi invoice supplier dari Goods Receiving existing.
- Menjaga Purchase Order dan Goods Receiving sebagai sumber data transaksi.
- Menyediakan perbandingan Qty PO, Qty Receive, dan Qty Invoice secara transparan.
- Menampilkan nilai invoice, jatuh tempo, outstanding, dan konteks supplier secara readonly.
- Menyediakan dokumen, lampiran, audit, timeline, Excel, PDF, preview, dan print yang dapat ditelusuri.
- Menyiapkan dokumen sumber untuk BA-PI-002 tanpa menjalankan pembayaran pada BA ini.

## Scope

### Included

- Menu `Invoice Supplier` pada kelompok Pembelian setelah Goods Receiving.
- DataTable dengan pencarian, filter status, supplier, tanggal invoice, dan jatuh tempo.
- Registrasi invoice dari satu Goods Receiving yang belum memiliki Supplier Invoice aktif.
- Detail item readonly dari Goods Receiving dan Purchase Order.
- Three-way matching nonblocking untuk quantity.
- Total subtotal, diskon, pajak, biaya lain, grand total, dan outstanding.
- Smart Supplier Information berbasis data existing.
- Due-date badge, status pembayaran readonly, timeline, audit, document history, dan attachment.
- Referensi Supplier Invoice pada Purchase, Supplier Return, Credit Note, dan Procurement Reconciliation.
- List/detail export Excel dan PDF melalui `ImportExportService` existing.
- Preview dan print melalui `DocumentRegistryService` existing.

### Out Of Scope

- Pembayaran invoice supplier.
- Alokasi kas atau bank.
- Pembuatan atau pelunasan Supplier Debt.
- Financial Recording baru.
- Mutasi stok atau perubahan Goods Receiving.
- Otomasi matching, approval, settlement, atau rekomendasi transaksi.
- Perubahan lifecycle Purchase Order, Supplier Return, dan Credit Note.

## Lifecycle

Lifecycle operasional BA-PI-001 adalah:

    Draf
      -> Diregistrasi
      -> Diverifikasi
      -> Menunggu Pembayaran

`Sebagian Dibayar` dan `Lunas` disediakan sebagai status kompatibilitas untuk BA-PI-002, tetapi BA-PI-001 tidak memiliki action atau endpoint pembayaran. Invoice dapat dibatalkan sebelum memasuki proses pembayaran. Setiap transisi dicatat pada status history dan audit trail.

## Source Authority

| Data | Sumber | Perilaku |
| --- | --- | --- |
| Cabang | Goods Receiving | Readonly dan divalidasi server |
| Supplier | Goods Receiving / Purchase Order | Readonly dan divalidasi server |
| Purchase Order | Goods Receiving | Relasi wajib |
| Goods Receiving | Pilihan user dari data eligible | Satu GR hanya memiliki satu Supplier Invoice aktif |
| Produk dan unit | Goods Receipt Item | Snapshot readonly |
| Qty PO | Purchase Order Item | Snapshot readonly |
| Qty Receive | Goods Receipt Item | Snapshot readonly |
| Qty Invoice | Input user per item | Divalidasi sebagai angka non-negatif |
| Harga, diskon, pajak | Purchase Order Item | Snapshot komersial existing |
| Nomor dan tanggal invoice | Dokumen supplier | Input user |
| Due date | Dokumen supplier | Input user dengan referensi payment term supplier |
| Outstanding | Total invoice | Readonly; tidak mengeksekusi pembayaran |

## Three-Way Matching

Matching membandingkan tiga sumber quantity:

1. Qty Purchase Order.
2. Qty Goods Receiving.
3. Qty Supplier Invoice.

Hasil `Sesuai` diberikan jika ketiganya sama. Perbedaan menghasilkan status `Perlu Ditinjau` beserta warning yang menjelaskan pasangan quantity yang berbeda. Warning bersifat informatif dan tidak memblokir penyimpanan, registrasi, atau verifikasi.

Matching tidak membuat engine baru, tidak mengubah nilai PO/GR, dan tidak melakukan koreksi otomatis.

## Calculation

Nilai per item memakai snapshot harga komersial Purchase Order:

    Subtotal = Qty Invoice x Unit Price
    Discount = Qty Invoice x Discount per Unit PO
    Tax = Qty Invoice x Tax per Unit PO
    Line Total = Subtotal - Discount + Tax
    Grand Total = Total Subtotal - Total Discount + Total Tax + Other Cost
    Outstanding = Grand Total - Credit Note Amount - Paid Amount

Pada BA-PI-001, `credit_note_amount` dan `paid_amount` tetap nol kecuali kelak diperbarui oleh BA-PI-002. Tidak ada endpoint BA-PI-001 yang menerima atau mengubah pembayaran.

## Data Model

Migration `2026_07_13_000002_create_supplier_invoices_tables.php` menambahkan:

- `supplier_invoices` untuk identitas, lifecycle, matching, totals, due date, dan outstanding.
- `supplier_invoice_items` untuk snapshot PO/GR/invoice dan hasil matching per item.
- `supplier_invoice_attachments` untuk metadata attachment PDF/JPG/PNG.
- `supplier_invoice_status_histories` untuk histori lifecycle yang immutable.

Constraint penting:

- Nomor invoice unik.
- Satu Goods Receiving hanya dapat menjadi sumber satu Supplier Invoice.
- Item invoice harus berasal dari Goods Receiving yang dipilih.
- Foreign key memakai restrict/cascade sesuai kepemilikan dokumen.
- Header memakai soft delete; pembatalan operasional memakai lifecycle `cancelled`.

## Existing Service Reuse

| Concern | Existing Component |
| --- | --- |
| Audit | `AuditTrailService` |
| Document governance | `DocumentRegistryService` |
| Excel/PDF | `ImportExportService` dan PhpSpreadsheet |
| Purchase source | `PurchaseService` dan model Purchase existing |
| Goods Receiving source | Model dan relasi Goods Receiving existing |
| Supplier context | Supplier, Purchase, Credit Note, dan Return data existing |
| Authorization | Policy, permission middleware, dan seeder role existing |

`SupplierInvoiceService` hanya menjadi application service untuk dokumen Supplier Invoice. Tidak dibuat Invoice Engine, Matching Engine, Payment Engine, Settlement Engine, Financial Engine, Document Engine, Report Engine, atau Export Engine.

## User Experience

Workspace Invoice Supplier menyediakan:

- KPI total invoice, menunggu verifikasi, jatuh tempo, dan outstanding.
- Filter operasional dan DataTable server-side.
- Form registrasi dengan Goods Receiving sebagai source selector.
- Panel supplier, Purchase Order, Goods Receiving, dan smart information readonly.
- Tabel produk dengan Qty PO, Qty Receive, Qty Invoice, harga, diskon, pajak, total, dan matching.
- Detail drawer/modal dengan summary, step progress, timeline, audit, dokumen, attachment, dan outstanding.
- Badge Bahasa Indonesia untuk lifecycle, matching, pembayaran, dan due date.
- Action yang tampil berdasarkan status dan permission.

## Cross-Module Integration

- Purchase detail membaca Supplier Invoice resmi dan memakai quantity invoice untuk Procurement Reconciliation.
- Purchase menampilkan invoice number, status, total, outstanding, dan payment status.
- Supplier Return menyediakan lookup/reference Supplier Invoice secara readonly.
- Credit Note menyediakan lookup/reference Supplier Invoice secara readonly.
- Goods Receiving tetap menjadi source document dan tidak mengalami lifecycle atau inventory change.
- Legacy metadata `supplier_invoice_number`, `invoice_date`, dan `due_date` pada PO/GR disinkronkan saat registrasi agar layar existing tetap kompatibel.

## Documents And Export

- Attachment menerima PDF, JPG, JPEG, dan PNG dengan validasi ukuran dan ownership.
- Preview dan download attachment memakai storage existing.
- Excel dan PDF list/detail memakai `ImportExportService` berbasis PhpSpreadsheet.
- Preview dan print detail diregistrasikan melalui `DocumentRegistryService`.
- Export dan print dicatat melalui `AuditTrailService`.
- Format angka, Rupiah, tanggal Indonesia, header, summary, dan layout mengikuti standar export existing.

## Architecture Guardrail

- Implementasi additive terhadap procurement existing.
- Tidak ada route atau kontrak API existing yang dihapus atau diganti.
- Tidak ada perubahan approval Purchase Order.
- Tidak ada perubahan receiving, stock movement, Supplier Return, atau Credit Note lifecycle.
- Tidak ada perubahan payment atau financial business rule.
- Tidak ada engine baru.
- Three-way matching bersifat advisory dan nonblocking.
- Payment tetap menjadi scope BA-PI-002.

## Backward Compatibility

- Purchase Order manual dan Purchase Request conversion tetap berjalan.
- Goods Receiving partial, full, over, dan under delivery tetap berjalan.
- Stock movement hanya terjadi pada workflow receiving/return existing.
- Supplier Return dan Credit Note tetap memakai service serta lifecycle existing.
- Financial Recording tidak dipanggil oleh Supplier Invoice BA-PI-001.
- Supplier Debt tidak dibuat atau diubah.
- Export, print, Document Registry, audit, permission, dan app shell existing tetap kompatibel.

## Acceptance Criteria

- [x] Menu Invoice Supplier tersedia pada area Pembelian.
- [x] User dapat membuat invoice dari Goods Receiving eligible.
- [x] Produk dan sumber procurement tampil readonly.
- [x] Satu Goods Receiving tidak dapat diregistrasikan dua kali.
- [x] Nomor invoice unik.
- [x] Three-way matching menampilkan mismatch tanpa memblokir proses.
- [x] Total dan outstanding dihitung konsisten.
- [x] Lifecycle Draf sampai Menunggu Pembayaran berjalan dan diaudit.
- [x] Tidak ada action pembayaran pada BA-PI-001.
- [x] Attachment PDF/JPG/PNG dapat dipreview dan diunduh.
- [x] Excel, PDF, preview, print, dan Document Registry tersedia.
- [x] Purchase reconciliation memakai quantity invoice resmi.
- [x] Referensi invoice tersedia pada Purchase, Supplier Return, dan Credit Note.
- [x] Tidak ada stock, Supplier Debt, payment, atau Financial Record baru.

## Regression Evidence

    SupplierInvoiceTest: 8 passed (119 assertions)
    Cross-module focused regression: 98 passed (997 assertions)

    Cross-module scope:
    Purchase, Purchase Request, Goods Receiving, Supplier Return,
    Credit Note, Financial Recording, Audit Trail, Import/Export,
    Document Registry, Receipt Print, Role, and Permission.

    Migration execution: PASS
    Permission and role seeding: PASS
    PHP syntax and scoped Pint: PASS
    Blade cache and JavaScript syntax: PASS
    Vite production build: PASS
    Browser desktop/mobile lifecycle and document preview: PASS
    Browser console on clean session: no error or warning
    QA synthetic data cleanup: PASS
    git diff --check: PASS

## Deployment Note

1. Deploy source code dan frontend asset secara bersamaan.
2. Jalankan `php artisan migrate --force`.
3. Sinkronkan permission melalui deployment seeder yang berlaku.
4. Bersihkan cache aplikasi bila deployment memakai cache route/config/view.
5. Pastikan storage attachment dan Document Registry dapat ditulis.

Rollback migration akan menghapus seluruh tabel Supplier Invoice dan hanya boleh dilakukan sebelum data produksi dibuat atau setelah backup serta persetujuan operasional.

## Final Status

| Gate | Status |
| --- | --- |
| Implementation | PASS |
| Supplier Invoice Lifecycle | PASS |
| Three-Way Matching | PASS / NONBLOCKING |
| Attachment and Documents | PASS |
| Excel and PDF | PASS |
| Procurement Integration | PASS |
| Payment Scope Isolation | PASS |
| Business Rule Isolation | PASS |
| Backward Compatibility | PASS |
| Regression | PASS |
| Foundation for BA-PI-002 | READY |
