# System Architecture

Dokumen ini menjelaskan struktur teknis aplikasi, pembagian layer, engine reusable, dan pola integrasi antar modul.

## Daftar Isi

- [Overview](#overview)
- [Layer Aplikasi](#layer-aplikasi)
- [Struktur Laravel](#struktur-laravel)
- [Service Layer](#service-layer)
- [Repository](#repository)
- [Model Layer](#model-layer)
- [Controller Layer](#controller-layer)
- [Request Validation](#request-validation)
- [Middleware](#middleware)
- [Policy dan Permission](#policy-dan-permission)
- [Helper dan Formatter](#helper-dan-formatter)
- [Receipt Engine](#receipt-engine)
- [Document Numbering Engine](#document-numbering-engine)
- [API Layer](#api-layer)
- [Frontend Architecture](#frontend-architecture)

## Overview

Aplikasi menggunakan arsitektur Laravel modular dengan pola Controller -> Request -> Service -> Model. Business logic dipusatkan pada service layer agar controller tetap tipis dan setiap domain mudah diuji.

Arsitektur utama:

```text
HTTP Request
  -> Route
  -> Middleware
  -> Controller
  -> Form Request
  -> Service
  -> Eloquent Model
  -> Database
  -> View/JSON/PDF/File Response
```

## Layer Aplikasi

Presentation:

- Blade views di `resources/views`.
- UI components di `resources/views/components`.
- JavaScript page modules di `public/js/modules`.

HTTP:

- Web controller di `app/Http/Controllers/Master`, `Access`, `System`, `Printing`, `Auth`.
- API controller di `app/Http/Controllers/Api/V1`.
- Form Request di `app/Http/Requests`.

Domain:

- Service layer di `app/Services`.
- Enum di `app/Enums`.
- Policy di `app/Policies`.

Persistence:

- Eloquent models di `app/Models`.
- Migrations di `database/migrations`.
- Seeders di `database/seeders`.
- Factories di `database/factories`.

Support:

- Formatter dan helper di `app/Support`.
- API utilities di `app/Support/Api`.
- Traits di `app/Traits`.

## Struktur Laravel

Folder penting:

| Folder | Tanggung jawab |
| --- | --- |
| `app/Enums` | Definisi status dan tipe domain. |
| `app/Http/Controllers` | Entry point HTTP. |
| `app/Http/Requests` | Validasi request write/action. |
| `app/Http/Middleware` | Proteksi auth, session, user status, permission, API. |
| `app/Http/Resources` | Transformasi response API. |
| `app/Models` | Entity dan relationship. |
| `app/Policies` | Authorization per model. |
| `app/Services` | Business logic dan orchestration. |
| `app/Support` | Formatter, helper, API response/query. |
| `public/js/modules` | Script AJAX per halaman. |
| `resources/views/prints` | Preview dan receipt template. |

## Service Layer

Service layer adalah pusat business logic. Ringkasan service:

| Service | Fungsi |
| --- | --- |
| `AuthenticationService` | Login, logout, reset password, forced password, login history. |
| `RoleService`, `PermissionService` | CRUD role/permission dan grouping permission. |
| `BranchService` | Cabang, jam operasional, mapping dasar. |
| `UserService` | CRUD user, roles, branches, reset password, status. |
| `DoctorService` | Dokter dan jadwal praktik. |
| `PharmacistService` | Apoteker, SIP history, dokumen. |
| `SupplierService` | Master supplier. |
| `MedicineSupportService` | Kategori, golongan, bentuk sediaan, satuan, manufacturer. |
| `MedicineService` | Master produk dan unit conversion sync. |
| `ProductUnitConversionService` | Konversi satuan ke unit dasar. |
| `StockService` | Stock query, adjustment, opname, movement. |
| `PurchaseService` | Purchase draft, update, receive, stock in. |
| `SaleService` | POS sale, FEFO stock out, split payment, cash, loyalty, receivable. |
| `ReturnOrderService` | Retur penjualan/pembelian dan stock reversal. |
| `ShiftService` | Master shift dan shift session. |
| `CashService` | Open/close/approve/reject cash session. |
| `PatientService` | Pasien dan kunjungan. |
| `PatientQueueService` | Queue number, call, serve, skip, finish. |
| `MedicalExaminationService` | Pemeriksaan klinik dan completion. |
| `MedicalRecordService` | Summary, timeline, attachment, archive. |
| `MedicalRecordAuditService` | Audit rekam medis. |
| `PrescriptionService` | Resep, verification, generate from examination, sale draft. |
| `MembershipService` | Level, membership, history. |
| `LoyaltyPointService` | Earn/reverse/expire point. |
| `PromotionService` | Promo validation dan discount calculation. |
| `SupplierDebtService` | Hutang supplier dan pembayaran. |
| `PatientReceivableService` | Piutang pasien dan pembayaran. |
| `WarehouseService` | Gudang dan mapping cabang. |
| `WarehouseTransferService` | Transfer antar gudang dan status transition. |
| `AnalyticsService` | Dashboard analytics. |
| `ReportService` | Report summary, sales, low stock, near expiry. |
| `ImportExportService` | CSV import dan export CSV/Excel/PDF. |
| `ReceiptService` | Receipt document, preview, PDF, network payload, print audit. |
| `DocumentNumberService` | Running number dan format nomor dokumen. |
| `CodeGeneratorService` | Wrapper generator kode/barcode master data. |
| `SystemSettingService` | Setting system grouped dan file setting. |
| `DatabaseBackupService` | Backup dan restore database. |

## Repository

Project saat ini tidak memakai repository layer terpisah sebagai pattern wajib. Query domain berada pada service layer dan Eloquent model.

Aturan:

- Repository boleh ditambahkan hanya jika query lintas modul menjadi kompleks dan berulang.
- Repository tidak boleh menjadi wrapper kosong untuk Eloquent.
- Jika repository ditambahkan, controller tetap memanggil service, bukan repository langsung.
- Service tetap menjadi pusat business orchestration.

## Model Layer

Model mengikuti Eloquent conventions:

- Relationship didefinisikan pada model.
- Cast status menggunakan Enum bila tersedia.
- Monetary/quantity fields tetap disimpan decimal.
- Soft delete digunakan untuk master data dan transaksi yang perlu auditability.

Kelompok model:

- Access: `User`, `Role`, `Permission`, `LoginHistory`, `ApiToken`.
- Organization: `Branch`, `BranchOperatingHour`, `Warehouse`, `WarehouseMapping`.
- Product: `Medicine`, support models, `MedicineStock`, `MedicineUnitConversion`.
- Transaction: `PurchaseOrder`, `Sale`, `ReturnOrder`, `CashSession`, `ShiftSession`.
- Clinic: `Patient`, `PatientVisit`, `PatientQueue`, `MedicalExamination`, `Prescription`.
- Finance: `SupplierDebt`, `PatientReceivable`.
- Loyalty: `MembershipLevel`, `PatientMembership`, `LoyaltyPointTransaction`, `Promotion`.
- Audit/System: `AuditLog`, `SystemSetting`, `DatabaseBackup`, `DocumentNumberSetting`.

## Controller Layer

Controller mengikuti pola:

- `index()` render Blade.
- `datatable()` output JSON DataTables.
- `store()` create.
- `show()` detail JSON.
- `update()` update.
- `destroy()` soft delete/cancel/void.
- Action khusus: `approve`, `reject`, `receive`, `verify`, `complete`, `pay`, `reprint`, `network`.

Controller tidak menjalankan business logic berat.

## Request Validation

Setiap operasi write/action menggunakan Form Request:

- Store/update request untuk CRUD.
- Action request untuk approval, close, receive, verify, void.
- Request mengatur format numeric, required, exists, unique, date range, dan nested items.
- Request menjadi boundary pertama sebelum data masuk service.

## Middleware

Middleware utama:

| Middleware | Fungsi |
| --- | --- |
| `auth` | Memastikan user login. |
| `user.active` | Blok user inactive. |
| `session.timeout` | Logout otomatis bila idle. |
| `password.changed` | Paksa ganti password. |
| `permission:*` | Proteksi route berdasarkan permission. |
| `api.json` | Force JSON response API. |
| `api.token` | Autentikasi API token hash. |

## Policy dan Permission

Authorization memakai kombinasi:

- Route middleware `permission:module.action`.
- Policy untuk domain model.
- Role memiliki banyak permission.
- User memiliki role dan branch assignment.

Permission action standar:

- `view`
- `create`
- `edit`
- `delete`
- `approve`
- `export`
- `import`
- `report`

## Helper dan Formatter

Helper global:

- `currency()`
- `number()`
- `date_id()`
- `datetime_id()`
- `time_id()`
- `percentage()`
- `phone()`
- `nik()`
- `npwp()`
- `invoice()`
- `input_datetime()`

Semua helper diarahkan ke `FormatterService`. Output mengikuti setting formatting sehingga UI, report, invoice, dan receipt konsisten.

## Receipt Engine

Receipt Engine berada di:

- `app/Services/Printing/ReceiptService.php`
- `app/Http/Controllers/Printing/PrintController.php`
- `resources/views/prints/preview.blade.php`
- `resources/views/prints/receipt.blade.php`
- `public/js/modules/print-engine.js`

Fungsi:

- Build document array dari sale, purchase, return, cash, prescription, stock opname, report.
- Render HTML receipt dari single template.
- Render PDF via Dompdf.
- Browser print via preview page.
- Network print payload plain text ESC/POS basic.
- Printer status.
- Print activity dan reprint audit.

## Document Numbering Engine

Engine:

- `DocumentNumberService`
- `CodeGeneratorService`
- `document_number_settings`
- `document_number_sequences`

Prinsip:

- Semua nomor dibuat terpusat.
- Manual code tetap didukung selama unique.
- Auto generate bisa diatur per type.
- Running number concurrency-safe dengan transaction dan lock.
- Reset period: never, daily, monthly, yearly.

## API Layer

API v1 berada di `routes/api.php`:

- `POST /api/v1/auth/login`
- `POST /api/v1/auth/logout`
- `GET /api/v1/auth/me`
- `GET /api/v1/docs`
- Read endpoints untuk patients, medicines, doctors, sales, stocks.

Support:

- `ApiResponse` untuk response standar.
- `ApiQueryBuilder` untuk pagination, search, filter, sort.
- API Resource untuk transformasi output.
- Token disimpan di `api_tokens.token_hash`.

## Frontend Architecture

Frontend menggunakan Blade + jQuery modular:

- `resources/views/layouts/app.blade.php` sebagai shell aplikasi.
- `resources/views/components/ui` untuk button, card, badge, icon, stat-card.
- `public/js/modules/*.js` per halaman.
- AJAX CRUD dengan modal.
- DataTables server-side untuk listing.
- AutoNumeric untuk nominal.
- Chart.js untuk analytics/dashboard.
- Toastr dan SweetAlert2 untuk feedback.
