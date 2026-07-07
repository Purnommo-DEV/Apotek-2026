# POS Guideline

Dokumen ini menjelaskan standar POS untuk kasir apotek dan klinik.

## Daftar Isi

- [Tujuan POS](#tujuan-pos)
- [Layout POS](#layout-pos)
- [Flow Kasir](#flow-kasir)
- [Fullscreen POS](#fullscreen-pos)
- [Search dan Barcode](#search-dan-barcode)
- [QR Code](#qr-code)
- [Cart](#cart)
- [Multi Unit](#multi-unit)
- [Split Payment](#split-payment)
- [Shortcut Keyboard](#shortcut-keyboard)
- [Auto Focus](#auto-focus)
- [Dashboard Kasir](#dashboard-kasir)
- [Print Integration](#print-integration)
- [UX Kasir](#ux-kasir)

## Tujuan POS

POS dirancang untuk transaksi cepat, minim klik, dan aman terhadap kesalahan stok/pembayaran. POS harus nyaman digunakan kasir sepanjang hari.

## Layout POS

Area utama:

- Search/scan area.
- Product result.
- Cart.
- Payment summary.
- Customer/patient selector.
- Prescription draft selector.
- Quick actions.
- Print and reprint actions.

Prioritas layout:

1. Input scan/search selalu mudah dijangkau.
2. Cart selalu terlihat.
3. Total bayar dan kembalian jelas.
4. Payment action terlihat tanpa scroll berlebihan.

## Flow Kasir

1. Kasir login.
2. Kasir diarahkan ke POS.
3. Kasir memastikan shift dan cash session aktif.
4. Kasir scan barcode atau mencari produk.
5. Produk masuk cart.
6. Kasir mengatur quantity, unit, discount, tax jika diizinkan.
7. Kasir memilih pasien jika transaksi terkait pasien/member/resep.
8. Kasir memilih promo jika ada.
9. Sistem menghitung total.
10. Kasir memilih metode pembayaran.
11. Sistem menyimpan sale.
12. Receipt tampil dan dapat dicetak.

## Fullscreen POS

- POS dapat digunakan sebagai layar kerja utama kasir.
- Sidebar dan elemen administrasi harus minim mengganggu transaksi.
- Area search, cart, dan payment tetap mudah dijangkau.
- Status shift, kas, dan printer harus terlihat.
- Layout tetap stabil saat cart bertambah.

## Search dan Barcode

Input harus mendukung:

- Barcode internal.
- Barcode pabrik.
- Nama produk.
- Kode produk.
- Generic name.
- Brand/manufacturer bila tersedia.

Rules:

- Search harus cepat dan tidak mengganggu typing.
- Scan barcode harus langsung menambah item bila match unik.
- Jika match banyak, tampilkan pilihan produk.
- Jika stok tidak cukup, tampilkan error jelas.

## QR Code

QR Code digunakan pada receipt.

- POS membuka receipt preview yang berisi QR Code.
- QR Code receipt mengarah ke referensi preview.
- QR tidak menggantikan product barcode scanner.
- QR receipt tampil setelah transaksi berhasil dan saat reprint.

## Cart

Cart menampilkan:

- Nama produk.
- Batch/expired bila relevan.
- Unit.
- Quantity.
- Harga.
- Diskon.
- Pajak.
- Subtotal.
- Catatan item.

Rules:

- Quantity dan unit dapat diedit.
- Kolom uang rata kanan.
- Item out of stock tidak boleh checkout.
- Perubahan cart menghitung total realtime.
- Delete item harus mudah tetapi tidak rawan salah klik.

## Multi Unit

Rules:

- Produk dapat dijual dengan unit selling atau unit terkecil bila `allow_fraction_sale = true`.
- Semua quantity dikonversi ke base unit untuk stok.
- UI menampilkan unit transaksi agar kasir paham yang dijual.
- Validation menolak unit yang tidak valid untuk produk.

## Split Payment

Payment method:

- Cash.
- QRIS.
- Debit.
- Credit.
- Transfer.
- Mixed.

Rules:

- Mixed payment dapat memiliki beberapa baris pembayaran.
- Jumlah pembayaran harus sama atau lebih besar dari grand total sesuai rule.
- Kembalian hanya relevan untuk cash.
- Reference number wajib untuk metode non-cash bila business rule mengharuskan.

## Shortcut Keyboard

Shortcut yang direkomendasikan:

- Fokus search/scan.
- Tambah quantity.
- Kurangi quantity.
- Hapus item.
- Buka payment.
- Submit payment.
- Print receipt.
- Clear cart.

Catatan:

- Shortcut harus tidak konflik dengan browser umum.
- Shortcut harus tidak tersembunyi sebagai satu-satunya cara menjalankan action.

## Auto Focus

Rules:

- Setelah item masuk cart, fokus kembali ke search.
- Setelah payment sukses, fokus kembali ke search untuk transaksi berikutnya.
- Modal payment fokus pada nominal bayar.
- Error validation fokus ke field pertama yang error.

## Dashboard Kasir

Role kasir melihat informasi ringkas:

- Shift aktif.
- Cash session aktif.
- Total transaksi hari ini.
- Penjualan hari ini.
- Status printer.
- Quick action POS, resep, antrian, kas.

Kasir tidak boleh melihat:

- User management.
- Role/permission.
- System setting sensitif.
- Laporan owner.

## Print Integration

POS terhubung ke Receipt Engine:

- Browser Print.
- Save as PDF.
- Thermal template 58mm/80mm.
- Network Print.
- Reprint.
- Multi copy.
- Printer status.
- Print activity audit.

Rules:

- Button print disable saat proses.
- Loading tampil selama print.
- Toast success/error wajib.
- Reprint memakai dialog copy/printer/template.

## UX Kasir

- Minim modal yang tidak perlu.
- Error harus spesifik: stok kurang, cash session belum dibuka, resep belum verified, pembayaran kurang.
- Total dan kembalian harus besar dan mudah dibaca.
- Jangan reload page setelah transaksi berhasil.
- Hindari double submit.
- Semua nominal input menggunakan format ribuan realtime.
