# Final Business Requirement Audit - 2026-07-02

Dokumen ini adalah rekap audit dan implementasi final untuk gap business requirement setelah Phase 3.3. Fokusnya adalah memastikan source code aplikasi sudah selaras dengan kebutuhan operasional apotek dan klinik multi cabang untuk supplier, purchasing, pricing, inventory, POS, approval, tax, return, dan policy.

## Ringkasan Status

Status akhir: PASS untuk seluruh requirement operasional inti yang diminta.

Quality gate terakhir:

- `php artisan test` PASS: 235 tests, 1257 assertions.
- `npm run build` PASS.
- `pint` sudah dijalankan untuk file PHP yang disentuh.
- Route approval penjualan aktif: `POST sales/approvals/{approvalRequest}/approve`.
- Route approval stock adjustment aktif: `POST stocks/adjustments/{approvalRequest}/approve`.

Catatan build:

- Vite menampilkan warning ukuran chunk JavaScript lebih dari 500 kB. Ini bukan blocker, tetapi dapat dioptimalkan dengan code splitting/manual chunks pada fase optimasi frontend berikutnya.

## Ruang Lingkup Audit

Area yang diaudit dan diperbaiki:

- Product master dan klasifikasi produk.
- Multi supplier dan supplier comparison.
- Purchasing, purchase tax, dan price history.
- Pricing engine, customer type price, dan rounding policy.
- Inventory engine, FEFO, expired, stock movement, stock card, opname, dan adjustment.
- POS sales engine, resep, non-resep, stock minus, dan approval.
- Retur pembelian dan retur penjualan berbasis exchange.
- Approval matrix, policy engine, dan system setting.
- Fondasi bonus supplier dan partial receiving.

## Requirement Matrix

| Requirement | Status | Implementasi |
| --- | --- | --- |
| Price history supplier | PASS | Harga beli dari penerimaan pembelian dicatat ke `product_price_histories`, lalu memperbarui `product_suppliers` dan rekomendasi harga jual melalui `PricingEngine`. |
| Multi supplier per produk | PASS | Tersedia relasi `product_suppliers` untuk menghubungkan satu produk dengan banyak supplier. |
| Supplier comparison | PASS | `PricingEngine::supplierComparison()` mengurutkan supplier berdasarkan favorit, harga terakhir, lead time, dan priority score. |
| Expired management | PASS | Produk mendukung `uses_expiry`, batch/expired tersimpan di stok, laporan near expiry tersedia, dan POS menggunakan FEFO. |
| FEFO stock management | PASS | `InventoryEngine` memilih batch berdasarkan expiry paling dekat dan quantity tersedia. |
| Stock opname hanya mencatat selisih | PASS | Opname sekarang mencatat hasil hitung fisik dan difference tanpa langsung mengubah stok. Selisih membuat approval request. |
| Adjustment opname via approval | PASS | Approval stock adjustment akan menerapkan koreksi stok, mencatat movement, dan menandai opname selesai. |
| Stock card otomatis | PASS | Semua perubahan stok operasional tetap dicatat sebagai `StockMovement` sehingga riwayat kartu stok tetap terbentuk otomatis. |
| Stock adjustment via approval | PASS | User tanpa hak approval akan membuat approval request, bukan langsung mengubah stok. Approver dapat memproses request lewat route khusus. |
| Stock policy default approval | PASS | `PolicyEngine::stockMinusPolicy()` default ke `approval`; POS membuat approval request saat stock minus butuh persetujuan. |
| Pricing policy | PASS | `PolicyEngine` mendukung manual, recommendation, dan automatic selling price policy. |
| Rounding policy | PASS | `PricingEngine::roundPrice()` memakai setting rounding `none`, `nearest_50`, `nearest_100`, `nearest_500`, dan `nearest_1000` dengan method up/down/math. |
| Multi price/customer type | PASS | POS bisa memakai `customer_type_id`; harga dapat diambil dari `product_prices` atau diskon default customer type. |
| NAKES default discount dari setting | PASS | Default diskon tenaga kesehatan dibaca dari System Setting `health_worker_default_discount_percent` saat seeder business adjustment dijalankan. |
| Purchase tax PKP/include/exclude/none | PASS | `PurchaseService` menghitung pajak berdasarkan status PKP supplier dan policy `include`, `exclude`, atau `none`. |
| Purchase return | PASS | Retur pembelian tersedia dan saat disetujui mengurangi stok. |
| Sale return via exchange | PASS | Retur penjualan sekarang wajib mengacu ke invoice exchange, dengan validasi branch, patient, dan status sale exchange. |
| Product classification list | PASS | Klasifikasi produk memakai daftar resmi di `config/pharmacy.php`, bukan input bebas. |
| Prescription policy reject/warning/approval | PASS | `PolicyEngine::prescriptionPolicy()` mendukung reject, warning, dan approval. Restricted product tanpa resep dapat ditolak atau masuk approval sesuai setting. |
| Prescription dan non-prescription separation | PASS | Request sale memiliki `transaction_type`; transaksi non-resep tidak boleh membawa `prescription_id` atau `prescription_item_id`. |
| Flexible approval matrix | PASS | `ApprovalEngine` membaca `approval_matrices` berdasarkan module/action, permission, role, dan status aktif. |
| Supplier bonus future structure | PASS | Struktur DB `purchase_order_items` disiapkan dengan `is_bonus_item` dan `bonus_quantity`. |
| Partial receiving architecture | PASS | Struktur quantity penerimaan tersedia melalui `received_quantity`, `base_received_quantity`, conversion factor, dan field bonus readiness. Flow UI saat ini masih full receive, tetapi DB dan service sudah siap untuk perluasan partial receiving. |

## Detail Implementasi Terbaru

### Stock Opname dan Adjustment

Perubahan utama:

- Opname tidak lagi langsung mengubah stok.
- Jika ada difference, sistem membuat `ApprovalRequest` module `inventory`, action `stock-adjustment`.
- Approver dengan permission `stocks.approve` dapat menjalankan approval dan baru saat itu stok berubah.
- Setelah approval, stock movement bertipe correction dicatat.

File utama:

- `app/Services/Master/StockService.php`
- `app/Http/Controllers/Master/StockController.php`
- `app/Enums/StockOpnameStatus.php`
- `routes/master.php`
- `tests/Feature/StockTest.php`

### POS, Resep, Non-Resep, dan Approval

Perubahan utama:

- Sale request memiliki `transaction_type`.
- `prescription` wajib memiliki resep.
- `non_prescription` tidak boleh membawa referensi resep atau prescription item.
- Produk wajib resep tanpa resep mengikuti policy reject/warning/approval.
- Stock minus mengikuti policy deny/approval/allow.
- Approval sale memakai `ApprovalRequest` dan dieksekusi melalui `SaleService` yang sama agar business logic tidak bercabang.

File utama:

- `app/Services/Master/SaleService.php`
- `app/Http/Controllers/Master/SaleController.php`
- `app/Http/Requests/Sale/StoreSaleRequest.php`
- `routes/master.php`
- `tests/Feature/SaleTest.php`
- `tests/Feature/BusinessAdjustmentTest.php`

### Purchase Tax dan Pricing

Perubahan utama:

- Supplier non-PKP tidak dikenakan pajak pembelian.
- Supplier PKP mengikuti tax policy:
  - `include`: pajak sudah termasuk dalam harga.
  - `exclude`: pajak ditambahkan di atas harga.
  - `none`: tanpa pajak.
- Harga beli pembelian tetap menjadi dasar price history dan rekomendasi harga jual.

File utama:

- `app/Services/Master/PurchaseService.php`
- `app/Services/Foundation/PricingEngine.php`
- `app/Services/Foundation/PolicyEngine.php`
- `tests/Feature/PurchaseTest.php`
- `tests/Feature/BusinessAdjustmentTest.php`

### Retur Penjualan via Exchange

Perubahan utama:

- Retur penjualan menambahkan `exchange_sale_id`.
- Exchange invoice wajib berbeda dari invoice asal.
- Exchange invoice harus berada di branch yang sama.
- Jika invoice asal memiliki patient, exchange invoice wajib patient yang sama.
- Exchange invoice wajib berstatus paid.

File utama:

- `database/migrations/2026_07_02_000001_add_exchange_sale_to_return_orders.php`
- `app/Models/ReturnOrder.php`
- `app/Services/Master/ReturnOrderService.php`
- `app/Http/Requests/ReturnOrder/StoreReturnOrderRequest.php`
- `resources/views/master/returns/index.blade.php`
- `public/js/modules/return.js`
- `tests/Feature/ReturnOrderTest.php`

### Product Classification

Perubahan utama:

- Daftar klasifikasi produk dipusatkan di `config/pharmacy.php`.
- Create/update produk hanya menerima key klasifikasi dari config tersebut.
- DataTables produk menampilkan label klasifikasi.

File utama:

- `config/pharmacy.php`
- `app/Http/Requests/Medicine/StoreMedicineRequest.php`
- `app/Http/Requests/Medicine/UpdateMedicineRequest.php`
- `app/Http/Controllers/Master/MedicineController.php`
- `resources/views/master/medicines/index.blade.php`
- `public/js/modules/medicine.js`

### Customer Type NAKES Default Discount

Perubahan utama:

- Setting `health_worker_default_discount_percent` ditambahkan pada grup sales policy.
- Seeder business adjustment membaca nilai setting tersebut untuk default discount customer type NAKES.

File utama:

- `app/Services/System/SystemSettingService.php`
- `app/Http/Requests/System/UpdateSystemSettingRequest.php`
- `database/seeders/BusinessAdjustmentSeeder.php`
- `tests/Feature/SystemSettingTest.php`

### Supplier Bonus dan Partial Receiving Readiness

Perubahan utama:

- Struktur item pembelian disiapkan untuk item bonus supplier.
- Field penerimaan berbasis base unit sudah tersedia untuk perluasan partial receiving.

File utama:

- `database/migrations/2026_07_02_000002_prepare_supplier_bonus_on_purchase_items.php`
- `app/Models/PurchaseOrderItem.php`
- `database/migrations/2026_06_30_000010_enhance_products_units_and_stock_quantities.php`

## Data dan Migration Baru

Migration tambahan:

- `2026_07_02_000001_add_exchange_sale_to_return_orders.php`
- `2026_07_02_000002_prepare_supplier_bonus_on_purchase_items.php`

Config tambahan:

- `config/pharmacy.php`

## Test Coverage Terbaru

Targeted test yang relevan:

- `tests/Feature/StockTest.php`
- `tests/Feature/SaleTest.php`
- `tests/Feature/BusinessAdjustmentTest.php`
- `tests/Feature/ReturnOrderTest.php`
- `tests/Feature/PurchaseTest.php`
- `tests/Feature/MedicineTest.php`
- `tests/Feature/SystemSettingTest.php`

Full regression:

```bash
php artisan test
```

Hasil:

```text
235 passed, 1257 assertions
```

Frontend build:

```bash
npm run build
```

Hasil:

```text
build succeeded
```

## Catatan Operasional

- Jalankan migration sebelum dipakai di environment yang sudah ada.
- Jalankan seeder business adjustment jika ingin mengisi default customer type, policy, dan approval matrix.
- Untuk produksi, gunakan permission `stocks.approve` dan `sales.approve` pada role supervisor/manager yang berhak memproses approval.
- Jika flow partial receiving ingin dibuat full di UI, struktur DB sudah tersedia tetapi perlu screen penerimaan parsial khusus.
- Jika jumlah asset frontend makin besar, lakukan code splitting pada modul JS besar seperti sale/POS.

## Kesimpulan

Requirement final yang diminta sudah diimplementasikan sebagai bagian dari enterprise MVP. Business logic utama tetap berada di service layer, approval memakai engine yang sama, transaksi stok tetap tercatat di stock movement, dan full regression suite berhasil dilewati.
