# Business Adjustment Phase 3.3

Dokumen ini menjelaskan implementasi Phase 3.3 Business Adjustment untuk Sistem Apotek + Klinik Multi Cabang. Fokus fase ini adalah menyelaraskan modul produk, supplier, purchasing, pricing, inventory, POS, approval, dan policy agar siap dipakai sebagai proses operasional yang lebih enterprise tanpa memutus fitur yang sudah ada.

## Tujuan

- Memperkuat Master Produk agar tidak hanya berorientasi obat.
- Mendukung supplier multi-supplier per produk.
- Mencatat price history dari pembelian.
- Menyediakan pricing engine berbasis policy.
- Menambahkan tipe pelanggan dan multi price untuk POS.
- Menyiapkan policy engine dan approval matrix.
- Menjaga backward compatibility dengan flow, route, permission, dan data lama.

## Prinsip Implementasi

- Tidak menghapus route, permission, policy, atau business logic lama.
- Penambahan database dilakukan non-destruktif dengan kolom nullable/default.
- Service layer tetap menjadi pusat business logic.
- Controller hanya mengatur input/output dan payload view/API.
- Format uang tetap memakai helper global seperti `currency()` dan `number()`.
- Nama tabel teknis `medicines` tetap dipertahankan sebagai backing table untuk Master Produk.

## Data Model Baru

Migration utama:

- `database/migrations/2026_07_01_000002_add_business_adjustment_foundation.php`

Penambahan pada `suppliers`:

- `is_pkp`
- `lead_time_days`
- `is_favorite`
- `priority_score`

Penambahan pada `medicines`:

- `classification`
- `photo_path`
- `description`
- `maximum_stock`
- `uses_batch`
- `uses_expiry`
- `requires_prescription`

Tabel baru:

- `customer_types`
- `product_suppliers`
- `product_price_histories`
- `product_prices`
- `stock_reservations`
- `approval_matrices`
- `approval_requests`

Penambahan pada `sales`:

- `customer_type_id`

## Master Produk

Master produk sekarang memiliki field tambahan untuk kebutuhan klasifikasi dan operasional:

- Klasifikasi produk.
- Foto dan deskripsi.
- Minimum dan maximum stock.
- Policy batch dan expired per produk.
- Flag produk wajib resep.

Model terkait:

- `app/Models/Medicine.php`

Relasi baru:

- `productSuppliers()`
- `priceHistories()`
- `prices()`

Request dan service Master Produk juga menerima field baru secara backward-compatible.

## Supplier dan Multi Supplier

Supplier sekarang menyimpan atribut operasional tambahan:

- Status PKP.
- Lead time.
- Favorite supplier.
- Priority score.

Tabel `product_suppliers` menjadi penghubung produk dan supplier. Data ini dipakai untuk:

- Last purchase price.
- Average purchase price.
- Lowest purchase price.
- Last purchase date.
- Lead time supplier.
- Favorite dan priority supplier.

Model terkait:

- `app/Models/Supplier.php`
- `app/Models/ProductSupplier.php`

Halaman pembelian sekarang menampilkan insight per item produk:

- Supplier comparison.
- Harga beli terakhir.
- Harga rata-rata dan harga terendah.
- Lead time, favorite, dan priority supplier.
- Riwayat harga pembelian terbaru.

Endpoint operasional:

- `purchases.products.supplier-comparison`
- `purchases.products.price-history`

## Pricing Engine

Pricing engine berada di:

- `app/Services/Foundation/PricingEngine.php`

Fungsi utama:

- Menghitung rekomendasi harga jual dari harga beli.
- Membulatkan harga berdasarkan System Setting.
- Mengambil harga jual sesuai tipe pelanggan.
- Mencatat price history saat pembelian diterima.
- Memperbarui statistik supplier produk.
- Memperbarui harga beli produk.
- Mendukung mode harga jual `manual`, `recommendation`, dan `automatic`.

Policy harga dikendalikan oleh System Setting:

- `selling_price_policy`
- `default_markup_type`
- `default_markup_value`
- `price_rounding_policy`
- `price_rounding_method`
- `enable_multi_price`
- `enable_customer_type`

Saat mode `automatic`, penerimaan pembelian dapat memperbarui `purchase_price`, `selling_price`, dan `margin_percent` produk.

## Purchasing Integration

`PurchaseService` sekarang terhubung dengan `PricingEngine` dan `PolicyEngine`.

Saat purchase diterima:

1. Stock bertambah seperti flow lama.
2. Stock movement tetap dibuat.
3. Item purchase ditandai received.
4. `PricingEngine` mencatat `product_price_histories`.
5. `product_suppliers` diperbarui.
6. Harga beli produk diperbarui.
7. Jika pricing policy automatic, harga jual produk ikut diperbarui.

Default pajak pembelian sekarang membaca policy:

- `default_purchase_tax_policy`
- `default_purchase_tax_percent`

## POS dan Customer Type

POS sekarang mendukung tipe pelanggan:

- `customer_types`
- `sales.customer_type_id`
- `product_prices`

Halaman POS memuat customer type aktif dan menyediakan harga per tipe pelanggan pada payload product card. Customer type juga tersedia sebagai halaman pengaturan operasional:

- Route: `customer-types.index`
- Permission: `settings.view`, `settings.create`, `settings.edit`, `settings.delete`
- View: `resources/views/master/customer-types/index.blade.php`
- Script: `public/js/modules/customer-type.js`

Flow harga POS:

1. Jika item mengirim `unit_price`, nilai tersebut dipakai seperti flow lama.
2. Jika `unit_price` tidak dikirim, `SaleService` mengambil harga dari `PricingEngine`.
3. Jika ada price khusus pada `product_prices`, harga khusus dipakai.
4. Jika tidak ada price khusus, discount default customer type dipakai.
5. Jika tidak ada customer type, harga jual produk dipakai.

File terkait:

- `app/Http/Controllers/Master/CustomerTypeController.php`
- `app/Http/Requests/CustomerType/StoreCustomerTypeRequest.php`
- `app/Http/Requests/CustomerType/UpdateCustomerTypeRequest.php`
- `app/Http/Controllers/Master/SaleController.php`
- `app/Services/Master/SaleService.php`
- `resources/views/master/sales/index.blade.php`
- `public/js/modules/sale.js`

## Inventory Foundation

Inventory tetap memakai sumber kebenaran:

- `medicine_stocks`
- `stock_movements`

Phase 3.3 menambahkan fondasi:

- `stock_reservations`
- `stock_minus_policy`
- `enable_reserved_stock`
- `require_batch`
- `require_expiry`
- `expired_warning_days`
- `critical_stock_percent`

FEFO pada POS tetap berjalan melalui pemilihan stock berdasarkan expired date dan received date.

Inventory engine berada di:

- `app/Services/Foundation/InventoryEngine.php`

Engine ini dipakai untuk:

- Menghitung available stock untuk penjualan.
- Mengurangi reserved stock ketika `enable_reserved_stock` aktif.
- Menghormati policy expired per produk.
- Menghitung shortage sebelum sale diproses.
- Menyediakan batch khusus `STOCK-MINUS` ketika policy mengizinkan stock minus.

Sale flow sekarang membaca policy:

- `stock_minus_policy`
- `prescription_policy`
- `enable_reserved_stock`

Jika `stock_minus_policy` bernilai `allow`, transaksi tetap dapat berjalan dan kekurangan stok dicatat sebagai stock minus. Jika policy tidak mengizinkan, sale ditolak dengan error validasi item yang jelas.

Jika `prescription_policy` bernilai `reject`, produk dengan `requires_prescription` atau klasifikasi terbatas tidak dapat dijual tanpa resep.

## Policy Engine

Policy engine berada di:

- `app/Services/Foundation/PolicyEngine.php`

Engine ini membaca System Setting dan menyediakan akses konsisten untuk:

- Stock minus policy.
- Prescription policy.
- Pricing policy.
- Purchase tax policy.
- Markup default.
- Rounding policy.
- Boolean/number/string setting umum.

Dengan ini, service domain tidak perlu membaca `system_settings` secara manual.

## Approval Engine

Approval foundation berada di:

- `app/Services/Foundation/ApprovalEngine.php`
- `app/Models/ApprovalMatrix.php`
- `app/Models/ApprovalRequest.php`

Seeder default membuat matrix untuk:

- Stock minus.
- Perubahan harga.
- Diskon besar.
- Void sale.
- Purchase return.
- Exchange.
- Penjualan produk wajib resep.
- Stock adjustment.
- Delete data.

Approval matrix dapat mengacu ke role atau permission.

## Reporting dan Operational Insight

Report engine sekarang membaca customer type sebagai filter sales report.

Penambahan pada report:

- Filter `customer_type_id`.
- Kolom customer type di sales report.
- Export sales menyertakan customer type.
- Summary menampilkan stock minus count.
- Summary menampilkan pending approval count.
- Summary menampilkan jumlah price change log.

File terkait:

- `app/Http/Controllers/Master/ReportController.php`
- `app/Services/Master/ReportService.php`
- `resources/views/master/reports/index.blade.php`
- `public/js/modules/report.js`

## System Setting Baru

Setting baru ditambahkan dalam grup:

- `product_policy`
- `purchase_policy`
- `pricing_policy`
- `sales_policy`
- `dashboard_policy`
- `notification_policy`

Contoh setting:

- `auto_generate_product_code`
- `enable_internal_barcode`
- `enable_multi_supplier`
- `enable_supplier_comparison`
- `enable_price_history`
- `selling_price_policy`
- `enable_multi_payment`
- `enable_split_payment`
- `enable_customer_type`
- `dashboard_show_stock_alert`
- `notify_low_stock`

Request update setting telah dibuat menerima field baru secara optional agar payload lama tetap valid.

## Seeder

Seeder baru:

- `database/seeders/BusinessAdjustmentSeeder.php`

Seeder ini menjalankan:

- Default System Setting.
- Customer type default.
- Approval matrix default.

Customer type default:

- UMUM
- MEMBER
- NAKES
- KLINIK
- RESELLER

`DatabaseSeeder` sudah memanggil seeder ini setelah permission dan role.

## Backward Compatibility

Perubahan Phase 3.3 dibuat kompatibel dengan sistem lama:

- Field baru menggunakan default atau nullable.
- Existing create/update produk dan supplier tetap jalan.
- Existing purchase tetap jalan meskipun belum mengirim policy baru.
- Existing sale tetap jalan tanpa `customer_type_id`.
- POS tetap bisa memakai `unit_price` dari UI lama.
- Route, permission, dan middleware tidak dihapus.

## Quality Gate

Regression test baru:

- `tests/Feature/BusinessAdjustmentTest.php`
- `tests/Feature/CustomerTypeTest.php`

Cakupan test:

- Seeder business adjustment membuat customer type, approval matrix, dan setting policy.
- Receive purchase mencatat price history dan product supplier.
- Endpoint supplier comparison dan price history purchase mengembalikan data operasional.
- Automatic pricing memperbarui harga beli, harga jual, dan margin.
- Sale memakai harga berdasarkan customer type saat unit price tidak dikirim.
- Stock minus policy `allow` membuat batch `STOCK-MINUS` dan stock movement.
- Prescription policy `reject` menolak produk wajib resep tanpa resep.
- CRUD customer type berjalan dengan permission dan menjaga hanya satu default.
- Report sales dapat difilter berdasarkan customer type.

Command targeted:

```bash
php artisan test tests/Feature/BusinessAdjustmentTest.php
php artisan test tests/Feature/CustomerTypeTest.php
php artisan test tests/Feature/ReportTest.php
php artisan test tests/Feature/PurchaseTest.php tests/Feature/SaleTest.php
```

## Status Implementasi

Selesai:

- Foundation schema.
- Model dan relasi.
- System Setting policy.
- Policy engine.
- Pricing engine.
- Inventory engine.
- Approval engine foundation.
- Purchase receive price history.
- Supplier product stats.
- Supplier comparison dan purchase price history endpoint/UI.
- Customer type management UI.
- Customer type pricing pada POS.
- Stock minus policy enforcement.
- Prescription policy enforcement.
- Report filter customer type dan operational alert counters.
- Seeder default.
- Regression test.

Catatan lanjutan:

- UI khusus untuk matrix approval dan price matrix dapat dikembangkan sebagai halaman operasional penuh bila dibutuhkan.
- Dashboard widget baru dapat membaca setting `dashboard_policy` untuk personalisasi tampilan.
- `stock_reservations` sudah dihitung dalam availability, namun workflow reservasi granular dapat diperluas pada fase berikutnya.
