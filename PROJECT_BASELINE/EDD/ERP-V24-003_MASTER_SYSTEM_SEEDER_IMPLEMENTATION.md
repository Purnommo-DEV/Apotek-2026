# ERP-V24-003 Master & System Seeder Implementation

**Implementation date:** 21 October 2026  
**Baseline:** `ERP-V24-002_MASTER_SYSTEM_SEEDER_AUDIT.md`  
**Objective:** Make the default `php artisan db:seed` path install system/master foundation only.

## 1. Executive Summary

`DatabaseSeeder` has been hardened so its default path no longer calls any of the 16 business-data seeders identified by ERP-V24-002. The allowed path now installs permissions, roles, governance approval matrices, the configuration-driven bootstrap administrator, system settings, document-number settings, regulatory foundation, and built-in document templates.

The mixed `BusinessAdjustmentSeeder` was minimally refactored with an `includeBusinessData` parameter. Its existing explicit behavior remains unchanged because the parameter defaults to `true`. `DatabaseSeeder` invokes it with `false`, which installs only system settings and approval matrices while excluding customer types and return reasons.

Automated verification passed using the PHP 8.3 runtime and the isolated SQLite `:memory:` database configured in `phpunit.xml`:

- Acceptance: **2 passed, 67 assertions**.
- Relevant regression: **21 passed, 116 assertions**.
- Combined executed result: **23 passed, 183 assertions**.

**Final acceptance decision: IMPLEMENTATION PASS.**

## 2. Perubahan DatabaseSeeder

Before implementation, `DatabaseSeeder` directly called 23 seeders, including all 16 business-data seeders. It now performs this sequence:

```text
DatabaseSeeder
├── PermissionSeeder
├── RoleSeeder
├── BusinessAdjustmentSeeder(includeBusinessData: false)
│   ├── SystemSettingService::seedDefaults()
│   └── ApprovalMatrix records
├── bootstrap administrator + super-admin relation
├── SystemSettingSeeder
├── DocumentNumberSettingSeeder
├── RegulatoryMasterSeeder
└── DocumentPlatformSeeder
```

No business seeder is called directly or indirectly by this path. The duplicate call to system-setting defaults is safe: `seedDefaults()` skips keys that already exist and therefore does not overwrite existing values.

## 3. Daftar System/Master Seeder yang Dipanggil

| Seeder / operation | Foundation produced | Dependency |
|---|---|---|
| `PermissionSeeder` | System permissions | None |
| `RoleSeeder` | System roles and role-permission pivots | Permissions |
| `BusinessAdjustmentSeeder(false)` | System settings and approval matrices only | Roles for approval role IDs |
| Bootstrap administrator block | Initial system user and `super-admin` pivot | `super-admin` role and configured credentials |
| `SystemSettingSeeder` | Missing system-setting definitions, including currency and tax policy | None |
| `DocumentNumberSettingSeeder` | Missing document-number configurations | None |
| `RegulatoryMasterSeeder` | Regulatory sources, document types, categories, numbering, and rules | Internally ordered foundation records |
| `DocumentPlatformSeeder` | Immutable built-in document templates | Regulatory document types |

`ErpSim004SystemUserSeeder` remains local-only and opt-in; it is not part of default seeding.

## 4. Daftar Business Seeder yang Dikeluarkan dari Default Seeding

The following 16 seeders remain available for intentional explicit use but are no longer called by `DatabaseSeeder`:

1. `BranchSeeder`
2. `DoctorSeeder`
3. `PharmacistSeeder`
4. `SupplierSeeder`
5. `MedicineSeeder`
6. `ShiftSeeder`
7. `StockSeeder`
8. `PatientSeeder`
9. `PurchaseSeeder`
10. `PrescriptionSeeder`
11. `SaleSeeder`
12. `PatientQueueSeeder`
13. `MedicalExaminationSeeder`
14. `MedicalRecordSeeder`
15. `AttendanceSeeder`
16. `AuditTrailSeeder`

No business seeder was deleted or reclassified as system foundation.

## 5. Penanganan 2 Mixed Seeder

### `DatabaseSeeder`

The business calls were removed. Its valid bootstrap-user block and all approved foundation calls were retained.

### `BusinessAdjustmentSeeder`

The existing `run()` signature now accepts `bool $includeBusinessData = true`:

- Default/explicit invocation with no parameter preserves existing behavior: settings, approval matrices, customer types, and return reasons are installed.
- Invocation from `DatabaseSeeder` passes `includeBusinessData: false`: settings and approval matrices are installed, while customer types and return reasons are skipped.

This avoids a new seeder class, preserves existing tests and explicit demo/business setup, and prevents mixed business data from entering the default path.

## 6. Idempotency dan Proteksi Konfigurasi

The acceptance test runs `DatabaseSeeder` twice and verifies stable counts for:

- Permissions
- Roles
- Users
- System settings
- Document-number settings
- Regulatory rules
- Document-platform templates
- Approval matrices

It also changes the existing `currency` setting from `IDR` to `USD` between runs. The second seed retains `USD`, proving `SystemSettingService::seedDefaults()` does not reset an application-edited value.

Bootstrap user creation remains `firstOrCreate`, role assignment remains `syncWithoutDetaching`, and the test confirms no duplicate bootstrap user or system record is added.

## 7. Automated Test Results

### Environment safety review

- `.env.testing`: not present.
- `phpunit.xml`: explicitly sets `APP_ENV=testing`, `DB_CONNECTION=sqlite`, and `DB_DATABASE=:memory:`.
- No development/shared database was used.
- No `migrate:fresh`, manual truncate, or production/shared `db:seed` command was executed.

The first attempt using `php` from PATH did not start the test suite because that command resolved to PHP 7.4.33, while Composer requires PHP >=8.3. This attempt made no database changes. Tests were then run with the installed PHP 8.3.31 executable.

### Acceptance test

Command:

```text
C:\Users\Kelascom\.config\herd\bin\php83\php.exe artisan test tests/Feature/DatabaseSeederFoundationTest.php
```

Result:

```text
PASS  Tests\Feature\DatabaseSeederFoundationTest
✓ default database seeder creates only system master foundation
✓ default database seeder is idempotent and preserves existing values and business data
Tests: 2 passed (67 assertions)
```

### Relevant regression tests

Command:

```text
C:\Users\Kelascom\.config\herd\bin\php83\php.exe artisan test tests/Feature/AuthenticationTest.php tests/Feature/BusinessAdjustmentTest.php
```

Result:

```text
PASS  Tests\Feature\AuthenticationTest
PASS  Tests\Feature\BusinessAdjustmentTest
Tests: 21 passed (116 assertions)
```

These regressions cover the bootstrap administrator/login lifecycle and confirm that an explicit full `BusinessAdjustmentSeeder` invocation still supplies its existing policy and business reference foundation.

PHP lint also passed for both changed seeders and the new test file.

## 8. Business Data Negative Assertions

On a freshly migrated SQLite in-memory database, the test runs `DatabaseSeeder` and requires a zero row count for all of these verified business tables:

| Domain | Tables asserted empty |
|---|---|
| Organization and counterparties | `branches`, `suppliers`, `customer_types` |
| Product reference and product | `medicine_categories`, `medicine_groups`, `dosage_forms`, `medicine_units`, `medicine_manufacturers`, `medicines` |
| Warehouse and inventory | `warehouses`, `medicine_stocks`, `stock_movements` |
| Procurement | `purchase_requests`, `purchase_orders`, `supplier_invoices`, `supplier_payments` |
| Sales and returns | `sales`, `return_orders`, `credit_notes` |
| Finance | `financial_records` |
| Clinical operations | `patients`, `prescriptions` |
| Workforce/history | `shifts`, `attendance_records`, `audit_logs` |

All negative assertions passed on the first seed and again after the idempotency scenario, except for the single supplier deliberately created by the preservation test.

The same execution also proves no indirect business seeding from the allowed foundation chain because all listed downstream business tables remain empty after the complete default `DatabaseSeeder` run.

## 9. Existing Data Preservation Test

The preservation scenario:

1. Creates one supplier fixture with code `EXISTING-SUPPLIER`.
2. Runs default `DatabaseSeeder`.
3. Captures system counts and edits the currency setting to `USD`.
4. Runs default `DatabaseSeeder` a second time.
5. Verifies the supplier code, name, timestamp, and sole-row count are unchanged.
6. Verifies all other audited business tables remain empty.
7. Verifies `USD` is retained and all system counts are unchanged.

Result: **PASS**.

## 10. File yang Berubah

| File | Change |
|---|---|
| `database/seeders/DatabaseSeeder.php` | Removed 16 business-seeder calls and invoked the mixed seeder in foundation-only mode |
| `database/seeders/BusinessAdjustmentSeeder.php` | Added backward-compatible `includeBusinessData` control and separated governance execution from business reference execution |
| `tests/Feature/DatabaseSeederFoundationTest.php` | Added foundation, negative, idempotency, configuration-preservation, and existing-business-data tests |
| `PROJECT_BASELINE/EDD/ERP-V24-003_MASTER_SYSTEM_SEEDER_IMPLEMENTATION.md` | Added this implementation report |

The prior audit report `ERP-V24-002_MASTER_SYSTEM_SEEDER_AUDIT.md` remains present and unchanged by this implementation turn.

## 11. Migration / Schema Change Status

No migration or schema file was created or modified by this implementation. No schema design change was required.

The working tree already contained an unrelated untracked migration, `database/migrations/2026_08_05_000001_add_procurement_letter_type_to_purchase_orders.php`, before this task began. It was neither opened for modification nor changed as part of the seeder hardening.

## 12. Git Diff Review

Review of the task-scoped diff confirms:

- `DatabaseSeeder` contains only approved foundation calls.
- The mixed-seeder change is backward compatible for existing explicit calls.
- No business workflow, controller, service, model, API, or migration was changed.
- No destructive database command was run.
- PHP lint passed.
- `git diff --check` reported no whitespace errors for task files.

The repository had numerous unrelated modified/untracked files before implementation. They were preserved and excluded from the task-scoped review; a repository-wide clean status cannot be claimed.

## 13. Known Limitations

- The entire project test suite was not run. Verification covered the dedicated acceptance test plus the directly relevant authentication and business-adjustment regression suites.
- Tests require PHP >=8.3. The `php` command currently resolves inconsistently to PHP 7.4.33 despite the Herd wrapper content; the tests were therefore executed using the explicit PHP 8.3.31 path.
- The negative table list covers every relevant business table requested and verified against current migrations, but future business tables must be added to the test when introduced.
- Explicit execution of `BusinessAdjustmentSeeder` still intentionally creates customer types and a return reason. This is preserved compatibility and is not reachable through default `DatabaseSeeder`.

## 14. Final Acceptance Decision

### IMPLEMENTATION PASS

| Acceptance criterion | Result |
|---|:---:|
| Default seed runs system/master foundation only | PASS |
| No business seeder in default `DatabaseSeeder` | PASS |
| No indirect business seeding | PASS |
| Both mixed seeders reviewed and safely handled | PASS |
| Required system/master configuration available | PASS |
| Seeder idempotency | PASS |
| Existing configuration values preserved | PASS |
| Fresh database receives no audited business data | PASS |
| Existing business data preserved | PASS |
| Relevant automated tests pass | PASS |
| No migration/schema change | PASS |
| No business workflow change | PASS |
| Task-scoped diff contains no unrelated change | PASS |
| Implementation report created | PASS |

The implemented default behavior now satisfies:

```text
php artisan db:seed = SYSTEM / MASTER FOUNDATION ONLY
```

