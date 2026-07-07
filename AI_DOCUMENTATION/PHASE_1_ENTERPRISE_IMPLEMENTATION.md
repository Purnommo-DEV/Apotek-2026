# Phase 1 Enterprise Implementation

Dokumen ini menjelaskan implementasi final fondasi sistem dan modul inti operasional apotek/klinik.

## Daftar Isi

- [Scope](#scope)
- [Authentication](#authentication)
- [Role dan Permission](#role-dan-permission)
- [Cabang dan User](#cabang-dan-user)
- [Dokter dan Apoteker](#dokter-dan-apoteker)
- [Supplier](#supplier)
- [Master Produk](#master-produk)
- [Stock](#stock)
- [Pembelian](#pembelian)
- [Penjualan](#penjualan)
- [Kas dan Shift](#kas-dan-shift)
- [Pasien dan Resep](#pasien-dan-resep)
- [Laporan Dasar](#laporan-dasar)
- [Foundation Engine](#foundation-engine)

## Scope

Phase 1 final membentuk fondasi enterprise untuk master data, transaksi apotek, klinik dasar, security, permission, formatter, numbering, dan stok.

## Authentication

Fitur:

- Login/logout.
- Remember me.
- Reset password.
- Forced password change.
- Session timeout.
- Login history.
- Active/inactive user guard.

Service:

- `AuthenticationService`.

Controller:

- `AuthenticatedSessionController`.
- `ForcePasswordChangeController`.
- `PasswordResetLinkController`.
- `NewPasswordController`.

## Role dan Permission

Fitur:

- CRUD role.
- CRUD permission.
- Permission grouped by module/action.
- Mapping permission ke role.
- Mapping role ke user.
- Middleware `permission:*`.
- Policy per model.

Model:

- `Role`.
- `Permission`.
- `User`.

## Cabang dan User

Cabang:

- Kode cabang.
- Nama, alamat, kota, provinsi, telepon.
- Status.
- Jam operasional.

User:

- Nama, email, password.
- Status.
- Role.
- Branch assignment.
- Primary branch.
- Reset password.
- Activate/deactivate.
- Login history.

## Dokter dan Apoteker

Dokter:

- Kode dokter.
- User login opsional.
- SIP dan STR.
- Spesialisasi.
- Tarif dokter.
- Jadwal praktik per cabang.

Apoteker:

- Kode apoteker.
- SIP.
- Histori SIP.
- Upload dokumen.
- Status.

## Supplier

Supplier menyimpan:

- Kode.
- Nama.
- PIC.
- Kontak.
- Alamat.
- Tax number.
- Term pembayaran.
- Status.

## Master Produk

Produk disimpan pada model `Medicine` dan tabel `medicines`.

Fitur:

- Kode produk.
- Barcode.
- Internal barcode.
- Manufacturer barcode.
- Product type.
- Nama produk.
- Nama generik.
- Brand.
- Category.
- Group.
- Dosage form.
- Unit.
- Manufacturer.
- Harga beli/jual.
- Margin.
- Pajak.
- Rack.
- Minimum stock.
- Status.

Support master:

- Category.
- Group.
- Dosage form.
- Unit.
- Manufacturer.

## Stock

Fitur:

- Stock per branch.
- Stock per warehouse.
- Batch number.
- Expired date.
- Received date.
- Quantity.
- Stock movement.
- Adjustment.
- Stock opname.
- FEFO query strategy.

Setiap perubahan stok dicatat di `stock_movements`.

## Pembelian

Fitur:

- Purchase draft.
- Supplier.
- Branch.
- Item produk.
- Batch.
- Expired.
- Unit dan conversion factor.
- Discount dan tax.
- Receive purchase.
- Stock in.
- Stock movement.

Service:

- `PurchaseService`.

## Penjualan

Fitur:

- Sale number.
- Branch.
- Patient optional.
- Prescription optional.
- Cash session optional.
- Multi item.
- Unit conversion.
- FEFO stock out.
- Discount dan tax.
- Promo discount.
- Split payment.
- Void sale.
- Stock restore on void.

Service:

- `SaleService`.

## Kas dan Shift

Shift:

- Master shift.
- Shift session.
- Pharmacist assignment optional.
- Open/close shift.

Kas:

- Opening cash.
- Expected cash.
- Actual cash.
- Variance.
- Close cash.
- Approve/reject by supervisor.

## Pasien dan Resep

Pasien:

- Kode pasien.
- Nomor rekam medis.
- Biodata.
- Kontak.
- Status.
- Visit history.

Resep:

- Nomor resep.
- Pasien.
- Dokter.
- Apoteker.
- Item produk.
- Dosis.
- Aturan pakai.
- Durasi.
- Verification.

## Laporan Dasar

Tersedia:

- Dashboard summary.
- Sales report.
- Purchase report via report summary.
- Low stock.
- Near expiry.
- Cash visibility melalui cash module.
- Export sales.

## Foundation Engine

Engine final:

- `DocumentNumberService`.
- `CodeGeneratorService`.
- `ProductUnitConversionService`.
- `FormatterService`.
- `AuditTrailService`.

Fungsi:

- Auto generate code.
- Auto generate document number.
- Manual code support.
- Unit conversion.
- Formatting currency/number/date.
- Audit trail.

