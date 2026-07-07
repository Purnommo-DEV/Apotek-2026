# Business Flow

Dokumen ini menjelaskan flow bisnis utama dari login sampai transaksi dan reporting.

## Daftar Isi

- [Login](#login)
- [Dashboard](#dashboard)
- [Master Data](#master-data)
- [Shift dan Kas](#shift-dan-kas)
- [Pembelian](#pembelian)
- [Penjualan POS](#penjualan-pos)
- [Stok](#stok)
- [Retur](#retur)
- [Pasien dan Klinik](#pasien-dan-klinik)
- [Resep](#resep)
- [Rekam Medis](#rekam-medis)
- [Membership dan Loyalty](#membership-dan-loyalty)
- [Promo](#promo)
- [Supplier Debt](#supplier-debt)
- [Patient Receivable](#patient-receivable)
- [Warehouse Transfer](#warehouse-transfer)
- [Reporting](#reporting)
- [Receipt](#receipt)
- [Barcode](#barcode)
- [QR Code](#qr-code)

## Login

Flow:

1. User membuka halaman login.
2. User memasukkan email, password, dan remember me bila diperlukan.
3. `AuthenticationService` memvalidasi kredensial.
4. Sistem menolak user inactive.
5. Sistem mencatat login history sukses/gagal.
6. Jika `force_password_change = true`, user diarahkan ke halaman ganti password.
7. Setelah login:
   - Role kasir diarahkan ke POS/sales.
   - Role non-kasir diarahkan ke dashboard.
8. Session timeout memantau idle activity.

## Dashboard

Flow:

1. User login dan diarahkan berdasarkan role.
2. Admin, supervisor, dan owner melihat dashboard operasional.
3. Sistem menampilkan ringkasan pendapatan, pasien, produk, dokter, supplier, stok, dan transaksi.
4. Chart menampilkan tren penjualan, pemeriksaan, pasien, produk, dan dokter.
5. Quick action menyesuaikan permission user.
6. Role kasir diarahkan ke dashboard kasir/POS dengan informasi shift, cash session, printer, dan transaksi harian.

## Master Data

Flow umum CRUD:

1. User membuka halaman modul.
2. DataTables memuat data server-side via AJAX.
3. User membuka modal tambah/edit/detail.
4. Form Request memvalidasi input.
5. Service membuat/memperbarui data.
6. Kode otomatis dibuat jika field code kosong.
7. Response JSON dikembalikan.
8. Toastr menampilkan feedback dan DataTables reload.

Modul master:

- Cabang.
- User.
- Role dan permission.
- Dokter.
- Apoteker.
- Supplier.
- Produk dan support master.
- Shift.
- Warehouse.
- Membership level.
- Promotion.

## Shift dan Kas

Flow shift:

1. Admin/kasir membuka sesi shift untuk branch dan tanggal.
2. Shift session terkait user dan apoteker bila ada.
3. Sesi shift menjadi referensi absensi, kas, dan transaksi.
4. Shift ditutup setelah operasional selesai.

Flow kas:

1. Kasir membuka cash session dengan kas awal.
2. Penjualan cash akan menambah expected cash.
3. Jika sale void, expected cash dikurangi sesuai metode pembayaran cash.
4. Kasir menutup kas dengan actual cash.
5. Sistem menghitung variance.
6. Supervisor approve/reject closing cash.

## Pembelian

Flow:

1. User membuat purchase order draft.
2. User memilih branch, supplier, tanggal, dan item produk.
3. Item berisi unit, batch, expired date, quantity, harga, diskon, pajak.
4. `PurchaseService` menghitung subtotal, tax, discount, grand total.
5. Purchase dapat diedit selama draft.
6. Saat receive:
   - Sistem membuat/menambah `medicine_stocks`.
   - Sistem membuat `stock_movements` tipe purchase.
   - Status menjadi received.
   - Supplier debt dapat dibuat dari purchase sesuai kebutuhan bisnis.

## Penjualan POS

Flow:

1. Kasir membuka halaman POS.
2. Kasir scan barcode atau mencari produk.
3. Kasir memilih unit jual dan quantity.
4. Sistem mengonversi quantity ke base unit.
5. Sistem mengambil batch berdasarkan FEFO.
6. Sistem menghitung discount, promo, tax, grand total.
7. Kasir memilih payment method:
   - Cash.
   - QRIS.
   - Debit.
   - Credit.
   - Transfer.
   - Mixed/split payment.
8. `SaleService` membuat sale, sale_items, sale_payments.
9. Stok berkurang dan `stock_movements` dibuat.
10. Cash session expected cash diperbarui jika ada cash payment.
11. Loyalty point diberikan jika pasien memiliki membership aktif.
12. Patient receivable dibuat jika pembayaran kredit/kurang bayar.
13. Receipt dapat dicetak melalui Receipt Engine.

Void sale:

1. User dengan permission delete/void memberi alasan.
2. Sistem mengembalikan stok.
3. Cash expected dikurangi jika perlu.
4. Loyalty point yang berasal dari sale dibalik.
5. Status sale menjadi void.

## Stok

Flow adjustment:

1. User memilih branch, warehouse, produk, batch, expired date.
2. User memilih tipe adjustment in/out/correction.
3. Sistem mencari atau membuat stock batch.
4. Quantity berubah.
5. Stock movement dicatat.

Flow stock opname:

1. User membuat dokumen opname.
2. User memasukkan counted quantity.
3. Sistem membandingkan system quantity dan counted quantity.
4. Difference dibuat pada detail opname.
5. Stock movement dicatat bila diperlukan.

FEFO:

1. Sale memilih batch dengan expired date paling dekat.
2. Jika batch pertama tidak cukup, sistem melanjutkan ke batch berikutnya.
3. Setiap batch yang digunakan dicatat pada sale item dan stock movement.

## Retur

Retur penjualan:

1. User membuat return order tipe sale.
2. Sistem mengambil referensi sale dan sale item.
3. Saat approve, stok bertambah kembali.
4. Status return berubah approved.

Retur pembelian:

1. User membuat return order tipe purchase.
2. Sistem mengambil referensi purchase item.
3. Saat approve, stok berkurang.
4. Status return berubah approved.

Reject:

- Return order dapat ditolak dengan approval notes.

## Pasien dan Klinik

Flow pasien:

1. Admin membuat pasien.
2. Nomor rekam medis dibuat otomatis jika kosong.
3. Kunjungan pasien dibuat per branch dan tanggal.
4. Pasien dapat masuk ke antrian.

Flow antrian:

1. Queue number dibuat berdasarkan branch, dokter, shift, dan tanggal.
2. Status: waiting -> called -> serving -> finished.
3. Queue dapat skipped, recalled, atau cancelled.

## Pemeriksaan

Flow:

1. Dokter/admin membuat pemeriksaan dari patient visit/queue.
2. Input subjective complaint, disease history, allergy, vital signs.
3. Input diagnosis, ICD, treatment plan, medication plan, control plan.
4. Pemeriksaan dapat diupdate selama belum completed.
5. Saat completed:
   - Status menjadi completed.
   - Queue terkait dapat menjadi finished.
   - Resep dapat dibuat dari pemeriksaan.

## Resep

Flow:

1. Resep dibuat manual atau dari pemeriksaan.
2. Resep berisi pasien, dokter, apoteker, item obat/produk, dosis, aturan pakai, durasi, quantity.
3. Apoteker memverifikasi resep.
4. Resep yang verified dapat menghasilkan sale draft.
5. POS menggunakan draft untuk membuat sale.

## Rekam Medis

Flow:

1. Rekam medis menampilkan summary pasien.
2. Timeline menggabungkan visit, examination, prescription, dan attachment.
3. Attachment dapat diupload dengan kategori.
4. Attachment dapat diupdate atau diarsipkan.
5. Medical record audit mencatat aktivitas penting.

## Membership dan Loyalty

Membership:

1. Admin membuat membership level.
2. Pasien didaftarkan sebagai member.
3. Member number dibuat otomatis.
4. Perubahan status/level dicatat pada membership history.

Loyalty:

1. Sale untuk pasien member menghasilkan point.
2. Point dicatat pada `loyalty_point_transactions`.
3. Balance membership diperbarui.
4. Level dapat tersinkron berdasarkan point.
5. Point expired dapat diproses massal.

## Promo

Flow:

1. Admin membuat promotion dengan scope branch/category/supplier/product.
2. Promotion memiliki tanggal mulai/akhir, minimum purchase, limit, dan type.
3. Saat sale, `PromotionService` memvalidasi promo usable.
4. Sistem menghitung diskon percent, nominal, atau buy X get Y.
5. Usage count naik ketika sale berhasil.

## Supplier Debt

Flow:

1. Hutang supplier dibuat manual atau dari purchase invoice.
2. Sistem menghitung due date berdasarkan term days.
3. Payment mengurangi remaining amount.
4. Status berubah unpaid, partial, paid, overdue sesuai pembayaran dan due date.

## Patient Receivable

Flow:

1. Piutang pasien dibuat manual atau otomatis dari sale kredit/kurang bayar.
2. Sistem menyimpan amount, paid_amount, remaining_amount, due_date.
3. Payment mengurangi remaining amount.
4. Status berubah unpaid, partial, paid, overdue.

## Warehouse Transfer

Flow:

1. User membuat transfer dari source warehouse ke destination warehouse.
2. Status awal requested.
3. Approver approve atau reject.
4. Saat shipped, stok source berkurang.
5. Saat received, stok destination bertambah.
6. Setiap perubahan stok dicatat pada stock movements.

## Reporting

Flow:

1. User membuka report/analytics.
2. User memilih filter date range dan branch.
3. Service menghitung summary sales, purchases, stock, prescription, examination, low stock, near expiry.
4. DataTables memuat detail report.
5. Export dapat menghasilkan CSV, Excel HTML, atau PDF sesuai fitur.

## Receipt

Flow:

1. Setelah transaksi dibuat, user menjalankan print atau reprint.
2. Frontend membaca printer config.
3. ReceiptService membangun document array.
4. Template receipt dirender.
5. User memilih Browser Print, PDF, Thermal, Network Print, atau Reprint.
6. Aktivitas print dicatat pada audit log.
7. Sistem menampilkan status berhasil/gagal.

## Barcode

Flow:

1. Produk memiliki barcode internal dan barcode pabrik.
2. Jika barcode internal kosong, sistem dapat membuat barcode otomatis.
3. POS menerima input scanner pada search field.
4. Jika barcode match satu produk, produk masuk cart.
5. Jika barcode tidak ditemukan, user mendapat feedback jelas.
6. Barcode produk digunakan untuk inventory dan POS.

## QR Code

Flow:

1. ReceiptService membuat payload preview receipt.
2. QR Code dibuat sebagai PNG data URI untuk PDF dan SVG fallback.
3. QR ditempatkan pada footer receipt.
4. User dapat scan QR untuk membuka referensi receipt/preview sesuai route dan permission.
