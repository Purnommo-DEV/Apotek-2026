# BA-PI-002 - Enterprise Supplier Payment & Settlement Management

## Document Control

| Item | Value |
| --- | --- |
| BA | BA-PI-002 |
| Version | 1.0 |
| Date | 2026-07-13 |
| Project Version | v1.7.0 |
| Module | Procurement / Supplier Payment & Settlement |
| Status | IMPLEMENTED / PASS |
| Depends On | BA-PI-001 and PI-PATCH-001 |
| Foundation For | Supplier payment operations, aging monitoring, and procurement settlement reporting |

## Context

BA-PI-001 menyediakan dokumen Invoice Supplier resmi sampai status menunggu pembayaran, tetapi belum menyediakan dokumen operasional untuk pencatatan, verifikasi, dan settlement pembayaran. Pembayaran supplier sebelumnya hanya tersedia melalui mekanisme Supplier Debt existing tanpa hubungan operasional lengkap ke invoice, procurement timeline, lampiran bukti, dan Document Registry.

BA-PI-002 menambahkan Pembayaran Supplier sebagai dokumen procurement tersendiri. Implementasi menghubungkan Invoice Supplier dengan Supplier Debt dan Financial Recording existing secara additive, tanpa mengganti workflow Purchase Request, Purchase Order, Goods Receiving, Supplier Invoice, Supplier Return, Credit Note, atau Procurement Reconciliation.

## Business Objective

- Menyediakan registrasi pembayaran berdasarkan Invoice Supplier yang siap dibayar.
- Menjaga invoice, supplier, cabang, nilai, Credit Note, dan outstanding sebagai konteks readonly.
- Mencegah pembayaran melebihi outstanding dan mencegah settlement ganda.
- Mendukung pembayaran sebagian dan lunas dengan histori yang dapat ditelusuri.
- Menggunakan Supplier Debt serta Financial Recording existing untuk settlement resmi.
- Menyediakan aging, due reminder, progress pembayaran, bukti bayar, audit, dokumen, Excel, PDF, preview, dan print.
- Menampilkan ringkasan pembayaran pada Invoice Supplier, Supplier 360, dan Procurement Reconciliation.

## Scope

### Included

- Menu `Pembayaran Supplier` setelah `Invoice Supplier` pada kelompok Pembelian.
- DataTable, pencarian, filter status, supplier, metode pembayaran, dan tanggal.
- KPI pembayaran, total nilai, settlement parsial, dan settlement lunas.
- Pembuatan Draf dari Invoice Supplier yang siap dibayar dan masih memiliki outstanding.
- Metode pembayaran tunai, transfer, giro, kartu, dan virtual account sebagai metadata operasional.
- Verifikasi dan settlement berbasis permission existing.
- Pembayaran sebagian atau penuh, due reminder, aging, progress, smart badge, timeline, dan related document flow.
- Attachment bukti bayar dengan preview, download, dan penghapusan selama dokumen masih dapat diedit.
- Payment history dan quick action pada detail Invoice Supplier.
- Statistik pembayaran readonly pada Supplier 360.
- Ringkasan pembayaran readonly pada Procurement Reconciliation Purchase Order.
- List/detail export Excel dan PDF melalui `ImportExportService` existing.
- Preview dan print melalui `DocumentRegistryService` existing.

### Out Of Scope

- Perubahan approval matrix procurement.
- Perubahan workflow Purchase Request, Purchase Order, Goods Receiving, Supplier Invoice, Supplier Return, atau Credit Note.
- Perubahan formula nilai invoice, Credit Note, stock movement, atau inventory valuation.
- Rekonsiliasi bank otomatis, payment gateway, atau cash-flow forecasting.
- Pembatalan settlement yang sudah menghasilkan Financial Record.
- Pembuatan Payment, Settlement, Financial, Document, Report, atau Export Engine baru.

## Lifecycle

Lifecycle dokumen Pembayaran Supplier adalah:

    Draf
      -> Diverifikasi
      -> Dibayar Sebagian
      -> Lunas

`Dibayar Sebagian` dan `Lunas` merupakan hasil settlement final untuk satu dokumen pembayaran. Draf atau dokumen yang baru diverifikasi dapat dibatalkan sebelum settlement. Dokumen yang sudah settled tidak dapat dibatalkan karena BA ini tidak menciptakan mekanisme reversal Financial Recording baru.

Setiap transisi menyimpan actor, waktu, status asal, status tujuan, catatan, dan audit trail.

## Source Authority

| Data | Sumber | Perilaku |
| --- | --- | --- |
| Cabang | Invoice Supplier | Readonly dan divalidasi server |
| Supplier | Invoice Supplier | Readonly dan divalidasi server |
| Purchase Order | Invoice Supplier / Goods Receiving | Related document readonly |
| Nomor dan tanggal invoice | Invoice Supplier | Readonly |
| Total invoice | Invoice Supplier | Snapshot saat pembayaran dibuat |
| Nilai Credit Note | Invoice Supplier | Snapshot saat pembayaran dibuat |
| Outstanding sebelum bayar | Invoice Supplier | Dikunci dan divalidasi ulang saat settlement |
| Nominal pembayaran | Input user | Lebih dari nol dan tidak boleh melebihi outstanding |
| Metode dan referensi | Input user | Metadata dokumen pembayaran |
| Due date dan aging | Invoice Supplier | Informasi readonly |
| Supplier Debt | Service existing | Dibuat atau dipakai kembali saat settlement |
| Financial Record | Service existing | Dihasilkan melalui settlement Supplier Debt existing |

## Settlement Rule

    Outstanding After = Outstanding Before - Payment Amount
    Invoice Paid Amount = Previous Paid Amount + Payment Amount
    Invoice Outstanding = max(Invoice Total - Credit Note Amount - Paid Amount, 0)

- Hanya invoice yang telah siap dibayar, belum dibatalkan, dan masih memiliki outstanding yang eligible.
- Nominal pembayaran harus lebih besar dari nol dan tidak boleh melebihi outstanding aktual.
- Maksimal satu pembayaran berstatus Draf atau Diverifikasi dapat terbuka untuk satu invoice.
- Settlement mengunci pembayaran dan invoice untuk mencegah double posting pada request paralel.
- Supplier Debt dicari berdasarkan invoice dan Purchase Order; debt existing dipakai kembali untuk pembayaran berikutnya.
- Nilai sisa Supplier Debt harus konsisten dengan outstanding invoice sebelum settlement.
- Pembayaran parsial memperbarui invoice menjadi `partially_paid`; outstanding nol memperbarui invoice menjadi `paid`.
- Seluruh posting financial tetap didelegasikan ke `SupplierDebtService` dan `FinancialRecordingService` existing.

Metode `giro` dan `virtual_account` dipertahankan pada dokumen Pembayaran Supplier. Saat didelegasikan ke kontrak Supplier Debt existing, keduanya dinormalisasi menjadi kanal `transfer`; business metadata asli tetap tersimpan pada Pembayaran Supplier.

## Data Model

Migration `2026_07_13_000003_create_supplier_payments_tables.php` menambahkan:

- `supplier_payments` untuk identitas, snapshot invoice, nominal, metode, lifecycle, actor, dan referensi settlement.
- `supplier_payment_attachments` untuk bukti pembayaran dan metadata integritas file.
- `supplier_payment_status_histories` untuk histori lifecycle yang immutable.

Constraint penting:

- Nomor pembayaran unik.
- Satu `supplier_debt_payment_id` hanya boleh terhubung ke satu dokumen Pembayaran Supplier.
- Cabang, supplier, dan invoice memakai foreign key resmi.
- Header memakai soft delete; pembatalan operasional memakai lifecycle `cancelled`.
- Attachment mengikuti ownership dokumen dan dihapus bersama dokumen secara cascading.

## Existing Service Reuse

| Concern | Existing Component |
| --- | --- |
| Supplier settlement | `SupplierDebtService` |
| Financial posting | `FinancialRecordingService` melalui `SupplierDebtService` |
| Invoice source | Model, relasi, dan lifecycle Supplier Invoice existing |
| Credit Note context | Model dan ledger Credit Note existing |
| Audit | `AuditTrailService` |
| Document governance | `DocumentRegistryService` |
| Excel/PDF | `ImportExportService` dan PhpSpreadsheet |
| Numbering | `DocumentNumberService` |
| Authorization | Policy, permission middleware, dan seeder role existing |

`SupplierPaymentService` adalah application service untuk orkestrasi dokumen Pembayaran Supplier. Tidak dibuat Payment Engine, Settlement Engine, Financial Engine, Approval Engine, Document Engine, Report Engine, atau Export Engine.

## User Experience

Workspace Pembayaran Supplier menyediakan:

- KPI dan filter operasional dengan DataTable server-side.
- Form pembayaran dengan invoice selector serta konteks supplier, PO, GR, total, Credit Note, paid amount, outstanding, due date, dan aging.
- Validasi nominal langsung pada form dan validasi authoritative pada server.
- Due reminder, progress pembayaran, status operasional, dan smart badge deterministik.
- Detail modern dengan summary, step progress, timeline berurutan, actor, tanggal, jam, attachment, audit, dan related documents.
- Related flow konsisten dari Purchase Request, Purchase Order, Goods Receiving, Invoice Supplier, Pembayaran Supplier, Supplier Return, sampai Credit Note.
- Aksi edit, verifikasi, settlement, pembatalan, export, preview, dan print berdasarkan status serta permission.

## Cross-Module Integration

- Detail Invoice Supplier menampilkan total pembayaran, outstanding, progress, riwayat pembayaran, dan quick action.
- Supplier 360 menampilkan jumlah invoice outstanding, total outstanding, total pembayaran, dan pembayaran terakhir secara readonly.
- Procurement Reconciliation Purchase Order menampilkan jumlah/nilai invoice, total pembayaran, outstanding, payment status, dan tanggal pembayaran terakhir.
- Purchase Request, Purchase Order, Goods Receiving, Supplier Return, dan Credit Note tetap menjadi dokumen existing tanpa lifecycle baru.
- API service/controller existing tidak diubah; integrasi memakai endpoint tambahan khusus Pembayaran Supplier.

## Documents, Export, And Audit

- Attachment menerima bukti pembayaran dengan validasi tipe, ukuran, ownership, dan hash konten.
- Preview dan download attachment memakai storage existing.
- Excel dan PDF list/detail memakai `ImportExportService` berbasis PhpSpreadsheet.
- Preview dan print detail diregistrasikan melalui `DocumentRegistryService`.
- Pembuatan, perubahan, verifikasi, settlement, pembatalan, export, dan print dicatat melalui `AuditTrailService`.
- Format Rupiah, tanggal Indonesia, header, summary, dan layout mengikuti standar export existing.

## Architecture Guardrail

- Implementasi additive terhadap procurement dan financial existing.
- Tidak ada route atau kontrak API existing yang dihapus atau diganti.
- Tidak ada perubahan approval Purchase Order atau Supplier Invoice.
- Tidak ada perubahan receiving, stock movement, return, atau Credit Note lifecycle.
- Tidak ada formula invoice dan Credit Note yang diganti.
- Tidak ada engine baru.
- Settlement financial hanya berjalan setelah verifikasi dan melalui service existing.
- Settled payment tidak memiliki action cancellation untuk menghindari reversal tidak resmi.

## Backward Compatibility

- Purchase Request dan Purchase Order manual maupun conversion tetap berjalan.
- Goods Receiving partial, full, over, dan under delivery tetap berjalan.
- Supplier Invoice mempertahankan lifecycle serta kontrak API existing.
- Supplier Return dan Credit Note tetap memakai service serta lifecycle existing.
- Stock movement hanya terjadi pada workflow receiving/return existing.
- Supplier Debt lama tetap dapat dipakai dan menjadi sumber posting settlement.
- Financial Recording tetap memakai rule, account mapping, dan audit existing.
- Export, print, Document Registry, audit, permission, dan app shell existing tetap kompatibel.

## Acceptance Criteria

- [x] Menu Pembayaran Supplier tersedia setelah Invoice Supplier.
- [x] DataTable dan filter operasional tersedia.
- [x] User dapat membuat Draf dari invoice yang eligible.
- [x] Nominal di atas outstanding ditolak.
- [x] Invoice paid, cancelled, atau belum siap dibayar ditolak.
- [x] Draf dapat diperbarui, diverifikasi, atau dibatalkan.
- [x] Settlement parsial memperbarui Supplier Debt, Financial Record, invoice, dan timeline.
- [x] Pembayaran kedua dapat melunasi invoice tanpa membuat debt duplikat.
- [x] Settled payment tidak dapat dibatalkan.
- [x] Attachment dapat dipreview dan diunduh.
- [x] Invoice Supplier, Supplier 360, dan Procurement Reconciliation menampilkan ringkasan konsisten.
- [x] Excel, PDF, preview, print, dan Document Registry tersedia.
- [x] Audit dan authorization tersedia.
- [x] Tidak ada perubahan workflow, business rule, inventory, approval, atau API existing.

## Regression Evidence

    SupplierPaymentTest: 9 passed (141 assertions)
    Focused cross-module regression: 63 passed (583 assertions)
    Combined BA-PI-002 verification: 72 passed (724 assertions)
    Full suite: 373 passed, 1 unrelated date-sensitive failure
    Full suite assertions: 2777

    Cross-module scope:
    Supplier Invoice, Supplier Debt, Purchase, Credit Note,
    Role/Permission, and Production Readiness.

    Migration execution: PASS
    Permission and role seeding: PASS
    PHP syntax and scoped Pint: PASS
    Blade cache and JavaScript syntax: PASS
    Vite production build: PASS
    Desktop 1440x1000 and mobile 390x844 browser QA: PASS
    Invoice, Supplier 360, and Purchase integration QA: PASS
    Browser console: no error or warning
    QA synthetic data cleanup: PASS
    git diff --check: PASS

Full-suite observation: `PatientReceivableTest` mengharapkan status `unpaid` untuk due date 2026-07-10, sedangkan pada tanggal eksekusi 2026-07-13 aplikasi mengembalikan `overdue`. Kegagalan ini sudah berada di luar scope BA-PI-002, tidak melibatkan file Pembayaran Supplier, dan tidak memengaruhi focused regression yang seluruhnya PASS.

## Deployment Note

1. Deploy source code, Blade, dan static JavaScript secara bersamaan.
2. Jalankan `php artisan migrate --force`.
3. Sinkronkan permission `supplier-payments.*` melalui deployment seeder yang berlaku.
4. Bersihkan cache aplikasi bila deployment memakai cache route, config, atau view.
5. Pastikan storage attachment dan Document Registry dapat ditulis.
6. Lakukan smoke test Draf, Verifikasi, settlement parsial, settlement lunas, export, preview, dan print dengan account mapping produksi.

Rollback migration akan menghapus seluruh tabel Pembayaran Supplier dan hanya boleh dilakukan sebelum data produksi dibuat atau setelah backup, rekonsiliasi financial, serta persetujuan operasional.

## Files Changed

### Added

- Migration, enum, model, attachment model, status history model, policy, form requests, service, controller, Blade, print template, JavaScript module, dan feature test khusus Pembayaran Supplier.

### Additive Integration

- Route master, policy registration, permission/role seed, menu aplikasi, detail Invoice Supplier, Supplier 360, dan Procurement Reconciliation Purchase Order.

### Unchanged Contracts

- Existing Purchase Request, Purchase Order, Goods Receiving, Supplier Invoice, Supplier Return, Credit Note, Supplier Debt, Financial Recording, approval, audit, export, dan Document Registry service/controller/API contracts.

## Final Status

| Gate | Status |
| --- | --- |
| Implementation | PASS |
| Supplier Payment Lifecycle | PASS |
| Partial and Full Settlement | PASS |
| Supplier Debt Reuse | PASS |
| Financial Recording Reuse | PASS |
| Attachment and Documents | PASS |
| Excel and PDF | PASS |
| Cross-Module Integration | PASS |
| Business Rule Isolation | PASS |
| Backward Compatibility | PASS |
| Regression | PASS (focused); unrelated full-suite date fixture documented |
| Production Readiness | READY, subject to deployment environment gate |
