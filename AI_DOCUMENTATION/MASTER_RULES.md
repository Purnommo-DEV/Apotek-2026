# Master Rules

Dokumen ini adalah standar kerja utama untuk pengembangan Sistem Apotek + Klinik Multi Cabang.

## Daftar Isi

- [Prinsip](#prinsip)
- [Coding Standard](#coding-standard)
- [Naming Convention](#naming-convention)
- [Arsitektur](#arsitektur)
- [Folder Structure](#folder-structure)
- [Controller Rules](#controller-rules)
- [Service Rules](#service-rules)
- [Repository Rules](#repository-rules)
- [Database Rules](#database-rules)
- [UI Rules](#ui-rules)
- [JavaScript Rules](#javascript-rules)
- [Formatter Rules](#formatter-rules)
- [Security Rules](#security-rules)
- [Git Rules](#git-rules)
- [Testing Rules](#testing-rules)

## Prinsip

- Gunakan Clean Architecture secara praktis.
- Terapkan SOLID, KISS, DRY, dan Convention over Configuration.
- Hindari over engineering.
- Prioritaskan readability, maintainability, security, dan scalability.
- Business logic tidak boleh tersebar di Controller, Blade, atau JavaScript.
- Setiap fitur harus konsisten dengan pola modul yang sudah ada.

## Coding Standard

- Ikuti gaya Laravel 12 dan PSR-12.
- Gunakan typed method signature bila memungkinkan.
- Gunakan Form Request untuk validasi create/update/action.
- Gunakan Enum untuk status, tipe, dan payment method.
- Gunakan Policy atau permission middleware untuk otorisasi.
- Gunakan service layer untuk proses bisnis.
- Gunakan helper global hanya untuk formatting dan kebutuhan lintas modul yang stabil.
- Jangan menulis query kompleks di Blade.
- Jangan hardcode format nominal, tanggal, atau currency.

## Naming Convention

Class:

- Controller: `ModuleController`.
- Service: `ModuleService`.
- Form Request: `StoreModuleRequest`, `UpdateModuleRequest`, atau `ActionModuleRequest`.
- Policy: `ModulePolicy`.
- Enum: `ModuleStatus`, `ModuleType`.
- Model: singular PascalCase sesuai entity.

Database:

- Table: plural snake_case.
- Pivot: singular names in alphabetical relation where possible, contoh `role_user`.
- Foreign key: `{model}_id`.
- Status column: `status`.
- Number/code column: `{entity}_number` untuk transaksi, `code` untuk master data.
- Monetary values: decimal `15,2`.
- Quantity values: decimal `15,2`; conversion factor decimal `18,6`.

Routes:

- Route name plural, contoh `sales.index`, `sales.store`.
- Endpoint datatable menggunakan suffix `datatable`.
- Action endpoint menggunakan verb domain, contoh `approve`, `receive`, `verify`, `void`.

JavaScript:

- File per modul di `public/js/modules`.
- Nama file kebab-case, contoh `patient-receivable.js`.
- Hindari inline script panjang di Blade.

## Arsitektur

Layer utama:

1. Route menerima HTTP request.
2. Middleware memvalidasi auth, session, status user, permission.
3. Controller menerima request dan memanggil Form Request.
4. Service menjalankan business logic.
5. Model/Eloquent menjalankan persistence dan relationship.
6. Response dikembalikan sebagai View, JSON, file, atau PDF.

Rules:

- Controller tidak menghitung subtotal, stok, kas, poin, nomor dokumen, atau status transition.
- Service boleh membuka transaction database bila proses multi-step.
- Model boleh memiliki relationship, casts, scope kecil, dan accessor yang natural.
- Formatter, numbering, unit conversion, dan receipt harus reusable.

## Folder Structure

```text
app/Enums                 Status dan tipe domain.
app/Http/Controllers      Entry point HTTP.
app/Http/Requests         Validasi request.
app/Http/Middleware       Auth, permission, session, API.
app/Http/Resources        API resource transformer.
app/Models                Eloquent entity.
app/Policies              Authorization.
app/Services              Business logic.
app/Support               Formatter, helper, API response/query.
public/js/modules         JavaScript per module.
resources/views           Blade UI.
resources/views/prints    Receipt template dan print preview.
routes                    Web/API route definitions.
database/migrations       Database schema.
database/seeders          Default data.
tests                     Automated tests.
```

## Controller Rules

Controller hanya boleh:

- Render view.
- Membaca request yang sudah tervalidasi.
- Memanggil service.
- Membentuk response JSON/file/view.
- Menggunakan DataTables adapter untuk output table.

Controller tidak boleh:

- Mengubah stok langsung.
- Generate kode langsung.
- Menghitung grand total transaksi.
- Menulis business rule bercabang panjang.
- Mengakses request raw tanpa validasi untuk operasi write.

## Service Rules

Service bertanggung jawab untuk:

- Query listing dan filter domain.
- Create/update/delete.
- State transition.
- Transaction database.
- Stock movement.
- Cash update.
- Document number.
- Audit trail.
- Receipt document construction.

Setiap service harus:

- Mengembalikan model atau array yang jelas.
- Melempar `ValidationException` untuk business rule yang gagal.
- Menggunakan `DB::transaction()` untuk operasi multi-table.
- Menjaga idempotency pada action yang rawan double submit.

## Repository Rules

Repository layer tidak wajib pada project ini.

Gunakan repository hanya bila:

- Query sangat kompleks.
- Query dipakai lintas beberapa service.
- Ada kebutuhan mengganti persistence source.

Dilarang:

- Membuat repository yang hanya memanggil `Model::query()` tanpa nilai tambah.
- Controller memanggil repository langsung.
- Memindahkan business rule dari service ke repository.

## Database Rules

- Gunakan migration untuk semua perubahan schema.
- Gunakan foreign key untuk relasi penting.
- Gunakan index untuk kolom filter, status, tanggal, dan nomor dokumen.
- Gunakan unique constraint untuk kode, nomor dokumen, email, barcode, dan pivot unik.
- Gunakan soft delete untuk master data dan dokumen yang tidak boleh hilang.
- Semua transaksi harus menyimpan snapshot angka penting: subtotal, tax, discount, grand total.
- Stok disimpan dalam unit dasar ketika unit conversion aktif.
- Perubahan stok wajib memiliki `stock_movements`.

## UI Rules

- Aplikasi adalah operational tool, bukan landing page.
- Sidebar slate/emerald menjadi identitas utama.
- Gunakan Emerald sebagai primary action dan active state.
- Gunakan Blue/Sky untuk info dan analytics.
- Gunakan Amber untuk warning.
- Gunakan Rose untuk danger.
- Card mayoritas putih, tetapi statistik boleh memakai gradient soft.
- Gunakan badge warna untuk status.
- Table harus mudah discan dan support DataTables server-side.
- Form harus memiliki loading, error state, success toast, dan validation feedback.

## JavaScript Rules

- Gunakan jQuery dan AJAX.
- Gunakan `window.jQuery` fallback bila perlu.
- Gunakan AutoNumeric untuk nominal dan angka ribuan.
- Submit AJAX harus mengirim nilai angka murni tanpa separator.
- Gunakan Toastr untuk feedback ringan.
- Gunakan SweetAlert2 untuk destructive confirmation.
- Gunakan Select2 untuk pilihan panjang.
- Hindari duplicate handler dan double submit.

## Formatter Rules

Seluruh output nominal dan angka harus menggunakan:

- `currency()`
- `number()`
- `date_id()`
- `datetime_id()`
- `time_id()`
- `percentage()`

Dilarang:

- `number_format()` langsung di Blade.
- Hardcode `Rp` di Blade/JavaScript untuk output yang harus mengikuti setting.
- Format manual JavaScript yang tidak sinkron dengan System Setting.

## Security Rules

- Semua halaman internal wajib `auth`.
- User inactive tidak boleh mengakses sistem.
- Forced password change harus diselesaikan sebelum mengakses modul.
- Session timeout aktif.
- Permission middleware digunakan per route.
- Policy digunakan untuk proteksi domain.
- Form write wajib menggunakan CSRF.
- Semua input write divalidasi Form Request.
- API menggunakan token hash, bukan token plaintext.
- Audit trail dicatat untuk aksi penting.

## Git Rules

- Gunakan branch feature/fix yang jelas.
- Commit harus kecil dan bernama sesuai perubahan.
- Jangan commit `.env`, file cache, storage runtime, atau dependency generated yang tidak perlu.
- Jangan revert perubahan user tanpa instruksi.
- Sebelum PR, jalankan minimal:

```bash
php artisan test
npm run build
```

## Testing Rules

- Tambahkan Feature Test untuk modul baru dan bug penting.
- Test harus mencakup permission, create/update/delete/action, datatable, dan business rule.
- Untuk formatting dan helper gunakan Unit Test.
- Untuk print, test minimal preview, PDF, reprint, activity, status printer, dan long receipt.
