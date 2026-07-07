# System Overview

Dokumen ini adalah ringkasan utama Sistem Apotek + Klinik Multi Cabang. Developer baru dapat membaca dokumen ini untuk memahami gambaran sistem sebelum masuk ke dokumen teknis lain.

## Daftar Isi

- [Gambaran Sistem](#gambaran-sistem)
- [Arsitektur](#arsitektur)
- [Modul](#modul)
- [Hak Akses](#hak-akses)
- [Alur Bisnis Utama](#alur-bisnis-utama)
- [Struktur Data](#struktur-data)
- [Hubungan Antar Modul](#hubungan-antar-modul)
- [UI/UX](#uiux)
- [POS](#pos)
- [Receipt Engine](#receipt-engine)
- [API](#api)
- [Struktur Pengembangan](#struktur-pengembangan)

## Gambaran Sistem

Sistem Apotek + Klinik Multi Cabang adalah aplikasi enterprise untuk mengelola operasional apotek dan klinik secara terpadu. Aplikasi menangani master data, stok, transaksi pembelian dan penjualan, POS, pasien, antrian, pemeriksaan, rekam medis, resep, kas, shift, membership, promo, hutang/piutang, warehouse, laporan, API, dan pencetakan struk.

Karakter sistem:

- Multi cabang.
- Multi gudang.
- Role dan permission granular.
- Workflow klinik dan apotek terhubung.
- Stok berbasis produk, batch, expired date, unit conversion, dan FEFO.
- POS modern untuk kasir.
- Receipt Engine terpusat.
- Formatter global mengikuti system setting.

## Arsitektur

Aplikasi menggunakan arsitektur Laravel modular:

```text
Route
  -> Middleware
  -> Controller
  -> Form Request
  -> Service Layer
  -> Eloquent Model
  -> Database
  -> View/JSON/PDF/File Response
```

Prinsip:

- Controller tipis.
- Business logic berada di service.
- Validation berada di Form Request.
- Authorization berada di middleware dan policy.
- Formatting berada di helper/FormatterService.
- Numbering berada di DocumentNumberService.
- Receipt berada di ReceiptService.

## Modul

Authentication:

- Login/logout.
- Reset password.
- Forced password change.
- Session timeout.
- Login history.

Access control:

- Role.
- Permission.
- Policy.
- User-branch mapping.

Master data:

- Cabang.
- User.
- Dokter.
- Apoteker.
- Supplier.
- Produk dan support master.
- Shift.
- Warehouse.

Inventory:

- Stock per branch/warehouse/batch/expired.
- Stock movement.
- Stock adjustment.
- Stock opname.
- FEFO.
- Multi unit conversion.

Transaction:

- Pembelian.
- Penerimaan barang.
- Penjualan/POS.
- Split payment.
- Retur.
- Kas.
- Shift session.
- Warehouse transfer.

Clinic:

- Pasien.
- Kunjungan.
- Antrian.
- Pemeriksaan.
- Rekam medis.
- Resep.

Commercial:

- Membership.
- Loyalty point.
- Promotion.
- Patient receivable.
- Supplier debt.

System:

- Dashboard.
- Analytics.
- Reports.
- Import/export.
- System setting.
- Database backup/restore.
- API.
- Receipt Engine.

## Hak Akses

Role utama:

- Super Admin.
- Admin Pusat.
- Admin Cabang.
- Dokter.
- Apoteker.
- Kasir.
- Supervisor.
- Owner.

Permission action:

- View.
- Create.
- Edit.
- Delete.
- Approve.
- Export.
- Import.
- Report.

Route internal dilindungi oleh:

- `auth`.
- `user.active`.
- `session.timeout`.
- `password.changed`.
- `permission:*`.

## Alur Bisnis Utama

Login:

1. User login.
2. Sistem memvalidasi status user dan password.
3. Forced password change dijalankan bila aktif.
4. User diarahkan sesuai role.

Pembelian:

1. Purchase dibuat.
2. Item, batch, expired, unit, pajak, diskon diisi.
3. Saat receive, stok bertambah.
4. Stock movement tercatat.

Penjualan/POS:

1. Kasir mencari atau scan produk.
2. Produk masuk cart.
3. Sistem validasi stok dan FEFO.
4. Payment dipilih, termasuk split payment.
5. Sale tersimpan, stok berkurang, kas/poin/piutang diperbarui.
6. Receipt dicetak.

Klinik:

1. Pasien dibuat atau dipilih.
2. Kunjungan dan antrian dibuat.
3. Dokter melakukan pemeriksaan.
4. Resep dibuat dan diverifikasi.
5. Resep dapat menjadi sale draft.

## Struktur Data

Kelompok data:

- Access: users, roles, permissions, API tokens.
- Organization: branches, branch_user, warehouses.
- Product: medicines, categories, groups, dosage forms, units, manufacturers.
- Inventory: medicine_stocks, stock_movements, stock_opnames.
- Transaction: purchases, sales, returns, sale_payments, cash_sessions.
- Clinic: patients, visits, queues, examinations, prescriptions, medical records.
- Commercial: membership, loyalty, promotions, debts, receivables.
- System: settings, backups, audit logs, document numbering.

## Hubungan Antar Modul

- User terhubung ke role, permission, dan branch.
- Branch menjadi scope utama stok, transaksi, klinik, kas, shift, dan warehouse.
- Produk menjadi pusat pembelian, penjualan, stok, retur, promo, dan laporan.
- Pembelian menambah stok.
- Penjualan mengurangi stok dan menambah kas/piutang/poin.
- Resep dapat menghasilkan sale draft.
- Pemeriksaan dapat menghasilkan resep.
- Membership memengaruhi point dan discount.
- Receipt Engine mengambil data transaksi dari service dan model terkait.

## UI/UX

Design system:

- Primary Emerald.
- Secondary Blue.
- Neutral Slate.
- Background Gray 50 dan White.
- Status menggunakan badge semantic.
- Sidebar menjadi identitas visual utama.
- Dashboard memakai stat card berwarna soft.
- Form dan table dibuat untuk kerja operasional.

## POS

POS menyediakan:

- Product search.
- Barcode scanner.
- Cart.
- Multi unit.
- Discount/tax.
- Patient/prescription integration.
- Split payment.
- Quick action.
- Receipt print.
- Auto focus dan loading state.

## Receipt Engine

Receipt Engine menyediakan:

- Preview.
- Browser Print.
- PDF.
- Thermal 58mm.
- Thermal 80mm.
- A4.
- Network Print.
- Reprint.
- Multi copy.
- Printer status.
- Print history.
- QR Code.

Receipt memakai single template sehingga semua output konsisten.

## API

API v1 menyediakan:

- Login/logout/me.
- Docs.
- Patient read endpoint.
- Medicine/product read endpoint.
- Doctor read endpoint.
- Sales read endpoint.
- Stock read endpoint.

API memakai bearer token yang disimpan sebagai hash.

## Struktur Pengembangan

Developer workflow:

1. Baca `README.md`.
2. Baca `SYSTEM_OVERVIEW.md`.
3. Baca `MASTER_RULES.md`.
4. Pilih dokumen domain terkait.
5. Implementasi mengikuti service layer.
6. Tambahkan request validation, policy, test, dan JS module bila perlu.
7. Jalankan test dan build.

