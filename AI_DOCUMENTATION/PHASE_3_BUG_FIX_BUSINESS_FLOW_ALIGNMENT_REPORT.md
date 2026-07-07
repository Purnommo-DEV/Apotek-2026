# Phase 3 Bug Fix, Business Flow Alignment, UX Refinement Report

Tanggal: 2026-07-02

## Scope

Audit dan perbaikan dilakukan pada modul:

- Master Produk
- POS
- Resep
- Buka Kas
- Regression test

## Master Produk

Status: PASS

Bug ditemukan:

- Saat edit produk, field harga beli, harga jual, margin, dan pajak berpotensi tidak tampil benar karena value numeric diisi langsung ke input yang sudah dikelola AutoNumeric.

Penyebab:

- `fillMedicineForm()` hanya memakai numeric helper untuk field dengan atribut `data-numeric-input`, sementara field numeric utama juga perlu diset melalui helper global agar instance AutoNumeric ikut tersinkron.

Perbaikan:

- Field `purchase_price`, `selling_price`, `margin_percent`, `tax_percent`, `minimum_stock`, dan `maximum_stock` kini selalu diisi memakai `setNumericValue()`.
- Field "Wajib Resep" diberi tooltip dan helper text yang menjelaskan kaitan dengan Prescription Policy:
  - Reject
  - Warning
  - Approval

File berubah:

- `public/js/modules/medicine.js`
- `resources/views/master/medicines/index.blade.php`

## POS

Status: PASS

Bug ditemukan:

- Diskon Customer Type mengubah harga, tetapi kasir belum mendapat alasan perubahan harga.
- Sumber metode pembayaran belum dijelaskan di UI.
- Warning stok kurang belum cukup informatif.
- Approval stock minus sudah dibuat backend, tetapi feedback kasir perlu lebih jelas.

Perbaikan:

- Product card POS sekarang membawa `customer_price_rules`.
- Keranjang POS menampilkan:
  - Harga sebelum diskon
  - Persentase diskon
  - Nominal diskon
  - Harga setelah diskon
  - Sumber diskon
- Panel stok per item menampilkan:
  - Stok tersedia
  - Batch aktif
  - Expired terdekat
  - Satuan
  - Status policy stok
- Warning stok kurang menjelaskan:
  - Qty tersedia
  - Qty diminta
  - Policy aktif: deny, approval, atau allow
  - Konsekuensi transaksi
- Jika transaksi POS menghasilkan approval pending, kasir melihat dialog berisi:
  - ID approval
  - Module/action
  - Permission approver
  - Status transaksi belum menjadi penjualan dan belum boleh cetak struk
- UI pembayaran menjelaskan metode berasal dari enum sistem `SalePaymentMethod`, sedangkan multi/split payment dikendalikan System Setting.

File berubah:

- `app/Http/Controllers/Master/SaleController.php`
- `resources/views/master/sales/index.blade.php`
- `public/js/modules/sale.js`

## Resep

Status: PASS

Bug ditemukan:

- Saat memilih produk di resep, user belum melihat stok, batch, expired, satuan, dan qty maksimal.
- Quantity resep belum tervalidasi terhadap stok sesuai Stock Policy.

Perbaikan:

- Dropdown produk resep membawa metadata:
  - Stok aktif
  - Batch aktif
  - Expired terdekat
  - Satuan
  - Allow fraction sale
- Form resep menampilkan panel info stok dan qty maksimal.
- Backend resep memvalidasi:
  - Produk non-pecahan tidak menerima qty decimal.
  - Jika `stock_minus_policy = deny`, qty yang melebihi stok ditolak.
  - Jika policy `approval` atau `allow`, resep masih bisa disimpan dan validasi approval/stok minus terjadi saat resep diproses ke POS.

File berubah:

- `app/Http/Controllers/Master/PrescriptionController.php`
- `app/Services/Master/PrescriptionService.php`
- `resources/views/master/prescriptions/index.blade.php`
- `public/js/modules/prescription.js`
- `tests/Feature/PrescriptionTest.php`

## Buka Kas

Status: PASS

Bug/UX ditemukan:

- Field "Shift Harian Aktif" secara teknis benar, tetapi asal data dan alurnya belum jelas bagi user.

Perbaikan:

- UI Buka Kas menjelaskan:
  - Master Shift adalah sumber jam kerja.
  - Shift harian dibuka di menu Shift.
  - Buka Kas hanya bisa dilakukan untuk shift harian aktif yang belum punya kas.
  - Jika tidak ada shift aktif, user diberi pesan untuk membuka sesi shift lebih dulu.

File berubah:

- `resources/views/master/cash/index.blade.php`

## Regression Test

Status: PASS

Test yang dijalankan:

- `php -l` controller/service terkait: PASS
- `node --check`:
  - `public/js/modules/sale.js`: PASS
  - `public/js/modules/prescription.js`: PASS
  - `public/js/modules/medicine.js`: PASS
  - `public/js/modules/cash.js`: PASS
- `artisan test tests/Feature/MedicineTest.php tests/Feature/SaleTest.php`: PASS, 19 tests, 101 assertions
- `artisan test tests/Feature/PrescriptionTest.php tests/Feature/PrescriptionIntegrationTest.php tests/Feature/CashTest.php`: PASS, 19 tests, 97 assertions
- `artisan test`: PASS, 239 tests, 1269 assertions
- `npm run build`: PASS

Catatan:

- Vite masih memberi warning chunk JavaScript lebih besar dari 500 kB. Ini warning optimasi bundling, bukan kegagalan build.

## Final Status

PASS.

Perbaikan Phase 3 telah diterapkan dengan fokus pada bug UAT, konsistensi business rule, dan UX agar user tidak perlu menebak fungsi field maupun konsekuensi policy.
