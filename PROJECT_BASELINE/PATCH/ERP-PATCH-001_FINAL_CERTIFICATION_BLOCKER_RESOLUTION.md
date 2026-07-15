# ERP-PATCH-001 - Final Certification Blocker Resolution

## Document Control

| Item | Value |
| --- | --- |
| Document | ERP-PATCH-001 |
| Version | 1.0 |
| Date | 2026-07-13 |
| Type | Final Pre Go-Live Patch |
| Scope | Purchasing Role, Permission, dan Master Data Finalization |
| Status | PASS / CLOSED |
| Next Gate | ERP-CERT-001 |

## Post-Patch Certification Note

Closure ERP-PATCH-001 tetap valid untuk RBAC Purchasing dan master-data scope yang
ditanganinya. Keputusan produksi aktif telah disupersesi oleh ERP-CERT-001 menjadi
**GO-LIVE HOLD** karena temuan branch authorization terpisah. Lihat
`../UAT/ERP-CERT-001_FINAL_PRODUCTION_CERTIFICATION.md`.

## Executive Decision

ERP-PATCH-001 berstatus **PASS**. Role `purchasing` dibutuhkan sebagai aktor
operasional procurement dan telah ditambahkan melalui mekanisme RBAC existing dengan
27 permission existing. Role tersebut dapat menjalankan Purchase Request, Purchase
Order/Goods Receiving, registrasi Supplier Invoice, Supplier Return, serta membaca
Procurement Dashboard dan master pendukung. Akses ke pembayaran supplier, financial,
user/role/permission management, system setting, audit management, dan approval center
tetap ditolak.

Master Rak Penyimpanan, Pajak, dan Metode Pembayaran ditetapkan sebagai **Accepted
Existing Design**. Tidak ada CRUD, tabel, migration, API, service, atau engine baru.

## Issue And Root Cause

| ID | Problem | Root Cause | Resolution |
| --- | --- | --- | --- |
| RBAC-001 | Role literal Purchasing belum tersedia sehingga role matrix ERP-E2E-001 tidak lengkap. | Role operasional procurement sebelumnya ditanggung role administrasi yang lebih luas. | Menambahkan system role `purchasing` dan menyinkronkan least-privilege permissions melalui `RoleSeeder`. |
| MASTER-001 | Rack, tax, dan payment method dinilai sebagai potential missing standalone master. | ERP-E2E-001 memakai interpretasi literal bahwa semua item master harus memiliki CRUD terpisah. | Architecture review menerima representasi existing karena ketiganya belum memiliki lifecycle data mandiri. |

## Architecture Evaluation

Role Purchasing memang diperlukan karena workflow existing memiliki aktivitas khusus
procurement yang tidak tepat diberikan melalui `admin-cabang` atau `super-admin`.
Membuat role khusus memperkecil privilege tanpa mengubah workflow.

Implementasi memakai:

- `Role`, `Permission`, `role_user`, dan `permission_role` existing.
- `RoleSeeder::syncPermissions()` existing.
- Permission middleware, Gate, Policy, branch scope, dan audit service existing.
- System role protection existing melalui atribut `is_system`.

Tidak dibuat Purchasing policy, permission engine, workflow, atau approval matrix baru.

## Purchasing Permission Matrix

### Procurement Dashboard

| Permission | Purpose |
| --- | --- |
| `dashboard.view` | Membuka Dashboard utama dan Procurement Dashboard secara readonly. |

Dashboard export/print yang membutuhkan `reports.export` tidak diberikan. Tidak ada
mutation pada Procurement Dashboard.

### Supporting Master Readonly

| Permission | Purpose |
| --- | --- |
| `suppliers.view` | Membaca supplier untuk Purchase Order. |
| `procurement-letters.view` | Membaca dokumen procurement existing. |
| `return-reasons.view` | Membaca alasan retur existing. |
| `medicines.view` | Membaca produk dan referensi harga/stok. |
| `stocks.view` | Membaca saldo dan kondisi inventory. |
| `warehouses.view` | Membaca gudang tujuan receiving. |

### Purchase Request

| Permission |
| --- |
| `purchase-requests.view` |
| `purchase-requests.create` |
| `purchase-requests.edit` |
| `purchase-requests.delete` |
| `purchase-requests.export` |

`purchase-requests.approve` tidak diberikan. Purchasing dapat membuat, mengubah,
submit, cancel/delete sesuai lifecycle existing, tetapi tidak menyetujui PR.

### Purchase Order And Goods Receiving

| Permission |
| --- |
| `purchases.view` |
| `purchases.create` |
| `purchases.edit` |
| `purchases.delete` |
| `purchases.export` |

Goods Receiving tetap memakai `purchases.edit` sesuai route/policy existing. PO
submit, approve, order, close, update, dan receive juga berada pada boundary
`purchases.edit` existing; granularitas ini tidak diubah oleh patch.

### Supplier Invoice

| Permission |
| --- |
| `supplier-invoices.view` |
| `supplier-invoices.create` |
| `supplier-invoices.edit` |
| `supplier-invoices.delete` |
| `supplier-invoices.export` |

Purchasing dapat membuat, mengubah, registrasi, cancel sesuai lifecycle, dan export.
`supplier-invoices.approve` tidak diberikan sehingga verifikasi dan transisi awaiting
payment tetap berada di luar role ini.

### Supplier Return

| Permission |
| --- |
| `returns.view` |
| `returns.create` |
| `returns.edit` |
| `returns.delete` |
| `returns.export` |

`returns.approve` tidak diberikan. Purchasing dapat membuat, mengubah, submit,
cancel, dan export return sesuai policy existing, tetapi tidak menyetujui atau
menjalankan transition yang membutuhkan approval.

Permission return existing bersifat module-level dan dipakai bersama Supplier Return
serta Customer Return. Patch mematuhi instruksi untuk memakai permission existing dan
tidak mengubah query/service/policy granularity. Pemisahan permission per jenis return
hanya boleh dilakukan melalui Future Business Analysis bila diwajibkan kelak.

## Explicitly Denied Permissions

| Area | Denied Boundary |
| --- | --- |
| Purchase Request approval | `purchase-requests.approve` |
| Supplier Invoice verification | `supplier-invoices.approve` |
| Return approval/lifecycle approval | `returns.approve` |
| Supplier Payment | seluruh `supplier-payments.*` |
| Supplier Debt / Credit Note settlement | tidak diberikan |
| Financial configuration/recording | seluruh `financial-records.*` |
| User management | seluruh `users.*` |
| Role management | seluruh `roles.*` |
| Permission management | seluruh `permissions.*` |
| System Setting | seluruh `settings.*` |
| Audit management | seluruh `audit-trails.*` |
| General report/export | `reports.*` dan `import-export.*` tidak diberikan |

Audit transaksi tetap dibuat otomatis oleh service existing; tidak memiliki akses
Audit Trail UI tidak menghentikan pencatatan audit.

## Master Data Architecture Decisions

### Storage Rack

**Decision: Accepted Existing Design**

- Rack adalah atribut lokasi pada Master Product melalui `medicines.rack`.
- Nilai digunakan pada product detail, Purchase Request, stock operation, dan print.
- Tidak ada lifecycle, owner, approval, atau relation mandiri yang memerlukan entity
  terpisah.
- Standalone Rack CRUD akan menambah data structure dan migration tanpa business need
  yang telah disetujui.

Future Business Analysis hanya diperlukan bila rack harus memiliki capacity, zone,
warehouse relation, barcode, movement, atau lifecycle mandiri.

### Tax

**Decision: Accepted Existing Design**

- Tax classification menggunakan `TaxClass` existing.
- Tarif dan behavior menggunakan System Setting, `PolicyEngine`, dan `TaxEngine`
  existing.
- Purchase dan Sale tax preview memakai policy yang sama.
- Model ini menjaga satu sumber kebijakan pajak dan menghindari tax record bebas yang
  tidak memiliki governance.

Future Business Analysis hanya diperlukan bila sistem membutuhkan multi-rate tax,
effective date, jurisdiction, tax code, atau tax master lifecycle terpisah.

### Payment Method

**Decision: Accepted Existing Design**

- POS memakai `SalePaymentMethod` enum dan validation existing.
- Supplier payment memakai validated fixed options existing.
- Financial/receivable flow memakai nilai metode yang telah dibatasi oleh request dan
  service existing.
- Metode pembayaran saat ini merupakan controlled vocabulary, bukan master bisnis
  yang membutuhkan CRUD.

Future Business Analysis hanya diperlukan bila metode harus configurable per cabang,
memiliki provider credential, MDR/fee, settlement account, status, atau effective date.

## Master Data Review

Master Supplier, Product, Category, Unit, Warehouse, Branch, Role, Permission, dan User
lulus functional regression. Read-only audit local MySQL menjalankan 24 checks dengan
hasil:

| Check | Result |
| --- | --- |
| Duplicate supplier/product/category/unit/warehouse/branch/role/permission/user key | 0 anomaly |
| Product relation ke category/group/dosage form/unit/manufacturer | 0 orphan |
| Warehouse relation ke branch | 0 orphan |
| Permission-role pivot | 0 orphan |
| Role-user pivot | 0 orphan |
| Branch-user pivot | 0 orphan |
| Purchasing role | 1 active system role |
| Purchasing permission | 27 permissions, idempotent after second seed |

Local operational data saat audit: 1 supplier, 1 product, 1 category, 1 unit, 0
warehouse, 1 branch, 9 roles, 328 permissions, dan 4 users. Warehouse CRUD dan
relation tetap dibuktikan automated regression walaupun tabel operational local kosong.

## Role Validation

| Role | Result | Evidence |
| --- | --- | --- |
| Super Admin | PASS | Tetap memiliki seluruh permission. |
| Owner | PASS | Existing readonly/report/export dan approval boundary tidak berubah. |
| Purchasing | PASS | 27 exact permissions, allowed/denied route matrix, menu, Chromium, dan branch context lulus. |
| Admin Cabang | PASS | Existing operational permission boundary tidak berubah. |
| Apoteker | PASS | Existing pharmacy/return approval boundary tidak berubah. |
| Kasir | PASS | Existing sales/cash boundary tidak berubah. |

Menu Purchasing yang tampil: Dashboard Procurement, Permintaan Pembelian, Purchase
Order, Goods Receiving, Invoice Supplier, Supplier Return, dan Procurement
Reconciliation. Menu Pembayaran Supplier, Credit Note Supplier, dan Laporan Pembelian
tidak tampil.

## Regression Summary

| Verification | Result |
| --- | --- |
| RolePermissionTest | PASS: 13 tests, 75 assertions |
| Master + role focused regression | PASS: 45 tests, 270 assertions |
| Full unit/feature/integration regression | PASS: 389 tests, 2.935 assertions, 0 failure |
| Full regression duration | 291,92 seconds |
| Targeted Pint | PASS |
| Permission/Role seeder first run | PASS |
| Role seeder second run/idempotence | PASS |
| Master duplicate/orphan audit | PASS: 24 checks, 0 anomaly |
| Chromium desktop/mobile | PASS: 12 page/viewport combinations |
| Browser console | PASS: 0 warning/error |
| `git diff --check` | PASS; line-ending normalization warning only |

Browser matrix mencakup Dashboard, Procurement Dashboard, Purchase Request, Purchase
Order/Goods Receiving, Supplier Invoice, dan Return pada 1440x900 serta 390x844.
Tidak ditemukan body overflow, clipped heading, broken image, atau browser log issue.

## Files Changed

### RBAC And Test

- `database/seeders/RoleSeeder.php`
- `tests/Feature/RolePermissionTest.php`

### Official Baseline

- `PROJECT_BASELINE/PATCH/ERP-PATCH-001_FINAL_CERTIFICATION_BLOCKER_RESOLUTION.md`
- `PROJECT_BASELINE/PATCH/README.md`
- `PROJECT_BASELINE/00_PROJECT_STATUS.md`
- `PROJECT_BASELINE/01_PROJECT_IMPLEMENTATION_SUMMARY.md`
- `PROJECT_BASELINE/02_CHANGELOG.md`
- `PROJECT_BASELINE/03_RELEASE_NOTE.md`
- `PROJECT_BASELINE/README.md`
- `PROJECT_BASELINE/UAT/ERP-E2E-001_ENTERPRISE_ERP_MASTER_CERTIFICATION.md`

### AI Documentation

- `AI_DOCUMENTATION/PROJECT_STATUS.md`
- `AI_DOCUMENTATION/PROJECT_IMPLEMENTATION_SUMMARY.md`
- `AI_DOCUMENTATION/CHANGELOG.md`
- `AI_DOCUMENTATION/README.md`

Worktree memuat implementasi BA dan patch sebelumnya. Daftar ini hanya file yang
diatribusikan kepada ERP-PATCH-001; perubahan lain tidak di-revert atau diklaim.

## Deployment Note

Tidak ada migration. Pada target environment jalankan:

```text
php artisan db:seed --class=PermissionSeeder --force
php artisan db:seed --class=RoleSeeder --force
```

PermissionSeeder tidak menambah permission baru; perintah memastikan catalog existing
lengkap sebelum RoleSeeder menyinkronkan role. Setelah deployment, administrator dapat
menetapkan role Purchasing dan branch mapping melalui UI User Management existing.

## Backward Compatibility

| Guardrail | Result |
| --- | --- |
| Business rule | UNCHANGED |
| Workflow | UNCHANGED |
| Approval flow/matrix | UNCHANGED |
| Financial recording | UNCHANGED |
| Inventory rule | UNCHANGED |
| Procurement rule | UNCHANGED |
| Existing API/route | UNCHANGED |
| Existing service/policy | UNCHANGED |
| Database structure/migration | NONE |
| Existing engine | UNCHANGED |
| Existing role permission | UNCHANGED; Purchasing additive only |

## Final Status

| Decision | Status |
| --- | --- |
| Purchasing Role | PASS / AVAILABLE |
| Permission Least Privilege | PASS |
| Role Matrix | PASS |
| Master Rack Decision | ACCEPTED EXISTING DESIGN |
| Master Tax Decision | ACCEPTED EXISTING DESIGN |
| Master Payment Method Decision | ACCEPTED EXISTING DESIGN |
| Master Functional Review | PASS |
| Regression | PASS |
| Chromium | PASS |
| Backward Compatibility | PASS |
| ERP-PATCH-001 | **PASS / CLOSED** |
| Next Gate | **READY FOR ERP-CERT-001** |

Large PDF architecture, non-target browser validation, dan production environment
validation tetap berada di luar scope ERP-PATCH-001 sesuai instruction. Status patch
PASS tidak dengan sendirinya menyatakan production GO-LIVE READY; keputusan tersebut
tetap menjadi tanggung jawab ERP-CERT-001.
