# ERP-V24-002 Master & System Seeder Audit

**Status:** Pre-implementation assessment (static audit only)  
**Audit date:** 21 October 2026  
**Scope:** `database/seeders/`, `DatabaseSeeder.php`, direct and indirect dependencies, models, records, relations, enums, configuration, governance data, and operational/business data.  
**Execution constraint:** No seeder was executed and no database was accessed or changed.

## 1. Executive Summary

The repository contains **25 seeder classes**, including `DatabaseSeeder`. The classification is:

| Classification | Count | Summary |
|---|---:|---|
| SYSTEM / MASTER | 7 | Permissions, roles, system settings, document numbering, regulatory foundation, document templates, and a local-only simulation bootstrap user |
| BUSINESS DATA | 16 | Branch, personnel, supplier, medicine/product masters, stock/batch, purchase, sale, patient/clinical records, attendance, shift, and seeded audit history |
| MIXED / NEEDS REVIEW | 2 | `BusinessAdjustmentSeeder` and `DatabaseSeeder` |

`DatabaseSeeder` is **not safe as a system/master-only fresh-database bootstrap**. It directly calls all 16 business seeders and one mixed seeder. It therefore creates sample master/business records and operational transactions/history in addition to the allowed foundation.

There are no nested `$this->call(...)` invocations inside the individual system/master seeders. The principal violation is direct and explicit in `DatabaseSeeder`, not concealed by a nested seeder call. Some seeders use services, factories, and Eloquent relations; those indirect code paths are documented below and do not change the classification.

**Final decision: B. `DatabaseSeeder` masih membuat business data.**

## 2. Seeder Inventory

| # | Seeder | Classification | Called by `DatabaseSeeder` | Primary writes / behavior |
|---:|---|---|:---:|---|
| 1 | `AttendanceSeeder` | BUSINESS DATA | Yes | `AttendanceRecord`, `AttendanceRequest`; current-day check-in and overtime request |
| 2 | `AuditTrailSeeder` | BUSINESS DATA | Yes | `AuditLog`; synthetic `system.seed` history record |
| 3 | `BranchSeeder` | BUSINESS DATA | Yes | `Branch`, operating hours, branch-user pivot; creates `PST-001` operational branch |
| 4 | `BusinessAdjustmentSeeder` | MIXED / NEEDS REVIEW | Yes | System settings, `CustomerType`, `ReturnReason`, `ApprovalMatrix` |
| 5 | `DatabaseSeeder` | MIXED / NEEDS REVIEW | Entry point | Calls 23 seeders; creates bootstrap `User` and role relation; also reaches business/demo data |
| 6 | `DoctorSeeder` | BUSINESS DATA | Yes | `Doctor`, doctor schedules; deletes/recreates schedules |
| 7 | `DocumentNumberSettingSeeder` | SYSTEM / MASTER | Yes | `DocumentNumberSetting` defaults through `DocumentNumberService` |
| 8 | `DocumentPlatformSeeder` | SYSTEM / MASTER | Yes | Immutable active `DocumentPlatformTemplate` baselines linked to `DocumentType` |
| 9 | `ErpSim004SystemUserSeeder` | SYSTEM / MASTER | No | Local-only simulation administrator and `super-admin` role assignment |
| 10 | `MedicalExaminationSeeder` | BUSINESS DATA | Yes | `MedicalExamination` via factory; sample examination `EX-000001` |
| 11 | `MedicalRecordSeeder` | BUSINESS DATA | Yes | `MedicalRecordAttachment`, `MedicalRecordAudit`; synthetic medical document and audit history |
| 12 | `MedicineSeeder` | BUSINESS DATA | Yes | `MedicineCategory`, `MedicineGroup`, `DosageForm`, `MedicineUnit`, `MedicineManufacturer`, and a priced product/medicine |
| 13 | `PatientQueueSeeder` | BUSINESS DATA | Yes | `PatientQueue` through `PatientQueueService`; current-day queue |
| 14 | `PatientSeeder` | BUSINESS DATA | Yes | `Patient` and patient visit; identifiable-looking demo profile and completed visit |
| 15 | `PermissionSeeder` | SYSTEM / MASTER | Yes | System permissions for application modules/actions and regulatory operations |
| 16 | `PharmacistSeeder` | BUSINESS DATA | Yes | `Pharmacist`, SIP history; deletes/recreates credential history |
| 17 | `PrescriptionSeeder` | BUSINESS DATA | Yes | `Prescription` and items; pending operational prescription |
| 18 | `PurchaseSeeder` | BUSINESS DATA | Yes | `PurchaseOrder` and items, tax calculation; draft purchase transaction |
| 19 | `RegulatoryMasterSeeder` | SYSTEM / MASTER | Yes | Regulatory legal sources, document types, categories, numbering definitions, and rules |
| 20 | `RoleSeeder` | SYSTEM / MASTER | Yes | System roles and permission-role pivots |
| 21 | `SaleSeeder` | BUSINESS DATA | Yes | `Sale` via `SaleService`, sale item, and related stock/accounting side effects possible through service |
| 22 | `ShiftSeeder` | BUSINESS DATA | Yes | Operational shift definitions (`PG-001`, `SR-001`) |
| 23 | `StockSeeder` | BUSINESS DATA | Yes | `MedicineStock`, batch `BATCH-SEED-001`, initial `StockMovement` of 100 units |
| 24 | `SupplierSeeder` | BUSINESS DATA | Yes | Sample supplier `SUP-001`, commercial/tax/payment attributes |
| 25 | `SystemSettingSeeder` | SYSTEM / MASTER | Yes | All default `SystemSetting` definitions through `SystemSettingService` |

Inventory coverage: **25/25 seeder files reviewed**.

## 3. System/Master Seeders

### `PermissionSeeder`

- Seeds system authorization metadata, not business events.
- Creates the action matrix for modules and the additional regulatory permissions.
- Uses `is_system = true` and restores soft-deleted definitions.
- Dependency: none on another seeder; `RoleSeeder` must run after it to obtain the permissions.
- Classification: **SYSTEM / MASTER**.

### `RoleSeeder`

- Seeds nine system roles: `super-admin`, `admin-pusat`, `admin-cabang`, `dokter`, `apoteker`, `kasir`, `purchasing`, `supervisor`, and `owner`.
- Synchronizes role-permission pivots using the complete permission set or filtered subsets.
- Data dependency: `PermissionSeeder` must have completed. It does not invoke that seeder itself.
- Classification: **SYSTEM / MASTER**.

### Bootstrap user in `DatabaseSeeder`

- Creates one initial administrator from `production.bootstrap_admin` configuration.
- Enforces name, valid email, and password length of at least 12 characters.
- Sets active state, forces password change, and links `super-admin`.
- Data dependency: `RoleSeeder` must have created `super-admin`.
- The record itself is permitted system foundation. The enclosing `DatabaseSeeder` is mixed because of its subsequent business calls.

### `ErpSim004SystemUserSeeder`

- Creates or updates a simulation administrator only in the `local` environment.
- Requires an existing `super-admin` role; otherwise `firstOrFail()` stops execution.
- It is not called by `DatabaseSeeder` and therefore is not part of the default seed path.
- Classification: **SYSTEM / MASTER**, with the operational guard that it is local/test support rather than production foundation.

### `SystemSettingSeeder`

- Calls `SystemSettingService::seedDefaults()` only.
- Seeds system-level definitions for company identity, regional/currency formatting, document prefixes, tax policies, cash, inventory policies, product policy, clinic policy, purchase policy, pricing policy, sales/return policy, dashboard, notifications, print, upload, and backup retention.
- This includes currency (`IDR`), tax percentages/modes, and application policies as settings rather than standalone currency/tax master tables.
- No customer, supplier, product, stock, or transaction row is created.
- Classification: **SYSTEM / MASTER**.

### `DocumentNumberSettingSeeder`

- Calls `DocumentNumberService::ensureDefaults()`.
- Creates missing numbering configurations; it does not create document transactions or consume a sequence number.
- Classification: **SYSTEM / MASTER**.

### `RegulatoryMasterSeeder`

- Seeds immutable/versioned regulatory configuration: `RegulatoryLegalSource`, `DocumentType`, `RegulatoryCategory`, `DocumentNumberSetting`, and `RegulatoryRule`.
- Creates relations from categories/rules to legal sources and document types.
- Rules contain predicates, required facts/authority, supplier qualification flags, grouping/separation rules, priority, severity, and provenance.
- It seeds governance/configuration only; it does not create a purchase order, supplier, product, regulatory assignment, generated document, or evidence event.
- Classification: **SYSTEM / MASTER**.

### `DocumentPlatformSeeder`

- Seeds immutable/versioned built-in document-template configuration.
- Requires the `DocumentType` rows installed by `RegulatoryMasterSeeder` and fails clearly if they are absent.
- Creates no generated document, purchase, supplier, or product data.
- Classification: **SYSTEM / MASTER**.

### System/master dependency safety

| Seeder | Direct code dependency | Required pre-existing data | Calls a business seeder? | Creates business data indirectly? |
|---|---|---|:---:|:---:|
| `PermissionSeeder` | Eloquent only | None | No | No |
| `RoleSeeder` | Eloquent collections/relations | Permissions | No | No |
| Bootstrap user (`DatabaseSeeder`) | Hash/config/Eloquent | `super-admin` role | N/A | No for this block alone |
| `ErpSim004SystemUserSeeder` | Environment/config/hash | `super-admin` role | No | No |
| `SystemSettingSeeder` | `SystemSettingService::seedDefaults()` | None | No | No; only `SystemSetting` |
| `DocumentNumberSettingSeeder` | `DocumentNumberService::ensureDefaults()` | None | No | No; only numbering configuration |
| `RegulatoryMasterSeeder` | Payload hashing and regulatory snapshot constants | Its own ordered records | No | No |
| `DocumentPlatformSeeder` | Payload hashing | Regulatory `DocumentType` | No | No |

Conclusion for hidden dependencies: **no system/master seeder indirectly calls a business seeder**. The unsafe business path is explicit in `DatabaseSeeder`.

## 4. Business Seeders

The following seeders are prohibited from the system/master-only path because they install tenant-specific, sample, clinical, inventory, or transactional data:

| Seeder | Business reason | Important dependencies / relations |
|---|---|---|
| `BranchSeeder` | Creates an actual operating branch and hours | Assigns bootstrap admin to branch |
| `DoctorSeeder` | Creates sample practitioner and schedule | Requires branch `PST-001` |
| `PharmacistSeeder` | Creates sample practitioner and license history | Standalone, later used by prescriptions |
| `SupplierSeeder` | Creates a commercial counterparty | Later required by purchase |
| `MedicineSeeder` | Creates product/category/unit/manufacturer and prices | Later required by stock, purchase, prescription, and sale |
| `ShiftSeeder` | Creates operational schedules | Can support queue/session operations |
| `StockSeeder` | Creates batch, quantity, and stock movement history | Requires branch and medicine; optionally bootstrap admin |
| `PatientSeeder` | Creates patient and completed visit | Uses branch, doctor, bootstrap admin |
| `PurchaseSeeder` | Creates a draft purchase order and lines | Requires branch, supplier, medicine; uses `TaxEngine` |
| `PrescriptionSeeder` | Creates prescription and medicine line | Requires branch, patient, medicine; links doctor/pharmacist/admin when available |
| `SaleSeeder` | Creates POS/sales transaction and line | Requires branch, available stock, bootstrap admin; optionally patient; uses `SaleService` |
| `PatientQueueSeeder` | Creates current-day operational queue | Requires branch, patient, admin; optionally doctor/shift session; uses service |
| `MedicalExaminationSeeder` | Creates clinical encounter | Requires branch, patient, doctor; uses factory |
| `MedicalRecordSeeder` | Creates medical attachment and audit history | Requires patient/admin; optionally branch/examination |
| `AttendanceSeeder` | Creates current-day check-in and overtime request | Requires bootstrap admin and first branch |
| `AuditTrailSeeder` | Creates synthetic history | Links bootstrap admin when present |

## 5. Mixed Seeders

### `BusinessAdjustmentSeeder`

This seeder combines three different concerns:

1. **System settings** through `SystemSettingService::seedDefaults()` — SYSTEM / MASTER.
2. **Approval matrices** for stock minus, price changes, discounts, voids, returns, purchase requests, exchanges, prescription products, stock adjustments, and deletion — governance configuration and acceptable as SYSTEM / MASTER, subject to role availability.
3. **Customer types** (`UMUM`, `MEMBER`, `NAKES`, `KLINIK`, `RESELLER`) and a return reason — business reference data. Under the task's strict rule that customer/business classification data is not system foundation, this is BUSINESS DATA.

Because system configuration and business reference data are written by the same `run()` method, the whole seeder is classified **MIXED / NEEDS REVIEW**. Its approval-matrix role lookups are satisfied by the current order because `RoleSeeder` runs immediately before it.

### `DatabaseSeeder`

`DatabaseSeeder` performs allowed foundation work (permissions, roles, bootstrap admin, settings, numbering, regulatory data, templates) and forbidden business work (all operational/demo seeders). It is therefore **MIXED / NEEDS REVIEW** as an implementation unit and unsafe as the default system foundation entry point.

## 6. DatabaseSeeder Dependency Tree

The exact direct call order is:

```text
DatabaseSeeder
├── PermissionSeeder                         [SYSTEM / MASTER]
├── RoleSeeder                               [SYSTEM / MASTER]
│   └── data dependency: PermissionSeeder
├── BusinessAdjustmentSeeder                 [MIXED / NEEDS REVIEW]
│   ├── SystemSettingService::seedDefaults   [SYSTEM / MASTER]
│   ├── CustomerType                         [BUSINESS DATA]
│   ├── ReturnReason                         [BUSINESS DATA]
│   └── ApprovalMatrix                       [SYSTEM / MASTER governance]
│       └── intended dependency: roles (already available in actual order)
├── bootstrap User + super-admin pivot       [SYSTEM / MASTER]
│   └── data dependency: RoleSeeder
├── BranchSeeder                             [BUSINESS DATA]
├── SystemSettingSeeder                      [SYSTEM / MASTER]
│   └── SystemSettingService::seedDefaults
├── DocumentNumberSettingSeeder              [SYSTEM / MASTER]
│   └── DocumentNumberService::ensureDefaults
├── RegulatoryMasterSeeder                   [SYSTEM / MASTER]
├── DocumentPlatformSeeder                   [SYSTEM / MASTER]
│   └── data dependency: RegulatoryMasterSeeder.DocumentType
├── DoctorSeeder                             [BUSINESS DATA]
│   └── BranchSeeder
├── PharmacistSeeder                         [BUSINESS DATA]
├── SupplierSeeder                           [BUSINESS DATA]
├── MedicineSeeder                           [BUSINESS DATA]
├── ShiftSeeder                              [BUSINESS DATA]
├── StockSeeder                              [BUSINESS DATA]
│   ├── BranchSeeder
│   ├── MedicineSeeder
│   └── bootstrap User (optional creator)
├── PatientSeeder                            [BUSINESS DATA]
│   ├── BranchSeeder
│   ├── DoctorSeeder (optional relation)
│   └── bootstrap User (optional creator)
├── PurchaseSeeder                           [BUSINESS DATA]
│   ├── BranchSeeder
│   ├── SupplierSeeder
│   └── MedicineSeeder
├── PrescriptionSeeder                       [BUSINESS DATA]
│   ├── BranchSeeder
│   ├── PatientSeeder
│   ├── MedicineSeeder
│   ├── DoctorSeeder (optional relation)
│   ├── PharmacistSeeder (optional relation)
│   └── bootstrap User (optional creator)
├── SaleSeeder                               [BUSINESS DATA]
│   ├── BranchSeeder
│   ├── StockSeeder
│   ├── PatientSeeder (optional relation)
│   └── bootstrap User
├── PatientQueueSeeder                       [BUSINESS DATA]
│   ├── BranchSeeder
│   ├── PatientSeeder
│   ├── bootstrap User
│   ├── DoctorSeeder (optional relation)
│   └── ShiftSession (optional; no session seeder in this inventory)
├── MedicalExaminationSeeder                 [BUSINESS DATA]
│   ├── BranchSeeder
│   ├── PatientSeeder
│   ├── DoctorSeeder
│   └── bootstrap User (optional creator)
├── MedicalRecordSeeder                      [BUSINESS DATA]
│   ├── PatientSeeder
│   ├── bootstrap User
│   ├── BranchSeeder (optional relation)
│   └── MedicalExaminationSeeder (optional relation)
├── AttendanceSeeder                         [BUSINESS DATA]
│   ├── bootstrap User
│   └── BranchSeeder
└── AuditTrailSeeder                         [BUSINESS DATA]
    └── bootstrap User (optional actor)

Not called by DatabaseSeeder:
└── ErpSim004SystemUserSeeder                [SYSTEM / MASTER; local only]
    └── data dependency: RoleSeeder.super-admin
```

Notes:

- No individual seeder other than `DatabaseSeeder` invokes `$this->call(...)`.
- Service calls (`SystemSettingService`, `DocumentNumberService`, `TaxEngine`, `SaleService`, `PatientQueueService`) and the examination factory are indirect implementation dependencies, not nested seeder invocations.
- Several business seeders select the first available record rather than a stable identity. This reinforces their demo/operational nature and makes their result dependent on existing tenant data.

## 7. Forbidden Business Data

The default `DatabaseSeeder` currently creates or can create the following forbidden classes of data:

- **Supplier:** `SupplierSeeder` creates `SUP-001`.
- **Customer/business segmentation:** `BusinessAdjustmentSeeder` creates customer types. There is no dedicated `CustomerSeeder`, but customer-domain reference data is still installed.
- **Product / medicine:** `MedicineSeeder` creates Paracetamol 500 mg with commercial prices and tax classification.
- **Business category and unit:** medicine category, group, dosage form, unit, and manufacturer are inserted together with the product.
- **Business unit / branch:** `BranchSeeder` creates `PST-001`, operating hours, and a user assignment.
- **Warehouse:** no dedicated `WarehouseSeeder` exists and no warehouse row was found in current seeders.
- **Batch / stock:** `StockSeeder` creates a batch, expiry date, quantity, and initial movement.
- **Purchase:** `PurchaseSeeder` creates a purchase order and items. No dedicated purchase-request, receiving, supplier-invoice, supplier-payment, supplier-debt, credit-note, or supplier-return seeder was found.
- **Sales / POS:** `SaleSeeder` creates a sale through the domain service and may trigger the service's normal related side effects.
- **Customer return:** no customer-return transaction seeder was found; return policies/reasons are configuration/reference data in the mixed seeder/settings.
- **Clinical operations:** patient, visit, queue, examination, medical record attachment/audit, doctor, pharmacist, prescription, and prescription items.
- **Workforce operations:** shifts, attendance record, and overtime request.
- **Business history:** audit log, medical-record audit, stock movement, visits, license history, and transaction timestamps.

No dedicated seeder was found for standalone tax classes, currencies, warehouses, purchase requests, goods receiving, supplier invoices/payments, returns, credit notes, or general financial transactions. Their absence does not make the default path safe because the business data listed above is already sufficient to fail the gate.

## 8. Required System Foundation

Based on the application code inspected, the safe fresh-database foundation should contain only:

1. Permissions.
2. Roles and role-permission mappings.
3. One configuration-driven bootstrap administrator and its role mapping.
4. System settings, including currency, tax, regional, document, inventory, pricing, sales, return, notification, print, upload, and backup policies.
5. Document number settings without generated business documents or consumed sequence events.
6. Regulatory legal sources, document types, regulatory categories, governance rules, and regulatory numbering configuration.
7. Built-in document platform templates that depend on regulatory document types.
8. Approval matrices/governance configuration after required roles exist.

Items that may look like "master" data but must remain outside the system-foundation path under this audit's rules include branch, shift, doctors, pharmacists, suppliers, customer types, return reasons, product categories/groups/forms/units/manufacturers, products, warehouses, batches, and opening stock.

## 9. Recommended Seeder Structure

This is a recommendation only; no implementation was performed.

```text
DatabaseSeeder                         # SYSTEM / MASTER FOUNDATION only
├── PermissionSeeder
├── RoleSeeder
├── BootstrapAdminSeeder               # extract current bootstrap block
├── SystemSettingSeeder
├── DocumentNumberSettingSeeder
├── RegulatoryMasterSeeder
├── DocumentPlatformSeeder
└── ApprovalMatrixSeeder               # extract governance-only records

BusinessReferenceSeeder                # explicit opt-in, never called by DatabaseSeeder
├── BranchSeeder
├── ShiftSeeder
├── DoctorSeeder
├── PharmacistSeeder
├── SupplierSeeder
├── CustomerTypeSeeder
├── ReturnReasonSeeder
└── Product/Medicine reference seeders

DemoBusinessSeeder                     # local/demo/test opt-in only
├── MedicineSeeder (sample product portion)
├── StockSeeder
├── PatientSeeder
├── PurchaseSeeder
├── PrescriptionSeeder
├── SaleSeeder
├── PatientQueueSeeder
├── MedicalExaminationSeeder
├── MedicalRecordSeeder
├── AttendanceSeeder
└── AuditTrailSeeder
```

Recommended dependency rules:

- Foundation seeders must never call business/reference/demo seeders.
- Business and demo aggregators may depend on foundation, but never the reverse.
- Separate governance configuration from customer/return business reference data currently combined in `BusinessAdjustmentSeeder`.
- Keep local simulation identities explicitly environment-guarded and opt-in.
- Prefer stable keys over `first()` when business/demo fixtures relate records.
- Make every aggregate entry point's intended environment and data class explicit in its class name and documentation.

## 10. Final Decision

### Decision B — `DatabaseSeeder` masih membuat business data

Evidence:

- It directly invokes **16 BUSINESS DATA seeders**.
- It directly invokes `BusinessAdjustmentSeeder`, which is **MIXED / NEEDS REVIEW** and writes customer types and a return reason alongside system configuration.
- It creates sample suppliers, medicines/products, product references, branch/hours, practitioners, patient/visit, batch/opening stock, purchase, prescription, sale, queue, examination, medical record/history, attendance/overtime, shifts, and audit history.
- There is no hidden system-to-business seeder call that would require Decision C; the forbidden path is already explicit in `DatabaseSeeder`.

Therefore `DatabaseSeeder` does **not** meet the required constraint that it call only SYSTEM / MASTER FOUNDATION seeders.

## Quality Gate Result

| Gate | Result | Evidence |
|---|:---:|---|
| No source code changed | PASS | Audit added only this Markdown report |
| No migration changed | PASS | No migration edits performed |
| No database changed | PASS | No `db:seed`, migrations, database CLI, or application write command executed |
| All seeders inventoried | PASS | 25/25 files classified |
| Seeder dependencies identified | PASS | Direct call order, data prerequisites, service/factory paths, and relations documented |
| All business seeders identified | PASS | 16 business seeders plus business portions of the mixed seeder documented |
| `DatabaseSeeder` behavior explained definitively | PASS | Exact call tree and final Decision B recorded |

