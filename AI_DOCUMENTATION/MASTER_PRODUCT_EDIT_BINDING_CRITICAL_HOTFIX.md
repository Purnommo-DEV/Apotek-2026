# MASTER PRODUCT EDIT BINDING CRITICAL HOTFIX

Tanggal: 2026-07-02

Status: PASS

## Ringkasan

Hotfix ini memperbaiki bug kritikal pada halaman Edit Master Produk, yaitu field Harga Beli, Harga Jual, Margin (%), dan Pajak (%) tampil sebagai `0` atau `0.00` walaupun nilai database sudah benar.

Area yang diaudit:

- Query dan payload controller.
- Relationship dan eager loading produk.
- Cast decimal model.
- Form binding Blade dan JavaScript.
- AutoNumeric dan formatter angka.
- Alur create, update, edit kembali, margin, dan pajak.

## Penyebab Utama

Nilai di database, model, controller, response JSON, dan tabel DataTable semuanya benar. Akar masalah final ditemukan di layer JavaScript form reset:

- `resetMedicineForm()` memanggil native `$medicineForm[0].reset()`.
- Form Master Produk berisi input numeric yang sudah dikelola AutoNumeric.
- Native `form.reset()` memicu mekanisme reset internal AutoNumeric.
- `fillMedicineForm()` kemudian mengisi nilai edit dari payload dengan benar.
- Namun reset internal AutoNumeric berjalan asynchronous setelah binding selesai dan mengembalikan input ke default attribute Blade `value="0"`.
- Akibatnya field sempat berisi `18.000`, `25.000`, `38,89`, `11`, lalu dalam kurang dari 50 ms kembali menjadi `0`.

Dengan kata lain, bug bukan pada penyimpanan data, fillable, guarded, query, relationship, atau controller. Bug terjadi karena native form reset dipakai pada form yang berisi AutoNumeric-managed inputs, lalu reset asynchronous AutoNumeric menang setelah proses binding edit.

## Bukti RCA

Trace produk RCA:

- Database: `purchase_price = 18000.00`, `selling_price = 25000.00`, `margin_percent = 38.89`, `tax_percent = 11.00`.
- Model Eloquent: nilai sama dengan database.
- Controller `/products/{id}`: `purchase_price = 18000`, `selling_price = 25000`, `margin_percent = 38.89`, `tax_percent = 11`.
- DataTable: tampil `Rp 18.000` dan `Rp 25.000`.
- JavaScript `fillMedicineForm()`: menerima payload `18000`, `25000`, `38.89`, `11`.
- `setNumericValue()`: berhasil mengisi input menjadi `18.000`, `25.000`, `38,89`, `11`.
- Setelah 50 ms sebelum fix: semua input kembali menjadi `0`.
- Setelah fix: setelah lebih dari 2 detik input tetap `18.000`, `25.000`, `38,89`, `11`.

Mengapa patch sebelumnya gagal:

- Patch sebelumnya hanya memperbaiki payload numeric dan normalisasi AutoNumeric.
- Nilai memang sudah berhasil masuk ke input.
- Tetapi source reset sesungguhnya masih ada, yaitu native `form.reset()` yang memicu reset asynchronous AutoNumeric.
- Karena reset itu berjalan setelah binding edit, perubahan sebelumnya selalu bisa ditimpa kembali ke default `0`.

## Perbaikan

### Backend

File: `app/Http/Controllers/Master/MedicineController.php`

- Payload `purchase_price`, `selling_price`, `margin_percent`, dan `tax_percent` sekarang dikonversi menjadi angka murni.
- Ditambahkan helper `decimalValue()` agar nilai decimal cast Laravel tidak dikirim sebagai string berformat backend.
- Payload edit tetap berasal dari database/model, bukan default form.

Contoh hasil payload:

- Database: `18000.00` -> JSON: `18000`
- Database: `25000.00` -> JSON: `25000`
- Database: `38.89` -> JSON: `38.89`
- Database: `11.00` -> JSON: `11`

### Frontend

File: `public/js/modules/medicine.js`

- `setNumericValue()` sekarang selalu menormalisasi nilai sebelum dikirim ke AutoNumeric.
- Ditambahkan `normalizeNumericValue()` untuk menerima:
  - angka murni,
  - string decimal Laravel,
  - string berformat locale Indonesia.
- `fillMedicineForm()` tetap menginisialisasi AutoNumeric sebelum binding data edit.
- Margin recalculation memakai nilai numeric dari AutoNumeric, bukan `.val()` mentah yang bisa berisi separator ribuan.
- Native `$medicineForm[0].reset()` dihapus dari reset Master Produk.
- Reset form diganti menjadi controlled reset per field agar tidak memicu reset asynchronous AutoNumeric.

File: `resources/views/master/medicines/index.blade.php`

- Script `medicine.js` diberi cache-busting berbasis `filemtime()` agar browser selalu mengambil versi modul Master Produk terbaru setelah hotfix.

### Regression Test

File: `tests/Feature/MedicineTest.php`

Ditambahkan assertion untuk memastikan:

- Create produk mengembalikan harga beli, harga jual, margin, dan pajak.
- Update produk menyimpan nilai baru sesuai skenario UAT.
- Edit kembali mengambil nilai terakhir dari database.
- Payload edit kembali mengirim nilai numeric yang siap dibinding ke form.

Skenario utama:

- Harga Beli: `18000.00` di database -> `18000` di payload edit -> `18.000` di input.
- Harga Jual: `25000.00` di database -> `25000` di payload edit -> `25.000` di input.
- Margin: `38.89` di database -> `38.89` di payload edit -> `38,89` di input mengikuti decimal separator System Setting.
- Pajak: `11.00` di database -> `11` di payload edit -> `11` di input.

## Hasil Test

Perintah:

```bash
php -l app/Http/Controllers/Master/MedicineController.php
node --check public/js/modules/medicine.js
vendor/bin/pint app/Http/Controllers/Master/MedicineController.php tests/Feature/MedicineTest.php
php artisan test tests/Feature/MedicineTest.php
php artisan test tests/Feature/MedicineTest.php tests/Feature/BusinessAdjustmentTest.php tests/Feature/PurchaseTest.php tests/Feature/SaleTest.php
npm.cmd run build
```

Hasil:

- PHP lint: PASS
- JavaScript syntax check: PASS
- Pint: PASS
- MedicineTest: PASS, 6 tests, 50 assertions
- Related regression tests: PASS, 34 tests, 204 assertions
- Vite build: PASS

Catatan build:

- Vite masih menampilkan warning ukuran chunk lebih dari 500 kB. Ini warning optimasi bundling, bukan kegagalan hotfix.

## Status Akhir

PASS

Create Produk, Edit Produk, Update Produk, Edit kembali, perubahan harga, perubahan margin, dan perubahan pajak sudah konsisten. Nilai yang tampil pada form edit berasal dari database dan tidak lagi jatuh ke default `0` selama data database tersedia.
