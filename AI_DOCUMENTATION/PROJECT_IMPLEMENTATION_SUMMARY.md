# Project Implementation Summary

## 1. Project Overview

| Item | Keterangan |
| --- | --- |
| Nama Project | Sistem Apotek + Klinik Multi Cabang |
| Jenis Aplikasi | Enterprise Pharmacy, Clinic, POS, Inventory, Finance, and Reporting System |
| Framework | Laravel |
| Tujuan Sistem | Mengelola operasional apotek dan klinik multi cabang dari master data, penjualan, pembelian, persediaan, pelayanan klinik, keuangan, approval, reporting, audit, hingga receipt printing. |
| Status Pengembangan | Implementasi enterprise internal sudah tersedia dan lulus regresi terakhir. |
| Last Update | 2026-07-09 |
| Sumber Audit | Source code aplikasi: migration, model, controller, service, request validation, policy, middleware, route, Blade, JavaScript module, seeder, config, test, dan dokumentasi internal. |

Dokumen ini adalah ringkasan implementasi aktual. Isi dokumen tidak menyatakan roadmap sebagai fitur selesai. Fitur yang belum penuh diberi status parsial atau dicatat sebagai future improvement.

## 2. Project Statistics

| Metrik | Jumlah / Status |
| --- | ---: |
| Total Module Teraudit | 41 |
| Completed Module | 40 |
| In Progress Module | 0 |
| Pending Module | 0 |
| Partial Module | 1 |
| Total Route | 375 |
| Total Migration | 59 |
| Total Model | 85 |
| Total Controller | 61 |
| Total Service | 54 |
| Total Policy | 38 |
| Total Feature Test File | 50 |
| Total Unit Test File | 2 |
| Total Seeder | 22 |
| Regression Test Terakhir | PASS, full backend suite 317 tests / 1938 assertions |
| Frontend Build Terakhir | PASS, dengan warning chunk size Vite |
| Production Ready | YES, dengan catatan deployment environment tetap harus dikonfigurasi sesuai server produksi. |

## 3. Implementation Status

| No | Module | Status | Completion | Keterangan |
| ---: | --- | --- | ---: | --- |
| 1 | Authentication & Session Security | Completed | 100% | Login, logout, password reset, force password change, inactive user guard, session timeout, security header. |
| 2 | User Management | Completed | 100% | CRUD user, status, role assignment, branch assignment, password action. |
| 3 | Role & Permission | Completed | 100% | RBAC, permission matrix, middleware permission, role policy. |
| 4 | Branch Management | Completed | 100% | Master cabang, status cabang, operating hour. |
| 5 | System Setting & Backup | Completed | 100% | Pengaturan sistem, format, policy default, backup dan restore. |
| 6 | Dashboard | Completed | 100% | Dashboard operasional dengan statistik dan widget. |
| 7 | Analytics | Completed | 100% | Ringkasan analitik, chart, data performa, dan insight operasional. |
| 8 | Audit Trail & Login History | Completed | 100% | Audit activity dan riwayat login. |
| 9 | Master Product / Medicine | Completed | 100% | Produk/obat, harga, pajak, margin mode, multi satuan, stok awal, barcode. |
| 10 | Product Supporting Master | Completed | 100% | Kategori, group, manufacturer, dosage form, satuan, konversi satuan. |
| 11 | Pricing Engine | Completed | 100% | Simulasi backend, rekomendasi harga, rounding, price history, customer type price. |
| 12 | Cost Reference Engine | Completed | 100% | Sumber harga modal dari purchase, opening stock, dan manual. |
| 13 | Tax & Policy Engine | Completed | 100% | Policy pajak pembelian/penjualan, inclusive/exclusive, snapshot pajak. |
| 14 | Supplier Management | Completed | 100% | Master supplier, PKP/non-PKP, limit hutang, relasi produk. |
| 15 | Purchase Management | Completed | 100% | PO, penerimaan, item bonus, payment, tax preview, supplier comparison. |
| 16 | Opening Stock | Completed | 100% | Input stok awal, batch, expired, cost reference. |
| 17 | Inventory & Stock Management | Completed | 100% | Stock, movement, adjustment, opname, FEFO support, stock minus policy. |
| 18 | Warehouse Management | Completed | 100% | Gudang, mapping cabang, tipe gudang, status. |
| 19 | Warehouse Transfer | Completed | 100% | Transfer antar gudang/cabang dengan status dan movement. |
| 20 | Sales / POS | Completed | 100% | POS, tax preview, payment, approval, void, receipt integration. |
| 21 | Return Order | Completed | 100% | Retur penjualan/pembelian, approval, stok, dan financial recording. |
| 22 | Promotion | Completed | 100% | Promo, jenis promo, periode aktif. |
| 23 | Customer Type | Completed | 100% | Segmentasi pelanggan dan harga khusus. |
| 24 | Cash Session | Completed | 100% | Kas awal/akhir, open/close shift kas, summary. |
| 25 | Financial Record | Completed | 100% | Pencatatan pemasukan, pengeluaran, piutang, hutang, void reference. |
| 26 | Supplier Debt | Completed | 100% | Hutang supplier, pembayaran, status, financial posting. |
| 27 | Patient Receivable | Completed | 100% | Piutang pasien, pembayaran, status, financial posting. |
| 28 | Patient Management | Completed | 100% | Master pasien, status, membership, kunjungan. |
| 29 | Patient Queue | Completed | 100% | Antrian pasien, status antrian, cabang, dokter. |
| 30 | Doctor Management | Completed | 100% | Master dokter, jadwal, status. |
| 31 | Pharmacist Management | Completed | 100% | Master apoteker, SIP history, dokumen. |
| 32 | Medical Examination | Completed | 100% | Pemeriksaan klinik, status pemeriksaan, tarif, relasi resep/medical record. |
| 33 | Prescription | Completed | 100% | Resep, item resep, integrasi pemeriksaan dan penjualan. |
| 34 | Medical Record | Completed | 100% | Rekam medis, attachment, audit rekam medis. |
| 35 | Shift Management | Completed | 100% | Shift dan shift session. |
| 36 | Attendance | Completed | 100% | Absensi, request attendance, status approval. |
| 37 | Membership & Loyalty | Completed | 100% | Level membership, membership pasien, histori, loyalty point. |
| 38 | Reporting & Import Export | Completed | 100% | Laporan operasional, Supplier Account Statement, universal export list/detail, import master data. |
| 39 | Receipt & Printing Engine | Completed | 100% | Preview, HTML, PDF, active-template Excel download, network print, printer status, reprint, print activity. |
| 40 | REST API v1 | Partial | 70% | Auth API dan endpoint read untuk dokter, obat, pasien, penjualan, stok; belum seluruh modul memiliki write API. |
| 41 | Production Readiness & Health Check | Completed | 95% | Health/readiness endpoint, backup, security middleware, index migration; final server setup tetap bergantung environment. |

### Latest Value-Added Enhancement

Supplier Account Statement telah tersedia sebagai inquiry/report read-only.

- Menggabungkan data existing Supplier Debt, Credit Note, Purchase, Supplier Return, dan Credit Note Ledger.
- Menampilkan header supplier, financial summary, purchase summary, supplier return summary, credit note summary, aging, timeline, quick actions, preview, print, PDF export, dan Excel-compatible CSV export.
- Menggunakan existing service layer: `PurchaseService`, `SupplierDebtService`, `CreditNoteService`, `ReturnOrderService`, `AnalyticsService`, `ReportService`, dan `AuditTrailService`.
- Tidak membuat migration, tidak mengubah business rule, tidak mengubah transaksi, dan tidak membuat engine baru.

### Latest Post Baseline Enhancement

Post Baseline Enhancement Phase 1 telah selesai.

- Credit Note Supplier table sudah diperbaiki pada sisi server-side DataTables untuk search/order relasi, summary footer, dan outstanding balance.
- Return form memiliki grouping Supplier Return dan Customer Return dengan field aktif/nonaktif sesuai tipe return.
- Document Template Management tersedia untuk upload template Excel resmi, versioning, active/default status, mapping metadata, history, Excel download, PDF metadata preview, dan print-preview Excel download dari active managed template.
- Universal Export diperluas untuk modul utama procurement, finance, reporting, document registry, BI, dan dashboard list/detail melalui `ImportExportService` dan `ReportService`.
- Tidak mengubah business rule, transaction lifecycle, financial posting, inventory, pricing, tax, atau membuat engine baru.

## 4. Detail Implementasi Per Modul

### 4.1 Authentication & Session Security

Tujuan modul: menyediakan akses aman untuk pengguna internal.

Fitur tersedia:

- Login, logout, forgot password, reset password.
- Force password change untuk user tertentu.
- Proteksi user nonaktif.
- Session timeout.
- Security headers.
- Login history.
- Middleware API token dan JSON response untuk API.

Business rule:

- User inactive tidak boleh mengakses aplikasi.
- User dengan flag force password change diarahkan ke halaman ganti password.
- Session dapat berakhir otomatis sesuai konfigurasi.

Arsitektur:

- Controller: `AuthenticatedSessionController`, `ForcePasswordChangeController`, `PasswordResetLinkController`, `NewPasswordController`.
- Service: `AuthenticationService`.
- Middleware: `EnsureUserIsActive`, `EnsurePasswordIsChanged`, `SessionTimeout`, `SecurityHeaders`, `AuthenticateApiToken`, `ForceJsonResponse`.
- Database: `users`, `login_histories`, `password_reset_tokens`, `api_tokens`.
- UI: Blade auth pages.

Status: Completed.

### 4.2 User Management

Tujuan modul: mengelola akun pengguna internal.

Fitur tersedia:

- CRUD user.
- Status user aktif/nonaktif.
- Assignment role dan branch.
- Reset/ganti password.
- Policy user.

Business rule:

- Akses user mengikuti role dan permission.
- Cabang user menentukan konteks operasional.

Arsitektur:

- Controller: `UserController`.
- Service: `UserService`.
- Request validation: folder `app/Http/Requests/User`.
- Model: `User`.
- Policy: `UserPolicy`.
- UI: `resources/views/master/users`.
- JS: `public/js/modules/user.js`.

Status: Completed.

### 4.3 Role & Permission

Tujuan modul: menyediakan RBAC untuk seluruh menu dan aksi.

Fitur tersedia:

- CRUD role.
- CRUD permission.
- Permission matrix.
- Middleware permission.
- Policy authorization.

Business rule:

- Akses menu dan aksi harus melewati role/permission.
- Super admin dapat mengelola matrix permission.

Arsitektur:

- Controller: `RoleController`, `PermissionController`.
- Service: `RoleService`, `PermissionService`.
- Middleware: `CheckPermission`.
- Models: `Role`, `Permission`.
- Policies: `RolePolicy`, `PermissionPolicy`.
- Routes: `routes/access.php`.
- UI: `resources/views/access`.

Status: Completed.

### 4.4 Branch Management

Tujuan modul: mengelola multi cabang.

Fitur tersedia:

- CRUD cabang.
- Status cabang.
- Jam operasional cabang.
- Relasi cabang ke user, stok, transaksi, gudang, pasien, dan transaksi klinik.

Business rule:

- Data operasional dapat difilter dan dikontekstualkan berdasarkan cabang.

Arsitektur:

- Controller: `BranchController`.
- Service: `BranchService`.
- Models: `Branch`, `BranchOperatingHour`.
- Policy: `BranchPolicy`.
- Database: `branches`, `branch_operating_hours`.
- UI: `resources/views/master/branches`.
- JS: `public/js/modules/branch.js`.

Status: Completed.

### 4.5 System Setting & Backup

Tujuan modul: mengelola konfigurasi global dan operasional sistem.

Fitur tersedia:

- System setting berdasarkan group definisi.
- Format currency/number.
- Default policy untuk pricing, tax, stock, dan document number.
- Database backup.
- Restore database dari file.
- Retention/prune backup.

Business rule:

- Konfigurasi global dibaca oleh service seperti `PolicyEngine`, `PricingEngine`, `TaxEngine`, `ReceiptService`, dan helper formatting.

Arsitektur:

- Controller: `SystemSettingController`.
- Services: `SystemSettingService`, `DatabaseBackupService`.
- Models: `SystemSetting`, `DatabaseBackup`.
- Policy: `SystemSettingPolicy`.
- Routes: `routes/system.php`.
- UI: `resources/views/system/settings`.
- Config: `config/formatting.php`, `config/pharmacy.php`, `config/production.php`, `config/security.php`.

Status: Completed.

### 4.6 Dashboard

Tujuan modul: memberi ringkasan operasional harian.

Fitur tersedia:

- Ringkasan statistik dashboard.
- Widget pendapatan, pasien, produk, dokter, supplier, dan operasional.
- Integrasi data dari modul transaksi.

Business rule:

- Nilai dashboard mengikuti data transaksi dan helper formatting global.

Arsitektur:

- Controller: `DashboardController`.
- View: dashboard layout aplikasi.
- Data source: service dan model transaksi.

Status: Completed.

### 4.7 Analytics

Tujuan modul: menyediakan analisis performa bisnis.

Fitur tersedia:

- Analytics page.
- Statistik dan chart.
- Filter analitik.
- Data ringkasan operasional.

Business rule:

- Analytics membaca data transaksi aktual dan tidak mengubah transaksi.

Arsitektur:

- Controller: `AnalyticsController`.
- Service: `AnalyticsService`.
- UI: `resources/views/master/analytics`.
- JS: `public/js/modules/analytics.js`.
- Test: `AnalyticsTest`.

Status: Completed.

### 4.8 Audit Trail & Login History

Tujuan modul: menyediakan jejak aktivitas sistem.

Fitur tersedia:

- Audit log aktivitas.
- Login history.
- Filter audit trail.
- Seeder audit trail.

Business rule:

- Aktivitas penting dicatat untuk kebutuhan kontrol dan investigasi.

Arsitektur:

- Controller: `AuditTrailController`.
- Service: `AuditTrailService`.
- Models: `AuditLog`, `LoginHistory`.
- Policy: `AuditLogPolicy`.
- UI: `resources/views/master/audit-trails`.
- JS: `public/js/modules/audit-trail.js`.

Status: Completed.

### 4.9 Master Product / Medicine

Tujuan modul: mengelola produk, obat, harga, stok dasar, dan informasi farmasi.

Fitur tersedia:

- CRUD produk/obat.
- Barcode dan kode produk.
- Product type.
- Harga beli, harga jual, margin, pajak.
- `margin_mode`: `auto` dan `override`.
- Minimum stock, reorder point, expired control.
- Multi satuan dan konversi.
- Product supplier.
- Product price dan price history.
- Simulasi pricing backend.

Business rule:

- Nilai pricing final berasal dari backend `PricingEngine`.
- JavaScript boleh melakukan preview UI, tetapi tidak menjadi sumber perhitungan final.
- Field harga dan angka menggunakan format ribuan di UI dan dikirim sebagai angka murni.
- Edit product harus menampilkan data database, bukan default `0`.

Arsitektur:

- Controller: `MedicineController`.
- Service: `MedicineService`.
- Foundation service: `PricingEngine`, `CostReferenceEngine`, `ProductUnitConversionService`, `TaxEngine`.
- Models: `Medicine`, `MedicineStock`, `ProductPrice`, `ProductPriceHistory`, `ProductSupplier`, `MedicineUnitConversion`.
- Requests: folder `app/Http/Requests/Medicine`.
- Policy: `MedicinePolicy`, `MedicineStockPolicy`.
- UI: `resources/views/master/medicines`.
- JS: `public/js/modules/medicine.js`.
- Database: `medicines`, `medicine_stocks`, `product_prices`, `product_price_histories`, `product_suppliers`, `medicine_unit_conversions`.

Status: Completed.

### 4.10 Product Supporting Master

Tujuan modul: menyediakan master pendukung produk.

Fitur tersedia:

- Category.
- Group.
- Manufacturer.
- Dosage form.
- Medicine unit.
- Unit conversion.

Business rule:

- Data pendukung digunakan oleh master produk, pembelian, stok, dan penjualan.

Arsitektur:

- Controller: `MedicineSupportController`.
- Service: `MedicineSupportService`.
- Models: `MedicineCategory`, `MedicineGroup`, `MedicineManufacturer`, `DosageForm`, `MedicineUnit`, `MedicineUnitConversion`.
- UI: support pages pada master produk.

Status: Completed.

### 4.11 Pricing Engine

Tujuan modul: menjadi single source of truth untuk kalkulasi harga.

Fitur tersedia:

- Rekomendasi harga jual berdasarkan harga modal/cost reference.
- Rounding harga berdasarkan setting.
- Selling price untuk customer type.
- Simulasi pricing melalui endpoint `POST /products/pricing-simulation`.
- Sync harga jual dari cost reference.
- Record purchase price ke price history.
- Supplier comparison.

Business rule:

- Backend `PricingEngine` adalah sumber final kalkulasi.
- JavaScript hanya mengirim input dan merender hasil.
- Margin memiliki state `AUTO` dan `OVERRIDE` melalui field `margin_mode`.
- Harga modal dapat berasal dari purchase history, opening stock, atau manual.

Arsitektur:

- Service: `PricingEngine`.
- Dependency: `PolicyEngine`, `CostReferenceEngine`.
- Controller endpoint: `MedicineController@simulatePricing`.
- Request: `SimulateMedicinePricingRequest`.
- Route: `POST /products/pricing-simulation`.
- Models: `Medicine`, `ProductPrice`, `ProductPriceHistory`, `CustomerType`.
- UI: master product pricing panel.
- JS: `public/js/modules/medicine.js`.
- Documentation: `EDD-001_MASTER_PRODUCT_PRICING_ENGINE.md`.

Status: Completed.

### 4.12 Cost Reference Engine

Tujuan modul: menentukan sumber harga modal yang digunakan pricing.

Fitur tersedia:

- Cost reference dari purchase history.
- Cost reference dari opening stock.
- Cost reference manual.
- Timeline cost reference.
- Quick action berdasarkan sumber data:
  - Purchase History: lihat faktur.
  - Opening Stock: buka opening stock.
  - Manual: lihat riwayat manual.

Business rule:

- Sistem memilih sumber harga modal yang tersedia dan dapat diaudit.
- Pricing menggunakan cost reference yang konsisten.

Arsitektur:

- Service: `CostReferenceEngine`.
- Enum: `CostReferenceSource`.
- Models: `Medicine`, `ProductPriceHistory`, `OpeningStock`.
- Database: field cost reference pada `medicines`.

Status: Completed.

### 4.13 Tax & Policy Engine

Tujuan modul: mengelola aturan pajak dan policy bisnis.

Fitur tersedia:

- Policy engine untuk stock minus, prescription, pricing, purchase tax, sales tax.
- Tax engine untuk purchase line dan sale line.
- Tax inclusive/exclusive.
- Default tax rate, purchase tax percent, sales tax percent.
- Tax override policy.
- Tax snapshot dan prorate snapshot.
- Tax class.

Business rule:

- Pajak dihitung oleh `TaxEngine`, bukan manual di UI.
- Setting pajak dibaca dari `PolicyEngine`.
- Snapshot pajak disimpan agar transaksi historis tidak berubah ketika setting berubah.

Arsitektur:

- Services: `TaxEngine`, `PolicyEngine`.
- Enum: `TaxClass`.
- Models: `Medicine`, `Supplier`, `Sale`, `PurchaseOrder`, `FinancialRecord`.
- Migration: refactor tax policy engine columns dan expand tax snapshot precision.
- UI: panel pajak pada pembelian dan penjualan.
- Tests: tax-related assertions pada purchase/sale/business adjustment tests.

Status: Completed.

### 4.14 Supplier Management

Tujuan modul: mengelola supplier dan relasi bisnis pembelian.

Fitur tersedia:

- CRUD supplier.
- Status supplier.
- Informasi PKP/non-PKP.
- Limit hutang.
- Supplier product relation.
- Supplier debt relation.

Business rule:

- Supplier PKP/non-PKP memengaruhi policy pajak pembelian.
- Limit hutang digunakan pada kontrol hutang supplier.

Arsitektur:

- Controller: `SupplierController`.
- Service: `SupplierService`.
- Model: `Supplier`.
- Policy: `SupplierPolicy`.
- Database: `suppliers`, `product_suppliers`, `supplier_debts`.
- UI: `resources/views/master/suppliers`.
- JS: `public/js/modules/supplier.js`.

Status: Completed.

### 4.15 Purchase Management

Tujuan modul: mengelola pembelian dan penerimaan barang.

Fitur tersedia:

- Purchase order.
- Purchase item.
- Receive purchase.
- Item bonus supplier.
- Payment fields.
- Tax preview.
- Supplier comparison.
- Price history.
- Integrasi stock movement.
- Integrasi financial recording.

Business rule:

- Penerimaan pembelian menambah stok melalui inventory engine.
- Harga pembelian direkam ke price history.
- Pajak pembelian dihitung oleh `TaxEngine`.
- Financial record dibuat saat transaksi relevan diterima/dibayar.

Arsitektur:

- Controller: `PurchaseController`.
- Service: `PurchaseService`.
- Foundation services: `InventoryEngine`, `PricingEngine`, `TaxEngine`, `FinancialRecordingService`.
- Models: `PurchaseOrder`, `PurchaseOrderItem`, `Supplier`, `MedicineStock`, `StockMovement`.
- Requests: folder `app/Http/Requests/Purchase`.
- Policy: `PurchaseOrderPolicy`.
- UI: `resources/views/master/purchases`.
- JS: `public/js/modules/purchase.js`.
- Tests: `PurchaseTest`.

Status: Completed.

### 4.16 Opening Stock

Tujuan modul: memasukkan stok awal dan referensi modal awal.

Fitur tersedia:

- CRUD opening stock.
- Batch number.
- Expired date.
- Quantity awal.
- Harga modal awal.
- Integrasi cost reference.
- Integrasi stock movement.

Business rule:

- Opening stock dapat menjadi sumber cost reference.
- Data stok awal harus masuk ke stok dan movement secara konsisten.

Arsitektur:

- Controller: `OpeningStockController`.
- Service: `OpeningStockService`.
- Model: `OpeningStock`.
- Enum: `OpeningStockSource`.
- UI: `resources/views/master/opening-stocks`.
- JS: `public/js/modules/opening-stock.js`.
- Test: `OpeningStockTest`, `CostReferenceEngineTest`.

Status: Completed.

### 4.17 Inventory & Stock Management

Tujuan modul: mengelola persediaan, mutasi, koreksi, dan opname.

Fitur tersedia:

- Stock per branch/warehouse/product.
- Stock movement.
- Adjustment.
- Stock opname.
- Stock reservation.
- FEFO support melalui batch dan expired date.
- Stock minus policy.
- Stock summary.

Business rule:

- Perubahan stok harus menghasilkan stock movement.
- Pengurangan stok mengikuti policy stock minus.
- Produk dengan expired menggunakan batch/expired control.

Arsitektur:

- Controller: `StockController`.
- Services: `StockService`, `InventoryEngine`.
- Models: `MedicineStock`, `StockMovement`, `StockOpname`, `StockOpnameItem`, `StockReservation`.
- Enum: `StockMovementType`, `StockOpnameStatus`.
- Requests: folder `app/Http/Requests/Stock`.
- Policy: `MedicineStockPolicy`.
- UI: `resources/views/master/stocks`.
- JS: `public/js/modules/stock.js`.
- Tests: `StockTest`.

Status: Completed.

### 4.18 Warehouse Management

Tujuan modul: mengelola gudang dan mapping gudang ke cabang.

Fitur tersedia:

- CRUD warehouse.
- Warehouse type.
- Warehouse status.
- Warehouse mapping.
- Relasi warehouse ke stok.

Business rule:

- Cabang dapat memiliki mapping gudang untuk operasional stok.

Arsitektur:

- Controller: `WarehouseController`.
- Service: `WarehouseService`.
- Models: `Warehouse`, `WarehouseMapping`.
- Enums: `WarehouseType`, `WarehouseStatus`.
- Policies: `WarehousePolicy`, `WarehouseMappingPolicy`.
- UI: `resources/views/master/warehouses`.
- JS: `public/js/modules/warehouse.js`.
- Test: `WarehouseTest`.

Status: Completed.

### 4.19 Warehouse Transfer

Tujuan modul: mengelola transfer stok antar gudang/cabang.

Fitur tersedia:

- Create transfer.
- Item transfer.
- Status transfer.
- Movement saat transfer diproses.
- Policy transfer.

Business rule:

- Transfer harus mengurangi stok sumber dan menambah stok tujuan sesuai status.

Arsitektur:

- Controller: `WarehouseTransferController`.
- Service: `WarehouseTransferService`.
- Models: `WarehouseTransfer`, `WarehouseTransferItem`.
- Enum: `WarehouseTransferStatus`.
- Policy: `WarehouseTransferPolicy`.
- UI: `resources/views/master/warehouse-transfers`.
- JS: `public/js/modules/warehouse-transfer.js`.
- Test: `WarehouseTransferTest`.

Status: Completed.

### 4.20 Sales / POS

Tujuan modul: menjalankan penjualan apotek/POS.

Fitur tersedia:

- POS sales.
- Sale item.
- Payment.
- Multiple payment record.
- Tax preview.
- Approval flow.
- Void sale.
- Receipt print integration.
- Promotion/customer type integration.
- Stock deduction.

Business rule:

- Penjualan mengurangi stok melalui inventory engine.
- Pajak penjualan dihitung oleh `TaxEngine`.
- Payment status dan sale status disimpan.
- Void sale membuat financial reversal melalui `FinancialRecordingService`.
- Receipt dibuat dari `ReceiptService`.

Arsitektur:

- Controller: `SaleController`.
- Service: `SaleService`.
- Foundation services: `InventoryEngine`, `TaxEngine`, `FinancialRecordingService`, `ApprovalEngine`.
- Models: `Sale`, `SaleItem`, `SalePayment`.
- Enums: `SaleStatus`, `SalePaymentMethod`.
- Requests: folder `app/Http/Requests/Sale`.
- Policy: `SalePolicy`.
- UI: `resources/views/master/sales`.
- JS: `public/js/modules/sale.js`.
- Tests: `SaleTest`, `ReceiptPrintTest`.

Status: Completed.

### 4.21 Return Order

Tujuan modul: mengelola retur transaksi.

Fitur tersedia:

- Return order.
- Return item.
- Return type.
- Approval return.
- Stock movement.
- Financial recording untuk return approved.

Business rule:

- Retur memengaruhi stok dan catatan finansial sesuai tipe retur.
- Return approved menjadi dasar posting finansial.

Arsitektur:

- Controller: `ReturnOrderController`.
- Service: `ReturnOrderService`.
- Models: `ReturnOrder`, `ReturnOrderItem`.
- Enums: `ReturnOrderType`, `ReturnOrderStatus`.
- Policy: `ReturnOrderPolicy`.
- UI: `resources/views/master/returns`.
- JS: `public/js/modules/return.js`.
- Test: `ReturnOrderTest`.

Status: Completed.

### 4.22 Promotion

Tujuan modul: mengelola promosi penjualan.

Fitur tersedia:

- CRUD promotion.
- Promotion type.
- Periode promo.
- Status promo.
- Integrasi sale.

Business rule:

- Promo hanya berlaku sesuai periode dan status.

Arsitektur:

- Controller: `PromotionController`.
- Service: `PromotionService`.
- Model: `Promotion`.
- Enum: `PromotionType`.
- Policy: `PromotionPolicy`.
- UI: `resources/views/master/promotions`.
- JS: `public/js/modules/promotion.js`.
- Test: `PromotionTest`.

Status: Completed.

### 4.23 Customer Type

Tujuan modul: mengelola segmentasi pelanggan dan harga khusus.

Fitur tersedia:

- CRUD customer type.
- Relasi dengan pricing.
- Harga jual berdasarkan customer type.

Business rule:

- `PricingEngine` dapat memilih selling price berdasarkan customer type.

Arsitektur:

- Controller: `CustomerTypeController`.
- Service: customer type logic dalam controller/request layer.
- Model: `CustomerType`.
- Request: folder `app/Http/Requests/CustomerType`.
- UI: `resources/views/master/customer-types`.
- JS: `public/js/modules/customer-type.js`.
- Test: `CustomerTypeTest`.

Status: Completed.

### 4.24 Cash Session

Tujuan modul: mengelola kas operasional per sesi.

Fitur tersedia:

- Open cash session.
- Close cash session.
- Kas awal.
- Kas akhir.
- Summary transaksi.
- Status cash session.

Business rule:

- Transaksi kas dikaitkan dengan sesi aktif.
- Sesi kas memiliki status open/closed.

Arsitektur:

- Controller: `CashController`.
- Service: `CashService`.
- Model: `CashSession`.
- Enum: `CashSessionStatus`.
- Policy: `CashSessionPolicy`.
- UI: `resources/views/master/cash`.
- JS: `public/js/modules/cash.js`.
- Test: `CashTest`.

Status: Completed.

### 4.25 Financial Record

Tujuan modul: menyediakan pencatatan finansial operasional.

Fitur tersedia:

- Query financial record.
- Record purchase received.
- Record sale paid.
- Record sale void.
- Record return approved.
- Record supplier debt created.
- Record supplier debt payment.
- Record patient receivable created.
- Record patient receivable payment.
- Record operational expense.
- Void reference.

Business rule:

- Setiap event finansial penting diposting melalui `FinancialRecordingService`.
- Status dan arah transaksi finansial disimpan sebagai enum.
- Snapshot tax base dan nilai pajak ikut tercatat.

Arsitektur:

- Controller: `FinancialRecordController`.
- Service: `FinancialRecordingService`.
- Model: `FinancialRecord`.
- Enums: `FinancialRecordType`, `FinancialRecordDirection`, `FinancialRecordStatus`, `FinancialPaymentStatus`, `FinancialAccountType`, `OperationalExpenseCategory`.
- UI: `resources/views/master/financial-records`.
- JS: `public/js/modules/financial-record.js`.
- Tests: `FinancialRecordingTest`.

Status: Completed.

### 4.26 Supplier Debt

Tujuan modul: mengelola hutang ke supplier.

Fitur tersedia:

- Supplier debt.
- Supplier debt payment.
- Status debt.
- Integrasi financial record.

Business rule:

- Hutang supplier tercipta dari transaksi pembelian atau input relevan.
- Pembayaran hutang mengurangi saldo dan membuat financial posting.

Arsitektur:

- Controller: `SupplierDebtController`.
- Service: `SupplierDebtService`.
- Models: `SupplierDebt`, `SupplierDebtPayment`.
- Enum: `SupplierDebtStatus`.
- Policy: `SupplierDebtPolicy`.
- UI: `resources/views/master/supplier-debts`.
- JS: `public/js/modules/supplier-debt.js`.
- Test: `SupplierDebtTest`.

Status: Completed.

### 4.27 Patient Receivable

Tujuan modul: mengelola piutang pasien.

Fitur tersedia:

- Patient receivable.
- Patient receivable payment.
- Status receivable.
- Integrasi financial record.

Business rule:

- Piutang pasien dapat dibuat dari transaksi layanan/pembayaran tertunda.
- Pembayaran piutang mengurangi saldo dan membuat financial posting.

Arsitektur:

- Controller: `PatientReceivableController`.
- Service: `PatientReceivableService`.
- Models: `PatientReceivable`, `PatientReceivablePayment`.
- Enum: `PatientReceivableStatus`.
- Policy: `PatientReceivablePolicy`.
- UI: `resources/views/master/patient-receivables`.
- JS: `public/js/modules/patient-receivable.js`.
- Test: `PatientReceivableTest`.

Status: Completed.

### 4.28 Patient Management

Tujuan modul: mengelola data pasien.

Fitur tersedia:

- CRUD patient.
- Status pasien.
- Gender.
- Patient visit.
- Relasi membership.
- Relasi queue, examination, prescription, medical record.

Business rule:

- Data pasien menjadi master untuk seluruh alur klinik.

Arsitektur:

- Controller: `PatientController`.
- Service: `PatientService`.
- Models: `Patient`, `PatientVisit`, `PatientMembership`.
- Enums: `PatientStatus`, `PatientGender`, `PatientVisitStatus`.
- Policy: `PatientPolicy`.
- UI: `resources/views/master/patients`.
- JS: `public/js/modules/patient.js`.
- Test: `PatientTest`.

Status: Completed.

### 4.29 Patient Queue

Tujuan modul: mengelola antrian pelayanan klinik.

Fitur tersedia:

- Queue pasien.
- Status queue.
- Cabang, pasien, dokter.
- Integrasi pemeriksaan.

Business rule:

- Queue merepresentasikan alur tunggu pasien sampai pelayanan selesai.

Arsitektur:

- Controller: `PatientQueueController`.
- Service: `PatientQueueService`.
- Model: `PatientQueue`.
- Enum: `PatientQueueStatus`.
- Policy: `PatientQueuePolicy`.
- UI: `resources/views/master/queues`.
- JS: `public/js/modules/queue.js`.
- Test: `PatientQueueTest`.

Status: Completed.

### 4.30 Doctor Management

Tujuan modul: mengelola data dokter.

Fitur tersedia:

- CRUD doctor.
- Status doctor.
- Jadwal dokter.
- Relasi pemeriksaan dan antrian.

Business rule:

- Dokter aktif dapat digunakan dalam jadwal, antrian, dan pemeriksaan.

Arsitektur:

- Controller: `DoctorController`.
- Service: `DoctorService`.
- Models: `Doctor`, `DoctorSchedule`.
- Enum: `DoctorStatus`.
- Policy: `DoctorPolicy`.
- UI: `resources/views/master/doctors`.
- JS: `public/js/modules/doctor.js`.
- Test: `DoctorTest`.

Status: Completed.

### 4.31 Pharmacist Management

Tujuan modul: mengelola data apoteker.

Fitur tersedia:

- CRUD pharmacist.
- Status pharmacist.
- SIP history.
- Dokumen apoteker.

Business rule:

- Data SIP dan dokumen dapat diaudit dari riwayat apoteker.

Arsitektur:

- Controller: `PharmacistController`.
- Service: `PharmacistService`.
- Models: `Pharmacist`, `PharmacistSipHistory`, `PharmacistDocument`.
- Enum: `PharmacistStatus`.
- Policy: `PharmacistPolicy`.
- UI: `resources/views/master/pharmacists`.
- JS: `public/js/modules/pharmacist.js`.
- Test: `PharmacistTest`.

Status: Completed.

### 4.32 Medical Examination

Tujuan modul: mengelola pemeriksaan klinik.

Fitur tersedia:

- CRUD examination.
- Status examination.
- Tarif pemeriksaan/tindakan.
- Relasi pasien, dokter, queue, prescription, medical record.

Business rule:

- Pemeriksaan menjadi pusat transaksi klinik sebelum resep/rekam medis.

Arsitektur:

- Controller: `MedicalExaminationController`.
- Service: `MedicalExaminationService`.
- Model: `MedicalExamination`.
- Enum: `MedicalExaminationStatus`.
- Policy: `MedicalExaminationPolicy`.
- UI: `resources/views/master/examinations`.
- JS: `public/js/modules/examination.js`.
- Test: `MedicalExaminationTest`.

Status: Completed.

### 4.33 Prescription

Tujuan modul: mengelola resep pasien.

Fitur tersedia:

- Prescription.
- Prescription item.
- Status prescription.
- Integrasi pemeriksaan.
- Integrasi produk/obat.
- Integrasi sale.

Business rule:

- Resep dapat terkait dengan pemeriksaan klinik.
- Item resep mengambil referensi obat dari master product.

Arsitektur:

- Controller: `PrescriptionController`.
- Service: `PrescriptionService`.
- Models: `Prescription`, `PrescriptionItem`.
- Enum: `PrescriptionStatus`.
- Policy: `PrescriptionPolicy`.
- UI: `resources/views/master/prescriptions`.
- JS: `public/js/modules/prescription.js`.
- Tests: `PrescriptionTest`, `PrescriptionIntegrationTest`.

Status: Completed.

### 4.34 Medical Record

Tujuan modul: menyimpan rekam medis dan auditnya.

Fitur tersedia:

- Medical record.
- Attachment medical record.
- Medical record audit.
- Kategori attachment.

Business rule:

- Akses dan perubahan rekam medis harus dapat diaudit.
- Attachment dikategorikan untuk kebutuhan klinik.

Arsitektur:

- Controller: `MedicalRecordController`.
- Services: `MedicalRecordService`, `MedicalRecordAuditService`.
- Models: `MedicalRecordAttachment`, `MedicalRecordAudit`.
- Enum: `MedicalRecordAttachmentCategory`.
- Policies: `MedicalRecordAttachmentPolicy`.
- UI: `resources/views/master/medical-records`.
- JS: `public/js/modules/medical-record.js`.
- Test: `MedicalRecordTest`.

Status: Completed.

### 4.35 Shift Management

Tujuan modul: mengelola shift operasional.

Fitur tersedia:

- CRUD shift.
- Shift status.
- Shift session.

Business rule:

- Shift menjadi konteks absensi dan operasional harian.

Arsitektur:

- Controller: `ShiftController`.
- Service: `ShiftService`.
- Models: `Shift`, `ShiftSession`.
- Enums: `ShiftStatus`, `ShiftSessionStatus`.
- Policy: `ShiftPolicy`.
- UI: `resources/views/master/shifts`.
- JS: `public/js/modules/shift.js`.
- Test: `ShiftTest`.

Status: Completed.

### 4.36 Attendance

Tujuan modul: mengelola absensi dan permintaan attendance.

Fitur tersedia:

- Attendance record.
- Attendance request.
- Request type.
- Status attendance.
- Approval/policy attendance.

Business rule:

- Attendance request memiliki status yang dapat diproses.
- Hak akses attendance dikontrol policy.

Arsitektur:

- Controller: `AttendanceController`.
- Service: `AttendanceService`.
- Models: `AttendanceRecord`, `AttendanceRequest`.
- Enums: `AttendanceRecordStatus`, `AttendanceRequestStatus`, `AttendanceRequestType`.
- Policies: `AttendanceRecordPolicy`, `AttendanceRequestPolicy`.
- UI: `resources/views/master/attendance`.
- JS: `public/js/modules/attendance.js`.
- Test: `AttendanceTest`.

Status: Completed.

### 4.37 Membership & Loyalty

Tujuan modul: mengelola membership pasien dan loyalty point.

Fitur tersedia:

- Membership level.
- Patient membership.
- Membership history.
- Loyalty point transaction.
- Status membership.

Business rule:

- Membership pasien dapat memiliki histori.
- Loyalty point dicatat sebagai transaksi point, bukan hanya saldo akhir.

Arsitektur:

- Controllers: `MembershipController`, `LoyaltyPointController`.
- Services: `MembershipService`, `LoyaltyPointService`.
- Models: `MembershipLevel`, `PatientMembership`, `MembershipHistory`, `LoyaltyPointTransaction`.
- Enums: `MembershipStatus`, `LoyaltyPointTransactionType`.
- Policies: `MembershipLevelPolicy`, `PatientMembershipPolicy`, `LoyaltyPointTransactionPolicy`.
- UI: `resources/views/master/memberships`, `resources/views/master/loyalty-points`.
- JS: `public/js/modules/membership.js`, `public/js/modules/loyalty-point.js`.
- Tests: `MembershipTest`, `LoyaltyPointTest`.

Status: Completed.

### 4.38 Reporting & Import Export

Tujuan modul: menyediakan laporan dan utilitas data.

Fitur tersedia:

- Reporting page.
- Export laporan.
- Import/export master data.
- Import targets untuk data utama seperti pasien, supplier, dan medicine.
- Universal export list/detail untuk target procurement, receiving, supplier return, credit note, supplier debt, supplier account statement, report registry, document registry, BI, dan dashboard.

Business rule:

- Reporting membaca data transaksi aktual.
- Import divalidasi sebelum data masuk ke database.

Arsitektur:

- Controllers: `ReportController`, `ImportExportController`.
- Services: `ReportService`, `ImportExportService`.
- Requests: folder `app/Http/Requests/ImportExport`.
- UI: `resources/views/master/reports`, `resources/views/master/import-export`.
- JS: `public/js/modules/report.js`, `public/js/modules/import-export.js`.
- Tests: `ReportTest`, `ImportExportTest`.

Status: Completed.

### 4.39 Receipt & Printing Engine

Tujuan modul: menyediakan satu engine receipt untuk preview, print, PDF, network print, dan reprint.

Fitur tersedia:

- Receipt templates.
- Printer driver config.
- Client config.
- Receipt document builder.
- Preview.
- HTML receipt.
- PDF receipt.
- Excel download dari active managed document template untuk dokumen print yang didukung.
- Network print.
- Printer status.
- Reprint.
- Print activity/history.
- Multi copy support melalui option print.

Business rule:

- Seluruh proses print menggunakan `ReceiptService`.
- Receipt mengambil data transaksi dari sumber transaksi.
- Print activity dicatat untuk audit.
- Status printer dan hasil print dikembalikan ke UI.

Arsitektur:

- Controller: `PrintController`.
- Service: `ReceiptService`.
- Views: `resources/views/prints/preview.blade.php`, `resources/views/prints/receipt.blade.php`.
- JS: `public/js/modules/print-engine.js`.
- Routes: preview, html, pdf, network, reprint, activity, status, config.
- Test: `ReceiptPrintTest`.

Status: Completed.

### 4.40 REST API v1

Tujuan modul: menyediakan akses data via API.

Fitur tersedia:

- API auth.
- API logout.
- API documentation endpoint.
- Endpoint doctors.
- Endpoint medicines.
- Endpoint patients.
- Endpoint sales.
- Endpoint stocks.
- API health.

Business rule:

- API menggunakan token dan middleware JSON.
- Endpoint yang tersedia saat ini lebih fokus pada auth dan read/list/detail resource utama.

Arsitektur:

- Controllers: `Api\V1\AuthController`, `ApiDocumentationController`, `DoctorApiController`, `MedicineApiController`, `PatientApiController`, `SaleApiController`, `StockApiController`.
- Middleware: `AuthenticateApiToken`, `ForceJsonResponse`.
- Model: `ApiToken`.
- Routes: `routes/api.php`.
- Test: `RestApiTest`.

Status: Partial.

Catatan:

- Belum semua modul enterprise memiliki write API.
- API module tetap dapat digunakan untuk integrasi terbatas sesuai endpoint yang sudah ada.

### 4.41 Production Readiness & Health Check

Tujuan modul: menyiapkan aplikasi untuk operasional produksi.

Fitur tersedia:

- Health check.
- Readiness check.
- Security headers.
- Session security.
- Production config.
- Security config.
- Database indexes migration.
- Backup/restore database.
- Production readiness test.

Business rule:

- Health/readiness digunakan untuk monitoring.
- Backup/restore dikontrol dari modul sistem.
- Final keamanan server tetap perlu konfigurasi environment seperti HTTPS, queue worker, scheduler, storage permission, dan backup location.

Arsitektur:

- Controller: `HealthCheckController`.
- Middleware: `SecurityHeaders`.
- Services: `DatabaseBackupService`, `SystemSettingService`.
- Config: `config/production.php`, `config/security.php`.
- Routes: health endpoints.
- Test: `ProductionReadinessTest`.

Status: Completed dengan catatan environment.

## 5. Database Implementation

Total migration teraudit: 49.

Kelompok database utama:

- Foundation Laravel: users, cache, jobs.
- Access control: roles, permissions, role-user, permission-role.
- Multi branch: branches, branch operating hours.
- Settings: system settings, document number settings, document number sequences.
- Master klinik: doctors, doctor schedules, pharmacists, pharmacist documents, pharmacist SIP history, patients, patient visits.
- Master farmasi: medicines, categories, groups, manufacturers, dosage forms, units, conversions, product suppliers, product prices, product price histories.
- Inventory: medicine stocks, stock movements, stock reservations, stock opnames, stock opname items, opening stocks.
- Warehouse: warehouses, warehouse mappings, warehouse transfers, warehouse transfer items.
- Transaction: purchase orders, purchase order items, sales, sale items, sale payments, return orders, return order items.
- Clinic transaction: patient queues, medical examinations, prescriptions, prescription items, medical record attachment/audit.
- Finance: cash sessions, financial records, supplier debts, supplier debt payments, patient receivables, patient receivable payments.
- Membership: membership levels, patient memberships, membership histories, loyalty point transactions.
- Governance: audit logs, login histories, approval matrices, approval requests.
- Production support: database backups, API tokens, production readiness indexes.

Important implementation notes:

- Tax snapshot precision tersedia untuk menjaga nilai pajak historis.
- `tax_base_total` tersedia pada financial record.
- `margin_mode` tersedia pada medicines untuk membedakan margin otomatis dan override.
- Cost reference fields tersedia pada medicines.
- Product unit dan stock quantity diperluas untuk kebutuhan multi satuan.
- Sale payments tersedia sebagai pencatatan pembayaran yang lebih fleksibel.

## 6. Service Architecture

Arsitektur service memakai pola Service Layer, Eloquent Model, Form Request, Policy, dan Blade/JavaScript module. Tidak ditemukan repository layer terpisah sebagai standar utama; logic bisnis ditempatkan pada service dan Eloquent.

Service utama:

- Access: `RoleService`, `PermissionService`.
- Auth: `AuthenticationService`.
- Foundation: `ApprovalEngine`, `CodeGeneratorService`, `CostReferenceEngine`, `DocumentNumberService`, `FinancialRecordingService`, `InventoryEngine`, `PolicyEngine`, `PricingEngine`, `ProductUnitConversionService`, `TaxEngine`.
- Master: `AnalyticsService`, `AttendanceService`, `AuditTrailService`, `BranchService`, `CashService`, `DoctorService`, `ImportExportService`, `LoyaltyPointService`, `MedicalExaminationService`, `MedicalRecordAuditService`, `MedicalRecordService`, `MedicineService`, `MedicineSupportService`, `MembershipService`, `OpeningStockService`, `PatientQueueService`, `PatientReceivableService`, `PatientService`, `PharmacistService`, `PrescriptionService`, `PromotionService`, `PurchaseService`, `ReportService`, `ReturnOrderService`, `SaleService`, `ShiftService`, `StockService`, `SupplierDebtService`, `SupplierService`, `UserService`, `WarehouseService`, `WarehouseTransferService`.
- Printing: `ReceiptService`.
- System: `DatabaseBackupService`, `SystemSettingService`.

Core business service:

| Service | Peran |
| --- | --- |
| `PolicyEngine` | Membaca policy operasional dari system setting. |
| `TaxEngine` | Menghitung pajak pembelian dan penjualan, termasuk inclusive/exclusive dan snapshot. |
| `PricingEngine` | Menghitung rekomendasi harga, rounding, customer price, price history, dan simulasi pricing backend. |
| `CostReferenceEngine` | Menentukan sumber harga modal dan timeline cost reference. |
| `InventoryEngine` | Menjaga stok, movement, available stock, stock minus, dan expired/batch behavior. |
| `FinancialRecordingService` | Mencatat dampak finansial dari pembelian, penjualan, retur, hutang, piutang, dan expense. |
| `ReceiptService` | Single source receipt untuk preview, print, PDF, network print, reprint, dan print activity. |
| `ApprovalEngine` | Membuat dan mengevaluasi approval request berdasarkan matrix. |

## 7. Business Rule Implementation

Business rule yang sudah terimplementasi:

- RBAC dan policy authorization untuk modul utama.
- Multi cabang untuk data operasional.
- Product pricing berbasis backend engine.
- Margin state `auto` dan `override`.
- Cost reference dari purchase history, opening stock, dan manual.
- Pajak pembelian dan penjualan melalui `TaxEngine`.
- Snapshot pajak agar transaksi historis stabil.
- Stock movement wajib untuk perubahan stok.
- Stock minus mengikuti policy.
- Multi unit conversion untuk produk.
- Purchase receive menambah stok dan merekam harga beli.
- Sale/POS mengurangi stok, menghitung pajak, mencatat payment, dan terhubung ke receipt.
- Return order dapat memengaruhi stok dan financial record.
- Supplier debt dan patient receivable masuk ke financial recording.
- Cash session untuk kontrol kas operasional.
- Approval engine untuk aksi yang membutuhkan persetujuan.
- Audit trail dan login history untuk accountability.
- Receipt engine satu sumber untuk semua workflow print.
- System setting menjadi sumber konfigurasi formatting dan policy.

## 8. UI/UX Implementation

UI aktual menggunakan Blade, layout internal, component, dan JavaScript module per halaman.

Implementasi UI yang tersedia:

- Layout utama dan auth layout.
- Sidebar/menu internal.
- Master data screens.
- POS/sales screen.
- Purchase screen.
- Stock and warehouse screens.
- Clinic screens.
- Finance screens.
- Report and analytics screens.
- Print preview dan receipt view.
- AutoNumeric/formatting untuk input nominal dan angka.
- Status badge dan helper formatting global.
- Module JavaScript terpisah per domain pada `public/js/modules`.

Catatan UI:

- Build frontend terakhir PASS.
- Vite memberi warning ukuran chunk di atas 500 KB; ini bukan error, tetapi bisa menjadi target optimasi bundling berikutnya.
- Browser print/PDF receipt sudah diarahkan ke receipt container dan `ReceiptService`.

## 9. Testing Status

Test suite tersedia:

- Feature test: 50 file.
- Unit test: 2 file.
- Regresi terakhir: PASS, 317 tests / 1938 assertions.

Coverage test berdasarkan file:

- Auth: `AuthenticationTest`.
- Access: `RolePermissionTest`.
- Master data: Branch, User, Doctor, Pharmacist, Supplier, Medicine, Customer Type.
- Product/pricing: `MedicineTest`, `CostReferenceEngineTest`, `BusinessAdjustmentTest`.
- Transaction: Purchase, Sale, Return Order, Receipt Print.
- Inventory: Stock, Opening Stock, Warehouse, Warehouse Transfer.
- Clinic: Patient, Queue, Examination, Prescription, Medical Record.
- Finance: Cash, Supplier Debt, Patient Receivable, Financial Recording.
- Governance: Approval, Audit Trail, Attendance, Shift.
- Reporting/API/production: Analytics, Report, Import Export, Rest API, Production Readiness.
- Formatter: `FormatterServiceTest`.

Quality status:

| Area | Status | Catatan |
| --- | --- | --- |
| Backend regression | PASS | 317 tests / 1938 assertions pada regresi terakhir. |
| Feature tests | PASS | 50 feature test files tersedia. |
| Unit tests | PASS | 2 unit test files tersedia. |
| Frontend build | PASS with warning | Warning chunk size Vite masih ada. |
| API tests | PASS | Scope API masih parsial. |
| Receipt tests | PASS | Receipt print test tersedia. |

## 10. Known Limitation

Limitasi yang masih tercatat:

- REST API v1 belum mencakup write endpoint untuk seluruh modul enterprise.
- Frontend build masih memiliki warning chunk size Vite di atas 500 KB.
- Network printer tetap bergantung pada environment printer, koneksi jaringan, permission, dan driver yang tersedia.
- Production readiness aplikasi sudah disiapkan, tetapi konfigurasi akhir seperti HTTPS, queue worker, scheduler, storage permission, backup location, dan monitoring tetap harus dilakukan pada server produksi.
- Repository layer terpisah tidak menjadi pola utama; business logic saat ini berada pada Service Layer dan Eloquent.

## 11. Future Improvement

Rekomendasi lanjutan, bukan fitur yang diklaim selesai:

- Memperluas REST API v1 agar mendukung create/update/delete untuk modul yang membutuhkan integrasi eksternal.
- Memecah bundle frontend untuk mengurangi warning chunk size.
- Menambahkan notification center untuk approval, stok minimum, expired date, dan printer failure.
- Menambahkan queue/background job untuk report besar, import besar, backup, dan print network tertentu.
- Menambahkan accounting ledger/COA penuh apabila sistem akan menjadi modul akuntansi formal.
- Menambahkan procurement suggestion otomatis berdasarkan reorder point, sales velocity, dan lead time supplier.
- Menyediakan dedicated printer bridge untuk environment thermal/network printer yang lebih kompleks.

## 12. Change History

| Phase | Ringkasan Implementasi |
| --- | --- |
| Phase 1 | Foundation MVP: auth, user, role, branch, supplier, medicine, stock, purchase, sales, dashboard, setting. |
| Phase 1 Revision | Foundation enhancement, master product refinement, numeric formatting, bug fix create/edit, production-oriented baseline. |
| Phase 2 | Clinic module: patient, queue, examination, prescription, medical record, pharmacist/doctor expansion. |
| Phase 3 | Enterprise module: membership, loyalty, promotion, warehouse, return, debt/receivable, API, reporting, audit, attendance. |
| Phase 3.3 | Business alignment: pricing engine, cost reference, tax policy, purchase flow, inventory refinement, approval/policy engine. |
| Production Readiness | Health check, backup, security middleware, production config, regression testing, documentation. |
| Receipt Engine Revision | Single receipt engine, PDF/browser/network print, print history, status, reprint, layout optimization. |
| EDD-001 Alignment | Master product and pricing engine documentation aligned with backend simulation endpoint, margin mode, and cost reference quick actions. |

## 13. Implementation Summary

Sistem Apotek + Klinik Multi Cabang telah memiliki fondasi enterprise yang luas: multi cabang, RBAC, master data, farmasi, klinik, POS, pembelian, inventory, warehouse, finance, approval, audit, reporting, API terbatas, production readiness, dan receipt printing.

Implementasi paling penting yang menjadi pusat konsistensi bisnis adalah:

- `PricingEngine` untuk harga.
- `CostReferenceEngine` untuk harga modal.
- `TaxEngine` dan `PolicyEngine` untuk pajak dan policy.
- `InventoryEngine` untuk stok.
- `FinancialRecordingService` untuk posting finansial.
- `ReceiptService` untuk semua workflow receipt.

Status keseluruhan: PASS untuk regresi terakhir dan siap untuk tahap UAT/operasional terbatas dengan catatan production environment harus dikonfigurasi sesuai standar deployment.
