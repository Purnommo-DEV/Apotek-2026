# BA-PO-002 - Enterprise Purchase Order Integration

## Document Control

| Item | Value |
| --- | --- |
| BA | BA-PO-002 |
| Version | 1.0 |
| Date | 2026-07-13 |
| Module | Procurement / Purchase Order |
| Status | IMPLEMENTED / PASS |
| Depends On | BA-PR-002 and PR-PATCH-001 |
| Foundation For | BA-PI-001 Supplier Invoice |

## Context

Purchase Request telah menjadi dokumen kebutuhan barang sebelum transaksi pembelian. Purchase Order existing tetap menjadi dokumen transaksi yang menentukan supplier dan nilai komersial, tetapi sebelumnya belum dapat menggunakan Purchase Request Approved sebagai sumber data awal.

## Business Objective

- Mempertahankan pembuatan Purchase Order manual tanpa perubahan perilaku.
- Mengaktifkan konversi satu Purchase Request Approved menjadi satu Purchase Order.
- Menjaga data kebutuhan dari Purchase Request tetap otoritatif.
- Membantu Purchasing menilai supplier dari histori transaksi existing.
- Menyediakan relasi, ringkasan procurement, timeline, dan audit yang mudah dipahami.
- Menyiapkan fondasi BA-PI-001 tanpa membuat workflow atau engine baru.

## Expected Behavior

### Purchase Order Manual

Purchase Order manual memakai request, controller, service, workflow, approval, receiving, settlement, export, dan response existing. Client lama yang tidak mengirim `source_mode` tetap diperlakukan sebagai `manual`.

### Purchase Order dari Purchase Request

1. User memilih sumber `Dari Purchase Request`.
2. Sistem hanya menampilkan Purchase Request berstatus Approved dan belum dikonversi.
3. Form menampilkan informasi PR dan mengisi struktur kebutuhan secara otomatis.
4. User melengkapi supplier dan data komersial Purchase Order.
5. `PurchaseService` existing membuat Purchase Order.
6. Dalam transaksi database yang sama, `PurchaseRequestService` menandai PR sebagai `Converted to Purchase Order` dan menyimpan relasi PO.
7. Audit dicatat pada kedua dokumen.
8. Percobaan konversi ulang ditolak tanpa membuat PO kedua.

## Source Authority

| Data | Sumber | Perilaku |
| --- | --- | --- |
| Cabang | Purchase Request | Diisi otomatis dan divalidasi ulang pada server |
| Gudang | Relasi Purchase Request | Ditampilkan readonly; tidak menduplikasi kolom pada PO existing |
| Produk | Purchase Request Item | Diisi otomatis dan divalidasi ulang pada server |
| Quantity | Purchase Request Item | Diisi otomatis dan tidak menerima manipulasi client |
| Catatan item | Purchase Request Item | Dipertahankan sebagai konteks kebutuhan |
| Prioritas | Purchase Request | Ditampilkan readonly melalui relasi PR |
| Referensi PR | Purchase Request | Disimpan melalui `converted_purchase_order_id` existing |
| Supplier | User pada Purchase Order | Data transaksi komersial |
| Harga, diskon, batch, expired | User pada Purchase Order | Data transaksi dan penerimaan existing |
| Pajak, ongkir, termin, pembayaran | User pada Purchase Order | Business rule PO existing |

Gudang dan prioritas tidak disalin ke kolom baru karena Purchase Order existing tidak memilikinya. Nilainya tetap tersedia secara konsisten melalui relasi Purchase Request, sehingga tidak diperlukan migration atau duplikasi data.

## Implementation

### Conversion and Relation

- `PurchaseController` menerima pilihan sumber secara additive.
- Structural payload dari client diganti dengan cabang, produk, quantity, dan catatan PR yang telah dikunci pada server.
- `PurchaseService::create()` tetap menjadi satu-satunya service pembuatan PO.
- `PurchaseRequestService::convertToPurchaseOrder()` memakai transaction lock, lifecycle existing, dan `AuditTrailService` existing.
- `PurchaseOrder::purchaseRequest()` menyediakan relasi balik tanpa kolom baru.
- Link PR ke PO dan PO ke PR memakai halaman detail existing dengan query parameter.

### Purchase Request Information

Panel readonly menampilkan nomor, status, pemohon, cabang, gudang, prioritas, estimasi dibutuhkan, jumlah produk, total quantity, catatan, dan link detail Purchase Request.

### Supplier Snapshot

`SupplierService` menyusun snapshot readonly dari model existing:

- Purchase Order untuk pembelian terakhir dan PO aktif.
- Supplier Debt untuk invoice outstanding dan nilai tagihan.
- Credit Note untuk dokumen aktif yang belum expired.
- Goods Receipt untuk lead time dan ketepatan pengiriman.
- Supplier Return untuk jumlah dan rasio retur.
- Master Supplier untuk status dan fallback lead time.

Badge operasional ditampilkan untuk tagihan outstanding, Credit Note aktif, dan PO yang masih berjalan.

### Supplier Comparison

Modal perbandingan menggabungkan endpoint perbandingan produk existing dengan snapshot supplier. Informasi yang ditampilkan adalah supplier, harga terakhir, harga rata-rata, lead time, ketepatan pengiriman, supplier return, rating, dan pembelian terakhir. Seluruh data bersifat readonly.

### Supplier Performance

Penilaian bersifat deterministik dan tidak mengubah data:

- Skor dasar memakai ketepatan pengiriman.
- Jika belum ada receipt, fallback memakai `priority_score` supplier dengan batas maksimum 75.
- Rasio nilai retur menjadi pengurang terbatas.
- Skor dipresentasikan sebagai Sangat Baik, Baik, Perlu Perhatian, atau Performa Rendah.

Penilaian ini hanya informasi pendukung. Sistem tidak memilih supplier dan tidak membuat rekomendasi transaksi otomatis.

### Purchase Order Detail

Detail menampilkan kartu Purchase Request, Supplier, Goods Receiving, Supplier Invoice, Supplier Return, Credit Note, Status Procurement, dan Audit. Timeline high-level terdiri dari:

    Purchase Order Dibuat
      -> Menunggu Approval
      -> Disetujui
      -> Goods Receiving
      -> Invoice Supplier
      -> Selesai

Referensi invoice yang sudah diisi tidak melompati Approval atau Goods Receiving pada step progress.

### Audit

Konversi mencatat:

- `purchase_request.converted` pada Purchase Request.
- `purchase.created_from_purchase_request` pada Purchase Order.

Audit create, update, perubahan status, print, dan export tetap memakai mekanisme existing.

## Architecture Guardrail

- Tidak dibuat Procurement Engine.
- Tidak dibuat Supplier Engine.
- Tidak dibuat Recommendation Engine.
- Tidak dibuat Workflow Engine.
- Tidak dibuat AI Engine.
- Tidak dibuat migration BA-PO-002.
- Tidak ada perubahan tabel atau business rule.
- Tidak ada route atau kontrak wajib API lama yang dihapus.
- Metadata response baru bersifat additive.

## Backward Compatibility

- Purchase Order manual tetap berjalan.
- Workflow Draft sampai Closed tetap memakai `PurchaseStatus` existing.
- Approval existing tetap berjalan.
- Goods Receiving dan stock movement tidak berubah.
- Supplier Return dan Credit Note tidak berubah.
- Procurement Reconciliation tidak berubah.
- Financial Recording tetap dibuat pada titik lifecycle existing.
- Document Registry, Excel, PDF, dan print tetap memakai service existing.
- Dashboard existing tidak diubah.

## Out Of Scope

- Supplier Invoice lifecycle baru.
- Pemilihan supplier otomatis.
- Perubahan scoring yang memengaruhi transaksi.
- Penambahan warehouse pada schema Purchase Order.
- Perubahan approval matrix atau Purchase Order status.
- Perubahan settlement, receiving, return, Credit Note, finance, atau reconciliation.

## Acceptance Criteria

- [x] PO dapat dibuat manual atau dari Purchase Request Approved.
- [x] PR yang telah dikonversi tidak dapat dipakai kembali.
- [x] Cabang, produk, quantity, catatan, prioritas, gudang, dan referensi PR tampil otomatis.
- [x] Manipulasi structural payload dari client tidak mengubah sumber PR.
- [x] Supplier dan data komersial tetap dilengkapi pada PO.
- [x] Panel Purchase Request readonly dan link detail tersedia.
- [x] Supplier Snapshot dan tiga badge operasional tersedia.
- [x] Modal perbandingan supplier readonly tersedia.
- [x] Badge performa supplier memakai histori existing tanpa AI.
- [x] Detail PO, delapan ringkasan procurement, timeline, dan audit tersedia.
- [x] Relasi PR dan PO dapat dibuka dua arah.
- [x] PO manual, approval, receiving, return, Credit Note, reconciliation, finance, export, print, dan audit tetap kompatibel.

## Regression Evidence

    PurchaseTest: 25 passed (253 assertions)
    PurchaseRequestTest: 8 passed (95 assertions)
    Cross-module regression: 67 passed (612 assertions)
    Total verified: 100 passed (960 assertions)

    Cross-module scope:
    Approval, Supplier Return, Credit Note, Financial Recording,
    Audit Trail, Import/Export, Receipt Print, Document Registry,
    Supplier, Supplier Account Statement, and Supplier Debt.

    PHP syntax: PASS
    Pint: PASS
    Blade cache: PASS
    JavaScript syntax: PASS
    Vite production build: PASS
    Browser desktop/mobile interaction: PASS
    Browser console error/warning: none
    QA synthetic data cleanup: PASS

Vite tetap menampilkan warning ukuran chunk existing yang bersifat non-blocking.

## Final Status

| Gate | Status |
| --- | --- |
| Implementation | PASS |
| Purchase Request Conversion | PASS |
| Supplier Information | PASS |
| Existing Workflow | UNCHANGED / PASS |
| Business Rule Isolation | PASS |
| Backward Compatibility | PASS |
| Regression | PASS |
| Foundation for BA-PI-001 | READY |
