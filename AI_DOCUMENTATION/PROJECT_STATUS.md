# Project Status

Dokumen ini menjelaskan status final aplikasi saat ini.

## Daftar Isi

- [Status Project](#status-project)
- [Modul Tersedia](#modul-tersedia)
- [Modul Belum Tersedia](#modul-belum-tersedia)
- [Technical Debt](#technical-debt)
- [Known Issue](#known-issue)
- [Quality Gate](#quality-gate)
- [Rencana Pengembangan Berikutnya](#rencana-pengembangan-berikutnya)

## Status Project

Sistem berada pada status enterprise MVP lengkap. Modul inti apotek, klinik, POS, stok, transaksi, membership, warehouse, reporting, API, formatter, UI/UX, dan Receipt Engine tersedia dan terintegrasi.

Update 2026-07-09:

- Post Baseline Enhancement Phase 1 selesai dan PASS.
- Credit Note Supplier table, Return form UX, Document Template Management, print-preview Excel download, dan Universal Export list/detail telah disinkronkan dengan source code.
- Regression target: `CreditNoteTest`, `DocumentTemplateTest`, dan `ImportExportTest` PASS dengan 12 tests / 67 assertions.
- Extended regression: Purchase, Return, Credit Note, Supplier Debt, Document Registry, Document Template, Report Governance, Report, Analytics, Import Export, dan Authentication PASS dengan 71 tests / 501 assertions.
- Full backend regression: `php artisan test` PASS dengan 317 tests / 1938 assertions.
- Frontend production build: `npm.cmd run build` PASS dengan warning chunk size Vite non-blocking.

Kondisi teknis:

- Laravel application berjalan dengan service layer.
- CRUD utama memakai AJAX, DataTables server-side, Form Request, Policy/Permission.
- Database memiliki migration, seeder, factory, foreign key, index, dan constraint.
- Automated test suite tersedia.
- Build frontend tersedia melalui Vite.

## Modul Tersedia

Authentication dan access:

- Login, logout, remember me.
- Password reset.
- Forced password change.
- Session timeout.
- Login history.
- Role dan permission granular.
- Policy per model.

Master data:

- Cabang dan jam operasional.
- User dan mapping role/cabang.
- Dokter dan jadwal.
- Apoteker, SIP history, dokumen.
- Supplier.
- Produk, kategori, golongan, bentuk sediaan, satuan, manufacturer.
- Warehouse dan mapping cabang.

Inventory dan transaksi:

- Stock, stock movement, adjustment, opname.
- Stock adjustment approval.
- Stock opname difference approval.
- FEFO stock selection.
- Pembelian dan penerimaan barang.
- Penjualan/POS.
- Split payment.
- Retur penjualan via exchange dan retur pembelian.
- Shift session.
- Cash session.
- Warehouse transfer.
- Supplier debt.
- Patient receivable.

Klinik:

- Pasien dan kunjungan.
- Antrian pasien.
- Pemeriksaan.
- Rekam medis.
- Attachment dan audit rekam medis.
- Resep dan verifikasi apoteker.
- Generate resep dari pemeriksaan.
- Sale draft dari resep.

Commercial:

- Membership level.
- Patient membership.
- Membership history.
- Loyalty point.
- Promotion.

Reporting dan system:

- Dashboard.
- Analytics.
- Report summary.
- Sales export.
- Low stock dan near expiry.
- Supplier Account Statement read-only inquiry untuk supplier debt, credit note, purchase, supplier return, aging, timeline, dan ledger.
- Import/export.
- System setting.
- Database backup/restore.
- Health/readiness endpoint.
- Security header middleware.
- Production backup scheduler command.
- Structured operational log channels.
- Formatter global.
- API v1.
- Receipt Engine.
- Business adjustment policy foundation.
- Pricing engine.
- Inventory engine.
- Approval matrix foundation dan approval request flow.
- Customer type management.
- Customer type pricing.
- Default NAKES discount via System Setting.
- Product-supplier price history.
- Supplier comparison insight.
- Product classification policy.
- Supplier PKP purchase tax policy.
- Product bonus supplier DB readiness.
- Stock-minus policy enforcement.
- Prescription policy enforcement.
- Prescription/non-prescription transaction separation.

## Modul Belum Tersedia

Modul yang belum tersedia sebagai fitur lengkap:

- Accounting/general ledger.
- Chart of account.
- Bank reconciliation.
- Purchase planning otomatis.
- Notification center realtime.
- API write endpoints untuk seluruh transaksi.
- Dedicated printer bridge daemon.
- Multi-company tenant isolation.

## Technical Debt

- Bundle JavaScript production masih besar dan dapat dioptimalkan dengan code splitting.
- Beberapa nama tabel/model masih memakai istilah `medicine` untuk konsep produk; ini dipertahankan sebagai naming database aplikasi saat ini.
- API v1 masih berfokus pada read endpoints.
- Code splitting frontend dapat dibuat lebih agresif bila traffic dan halaman makin besar.
- Print network memakai socket sederhana; beberapa hardware dapat membutuhkan bridge khusus.

## Known Issue

- Route preview/print web membutuhkan session login aktif.
- Network printer bergantung pada host/port dan izin jaringan.
- PDF panjang membutuhkan memory memadai; service sudah menyiapkan memory guard.
- Browser print tetap bergantung pada perilaku print dialog browser dan driver printer lokal.
- Production health/readiness harus dimonitor oleh platform deployment.

## Quality Gate

Command verifikasi:

```bash
php artisan test
npm run build
```

Status verifikasi terakhir:

- Production readiness targeted test passed: 4 tests, 37 assertions.
- Business adjustment targeted test passed: 7 tests, 47 assertions.
- Customer type targeted test passed: 5 tests, 20 assertions.
- Report targeted test passed: 6 tests, 33 assertions.
- Purchase and sale regression targeted tests passed: 19 tests, 101 assertions.
- Stock, return, medicine, and system setting targeted tests passed.
- Backend test suite passed: 317 tests, 1938 assertions.
- Vite build passed dengan warning chunk size.
- Receipt print test passed.
- Receipt PDF sample valid: satu halaman untuk struk pendek, QR tampil, sisi kanan tidak terpotong.
- Post Baseline Enhancement Phase 1 full backend suite passed: 317 tests, 1938 assertions.
- Frontend production build passed via `npm.cmd run build` dengan warning chunk size Vite.

## Rencana Pengembangan Berikutnya

Prioritas:

1. API write endpoints untuk mobile/integrasi.
2. Accounting module.
3. Notification scheduler untuk low stock, expiry, hutang/piutang jatuh tempo.
4. Print bridge untuk hardware printer khusus.
5. Background job untuk report berat.
6. Procurement suggestion dan inventory forecasting.
