# HOTFIX UAT ROUND 2 - CRITICAL BUSINESS FLOW FIX

Tanggal: 2026-07-02

Status: PASS

## Ringkasan

Hotfix ini menutup temuan UAT pada area Master Produk, Master Shift, Approval Stock Minus POS, dan validasi Qty Resep. Fokus perubahan adalah memperbaiki business flow tanpa mengubah alur transaksi utama yang sudah ada.

## Bug 1 - Edit Produk Tidak Menampilkan Harga/Margin/Pajak

Penyebab:

- Payload backend sudah membawa `purchase_price`, `selling_price`, `margin_percent`, dan `tax_percent`.
- Binding JavaScript pada form edit masih memakai fallback `|| ''`, sehingga nilai numerik tertentu dapat berubah menjadi kosong.
- AutoNumeric belum dipaksa re-init sebelum data edit di-set ke modal.
- Laravel decimal cast mengembalikan nilai sebagai string decimal seperti `18000.00`.
- AutoNumeric aplikasi memakai format Indonesia, sehingga titik dibaca sebagai separator ribuan. Nilai decimal mentah dari backend perlu dinormalisasi sebelum masuk ke input AutoNumeric.
- RCA lanjutan menemukan penyebab permanen: native `$medicineForm[0].reset()` memicu reset asynchronous AutoNumeric yang menimpa nilai edit kembali ke default `0` setelah binding berhasil.

Perbaikan:

- `fillMedicineForm()` sekarang memastikan AutoNumeric aktif sebelum mengisi field.
- Numeric binding memakai nullish fallback `??`, sehingga nilai `0` tetap tampil.
- Payload edit produk sekarang mengirim nilai nominal/persen sebagai angka murni, bukan string decimal cast.
- `medicine.js` menambahkan normalisasi angka agar aman menerima angka murni, string decimal Laravel, maupun string berformat locale.
- Reset form Master Produk tidak lagi memakai native `form.reset()`; reset dilakukan terkontrol per field agar AutoNumeric tidak menimpa nilai edit secara asynchronous.
- Script Master Produk diberi cache-busting `filemtime()` agar browser mengambil versi hotfix terbaru.
- Regression test memastikan payload edit produk tetap mengembalikan harga beli, harga jual, margin, dan pajak.

## Bug 2 - Master Shift Tidak Ditemukan

Penyebab:

- Modul Master Shift sebenarnya sudah tersedia lengkap, tetapi menu hanya berlabel `Shift` dan berada di grup Klinik sehingga tidak jelas dari alur Buka Kas.

Perbaikan:

- Label sidebar diperjelas menjadi `Master Shift`.
- Halaman Kas ditambah shortcut langsung ke `Master Shift`.
- CRUD, validasi, permission, route, dan relasi Buka Kas tetap memakai modul Shift yang sudah ada.

## Bug 3 - Approval Stock Minus Tidak Punya Halaman Workflow

Penyebab:

- Approval engine dan tabel `approval_requests` sudah ada.
- POS sudah membuat request approval saat stock minus policy = approval.
- Belum ada halaman operasional untuk supervisor/approver melihat, approve, atau reject request tersebut.

Perbaikan:

- Ditambahkan halaman `Approval Operasional`.
- Ditambahkan route `approvals.index`, `approvals.datatable`, `approvals.show`, `approvals.approve`, dan `approvals.reject`.
- Stock minus POS tetap diproses melalui `SaleService::approveSaleRequest()`.
- Stock adjustment tetap diproses melalui `StockService::approveAdjustmentRequest()`.
- Reject mencatat `status = rejected`, `approved_by`, `approved_at`, dan `approval_notes`.
- Route approval POS lama diberi middleware eksplisit `stocks.approve|sales.approve`.

## Bug 4 - Qty Resep Melebihi Stok Tidak Jelas

Penyebab:

- UI resep sudah menampilkan info stok, tetapi warning belum memuat detail lengkap sesuai UAT.
- Pesan server-side untuk policy deny belum mencantumkan selisih stok.

Perbaikan:

- Warning real-time resep sekarang menampilkan nama produk, stok tersedia, qty diminta, selisih, dan policy aktif.
- Policy `deny` tetap menolak penyimpanan resep bila qty melebihi stok.
- Pesan validasi server-side ditambah detail selisih.
- Untuk policy `approval`, UI menjelaskan bahwa approval dibuat saat resep diproses menjadi transaksi penjualan.

## File Berubah

- `app/Http/Controllers/Master/ApprovalController.php`
- `app/Models/ApprovalRequest.php`
- `app/Services/Master/PrescriptionService.php`
- `public/js/modules/approval.js`
- `public/js/modules/medicine.js`
- `public/js/modules/prescription.js`
- `resources/views/layouts/app.blade.php`
- `resources/views/master/approvals/index.blade.php`
- `resources/views/master/cash/index.blade.php`
- `routes/master.php`
- `tests/Feature/ApprovalTest.php`
- `tests/Feature/MedicineTest.php`

## Database

Migration baru: Tidak ada.

Alasan:

- Struktur `approval_requests` sudah cukup untuk workflow approve/reject.
- Status reject menggunakan kolom `status`, `approved_by`, `approved_at`, dan `approval_notes` yang sudah tersedia.

## Menu Baru

- `Approval` pada grup Farmasi.
- `Master Shift` sebagai label sidebar yang lebih jelas.
- Shortcut `Master Shift` pada halaman Kas.

## Regression Test

Target regression:

- Create/Edit/Update/Edit Produk
- Master Shift
- Buka Kas
- POS
- Approval Stock Minus
- Resep
- Stock Validation

Hasil test terkait:

- `ApprovalTest`: PASS
- `MedicineTest`: PASS
- `ShiftTest`: PASS
- `CashTest`: PASS
- `SaleTest`: PASS
- `PrescriptionTest`: PASS

Total test terkait: 45 passed, 242 assertions.

## Status Akhir

PASS

Business rule Master Produk, Master Shift, Approval Stock Minus POS, dan validasi Qty Resep sudah konsisten untuk UAT Round 2.
