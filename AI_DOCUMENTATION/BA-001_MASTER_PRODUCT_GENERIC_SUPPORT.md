# BA-001 - Master Product Generic Support

Dokumen ini adalah Business Adjustment Document untuk menyempurnakan Master Produk agar mendukung produk non-obat seperti Alkes, BMHP, vitamin, herbal, kosmetik, dan produk lainnya.

Tujuan dokumen ini adalah menjadi acuan implementasi berikutnya. Dokumen ini tidak mengubah source code, database, migration, architecture, atau business engine yang sudah stabil.

## Status

Status rekomendasi: PARTIAL - READY WITH MINOR BUSINESS ADJUSTMENT.

Hasil audit menunjukkan arsitektur inti sudah cukup generic. Engine utama seperti Pricing Engine, Cost Reference Engine, Purchase, Inventory, Opening Stock, Tax Engine, Financial, dan Sales tidak memerlukan perubahan fundamental.

Penyesuaian yang dibutuhkan berada pada layer:

- Terminologi UI.
- Field visibility.
- Conditional validation.
- Product type behavior.
- Label dan helper text.
- Beberapa rule yang masih terlalu berorientasi obat.

## Scope

### In Scope

- Business rule minor.
- UI dan UX terminology.
- Conditional field.
- Conditional validation.
- Product type handling.
- Field classification.
- Acceptance criteria untuk implementasi BA-001.

### Out of Scope

- Rename database.
- Rename table.
- Rename model.
- Rename API.
- Refactor besar.
- Perubahan Pricing Engine.
- Perubahan Cost Reference Engine.
- Perubahan Inventory Engine.
- Perubahan Purchase Engine.
- Perubahan Tax Engine.
- Perubahan Financial Engine.

## Latar Belakang

Sistem saat ini tidak hanya dipakai untuk menjual obat. Operasional apotek juga membutuhkan pencatatan dan transaksi untuk:

- Obat.
- Alat Kesehatan atau Alkes.
- Bahan Medis Habis Pakai atau BMHP.
- Vitamin.
- Herbal.
- Kosmetik.
- Produk lainnya.

Implementasi saat ini sudah mulai bergerak ke arah generic melalui route `products.*`, field `product_type`, klasifikasi produk, cost reference, multi unit, pricing policy, dan tax policy. Namun beberapa bagian masih menggunakan terminologi dan validasi `medicine`.

BA-001 bertujuan mengunci arah implementasi bahwa "Master Produk" adalah domain bisnis utama, sementara nama teknis `Medicine` dan tabel `medicines` tetap dipertahankan sebagai backing model untuk menjaga stabilitas.

## Analisis Hasil Audit

### Bagian yang Sudah Generic

- Route UI utama sudah memakai alias `products.*`.
- Menu sidebar sudah menampilkan "Master Produk".
- Model backing `Medicine` sudah memiliki `product_type`.
- Product type sudah mencakup Medicine, Medical Device, BMHP, Vitamin, Herbal, Supplement, Cosmetic, dan Other.
- Klasifikasi produk sudah mencakup `alkes`, `bmhp`, `herbal`, `vitamin`, `kosmetik`, dan `produk_lainnya`.
- Pricing Engine bekerja berdasarkan cost reference, margin, tax class, dan pricing policy, bukan formula khusus obat.
- Cost Reference Engine mendukung purchase history, opening stock, dan manual cost reference.
- Inventory Engine bekerja berdasarkan stock, batch, expired, unit conversion, dan movement.
- Purchase flow menerima item berbasis produk, walaupun field teknis masih `medicine_id`.
- Sales/POS sudah memakai istilah produk di banyak bagian dan menampilkan product type.
- Report sudah memiliki filter product type.

### Bagian yang Masih Khusus Obat

- Nama model masih `Medicine`.
- Nama tabel masih `medicines`.
- Nama foreign key masih `medicine_id`.
- Stock table masih `medicine_stocks`.
- Unit table masih `medicine_units`.
- Master pendukung masih `medicine_categories`, `medicine_groups`, `dosage_forms`, dan `medicine_manufacturers`.
- API masih memakai route `medicines`.
- Beberapa label UI masih memakai istilah Obat, seperti "Obat Terlaris" dan "Obat Expired".
- Beberapa setting masih memakai istilah `block_expired_medicine`.
- Prescription-related rule masih melekat pada klasifikasi produk tertentu.
- Form masih menampilkan field obat seperti nama generik, golongan, bentuk sediaan, dan wajib resep untuk semua product type.

### Bagian yang Hanya Membutuhkan Rename UI

- "Master Obat" menjadi "Master Produk".
- "Obat Terlaris" menjadi "Produk Terlaris".
- "Obat Expired" menjadi "Produk Expired".
- "Label Obat" menjadi "Label Produk" atau "Label Resep" sesuai konteks.
- "Golongan Obat" menjadi "Golongan Produk" pada master umum, dan "Golongan Obat" hanya pada section khusus obat.
- "Bentuk Sediaan" tetap dipakai untuk obat, tetapi dapat disembunyikan untuk Alkes/BMHP.
- Pesan API "Data obat berhasil diambil" dapat diganti menjadi "Data produk berhasil diambil" pada UI/API response berikutnya.

### Bagian yang Membutuhkan Conditional Validation

- `dosage_form_id` wajib hanya jika `product_type = medicine`.
- `medicine_group_id` wajib hanya jika produk membutuhkan golongan/regulasi khusus.
- `requires_prescription` hanya relevan untuk `product_type = medicine`.
- `batch_number` wajib hanya jika `uses_batch = true`.
- `expired_at` wajib hanya jika `uses_expiry = true`.
- Prescription policy hanya berlaku untuk obat.
- Klasifikasi antibiotik, OOT, prekursor, psikotropika, dan narkotika hanya boleh memicu rule resep untuk product type Medicine.

## Business Objective

Master Produk harus mampu menangani seluruh product type yang dijual apotek tanpa mengubah engine utama.

Produk yang harus didukung:

- Medicine.
- Medical Device.
- BMHP.
- Vitamin.
- Herbal.
- Cosmetic.
- Other.

Setiap product type harus dapat melalui flow yang sama:

Supplier -> Purchase -> Receive -> Inventory -> Pricing -> Sales -> Financial.

## Product Type

### Medicine

Produk obat, baik obat bebas, obat bebas terbatas, antibiotik, OOT, prekursor, psikotropika, narkotika, maupun obat resep.

Karakteristik:

- Dapat memiliki nama generik.
- Dapat memiliki bentuk sediaan.
- Dapat memiliki golongan obat.
- Dapat mewajibkan resep.
- Dapat terkena prescription policy.
- Biasanya memakai expired date.
- Biasanya memakai batch.

### Medical Device

Alat kesehatan yang dijual di apotek, seperti alat cek gula darah, termometer, tensimeter, masker medis, alat bantu pernapasan, dan produk sejenis.

Karakteristik:

- Tidak wajib memiliki nama generik.
- Tidak wajib memiliki bentuk sediaan.
- Tidak wajib terkena prescription policy.
- Dapat memakai batch jika dibutuhkan.
- Dapat memakai expired date jika produk memiliki masa berlaku.
- Dapat membutuhkan atribut tambahan seperti nomor izin edar, serial number, sterile, reusable, disposable, dan garansi.

### BMHP

Bahan Medis Habis Pakai, seperti kasa, spuit, jarum, infus set, alkohol swab, sarung tangan medis, dan sejenisnya.

Karakteristik:

- Tidak wajib memiliki nama generik.
- Tidak wajib memiliki bentuk sediaan.
- Tidak wajib terkena prescription policy.
- Umumnya memakai batch.
- Dapat memakai expired date.
- Dapat membutuhkan atribut sterile, disposable, material, ukuran, dan varian.

### Vitamin

Produk vitamin dan suplemen kesehatan yang dijual bebas atau mengikuti aturan tertentu.

Karakteristik:

- Tidak wajib prescription policy.
- Dapat memakai batch dan expired.
- Dapat memakai brand dan sub kategori.
- Dapat memakai margin khusus vitamin.

### Herbal

Produk herbal, jamu, atau fitofarmaka.

Karakteristik:

- Tidak wajib prescription policy kecuali ditandai manual.
- Dapat memakai batch dan expired.
- Dapat memakai brand, produsen, dan klasifikasi herbal.

### Cosmetic

Produk kosmetik atau personal care yang dijual di apotek.

Karakteristik:

- Tidak wajib prescription policy.
- Dapat memakai batch dan expired.
- Dapat memakai brand, barcode pabrik, dan klasifikasi kosmetik.

### Other

Produk lain yang belum masuk kategori di atas.

Karakteristik:

- Tidak wajib field obat.
- Tidak wajib prescription policy.
- Dapat mengikuti pricing, tax, inventory, purchase, dan sales engine yang sama.

## Field Classification

### Field Wajib untuk Semua Produk

Field berikut perlu dipertahankan sebagai field umum untuk semua product type:

- Kode Produk.
- Nama Produk.
- Barcode Internal.
- Barcode Pabrik.
- Brand.
- Sub Kategori.
- Kategori.
- Product Type.
- Klasifikasi.
- Unit Dasar.
- Unit Pembelian.
- Unit Penjualan.
- Multi Unit.
- Allow Fraction Sale.
- Supplier.
- Harga Beli.
- Harga Jual.
- Margin.
- Margin Mode.
- Tax Class.
- Cost Reference.
- Manual Cost Reference.
- Minimum Stock.
- Maximum Stock.
- Rack atau lokasi penyimpanan.
- Status.
- Notes.
- Batch, jika `uses_batch = true`.
- Expired, jika `uses_expiry = true`.

### Field Khusus Obat

Field berikut hanya relevan untuk product type Medicine:

- Nama Generik.
- Bentuk Sediaan.
- Golongan Obat.
- Wajib Resep.
- Antibiotik.
- OOT.
- Prekursor.
- Psikotropika.
- Narkotika.
- Prescription policy.
- Prescription item reference.
- Label resep.

### Field Khusus Alkes

Field berikut direkomendasikan untuk Alkes pada implementasi berikutnya. BA-001 tidak mewajibkan migration baru, sehingga field ini dapat dimulai sebagai metadata, notes, atau optional UI field bila belum ada kolom khusus.

- Nomor Izin Edar.
- Serial Number.
- Sterile.
- Reusable.
- Disposable.
- Garansi.
- Tipe alat.
- Ukuran alat.
- Brand dan produsen.

### Field Khusus BMHP

Field berikut direkomendasikan untuk BMHP:

- Sterile.
- Disposable.
- Material.
- Ukuran.
- Variant.
- Isi per kemasan.
- Kebutuhan poli atau tindakan.

### Field Khusus Vitamin, Herbal, Cosmetic, Other

Field tambahan yang mungkin relevan:

- Komposisi.
- Klaim produk.
- BPOM atau izin edar.
- Varian.
- Aroma atau ukuran kemasan.
- Brand.
- Produsen.

## Conditional Field

### Product Type = Medicine

Tampilkan field:

- Nama Generik.
- Bentuk Sediaan.
- Golongan Obat.
- Wajib Resep.
- Klasifikasi obat.
- Prescription-related helper.

Aktifkan behavior:

- Prescription policy.
- Warning produk wajib resep.
- Rule klasifikasi antibiotik/OOT/prekursor/psikotropika/narkotika.

### Product Type = Medical Device

Sembunyikan field:

- Nama Generik.
- Bentuk Sediaan.
- Wajib Resep.
- Golongan Obat khusus.

Tampilkan atau prioritaskan field:

- Brand.
- Produsen.
- Sub Kategori.
- Nomor izin edar, jika tersedia.
- Serial number, jika tersedia.
- Sterile/reusable/disposable, jika tersedia.
- Batch/expired sesuai flag produk.

### Product Type = BMHP

Sembunyikan field:

- Nama Generik.
- Bentuk Sediaan.
- Wajib Resep.

Tampilkan atau prioritaskan field:

- Material.
- Ukuran.
- Variant.
- Sterile.
- Disposable.
- Batch/expired sesuai flag produk.

### Product Type = Vitamin, Herbal, Cosmetic, Other

Sembunyikan field obat yang tidak relevan.

Tampilkan field umum:

- Brand.
- Kategori.
- Sub kategori.
- Produsen.
- Barcode.
- Unit.
- Batch/expired sesuai flag.
- Pricing dan tax.

## Conditional Validation

### Dosage Form

Rule saat ini:

- Wajib untuk semua produk.

Rule yang direkomendasikan:

- Wajib hanya jika `product_type = medicine`.
- Nullable untuk Medical Device, BMHP, Vitamin, Herbal, Cosmetic, dan Other.

### Medicine Group

Rule saat ini:

- Wajib untuk semua produk.

Rule yang direkomendasikan:

- Wajib untuk Medicine.
- Untuk non-obat dapat memakai default group generic seperti "Produk Umum" atau menjadi nullable bila implementasi berikutnya mengizinkan.

### Batch Number

Rule saat ini:

- Wajib pada Purchase, Opening Stock, dan Stock Adjustment.

Rule yang direkomendasikan:

- Wajib hanya jika `uses_batch = true`.
- Jika `uses_batch = false`, sistem dapat menyimpan batch default seperti `NO-BATCH` atau tidak meminta input batch pada UI, selama tetap kompatibel dengan backing table.

### Expired Date

Rule saat ini:

- Wajib pada Purchase, Opening Stock, dan Stock Adjustment.

Rule yang direkomendasikan:

- Wajib hanya jika `uses_expiry = true`.
- Jika `uses_expiry = false`, UI tidak perlu meminta expired date.
- Engine harus tetap dapat menyimpan nilai internal yang kompatibel bila database masih memerlukan tanggal.

### Prescription Rule

Rule saat ini:

- Berdasarkan `requires_prescription` dan classification antibiotik, OOT, prekursor, psikotropika, narkotika.

Rule yang direkomendasikan:

- Berlaku hanya jika `product_type = medicine`.
- Product type selain Medicine tidak boleh terkena prescription policy otomatis.
- Non-medicine hanya terkena rule resep jika secara eksplisit business owner mengaktifkan flag khusus pada produk tersebut pada future requirement.

### Nama Generik

Rule saat ini:

- Nullable.

Rule yang direkomendasikan:

- Tetap nullable.
- Ditampilkan hanya untuk Medicine.

### Tax Class

Rule saat ini:

- Wajib.

Rule yang direkomendasikan:

- Tetap wajib untuk semua product type.
- Tidak perlu perubahan engine.

### Unit dan Multi Unit

Rule saat ini:

- Unit dasar wajib.
- Unit pembelian dan penjualan dapat fallback ke unit dasar.

Rule yang direkomendasikan:

- Tetap berlaku untuk semua product type.
- Tidak perlu perubahan engine.

## UI / UX Adjustment

Terminologi yang perlu diselaraskan:

| Terminologi Saat Ini | Terminologi Rekomendasi |
| --- | --- |
| Master Obat | Master Produk |
| Obat Terlaris | Produk Terlaris |
| Obat Expired | Produk Expired |
| Obat Hampir Habis | Produk Hampir Habis |
| Label Obat | Label Produk atau Label Resep sesuai konteks |
| Data obat berhasil diambil | Data produk berhasil diambil |
| Blokir Obat Expired | Blokir Produk Expired |
| Golongan Obat | Golongan Produk pada master umum, Golongan Obat pada section Medicine |
| Bentuk Sediaan | Bentuk Sediaan hanya pada Medicine |

UI form Master Produk perlu dibagi menjadi section:

- Informasi Dasar Produk.
- Identitas dan Barcode.
- Klasifikasi Produk.
- Field Khusus Obat.
- Unit dan Konversi.
- Pricing dan Cost Reference.
- Tax.
- Inventory Policy.
- Supplier dan Purchase History.

Field khusus obat harus berada dalam section yang dapat disembunyikan ketika product type bukan Medicine.

## Purchase Flow Review

Purchase flow saat ini:

Supplier -> Purchase -> Receive -> Inventory -> Pricing -> Sales -> Financial.

Status: PASS/PARTIAL.

Flow bisnis tidak perlu diubah. Produk apa pun dapat dibeli, diterima, masuk stok, mencatat purchase history, memperbarui cost reference, dan memengaruhi pricing.

Penyesuaian yang dibutuhkan:

- Label item purchase harus konsisten memakai "Produk".
- `batch_number` dan `expired_at` harus mengikuti `uses_batch` dan `uses_expiry`.
- Insight harga dan supplier sudah dapat tetap dipakai untuk semua product type.
- Receive goods tetap menggunakan engine yang sama.

## Inventory Review

Status: PASS/PARTIAL.

Inventory Engine sudah dapat menangani semua product type karena berbasis:

- Branch.
- Warehouse.
- Product reference.
- Batch.
- Expired.
- Quantity.
- Unit conversion.
- Stock movement.

Penyesuaian yang dibutuhkan:

- Form input batch conditional terhadap `uses_batch`.
- Form input expired conditional terhadap `uses_expiry`.
- Label inventory memakai "Produk", bukan "Obat".
- Produk tanpa expiry tidak boleh dipaksa user memilih expired date secara operasional.

## Pricing Review

Status: PASS.

Pricing Engine sudah generic karena menggunakan:

- Cost Reference.
- Tax Engine.
- Margin.
- Rounding policy.
- Classification.
- Margin mode auto/override.

Tidak ada perubahan formula.

Tidak ada perubahan Pricing Engine.

Yang perlu dijaga:

- Margin default per classification tetap mendukung Alkes, BMHP, Herbal, Vitamin, Kosmetik, dan Produk Lainnya.
- Pricing simulation tetap memakai backend sebagai single source of truth.
- Frontend hanya menampilkan preview.

## Cost Reference Review

Status: PASS.

Cost Reference sudah generic karena sumbernya:

- Purchase History.
- Opening Stock.
- Manual Cost Reference.

Walaupun nama method dan foreign key masih memakai `medicine_id`, perilaku bisnisnya sudah mendukung produk secara umum.

Tidak diperlukan perubahan engine.

## Tax Review

Status: PASS.

Tax Engine sudah generic karena bekerja berdasarkan:

- Tax Class.
- Purchase tax policy.
- Sales tax policy.
- Supplier PKP.
- Include/exclude/none mode.

Tidak ada rule khusus obat di Tax Engine.

## Sales Review

Status: PASS/PARTIAL.

POS sudah memakai product cards dan product type. Produk non-obat dapat dijual selama:

- Produk aktif.
- Harga tersedia.
- Stok tersedia.
- Tidak expired jika uses expiry aktif.
- Tidak terkena prescription policy.

Penyesuaian yang dibutuhkan:

- Prescription rule harus dibatasi ke Product Type Medicine.
- Label internal seperti `is_free_medicine` sebaiknya hanya teknis dan tidak perlu tampil ke user.
- Field `medicine_id` tetap dipertahankan untuk backward compatibility.

## Business Rule

Business rule final BA-001:

1. Master Produk adalah domain bisnis utama.
2. `Medicine` tetap menjadi backing model teknis sampai ada major refactor terpisah.
3. Engine utama tidak diubah.
4. Product Type menentukan field yang tampil.
5. Product Type menentukan validation yang berlaku.
6. Prescription policy hanya berlaku untuk Medicine.
7. Batch wajib hanya untuk produk yang memakai batch.
8. Expired wajib hanya untuk produk yang memakai expiry.
9. Pricing, tax, cost reference, purchase, inventory, sales, dan financial tetap generic.
10. Rename database/model/API tidak dilakukan pada BA-001.

## Implementation Impact

### Low Impact

- Rename label UI dari Obat ke Produk.
- Update helper text.
- Update section title.
- Update datatable column label.
- Update dashboard/analytics label.
- Update wording toast dan response message.

Alasan:

- Tidak mengubah data.
- Tidak mengubah business engine.
- Tidak mengubah schema.

### Medium Impact

- Conditional field visibility pada form Master Produk.
- Conditional validation di request Master Produk, Purchase, Opening Stock, dan Stock Adjustment.
- Adjustment POS prescription warning agar hanya berlaku untuk Medicine.
- Update regression test untuk product type non-obat.

Alasan:

- Menyentuh request validation dan frontend behavior.
- Perlu regression test agar flow lama obat tetap aman.

### High Impact

- Rename table `medicines` menjadi `products`.
- Rename `medicine_id` menjadi `product_id`.
- Rename model `Medicine` menjadi `Product`.
- Rename API `/medicines` menjadi `/products`.

Status:

- Out of scope.
- Tidak direkomendasikan untuk BA-001.

Alasan:

- Risiko besar terhadap seluruh module.
- Akan menyentuh purchase, sales, inventory, prescription, return, report, API, tests, receipt, and financial references.
- Tidak diperlukan untuk kebutuhan bisnis saat ini.

## Implementation Plan

### Tahap 1 - UI dan Terminologi

Tujuan:

- Seluruh tampilan user-facing memakai istilah Produk.
- Istilah Obat hanya muncul pada section yang memang khusus Medicine.

Aktivitas:

- Update label analytics.
- Update label setting.
- Update label report.
- Update label receipt jika konteksnya generic.
- Update helper text Master Produk.
- Update toast dan response message user-facing.

Output:

- User melihat sistem sebagai Master Produk, bukan Master Obat.

### Tahap 2 - Conditional Validation

Tujuan:

- Validasi mengikuti product type dan inventory policy.

Aktivitas:

- `dosage_form_id` required only if Medicine.
- `batch_number` required only if uses batch.
- `expired_at` required only if uses expiry.
- Prescription validation only for Medicine.
- Non-Medicine dapat create, purchase, receive, opening stock, adjustment, dan sale tanpa field obat yang tidak relevan.

Output:

- Alkes/BMHP tidak dipaksa mengisi field obat.

### Tahap 3 - Conditional Form

Tujuan:

- Form lebih rapi dan sesuai konteks product type.

Aktivitas:

- Section khusus obat hanya tampil untuk Medicine.
- Section Alkes/BMHP menampilkan helper field yang relevan.
- Batch/expired input mengikuti toggle uses batch/uses expiry.
- Default field non-obat lebih ramah operasional.

Output:

- User tidak bingung melihat field obat saat membuat Alkes/BMHP.

### Tahap 4 - Regression Test

Tujuan:

- Menjamin engine lama tetap stabil.

Regression minimal:

- Create Medicine.
- Create Medical Device.
- Create BMHP.
- Purchase Medical Device.
- Purchase BMHP.
- Receive Medical Device.
- Opening Stock BMHP.
- Stock Adjustment non-expiry product.
- Sale Medical Device non-prescription.
- Sale Medicine wajib resep tetap mengikuti policy.
- Pricing simulation untuk Alkes/BMHP.
- Cost reference dari purchase history untuk Alkes/BMHP.
- Financial recording dari purchase/sale tetap benar.

## Acceptance Criteria

BA-001 dinyatakan selesai apabila:

- Master Produk mampu menangani Medicine, Medical Device, BMHP, Vitamin, Herbal, Cosmetic, dan Other.
- Tidak ada perubahan engine utama.
- Tidak ada perubahan database.
- Tidak ada perubahan architecture.
- Tidak ada rename table/model/API.
- Purchase tetap berjalan untuk semua product type.
- Receive tetap berjalan untuk semua product type.
- Inventory tetap berjalan untuk semua product type.
- Opening Stock tetap berjalan untuk semua product type.
- Pricing tetap berjalan untuk semua product type.
- Tax tetap berjalan untuk semua product type.
- Financial tetap berjalan untuk semua product type.
- Prescription rule hanya berlaku untuk Medicine.
- Batch required hanya jika product uses batch.
- Expired required hanya jika product uses expiry.
- UI memakai terminologi Produk secara konsisten.

## Risks and Mitigation

### Risk: Produk non-obat tetap terkena prescription policy

Mitigation:

- Batasi prescription policy ke `product_type = medicine`.
- Tambahkan regression test Medical Device dan BMHP non-prescription.

### Risk: Produk non-expiry tetap dipaksa mengisi expired date

Mitigation:

- Conditional validation berdasarkan `uses_expiry`.
- UI hide expired field jika false.
- Bila backing table masih membutuhkan tanggal, gunakan strategi internal yang konsisten tanpa meminta input user.

### Risk: Produk non-batch tetap dipaksa mengisi batch

Mitigation:

- Conditional validation berdasarkan `uses_batch`.
- UI hide batch field jika false.
- Bila backing table masih membutuhkan batch, gunakan internal default yang konsisten.

### Risk: Rename teknis terlalu besar

Mitigation:

- Jangan rename table/model/API pada BA-001.
- Pertahankan `Medicine` sebagai backing model.
- Gunakan istilah Produk pada user-facing layer.

## Non-Goals

BA-001 tidak bertujuan untuk:

- Mengubah Pricing Engine.
- Mengubah Cost Reference Engine.
- Mengubah Inventory Engine.
- Mengubah Purchase Engine.
- Mengubah Tax Engine.
- Mengubah Financial Engine.
- Rename database.
- Rename model.
- Rename API.
- Membuat migration baru.
- Membuat refactor arsitektur.

## Final Conclusion

Sistem saat ini tidak memerlukan refactor besar untuk menjadi Master Produk generic.

Business Adjustment sudah cukup karena:

- Product type sudah tersedia.
- Klasifikasi non-obat sudah tersedia.
- Pricing Engine sudah generic.
- Cost Reference Engine sudah generic.
- Inventory Engine sudah generic secara perilaku.
- Purchase dan Sales flow sudah dapat memakai produk non-obat.
- Naming teknis `Medicine` tidak menghambat operasional selama user-facing terminology diperbaiki.

Rekomendasi final:

- Lanjutkan BA-001 sebagai minor business adjustment.
- Fokus pada UI terminology, conditional form, conditional validation, dan regression test.
- Jangan melakukan rename database/model/API pada fase ini.
- Pertahankan engine yang sudah stabil.

Status akhir dokumen: READY FOR IMPLEMENTATION PLANNING.
