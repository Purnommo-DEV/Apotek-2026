# ERP-SIM-001 Laporan Simulasi Bisnis Langsung Otonom Enterprise

## Kontrol Dokumen

| Bidang | Nilai |
|---|---|
| Produk | Enterprise ERP v2.0.0 |
| ID simulasi | ERP-SIM-001 |
| Tanggal eksekusi | 16 Juli 2026 |
| Periode bisnis | 12-16 Juli 2026 |
| Lingkungan | Lokal, `APP_ENV=local` |
| Basis data | MySQL `apotek_2026_db` |
| PHP | 8.3.31 |
| Laravel | 12.62.0 |
| Status akhir | **PASS** |

## 1. Ringkasan Eksekutif

Simulasi bisnis langsung otonom telah diselesaikan secara menyeluruh terhadap implementasi aplikasi aktual. Basis data direset menggunakan `migrate:fresh`, hanya seeder sistem/referensi wajib yang dijalankan, dan seluruh data bisnis dibuat melalui route, controller, Form Request, policy, serta service aplikasi yang terautentikasi.

Simulasi mencakup master data, procurement, penerimaan barang, invoice dan pembayaran supplier, stok awal, lima hari operasional, penjualan POS, piutang, penutupan kas dan shift, penyesuaian dan opname stok, transfer antarcabang, retur pelanggan, retur supplier, keuangan, kegagalan terkendali, idempotensi, pemulihan koneksi, konkurensi, penyegaran browser, backup, restore, dan regresi penuh.

Hasil teknis akhir:

| Gerbang mutu | Hasil |
|---|---|
| Alur kerja bisnis | PASS |
| Integritas data | PASS, 29/29 pemeriksaan |
| Rekonsiliasi ledger stok | PASS, 0 ketidaksesuaian |
| Ketertelusuran keuangan | PASS |
| Konkurensi | PASS, 1.994 percobaan |
| Backup dan restore | PASS |
| Smoke test browser | PASS |
| Regresi PHP penuh | PASS, 468 test / 3.807 assertion |
| Build produksi Vite | PASS |
| `git diff --check` | PASS |

## 2. Batas Eksekusi

Simulasi hanya dijalankan secara lokal dan tidak mengakses lingkungan production. `phpunit.xml` menggunakan SQLite in-memory untuk suite regresi penuh, sehingga eksekusi regresi tidak mengubah basis data simulasi MySQL yang telah terisi.

Tidak ada seeder transaksi yang digunakan. Seeder yang dijalankan hanya:

- `PermissionSeeder`
- `RoleSeeder`
- `BusinessAdjustmentSeeder`
- `DocumentNumberSettingSeeder`

Administrator bootstrap dibuat hanya sebagai data autentikasi/sistem lokal. Seluruh cabang, pengguna operasional, gudang, pemetaan, master produk, supplier, pasien, transaksi, persetujuan, pergerakan stok, pembayaran, retur, dan biaya dibuat melalui alur kerja aplikasi.

## 3. Data Awal

Alur kerja menghasilkan baseline operasional berikut:

| Data | Jumlah | Keterangan |
|---|---:|---|
| Cabang | 2 | Surabaya dan Sidoarjo |
| Pengguna | 8 | Administrator dan tujuh peran operasional |
| Gudang | 3 | Gudang pusat dan dua gudang cabang |
| Supplier | 3 | Distributor farmasi aktif |
| Pasien/pelanggan | 3 | Pelanggan aktif dengan identitas lengkap |
| Produk | 8 | Obat, vitamin, herbal, BMHP, dan alat kesehatan |
| Master pendukung produk | 18 | Kategori, grup, bentuk, satuan, dan produsen |
| Apoteker | 1 | Riwayat SIP aktif sampai 2030 |

Aktor operasional meliputi purchasing, warehouse/admin cabang, finance/admin pusat, kasir, supervisor, owner, dan apoteker. Cakupan cabang dan izin peran tetap aktif pada setiap request.

## 4. Operasi Multi-Hari

Empat hari operasional historis dan satu hari operasional berjalan dieksekusi pada 12 sampai 16 Juli 2026.

Pada setiap hari historis, aplikasi membuka shift, membuka sesi kas, memproses 25 penjualan QRIS, menutup kas, menyetujui rekonsiliasi, dan menutup shift. Hari berjalan menambahkan skenario pembayaran tunai, campuran, kredit, void, penukaran, retur, dan keuangan.

Status operasional akhir:

| Data | Jumlah | Status akhir |
|---|---:|---|
| Sesi shift | 5 | 5 `closed` |
| Sesi kas | 5 | 5 `approved` |
| Selisih kas hari utama | Kurang Rp500 | Terdokumentasi dan disetujui |

Pembukaan shift dan kas duplikat ditolak dengan HTTP 422 tanpa efek samping.

## 5. Simulasi Procurement

Siklus procurement menggunakan alur kerja aktual Purchase Request, Purchase Order, Goods Receiving, invoice supplier, dan pembayaran supplier.

| Skenario | Hasil |
|---|---|
| Purchase Request utama | Disetujui dan dikonversi menjadi PO |
| Purchase Request tidak mendesak | Ditolak beserta alasan |
| Draf Purchase Request | Dibatalkan |
| Pengajuan PR dan PO duplikat | Ditolak tanpa dokumen ganda |
| Purchase Order | Disetujui, dipesan, dan `fully_received` |
| Goods Receiving parsial | Selesai |
| Goods Receiving akhir | Selesai dengan keputusan eksplisit kelebihan lima unit |
| Batch penerimaan kedaluwarsa | Ditolak |
| Barang penerimaan rusak | Ditolak |
| Kelebihan penerimaan tanpa konfirmasi | Ditolak |
| Identitas invoice supplier tidak sesuai | Ditolak |
| Invoice supplier | 2 lunas, outstanding Rp0 |
| Pembayaran supplier | 2 lunas, 1 dibayar sebagian, 1 draf dibatalkan |

Invoice pertama dibayar dalam dua tahap. Invoice kedua memiliki draf pembayaran yang dibatalkan lalu diganti dengan pembayaran valid. Tidak ada outstanding invoice yang tersisa.

## 6. Penjualan, POS, dan Piutang

Data penjualan akhir memuat 106 transaksi dan 108 baris penjualan:

| Skenario | Hasil |
|---|---|
| Volume POS | 100 penjualan QRIS selama empat hari |
| Penjualan tunai | Lunas |
| Pembayaran campuran tunai dan QRIS | Lunas dengan pembagian tepat |
| Penjualan kredit dengan uang muka | Penjualan lunas dan piutang terbentuk |
| Pembayaran piutang berlebih | Ditolak |
| Pembayaran piutang parsial | Diterima |
| Pelunasan piutang | Lunas, sisa Rp0 |
| Void penjualan | Dibatalkan dan stok dipulihkan |
| Penjualan penukaran | Lunas dan terhubung ke retur pelanggan |
| Replay idempoten | Penjualan yang sama dikembalikan, satu record basis data |
| Penjualan dengan kekurangan stok ekstrem | Ditahan untuk persetujuan, lalu ditolak |

Status akhir penjualan adalah 105 `paid` dan 1 `voided`. Request kekurangan stok yang ditolak tidak membuat penjualan maupun stok negatif.

## 7. Persediaan

Lima dokumen stok awal dibuat untuk Oralit, Povidone Iodine, masker, termometer, dan produk herbal. Operasi persediaan kemudian mencakup:

- Konsumsi FEFO dari batch yang diterima.
- Penyesuaian stok dengan dokumen sumber yang valid.
- Penolakan penyesuaian tanpa referensi dan alasan.
- Penolakan penyesuaian keluar melebihi stok tersedia.
- Stok opname dengan selisih dua unit dan persetujuan supervisor.
- Transfer antarcabang dari Surabaya ke Sidoarjo.
- Pemulihan stok retur pelanggan setelah inspeksi.
- Pengurangan stok retur supplier hanya setelah penyelesaian.

Metrik persediaan akhir:

| Metrik | Nilai |
|---|---:|
| Snapshot stok | 14 |
| Pergerakan stok | 126 |
| Stok negatif | 0 |
| Ketidaksesuaian snapshot terhadap ledger | 0 |
| Pergerakan bersih transfer | 0 |
| Persetujuan stok tertunda | 0 |

## 8. Manajemen Retur

### Retur Pelanggan

`RT-SIM-CUSTOMER-001` dibuat dari invoice lunas dengan transaksi penukaran terpisah yang juga lunas. Checklist dokumen lengkap dinyatakan lulus, persetujuan oleh pembuat sendiri dilarang, apoteker menyetujui retur, dan inspeksi fisik mengklasifikasikan barang sebagai `LAYAK_JUAL`. Posting persediaan dan pembuatan registri dokumen menyelesaikan siklusnya.

Penjualan asal tidak dapat lagi di-void setelah retur selesai. Nilai barang penukaran lebih tinggi dan selisih Rp16.090 dicatat oleh alur settlement yang sudah ada.

### Retur Supplier

`RT-SIM-SUPPLIER-001` dibuat dari item Goods Receiving aktual. Retur melewati pengajuan, persetujuan supervisor, pengiriman kurir, penerimaan supplier, registrasi credit note, penolakan replay, dan posting stok akhir. `CN-SIM-SUPPLIER-001` dibuat satu kali senilai Rp6.750 dan retur supplier selesai dengan kredit yang telah diselesaikan.

Kedua retur berstatus `completed`; tidak ada persetujuan retur yang masih tertunda.

## 9. Keuangan dan Audit

Simulasi menghasilkan 118 record keuangan. Setiap penjualan memiliki ketertelusuran finansial, invoice supplier tidak memiliki saldo outstanding, piutang pasien telah lunas, dan biaya listrik operasional tercatat tepat satu kali meskipun dilakukan replay idempoten.

Basis data akhir memuat 1.427 audit log setelah validasi HTTP pasca-restore. Event wajib untuk persetujuan retur pelanggan, inspeksi, posting persediaan, retur supplier, keuangan, dan registri dokumen tersedia.

## 10. Skenario Kegagalan dan Pemulihan

Jalur penolakan terkendali mencakup dokumen duplikat, transisi siklus yang tidak valid, penerimaan barang kedaluwarsa dan rusak, kelebihan penerimaan tanpa konfirmasi, ketidaksesuaian invoice, pembayaran piutang berlebih, stok tidak cukup, transfer batch duplikat, sumber penyesuaian tidak tersedia, percobaan stok negatif, persetujuan diri sendiri, credit note duplikat, dan void setelah retur.

Aplikasi juga pulih setelah pemutusan koneksi basis data secara terkendali. Request dashboard owner sesudahnya mengembalikan HTTP 200.

Validasi browser terhadap `http://127.0.0.1:8099` memastikan:

- POS dimuat dan tetap dapat digunakan setelah refresh.
- Kedua nomor retur simulasi tampil di tabel sebelum dan sesudah reload.
- Dashboard dimuat setelah restore basis data.
- Konteks cabang aktif tetap tersedia.
- Log diagnostik browser tidak memuat error.

## 11. Hasil Konkurensi

Harness konkurensi MySQL yang terisolasi mengeksekusi 1.994 percobaan dalam 12 fase. Harness membuat dan menghapus basis data temporernya sendiri serta tidak mengubah `apotek_2026_db`.

| Fase | Percobaan | Berhasil | Konflik terkendali | Tidak tertangani |
|---|---:|---:|---:|---:|
| Pembuatan PR | 150 | 150 | 0 | 0 |
| Baris stok baru | 300 | 300 | 0 | 0 |
| Idempotensi biaya | 500 | 500 | 0 | 0 |
| Urutan dokumen | 1.000 | 1.000 | 0 | 0 |
| Kontensi stok POS | 10 | 5 | 5 | 0 |
| Replay idempotensi POS | 20 | 20 | 0 | 0 |
| Persetujuan stok tepat sekali | 4 | 1 | 3 | 0 |
| Konflik optimistik PR | 2 | 1 | 1 | 0 |
| Penerimaan PO tepat sekali | 2 | 1 | 1 | 0 |
| Alokasi retur supplier | 2 | 1 | 1 | 0 |
| Retur pelanggan tepat sekali | 2 | 1 | 1 | 0 |
| Alokasi credit note | 2 | 1 | 1 | 0 |

Hasil integritas adalah PASS dengan nol stok negatif, ketidaksesuaian aritmetika pergerakan, idempotensi belum selesai, nomor dokumen duplikat, saldo kredit negatif, maupun alokasi retur berlebih.

## 12. Simulasi Backup dan Restore

Recovery set lengkap dibuat menggunakan perintah sistem yang telah diimplementasikan:

| Bidang | Nilai |
|---|---|
| Berkas | `recovery-set-ba2e5e25-400f-482a-ae01-53ff377e68b2.zip` |
| Status | `completed` |
| SHA-256 | `828b551aa3a4ef112dbae37f9eac6256a46ee9549d0f9242bf35de917f3a8e74` |
| Verifikasi | PASS |

Setelah backup, `RECOVERY-SENTINEL-001` dibuat melalui alur keuangan. Restore dieksekusi dengan `system:backup-restore`; jumlah sentinel kembali dari satu menjadi nol. `system:recovery-reconcile` melaporkan nol jurnal restore, nol attachment tertunda, dan nol operasi pemulihan yang belum selesai. Verifier 29 pemeriksaan kembali PASS dengan metrik yang sama seperti sebelum backup.

Recovery set terverifikasi tetap tersedia di `storage/app/private/backups/`.

## 13. Cacat yang Ditemukan dan Diperbaiki

### SIM-FIX-001 Otorisasi Persetujuan Purchase Order

Peran supervisor memiliki `purchases.approve`, tetapi route dan controller persetujuan PO mensyaratkan `purchases.edit`. Kondisi ini menghasilkan HTTP 403 bagi approver bisnis yang sah.

Route, otorisasi controller, kapabilitas datatable, dan `PurchaseOrderPolicy::approve` sekarang konsisten menggunakan `purchases.approve` dengan akses cabang. Regresi terfokus: 1 test, 4 assertion, PASS.

### SIM-FIX-002 Sinkronisasi Persetujuan Retur Supplier

Persetujuan langsung retur supplier memindahkan retur ke status berikutnya, tetapi meninggalkan baris `approval_requests` terkait dalam status `pending`. Proses approve dan reject kini memperbarui persetujuan tertaut secara atomik bersama transisi retur. Satu baris lokal yang terbentuk sebelum patch direkonsiliasi berdasarkan approver dan timestamp aktual retur.

Regresi terfokus: 2 test, 39 assertion, PASS.

Kedua perbaikan tidak menambahkan migration, perubahan skema, engine baru, maupun API publik.

## 14. Gerbang Mutu

| Verifikasi | Hasil |
|---|---|
| Lint harness simulasi | PASS |
| Lint berkas PHP yang berubah | PASS |
| Verifier integritas simulasi | PASS, 29/29 |
| Regresi terfokus persetujuan PO | PASS |
| Regresi terfokus retur supplier | PASS |
| Suite test penuh | PASS, 468 test / 3.807 assertion |
| Harness konkurensi | PASS |
| Verifikasi backup | PASS |
| Restore dan rekonsiliasi | PASS |
| Smoke test dan refresh browser | PASS |
| Build produksi Vite | PASS, 88 modul |
| `git diff --check` | PASS |

Vite melaporkan peringatan optimasi non-blocking karena chunk utama JavaScript ter-minify berukuran 817,70 kB. Build selesai dengan sukses dalam 14,46 detik. Hal ini merupakan peluang code-splitting di masa depan, bukan kegagalan fungsional.

## 15. Berkas yang Ditambah atau Diubah oleh ERP-SIM-001

- `tests/Simulation/LiveBusinessSimulation.php`
- `tests/Simulation/VerifyLiveBusinessSimulation.php`
- `app/Policies/PurchaseOrderPolicy.php`
- `app/Http/Controllers/Master/PurchaseController.php`
- `app/Services/Master/ReturnOrderService.php`
- `routes/master.php`
- `tests/Feature/PurchaseTest.php`
- `tests/Feature/ReturnOrderTest.php`
- `PROJECT_BASELINE/AUDIT/ERP-SIM-001_ENTERPRISE_AUTONOMOUS_LIVE_BUSINESS_SIMULATION_REPORT.md`

## 16. Kondisi Data Akhir

Basis data MySQL lokal sengaja dibiarkan tetap terisi dan siap diperiksa. Metrik akhir yang telah diverifikasi adalah:

| Metrik | Nilai |
|---|---:|
| Penjualan | 106 |
| Item penjualan | 108 |
| Snapshot stok | 14 |
| Pergerakan stok | 126 |
| Record keuangan | 118 |
| Audit log | 1.427 |
| Request persetujuan | 6 |
| Persetujuan tertunda | 0 |
| Perkiraan ukuran basis data | 13.008.896 byte |

## 17. Keputusan Akhir

**ERP-SIM-001 STATUS: PASS**

Enterprise ERP v2.0.0 telah lulus simulasi bisnis lokal otonom, verifikasi integritas, uji konkurensi, simulasi backup-restore, validasi browser, build produksi, dan suite regresi penuh yang diminta. Implementasi secara teknis siap dilanjutkan sebagai kandidat rilis di bawah kontrol deployment dan go-live formal. Penerimaan infrastruktur eksternal serta integrasi pihak ketiga tetap menjadi tanggung jawab tahap deployment dan tidak dinyatakan sebagai bukti production oleh simulasi lokal ini.
