# BA-PROC-001 - Enterprise Procurement Command Center

## Document Control

| Item | Value |
| --- | --- |
| BA | BA-PROC-001 |
| Version | 1.0 |
| Date | 2026-07-13 |
| Project Version | v1.8.0 |
| Module | Procurement / Executive Dashboard / Business Intelligence |
| Status | IMPLEMENTED / PASS |
| Nature | Additive, readonly, direct query |
| Depends On | BA-PR-002, BA-PO-002, BA-PR-001, BA-PI-001, BA-PI-002, Supplier Return, Credit Note |

## Context

Seluruh dokumen procurement sudah tersedia, tetapi pimpinan dan tim operasional sebelumnya harus membuka modul secara terpisah untuk memahami kondisi Purchase Request, Purchase Order, Goods Receiving, Supplier Invoice, Supplier Payment, Supplier Return, dan Credit Note.

BA-PROC-001 menambahkan satu command center yang mengonsolidasikan data existing secara readonly. Dashboard tidak menjadi sumber kebenaran baru dan tidak menulis ulang lifecycle, settlement, inventory, financial, approval, audit, atau business rule modul procurement.

## Business Objective

- Menyediakan executive summary procurement dalam satu layar.
- Menunjukkan aktivitas hari ini, nilai bulan berjalan, pipeline, status modul, outstanding, payment health, invoice aging, supplier performance, top product, tren, dan kondisi stok.
- Menyediakan filter cabang, tanggal, serta interval harian, mingguan, bulanan, dan tahunan.
- Memberikan smart information dan rekomendasi deterministik tanpa AI dan tanpa recommendation engine.
- Menyediakan Excel, PDF, preview, print, Document Registry, dan audit melalui mekanisme existing.
- Menjaga seluruh proses operasional procurement dan financial tetap identik.

## Scope

### Included

- Menu `Dashboard Procurement` pada urutan pertama kelompok Pembelian.
- Dua belas KPI executive procurement.
- Ringkasan tujuh aktivitas dokumen hari ini.
- Ringkasan nilai pembelian, pembayaran, outstanding, Supplier Return, dan Credit Note bulan ini.
- Pipeline tujuh tahap dari Purchase Request sampai Credit Note.
- Operational health untuk tujuh modul procurement.
- Outstanding invoice, outstanding Credit Note, due today, due seven days, dan overdue.
- Payment health dan invoice aging.
- Top supplier, lead time, on-time delivery, return rate, rating, dan nilai pembelian.
- Top product dibeli, diretur, dan mengalami stockout.
- Tren dokumen harian, mingguan, bulanan, dan tahunan.
- Low stock, out of stock, dan overstock dari data inventory existing.
- Quick Access berdasarkan permission user.
- Smart Information serta Rekomendasi Sistem yang bersifat informatif dan nonblocking.
- Export Excel/PDF, preview, print, Document Registry, serta audit akses report/export/print.

### Out Of Scope

- Perubahan workflow Purchase Request, Purchase Order, Goods Receiving, Supplier Invoice, Supplier Payment, Supplier Return, atau Credit Note.
- Perubahan business rule, approval, financial recording, inventory, audit trail, API, service contract, dan database existing.
- Migration, tabel summary, materialized view, scheduler, atau background aggregation.
- Cache baru untuk dashboard.
- Procurement Engine, Dashboard Engine, BI Engine, Analytics Engine, Query Engine, Recommendation Engine, atau Report Engine baru.
- Prediksi berbasis AI atau keputusan otomatis.

## Architecture Principle

Dashboard memakai read model berbasis query agregat terhadap model dan tabel existing. `ProcurementDashboardService` merupakan application service khusus komposisi data layar, bukan engine dan bukan sumber business rule.

Alur data:

    Browser GET readonly
      -> ProcurementDashboardController
      -> validasi tanggal, interval, permission, dan cabang
      -> ProcurementDashboardService
      -> model serta service existing
      -> JSON / Blade / PhpSpreadsheet writer existing

Semua endpoint memakai metode GET. Tidak ada endpoint create, update, approve, settle, post, receive, cancel, atau delete pada command center.

## Existing Component Reuse

| Concern | Existing Component |
| --- | --- |
| Delivery exception | `ReportService::deliveryExceptionSummary()` |
| Report governance | `ReportService` dengan key `procurement.operational` |
| Supplier performance | `SupplierService::procurementSnapshots()` |
| Excel dan PDF | `ImportExportService` berbasis PhpSpreadsheet |
| Document governance | `DocumentRegistryService` |
| Print history | `DocumentRegistryService::recordPrintActivity()` |
| Audit print | `AuditTrailService` |
| Authorization | Permission middleware dan akses cabang existing |
| Chart | Chart.js existing |
| Formatting | Helper Rupiah, angka, tanggal, dan UI component existing |

## Source Authority

| Area | Source Existing | Read Behavior |
| --- | --- | --- |
| Purchase Request | `purchase_requests` | Status, conversion, tanggal, cabang |
| Purchase Order | `purchase_orders`, `purchase_order_items` | Status, nilai, supplier, produk |
| Goods Receiving | `goods_receipts`, report delivery exception | Penerimaan, over, under |
| Supplier Invoice | `supplier_invoices` | Total, outstanding, due date, aging |
| Supplier Payment | `supplier_payments` | Nilai dan status settlement |
| Supplier Return | `return_orders`, `return_order_items` tipe purchase | Status, nilai, produk retur |
| Credit Note | `credit_notes`, `credit_note_ledgers` | Status, nilai awal, saldo outstanding |
| Supplier | `suppliers` dan snapshot `SupplierService` | Lead time, return rate, rating |
| Inventory | `medicines`, `medicine_stocks` | Minimum, maksimum, current stock |
| Stockout Event | `stock_movements` | Perubahan stok dari positif ke nol |

Soft-deleted dan cancelled data dikecualikan sesuai kontrak masing-masing model existing. Formula status dan nilai tidak dipindahkan menjadi business rule baru.

## Dashboard Coverage

### Executive Summary

KPI yang tersedia:

- Purchase Request.
- Purchase Order.
- Goods Receiving.
- Supplier Invoice.
- Supplier Payment.
- Supplier Return.
- Credit Note.
- Outstanding Invoice.
- Invoice jatuh tempo tujuh hari.
- Invoice overdue.
- Pembayaran bulan ini.
- Pembelian bulan ini.

### Operational Pipeline

Pipeline menampilkan total dan progress setiap tahap:

1. Purchase Request menuju conversion Purchase Order.
2. Purchase Order menuju status received.
3. Goods Receiving yang tercatat.
4. Supplier Invoice menuju paid.
5. Supplier Payment menuju settled.
6. Supplier Return menuju completed.
7. Credit Note menuju used.

### Module Health

- Purchase Request: Draf, Menunggu Approval, Approved, Belum Diproses, dan Sudah Menjadi PO.
- Purchase Order: Draf, Approved, Waiting Receive, dan Completed.
- Goods Receiving: Waiting, Completed, Over Delivery, dan Under Delivery.
- Supplier Invoice: Draf, Registered, Verified, Waiting Payment, Partial Payment, Paid, dan Overdue.
- Supplier Payment: Draf, Verified, Partial, dan Paid.
- Supplier Return: Waiting Approval, Shipping, Waiting Credit Note, dan Completed.
- Supplier Credit Note: Outstanding, Used, dan Expired.

### Business Intelligence

- Top supplier dibatasi lima supplier berdasarkan nilai pembelian periode aktif.
- Top product dibatasi delapan baris per kategori.
- Invoice aging dibagi menjadi belum jatuh tempo, 1-7 hari, 8-30 hari, dan lebih dari 30 hari.
- Trend memakai bucket maksimal 400 titik untuk menjaga batas render.
- Smart Information membandingkan kondisi bulan berjalan dan bulan sebelumnya.
- Recommendation menyoroti approved Purchase Request, overdue invoice, Supplier Return menunggu Credit Note, serta stok minimum/habis.
- Seluruh insight bersifat readonly, explainable, deterministic, suggestion-only, dan nonblocking.

## Branch And Filter Guard

- `super-admin`, `admin-pusat`, dan `owner` dapat memilih seluruh cabang aktif.
- User cabang hanya dapat membaca cabang yang terhubung pada user; cabang primary menjadi default.
- Percobaan membaca cabang di luar akses menghasilkan HTTP 403.
- `from` tidak boleh setelah `to`; `to` tidak boleh sebelum `from`.
- Interval hanya menerima `daily`, `weekly`, `monthly`, atau `yearly`.
- Filter yang sama diteruskan ke summary, Excel, PDF, preview, print, report governance, dan audit.

## Export, Document Registry, And Audit

- Excel dan PDF menggunakan dataset tabular yang sama melalui `ImportExportService` existing.
- PDF memakai orientation landscape dan writer existing.
- PDF diregistrasikan sebagai `reports.procurement-dashboard` dan disimpan melalui Document Registry.
- Nomor dokumen stabil berdasarkan periode dan cabang; `generated_at` dikeluarkan dari hash konten untuk mencegah version churn.
- Preview dan print memakai Blade A4 landscape yang sama.
- Print menambah print history dan audit event `procurement_dashboard.printed`.
- Export serta preview memakai report governance key `procurement.operational`.
- Akses tidak menimbulkan Financial Record, Stock Movement, atau perubahan timestamp dokumen procurement.

## User Experience

- Layout executive yang padat, modern, dan tidak berbentuk landing page.
- Card maksimal `rounded-lg`, soft shadow, spacing konsisten, dan warna lintas kategori.
- Segmented control untuk interval tren serta icon button untuk refresh.
- Tabel lebar memiliki horizontal scroll di dalam panel, bukan pada seluruh halaman.
- KPI count tidak menampilkan desimal yang tidak perlu; nilai uang memakai format Rupiah existing.
- Desktop dan mobile mempertahankan urutan informasi, tanpa elemen keluar viewport dan tanpa teks KPI terpotong.
- Quick Access hanya menampilkan modul yang dapat diakses user.
- Empty state tetap informatif saat tidak ada transaksi pada periode aktif.

## Performance

- Query memakai agregasi database, filter tanggal/cabang, pembatasan top result, dan tidak memuat seluruh record ke memory.
- Aging count dan nominal dihitung dalam satu query per bucket.
- Supplier snapshot memakai bulk service existing dan tidak membuat engine baru.
- Trend dibatasi maksimal 400 bucket.
- Profil direct service pada database development: sekitar 1.148 ms untuk summary lengkap, 12 KPI, dan 7 series.
- Refresh browser development: sekitar 3.559 ms termasuk request, JSON processing, dan render Chart.js.
- Production Vite build PASS. Lighthouse tidak tersedia sebagai dependency project, sehingga performance gate diverifikasi melalui direct service profile, browser response smoke, layout audit, dan console audit tanpa menambah library.

## Routes And Permission

| Route | Method | Permission | Behavior |
| --- | --- | --- | --- |
| `procurement-dashboard.index` | GET | `dashboard.view` | Workspace dashboard |
| `procurement-dashboard.summary` | GET | `dashboard.view` | JSON summary readonly |
| `procurement-dashboard.export` | GET | `reports.export` | Excel atau PDF |
| `procurement-dashboard.preview` | GET | `dashboard.view` | Preview print layout |
| `procurement-dashboard.print` | GET | `reports.export` | Browser print dan print history |

Tidak ada permission baru. Permission existing dipakai kembali.

## Architecture Guardrail

- Tidak ada database change atau migration.
- Tidak ada business rule change.
- Tidak ada workflow atau approval change.
- Tidak ada Financial Recording atau inventory mutation.
- Tidak ada existing API, route, controller, atau service contract yang dihapus atau diganti.
- Tidak ada cache, scheduler, summary table, atau engine baru.
- Semua informasi manajerial bersifat readonly dan tidak mengubah keputusan operasional.

## Backward Compatibility

- Purchase Request tetap memakai lifecycle dan approval existing.
- Purchase Order conversion, approval, dan receiving tetap identik.
- Goods Receiving over/under delivery tetap memakai service existing.
- Supplier Invoice, Supplier Payment, Supplier Debt, dan Financial Recording tetap menjadi sumber settlement.
- Supplier Return dan Credit Note tetap memakai lifecycle serta ledger existing.
- Inventory hanya berubah dari workflow receiving/return existing, bukan dashboard.
- Report, export, print, Document Registry, audit, role, permission, dan app shell existing tetap kompatibel.

## Files

New:

- `app/Services/Master/ProcurementDashboardService.php`
- `app/Http/Controllers/Master/ProcurementDashboardController.php`
- `resources/views/master/procurement-dashboard/index.blade.php`
- `resources/views/master/procurement-dashboard/print.blade.php`
- `public/js/modules/procurement-dashboard.js`
- `tests/Feature/ProcurementDashboardTest.php`
- `PROJECT_BASELINE/BA/BA-PROC-001_ENTERPRISE_PROCUREMENT_COMMAND_CENTER.md`

Updated:

- `routes/master.php`
- `resources/views/layouts/app.blade.php`
- Project baseline status, summary, changelog, release note, and indexes.

## Acceptance Criteria

- [x] Menu Dashboard Procurement tersedia.
- [x] Executive KPI, summary hari ini, dan summary bulan ini tersedia.
- [x] Pipeline dan status tujuh modul tersedia.
- [x] Outstanding, payment health, invoice aging, supplier performance, top product, trend, dan stock health tersedia.
- [x] Filter cabang, tanggal, serta interval trend berfungsi.
- [x] Smart Information dan Recommendation deterministik serta nonblocking.
- [x] Quick Access permission-aware.
- [x] Excel, PDF, preview, print, Document Registry, dan audit berfungsi.
- [x] Branch isolation dan authorization tervalidasi.
- [x] Desktop/mobile tanpa overflow dashboard dan tanpa console error.
- [x] Tidak ada workflow, business rule, financial, inventory, approval, API, database, atau migration change.
- [x] Tidak ada engine baru.

## Regression Evidence

    ProcurementDashboardTest: 4 passed (62 assertions)
    Cross-module focused regression: 95 passed (1053 assertions)
    Scope: Purchase Request, Purchase Order, Supplier Invoice,
    Supplier Payment, Supplier Return, Credit Note, Document Registry,
    Import/Export, Report Governance, and Audit Trail.

    PHP syntax: PASS
    JavaScript syntax: PASS
    Pint: PASS
    Blade compilation: PASS
    Vite production build: PASS
    Desktop browser QA: PASS
    Mobile 390x844 browser QA: PASS
    Filter and interval interaction: PASS
    Chart render and dimensions: PASS
    Browser console error/warning: none
    Migration added: none
    Engine added: none

## Final Status

| Item | Status |
| --- | --- |
| Implementation | PASS |
| Regression | PASS |
| Business Rule Verification | PASS / unchanged |
| Backward Compatibility | PASS |
| Architecture | STABLE |
| Production Readiness | READY after standard deployment environment gate |

