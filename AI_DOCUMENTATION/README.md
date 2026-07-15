# Sistem Apotek + Klinik Multi Cabang

Dokumentasi resmi ini adalah Single Source of Truth untuk kondisi final aplikasi Sistem Apotek + Klinik Multi Cabang.

## Current Certification Status

ERP-CERT-001 V2 dan ERP-OPS-TEST-001 tetap menjadi historical PASS evidence untuk
application baseline dan serial operational flow. Latest safety gate ERP-CON-001
menghasilkan **FAIL / GO-LIVE HOLD** setelah 150 parallel attempts menemukan 11 High
dan 1 Medium concurrency defects. Focused serial regression tetap lulus 106 tests /
1.050 assertions; negative stock/outstanding dan structural orphan tetap nol.
Production traffic ditahan sampai concurrency remediation dan recertification PASS.

## Daftar Isi

- [Gambaran Sistem](#gambaran-sistem)
- [Tujuan Project](#tujuan-project)
- [Teknologi](#teknologi)
- [Requirement](#requirement)
- [Instalasi](#instalasi)
- [Konfigurasi](#konfigurasi)
- [Cara Menjalankan](#cara-menjalankan)
- [Struktur Folder](#struktur-folder)
- [Dokumentasi Resmi](#dokumentasi-resmi)
- [Roadmap](#roadmap)
- [Kontributor](#kontributor)

## Gambaran Sistem

Sistem Apotek + Klinik Multi Cabang adalah aplikasi enterprise berbasis Laravel untuk operasional apotek, klinik, gudang, POS, stok, keuangan operasional, membership, laporan, API, dan pencetakan struk. Sistem dirancang untuk multi cabang, multi gudang, dan workflow klinik-apotek yang terhubung dari pasien sampai transaksi penjualan.

## Tujuan Project

- Mengelola operasional apotek dan klinik dalam satu aplikasi.
- Menyediakan workflow transaksi yang aman, cepat, dan konsisten.
- Mendukung stok berbasis batch, expired date, warehouse, dan FEFO.
- Memusatkan business logic di service layer.
- Menyediakan permission granular untuk banyak role.
- Menyediakan POS enterprise untuk kasir.
- Menyediakan pricing, policy, inventory, customer type, dan approval foundation untuk workflow enterprise.
- Menyediakan Receipt Engine untuk preview, browser print, PDF, thermal print, network print, dan reprint.
- Menyediakan API v1 sebagai fondasi integrasi.

## Teknologi

Backend:

- PHP 8.2+.
- Laravel 12.
- Laravel Breeze.
- Laravel Eloquent ORM.
- Laravel Policy, Gate, Middleware, Form Request.
- MySQL 8+ untuk production.
- SQLite untuk automated test.

Frontend:

- Blade.
- Tailwind CSS 4.
- Vite 6.
- jQuery 3.7.
- AJAX jQuery.
- DataTables 2.
- Yajra DataTables.
- Select2.
- SweetAlert2.
- Toastr.
- Chart.js.
- AutoNumeric.

Printing dan dokumen:

- Dompdf.
- Endroid QR Code.
- Picqer Barcode Generator untuk barcode produk.

## Requirement

Minimum:

- PHP 8.2 atau lebih baru.
- Composer.
- Node.js dan npm.
- MySQL 8 atau database kompatibel.
- Ekstensi PHP: `pdo`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `gd`.

Recommended:

- PHP 8.3.
- Memory limit PHP minimal `256M`, direkomendasikan `512M` untuk PDF panjang.
- HTTPS untuk production.

## Instalasi

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
npm run build
```

## Konfigurasi

Konfigurasi utama berada di `.env`:

```env
APP_NAME="Apotek Klinik"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://apotek.example.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=apotek_klinik
DB_USERNAME=apotek_user
DB_PASSWORD=
```

Konfigurasi operasional aplikasi dikelola melalui System Setting:

- Identitas perusahaan.
- Format angka, currency, tanggal, dan waktu.
- Receipt template, margin, copy count, logo, footer.
- Default printer dan network printer.
- Document numbering.
- Database backup.
- Pricing, stock minus, prescription, purchase tax, customer type, dan dashboard policy.

## Cara Menjalankan

Development:

```bash
php artisan serve
npm run dev
```

Alternatif development:

```bash
composer run dev
```

Production preparation:

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Testing:

```bash
php artisan test
```

## Struktur Folder

```text
app/
  Enums/                 Status dan tipe domain.
  Http/
    Controllers/         Web, API, auth, system, printing.
    Middleware/          Auth, permission, session, API token.
    Requests/            Validasi request per modul.
    Resources/           API resources.
  Models/                Eloquent models.
  Policies/              Authorization policies.
  Services/              Business logic dan reusable engines.
  Support/               Formatter, helper, API utilities.
  Traits/                Shared traits.
database/
  migrations/            Struktur database.
  seeders/               Data awal roles, permissions, settings.
  factories/             Test factories.
public/js/modules/       JavaScript modular per halaman.
resources/views/         Blade layout, pages, components, print.
routes/                  Web, auth, access, master, system, API.
tests/                   Unit dan feature tests.
AI_DOCUMENTATION/        Dokumentasi resmi final.
```

## Dokumentasi Resmi

- [SYSTEM_OVERVIEW.md](SYSTEM_OVERVIEW.md)
- [MASTER_RULES.md](MASTER_RULES.md)
- [PROJECT_STATUS.md](PROJECT_STATUS.md)
- [DATABASE.md](DATABASE.md)
- [SYSTEM_ARCHITECTURE.md](SYSTEM_ARCHITECTURE.md)
- [BUSINESS_FLOW.md](BUSINESS_FLOW.md)
- [PHASE_1_ENTERPRISE_IMPLEMENTATION.md](PHASE_1_ENTERPRISE_IMPLEMENTATION.md)
- [PHASE_2_ENTERPRISE_IMPLEMENTATION.md](PHASE_2_ENTERPRISE_IMPLEMENTATION.md)
- [PHASE_3_ENTERPRISE_IMPLEMENTATION.md](PHASE_3_ENTERPRISE_IMPLEMENTATION.md)
- [BUSINESS_ADJUSTMENT_PHASE_3_3.md](BUSINESS_ADJUSTMENT_PHASE_3_3.md)
- [EDD-001_MASTER_PRODUCT_PRICING_ENGINE.md](EDD-001_MASTER_PRODUCT_PRICING_ENGINE.md)
- [FINAL_BUSINESS_REQUIREMENT_AUDIT_2026_07_02.md](FINAL_BUSINESS_REQUIREMENT_AUDIT_2026_07_02.md)
- [UI_UX_GUIDELINE.md](UI_UX_GUIDELINE.md)
- [POS_GUIDELINE.md](POS_GUIDELINE.md)
- [RECEIPT_ENGINE.md](RECEIPT_ENGINE.md)
- [SECURITY.md](SECURITY.md)
- [PRODUCTION_READINESS.md](PRODUCTION_READINESS.md)
- [CHANGELOG.md](CHANGELOG.md)

## Roadmap

Pengembangan berikutnya:

- API write endpoints untuk mobile dan integrasi eksternal.
- Background jobs untuk laporan besar, notifikasi, dan print queue.
- Accounting module: chart of account, journal, kas/bank, ledger hutang/piutang.
- Procurement suggestion berdasarkan sales velocity, minimum stock, dan expiry.
- Hardware bridge khusus printer bila dibutuhkan.

## Kontributor

- Product Owner: internal project owner.
- Development: Laravel + Codex assisted implementation.
- Maintainer: project developer/operator.
