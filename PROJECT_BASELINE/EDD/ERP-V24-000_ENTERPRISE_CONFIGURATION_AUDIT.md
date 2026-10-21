# ERP-V24-000 Enterprise Configuration Audit

## Document Control

| Attribute | Value |
| --- | --- |
| Document | `ERP-V24-000_ENTERPRISE_CONFIGURATION_AUDIT.md` |
| Program | Enterprise ERP v2.4 |
| Phase | Pre-Implementation Assessment |
| Audit date | 5 August 2026 |
| Repository | `D:\Pur\Product\Apotek-2026` |
| Branch | `codex/erp-v2.3-official-document-templates` |
| Audited revision | `4615f62` plus the existing ERP v2.3 working-tree baseline |
| Method | Static architecture, source, schema, route, view, menu, configuration, and test-evidence inspection |
| Change boundary | Documentation only; no source, migration, database, workflow, business rule, or API change |
| Status | COMPLETE |

## 1. Executive Summary

ERP already has a substantial configuration foundation. The audit found an
active database-backed `SystemSetting` implementation with 161 definitions in
17 groups, a branch master, pharmacist and regulatory authority masters, a
document-signature master, a concurrency-safe document-number service, a
legacy document-template catalog, and the versioned Enterprise Document
Platform template catalog.

The correct direction for ERP v2.4 is therefore **not** to build a second
configuration module. The recommended decision is a combination of:

1. **OPTION A - REUSE EXISTING CONFIGURATION** for company settings, branches,
   pharmacists, signatures, numbering, registries, and Document Platform.
2. **OPTION B - REFINE EXISTING CONFIGURATION** to establish explicit ownership,
   expose currently backend-only numbering configuration, rationalize the two
   template catalogs, and organize configuration menus by responsibility.
3. **OPTION C - NEW CONFIGURATION** only for a PNG stamp if the business confirms
   that a stamp is required. This should be a new configuration item that reuses
   the existing attachment lifecycle, not a new settings engine or document
   engine.

No fully obsolete configuration module was found. Four tax keys are explicitly
marked as legacy fallbacks and must remain for backward compatibility until a
separate usage and data-retirement assessment proves they can be removed. The
eight settings in the `document` group are stored and editable but have no
explicit runtime consumer outside settings tests; the actual numbering source
is `document_number_settings`. They are the clearest configuration duplication
candidate, but this audit does not remove or alter them.

The principal architectural gaps are:

- company and facility identity is distributed across global settings,
  branches, and regulatory profiles without a documented ownership contract;
- document numbering is robust but has no operator-facing configuration screen,
  no branch scope, no pattern/token DSL, and no audited manual reset action;
- legacy `document_templates` and enterprise `document_platform_templates`
  overlap in catalog responsibility;
- official Atlas Farma templates use a pinned logo asset and fixed layout while
  other printed documents use global settings, creating different branding
  sources by document family;
- PNG signatures exist, but PNG stamps do not;
- configuration-related menus are split between **Laporan**, **Master Data**,
  and **Pengaturan**, and one menu entry is exactly duplicated.

### Audit Decision

| Decision area | Result |
| --- | --- |
| Existing configuration reusable | YES |
| Broad new configuration module required | NO |
| Existing configuration needs refinement | YES |
| Source code changed by this audit | NO |
| Migration created or changed by this audit | NO |
| Database changed by this audit | NO |
| Workflow or business rule changed by this audit | NO |
| API changed by this audit | NO |
| Audit quality gate | PASS |

## 2. Audit Scope and Evidence

The audit inspected the current working-tree implementation because it contains
the latest ERP v2.3 Document Platform and official-template work. Existing
uncommitted ERP v2.3 changes were treated as a frozen baseline and were not
modified by this task.

Evidence classes inspected:

- web and API routes in `routes/`;
- controllers and requests in `app/Http/`;
- models in `app/Models/`;
- services, adapters, repositories, and support classes in `app/Services/` and
  `app/Support/`;
- migrations and seeders in `database/`;
- menus and screens in `resources/views/`;
- technical configuration in `config/`;
- official template assets in `resources/document-platform/`;
- relevant unit and feature tests in `tests/`.

This audit did not execute migrations, seeders, writes, or direct database
updates. Runtime business data was not modified or reconstructed. Statements
about existence and architecture are based on implementation evidence; settings
with no direct static reference are classified as requiring runtime trace, not
automatically obsolete.

## 3. Current Configuration Architecture

### 3.1 Configuration Layers

| Layer | Current source | Responsibility | Current state |
| --- | --- | --- | --- |
| Runtime infrastructure | `.env` through `config/*.php` | Application, database, cache, queue, session, storage, mail, security, production, regulatory, and Document Platform toggles | ACTIVE |
| Global operational configuration | `system_settings` | Company identity, regional format, tax, policy, printing, upload, and backup values | ACTIVE |
| Location master | `branches` | Branch code, name, address, city, province, postal code, and phone | ACTIVE |
| Operational APJ master | `pharmacists`, `branch_user` | Pharmacist identity, SIPA, STRA, branch association, and operational APJ selection | ACTIVE |
| Regulatory facility and authority | `regulatory_facility_profiles`, `regulatory_authority_assignments` | Effective-dated, versioned legal facility and authority evidence | ACTIVE for regulatory documents |
| Signature asset | `document_signatures` | User-linked signature image, role, active flag, and validity dates | ACTIVE |
| Number definition and state | `document_number_settings`, `document_number_sequences` | Prefix/suffix/date/sequence format and last allocated number | ACTIVE |
| Legacy template catalog | `document_templates` | Uploaded spreadsheet templates and compatibility template metadata | ACTIVE compatibility and management surface |
| Enterprise template catalog | `document_platform_templates` | Version, effective date, scope, format, hash, mapping, provenance, and immutable template resolution | ACTIVE |
| Official Atlas Farma assets | `resources/document-platform/templates/` and Blade views | Pinned source workbooks, logo, browser-print layout, and spreadsheet layout | ACTIVE for four operational order letters |

### 3.2 Current Resolution Boundaries

Current consumers do not resolve all identity from a single profile:

```text
Receipt / general print
  -> SystemSetting company + print groups
  -> optional Branch address and phone override

Operational Purchase Order letter
  -> PurchaseOrder.branch
  -> active branch-linked Pharmacist
  -> active DocumentSignature for the pharmacist user
  -> pinned Atlas Farma logo and official template layout

Regulatory document
  -> RegulatoryFacilityProfile
  -> RegulatoryAuthorityAssignment
  -> Regulatory resolver and Document Platform
```

This separation is valid where contexts differ, but field ownership and
precedence are not documented as a canonical contract. The gap is governance,
not the absence of data storage.

### 3.3 Technical Configuration

The repository has active Laravel configuration files for application,
authentication, cache, database, Document Platform, filesystems, formatting,
logging, mail, pharmacy, production, queue, regulatory, security, services, and
session concerns.

Important precedence examples already implemented:

- `FormatterService` reads regional values from `SystemSetting` and falls back
  to `config/formatting.php`;
- pricing policy reads `default_margin_*` from system settings and falls back to
  `config/pharmacy.php`;
- `config/document_platform.php` and `config/regulatory.php` hold deployment and
  feature-authority switches, not user-editable business identity;
- `config/production.php` holds backup, recovery, and retention environment
  values;
- `config/security.php` holds HTTP security settings.

The DB-setting-to-config fallback is an appropriate pattern. It should be
documented as precedence rather than consolidated into one storage mechanism,
because infrastructure secrets and deployment toggles must not be moved into an
operator-editable settings table.

## 4. Existing Feature Inventory

### 4.1 Source Object Map

| Object | Controller | Model | Migration | View | Menu | Dedicated API |
| --- | --- | --- | --- | --- | --- | --- |
| Global company/system settings | `SystemSettingController` | `SystemSetting` | `2026_06_29_000004_create_system_settings_tables.php` | `resources/views/system/settings/index.blade.php` | Pengaturan > Pengaturan Sistem | NO |
| Branch | `BranchController` | `Branch` | `2026_06_29_000003_create_branches_tables.php` | `resources/views/master/branches/index.blade.php` | Master Data > Cabang | NO CRUD API; branch context is exposed indirectly by authentication |
| Pharmacist/APJ | `PharmacistController` | `Pharmacist`, `PharmacistSipHistory`, `PharmacistDocument` | `2026_06_29_000006_create_pharmacists_tables.php` | `resources/views/master/pharmacists/index.blade.php` | Master Data > Apoteker | NO |
| Regulatory facility profile | No dedicated CRUD controller found | `RegulatoryFacilityProfile` | `2026_07_24_000001_create_enterprise_regulatory_foundation.php` | No dedicated screen found | No direct menu | NO |
| Regulatory authority assignment | No dedicated CRUD controller found | `RegulatoryAuthorityAssignment` | `2026_07_24_000001_create_enterprise_regulatory_foundation.php` | No dedicated screen found | No direct menu | NO |
| Signature master | `DocumentSignatureController` | `DocumentSignature` | `2026_07_08_000006_create_document_management_tables.php` | `resources/views/master/document-signatures/index.blade.php` | Laporan > Master Tanda Tangan | NO |
| Legacy template master | `DocumentTemplateController` | `DocumentTemplate`, `DocumentType` | `2026_07_08_000006_create_document_management_tables.php`; enhanced by `2026_07_09_000002_enhance_document_templates_management.php` | `resources/views/master/document-templates/index.blade.php` | Laporan > Template Dokumen | NO |
| Enterprise template resolver | Used through `DocumentPlatformController` | `DocumentPlatformTemplate` | `2026_07_25_000001_create_enterprise_document_platform.php` | Document Platform operational views | No dedicated template-master menu | NO |
| Document registry | `DocumentRegistryController`; platform lifecycle through `DocumentPlatformController` | `DocumentRegistry` and platform document/artifact/activity models | Document management and Document Platform migrations | Registry and Document Platform views | Laporan > Registri Dokumen | NO |
| Document numbering | No dedicated controller | `DocumentNumberSetting`, `DocumentNumberSequence` | `2026_06_30_000009_create_document_numbering_tables.php` | No dedicated view | No direct menu | NO |

### 4.2 Company, Pharmacy, and Identity Inventory

| Requested capability | Finding | Existing source | Assessment |
| --- | --- | --- | --- |
| Company Profile | YES | `SystemSettingService` group `company` | REUSE |
| Pharmacy Profile | PARTIAL | `pharmacy_clinic_name` plus Branch | No dedicated canonical pharmacy-profile object |
| Organization Profile | PARTIAL | Same global company settings | Naming alias, not a separate business object |
| Business Profile | PARTIAL | Same global company settings | Naming alias, not a separate business object |
| Store Profile | PARTIAL | Branch master | Branch is the existing store/location object |
| Master Profile | NO dedicated object | Data is distributed by scope | Do not create a duplicate profile table |
| Cabang | YES | `Branch` | REUSE |
| System Identity | YES, distributed | `config('app.name')`, company settings, pharmacy name, and Branch | REFINE ownership and fallback |
| Header Surat | PARTIAL | Receipt header setting; official order-letter layout is template-owned | REFINE by document family, not one global header |
| Logo | YES | Global `logo`, receipt logo, and pinned Atlas Farma official logo | REFINE ownership; do not silently substitute official master asset |
| Alamat | YES | Global company address, Branch address, regulatory legal address | Scope-specific sources exist |
| Telepon | YES | Global company phone, Branch phone, pharmacist phone | Scope-specific sources exist |
| Email | YES globally | Company and regulatory facility email | Branch has no email field |
| Website | YES globally | `company_website` | Branch has no website field |
| APJ | YES | Pharmacist and regulatory authority assignment | Operational and regulatory contexts differ |
| SIPA | YES | `pharmacists.sip_number`; regulatory authority `license_number` | REUSE |
| STRA | YES | `pharmacists.str_number` | REUSE; current official order layout does not display it |
| PNG Signature | YES | `document_signatures.signature_path` | REUSE; operational official letters accept only a valid PNG at render time |
| PNG Stamp | NO | No model field, setting key, service, migration, route, view, or template binding found | Conditional NEW item only |

### 4.3 Global Setting Inventory

`SystemSettingService` defines 161 settings in 17 groups:

| Group | Count | State |
| --- | ---: | --- |
| `company` | 12 | ACTIVE |
| `regional` | 11 | ACTIVE |
| `document` | 8 | STORED; no direct runtime consumer identified |
| `tax` | 13 | ACTIVE with four explicit legacy fallbacks |
| `cash` | 2 | ACTIVE/needs per-key trace |
| `inventory` | 13 | ACTIVE |
| `product_policy` | 6 | Definitions exist; per-key runtime trace recommended |
| `clinic` | 3 | ACTIVE/needs per-key trace |
| `purchase_policy` | 8 | ACTIVE/needs per-key trace |
| `pricing_policy` | 36 | ACTIVE, including dynamic key lookup |
| `sales_policy` | 7 | ACTIVE/needs per-key trace |
| `customer_return_policy` | 11 | ACTIVE |
| `dashboard_policy` | 6 | Definitions exist; per-key runtime trace recommended |
| `notification_policy` | 4 | Definitions exist; per-key runtime trace recommended |
| `print` | 17 | ACTIVE through `ReceiptService` and print consumers |
| `upload` | 3 | Definitions exist; per-key runtime trace recommended |
| `backup` | 1 | ACTIVE/overlaps environment retention governance |

A static literal-reference scan found 66 definitions without an explicit
consumer outside the definition, request, settings view, or settings tests.
Several of these, especially `default_margin_*`, are consumed through dynamic
keys. Consequently, **zero** of the 66 are declared obsolete by this audit.
Each requires a runtime read trace and owner decision before retirement.

### 4.4 General, App, Global, Master, and Environment Settings

| Requested name | Dedicated implementation | Current use | Obsolete? |
| --- | --- | --- | --- |
| General Setting | NO separate module | General concerns live in System Setting | Not applicable |
| System Setting | YES | Actively used by formatters, policies, printing, reports, and services | NO |
| Configuration | YES | Laravel `config/*.php` | NO |
| App Setting | NO separate business object | `config/app.php` handles deployment-level app identity | Not applicable |
| Global Setting | NO separate object | `SystemSetting` is the effective global operational store | Not applicable |
| Master Setting | NO separate object | Existing masters remain domain-owned | Not applicable |
| Environment Setting | YES as deployment configuration | `.env` through config files; no web CRUD by design | NO |

## 5. Document Configuration Audit

### 5.1 Capability Matrix

| Capability | Exists | Implementation | Gap |
| --- | --- | --- | --- |
| Unified Document Configuration screen | NO | Features are distributed across settings, template master, signatures, and backend numbering | Menu and governance refinement needed |
| Document Setting | PARTIAL | Eight `SystemSetting` keys in group `document` | Keys are not wired to canonical numbering service |
| Numbering | YES | `DocumentNumberService` and two numbering tables | No management UI/API |
| Running Number | YES | `generate()` and transactional sequence allocation | Global, not branch-scoped |
| Counter | YES | `document_number_sequences.last_number` | No operator view |
| Sequence | YES | Unique `(type, period_key)` with row lock | No audited manual reset action |
| Template Configuration | YES | Legacy template UI plus Enterprise Platform template records | Two catalogs need explicit authority rules |
| Header Configuration | PARTIAL | Receipt header is configurable; official order header is template-owned | No generic per-document header profile |
| Footer Configuration | PARTIAL | Receipt footer is configurable; official order footer/layout is fixed | No generic per-document footer profile |
| Signature Configuration | YES | User-linked image, validity, active state, CRUD UI, audit | UI accepts JPG/PNG/WEBP while official operational letter requires PNG |

### 5.2 Document Numbering

The numbering implementation is a strong reusable foundation:

- 38 default number types are defined by `DocumentNumberService`;
- each type has label, prefix, suffix, separator, number length, start number,
  reset period, date inclusion, date format, and auto-generate state;
- `preview()` calculates the next formatted number without incrementing it;
- `generate()` allocates the next sequence;
- `resolve()` supports a manual value or generated value and checks target-table
  uniqueness;
- `document_number_sequences` stores the last number by type and period;
- allocation uses a transaction retry and `lockForUpdate()`;
- daily, monthly, yearly, and never-reset behavior is supported through a period
  key;
- the regulatory number adapter reuses this service instead of creating a new
  number engine.

| Requested numbering function | Result | Notes |
| --- | --- | --- |
| Running Number Engine | YES | `DocumentNumberService` |
| Counter | YES | Sequence row `last_number` |
| Sequence | YES | Atomic type-and-period sequence |
| Format Engine | YES, structured | Prefix + optional date + padded number + suffix |
| Pattern Engine | NO | No arbitrary pattern expression or token parser |
| Preview | YES in service | No configuration UI |
| Document Token | NO | No token catalog such as branch, month name, or document attribute |
| Nomor Terakhir | YES in database | Not exposed to operator UI |
| Reset Sequence | YES implicitly | New period creates a new sequence; no manual reset command/UI/audit |

Key limitations:

1. The regulatory adapter accepts `branchId`, but the value is not applied by
   `DocumentNumberService`; numbering remains global by type and period.
2. `document_number_settings.type` is globally unique and has no branch scope,
   effective date, version, or approval lifecycle.
3. Preview is callable only programmatically.
4. The eight `SystemSetting` document prefix keys duplicate numbering intent.
   They have no explicit runtime reference beyond settings tests, while actual
   generation reads `document_number_settings`.
5. No pattern/token DSL exists. This is a capability gap, not a defect, because
   the existing structured formatter satisfies current implemented formats.

### 5.3 Template Configuration

There are two catalogs with different maturity:

| Catalog | Purpose | Strength | Concern |
| --- | --- | --- | --- |
| `document_templates` | Uploaded spreadsheet template management and existing print compatibility | UI upload, file metadata, active/default flags, preview | Basic numeric version; lacks effective dating, hash governance, scope, and immutable lifecycle |
| `document_platform_templates` | Enterprise deterministic resolution | Semantic version, status, active state, effective dates, branch/distributor/regulatory scopes, formats, layout profile, mapping, hash, provenance, approval, metadata | No dedicated operator-facing master screen; coexists with legacy catalog |

The enterprise table deliberately includes `existing_template_id` and
`existing_template_key`. This is evidence of a compatibility bridge, not an
accidental second renderer. The target should be one authoritative resolution
path with the legacy table retained as a managed source/compatibility record
until all consumers are traced.

### 5.4 Signature and Stamp

The signature master is complete enough for current operational letters:

- image upload and attachment lifecycle;
- optional user ownership;
- role label;
- active flag;
- effective validity dates;
- create, update, and deactivate service operations;
- audit events;
- Document Platform snapshot includes content hash and PNG data URI.

There is a validation mismatch worth refining: the master accepts JPG, PNG, and
WEBP, while `OperationalPurchaseOrderDocumentAdapter` only projects the asset
when it is a valid PNG. This is not a reason to add a second signature master.
The future configuration UI should make consumer requirements explicit.

No PNG stamp capability was found. A stamp should only be added after deciding:

- whether it is global or branch-specific;
- whether it is visual branding or legal evidence;
- whether it needs effective dates and version history;
- which document families may render it;
- whether a human approval is required before activation.

## 6. Official Template Audit

### 6.1 Implemented Templates

| Operational letter | Document type | Template source | Layout family |
| --- | --- | --- | --- |
| Surat Pesanan Obat Reguler | `REGULAR_DRUG_ORDER` | `atlas-farma-regular-order-v1.xlsx` | Regular |
| Surat Pesanan Obat Tertentu/Prekursor | `PRECURSOR_ORDER` | `atlas-farma-precursor-order-v1.xlsx` | Precursor |
| Surat Pesanan Alkes | `MEDICAL_DEVICE_ORDER` | Regular official workbook | Regular |
| Surat Pesanan BMHP | `BMHP_ORDER` | Regular official workbook | Regular |

All four have versioned Document Platform records. Official versions `2.3.0`
and refined `2.3.1` carry effective date, mapping, layout version, provenance,
hash, owner metadata, and supported formats. Routing uses
`PurchaseOrder.procurement_letter_type` as the single source of truth and does
not depend on product type, regulatory assignment, rule, or product name.

### 6.2 Dynamic and Fixed Data

| Element | Current source | Classification |
| --- | --- | --- |
| Facility name, address, city, phone | `PurchaseOrder.branch` snapshot | Dynamic and configurable through Branch |
| Supplier identity | Purchase Order supplier | Dynamic |
| APJ name, SIPA, STRA, phone | First active pharmacist linked to the PO branch | Dynamic, but selection policy is implicit |
| Signature PNG | Active valid `DocumentSignature` linked to APJ user | Dynamic and configurable |
| Document number | Existing document-number mechanism and Document Platform lifecycle | Dynamic |
| Item rows | Purchase Order snapshot | Dynamic |
| Procurement letter type | Purchase Order field | Dynamic, authoritative routing input |
| Official logo | `resources/document-platform/templates/atlas-farma-logo.jpg` | Pinned/hardcoded asset |
| APJ position text | `Apoteker Pengelola Apotek` | Fixed text in presenter/adapter |
| Labels, cell positions, borders, dimensions, print area | Official workbook/layout and Blade | Fixed by official master template |
| Footer and page geometry | Official template layout | Fixed by official master template |

The fixed layout is intentional and must remain faithful to the user-supplied
official template. Configurability should apply to data and governed template
versions, not allow arbitrary operators to mutate a certified layout in place.

The pinned logo differs from the global `SystemSetting.logo` and
`receipt_logo`. This is acceptable while it represents the approved master
template, but the ownership must be documented. A future replacement must be a
new template version with a new hash and provenance, not an untracked global
logo substitution.

### 6.3 Official Template Assessment

| Question | Answer |
| --- | --- |
| Are all four templates implemented? | YES |
| Are operational data fields dynamic? | YES |
| Is template routing configurable by authoritative PO type? | YES |
| Is layout freely configurable? | NO, intentionally pinned to official masters |
| Is logo sourced from global company settings? | NO |
| Are header/footer generic configuration records used? | NO |
| Is PNG signature configurable? | YES |
| Is PNG stamp configurable? | NO |

## 7. Gap Analysis

| ID | Area | Gap | Impact | Priority | Recommended disposition |
| --- | --- | --- | --- | --- | --- |
| CFG-GAP-001 | Identity ownership | Global company, Branch, and regulatory facility fields have no documented canonical precedence | Different document families can show different legal identity | High | REFINE ownership matrix and consumer contracts |
| CFG-GAP-002 | Numbering UI | Number settings, preview, and last number are backend-only | Operations cannot safely review configuration | High | REUSE service/tables; add governed management surface in a later implementation |
| CFG-GAP-003 | Number scope | Number sequences are global; adapter `branchId` is ignored | Multi-branch numbering requirements cannot be represented | High if branch-specific numbering is required | ADR and requirement decision before any schema refinement |
| CFG-GAP-004 | Duplicate document settings | Eight System Setting document keys overlap with canonical number settings and have no explicit runtime consumer | Confusing configuration and false expectation | Medium | Trace, deprecate in UI, migrate only if a real consumer is found |
| CFG-GAP-005 | Template catalogs | Legacy and enterprise template tables both describe templates | Operator and developer uncertainty over authority | High | Make platform resolver authoritative; retain compatibility bridge |
| CFG-GAP-006 | Template management UI | Enterprise templates have no dedicated governed master screen | Version/effective-date governance is code/seeder-led | Medium | REFINE existing Document Platform management |
| CFG-GAP-007 | Signature format | Master accepts formats that the operational order-letter renderer rejects | Signature appears configured but may not render | Medium | Clarify validation/helper text or normalize through existing lifecycle |
| CFG-GAP-008 | Stamp | No PNG stamp source | Documents requiring a stamp cannot resolve it | Medium, conditional | NEW configuration item only after ownership decision |
| CFG-GAP-009 | Official branding source | Official logo is pinned while other documents use global settings | Branding changes follow different procedures | Medium | Document provenance; update only through a new template version |
| CFG-GAP-010 | APJ selection | Operational adapter selects the first active branch-linked pharmacist | Multiple active pharmacists create implicit selection | High | Define explicit operational APJ assignment using existing masters or refine selection contract |
| CFG-GAP-011 | Generic header/footer | Only receipt header/footer is globally configurable | Other document families cannot share governed identity blocks | Low | Prefer template-profile data mapping; avoid one universal layout setting |
| CFG-GAP-012 | Menu placement | Template/signature masters are under Laporan, not Pengaturan | Configuration ownership is unclear | Medium | Reorganize links without duplicating features |
| CFG-GAP-013 | Runtime usage registry | 66 settings lack direct literal consumers in static scan | Obsolete and active-dynamic settings cannot be distinguished confidently | Medium | Add owner/consumer inventory and runtime read telemetry before retirement |
| CFG-GAP-014 | Regulatory master UI | Facility and authority profiles have no dedicated CRUD screen | Regulatory onboarding remains service/data-led | Medium | Separate future regulatory-governance decision; do not fold into generic company profile |

## 8. Duplication Analysis

### 8.1 Menu Duplication

| Route | Menu occurrences | Classification | Recommendation |
| --- | --- | --- | --- |
| `credit-notes.index` | Identical **Nota Kredit Supplier** in Pembelian and Keuangan | Exact duplicate navigation | Keep one canonical menu; use dashboard/context links for secondary access |
| `purchases.index` | PO, Receiving workspace, and Rekonsiliasi Pengadaan | Partly intentional reuse; reconciliation label has no distinct route parameter | Keep PO/receiving workspace split; verify reconciliation destination before future menu work |
| `returns.index` | Supplier Return with query scope and general Return without purchase scope | Intentional contextual reuse | RETAIN |
| `reports.index` | Laporan Pembelian and Laporan | Contextual alias to same destination | Prefer one report menu plus preconfigured filter/deep link if needed |

No menu named Profil Apotek or Pengaturan Dokumen currently exists. This audit
does not add either menu.

### 8.2 Service Duplication

| Services | Finding | Classification |
| --- | --- | --- |
| `DocumentNumberService` and `ExistingDocumentNumberAdapter` | Adapter delegates to existing service | REUSE, not duplicate engine |
| `DocumentRegistryService`, `ExistingDocumentRegistryAdapter`, and `ExistingDocumentPlatformRegistryAdapter` | Adapters integrate regulatory/platform ports with existing registry and add platform evidence/activity behavior | Compatibility integration, not an independent registry engine |
| `DocumentSignatureService` and `DocumentPlatformSignatureService` | First manages image master; second creates actor/signature evidence metadata | Different responsibilities |
| `DocumentTemplateService` and `EloquentDocumentTemplateResolver` | First manages legacy files; second resolves enterprise effective-dated templates | Overlapping catalog domain; requires authority refinement |
| Spreadsheet, PDF, and print renderers | Format-specific implementations registered behind platform ports | Expected strategy implementations, not duplicates |

### 8.3 Model and Table Duplication

Automated migration inspection found **no table name created more than once** by
`Schema::create`. No duplicate settings, template, signature, or numbering table
name was found.

Semantic overlaps that need governance:

- `DocumentTemplate` and `DocumentPlatformTemplate` represent different
  generations of template metadata;
- `DocumentRegistry` and `DocumentPlatformDocument` are linked, with the latter
  referencing the existing registry, so they represent registry record versus
  platform lifecycle document;
- `RegulatoryFacilityProfile` and `Branch` overlap in identity fields but serve
  legal effective-dated evidence versus current operational location;
- `RegulatoryAuthorityAssignment` and `Pharmacist` overlap in license identity
  but serve regulatory authority evidence versus operational master data.

These overlaps should not be removed by table consolidation without an ADR and
data-migration plan.

### 8.4 Class Name Collisions

The broad PHP file scan found three basename collisions in different namespaces:

1. `StorePurchaseRequest` for Purchase Order and Purchase Request HTTP requests;
2. `UpdatePurchaseRequest` for Purchase Order and Purchase Request HTTP requests;
3. `RegulatoryDocumentPackage` as an Eloquent model and as a regulatory contract.

They are not duplicate runtime classes because their namespaces differ, but the
names increase search and IDE ambiguity. Renaming is not recommended in this
configuration task because it is unrelated and could create broad churn.

### 8.5 Configuration Duplication

| Configuration pair | Finding | Decision |
| --- | --- | --- |
| `SystemSetting` regional group vs `config/formatting.php` | DB value with technical fallback | Intentional precedence; RETAIN |
| Pricing system settings vs `config/pharmacy.php` margins | DB value with code fallback and dynamic key access | Intentional precedence; RETAIN |
| Backup retention system setting vs `config/production.php` retention | Potential operator/deployment ownership overlap | REFINE ownership and consumer trace |
| System Setting document prefixes vs `document_number_settings` | Competing business intent; numbering table is actual canonical source | REFINE/deprecate duplicate keys after evidence |
| Global logo, receipt logo, and official Atlas Farma logo | Different document-family ownership | RETAIN but document authority and update process |

### 8.6 Repository, Helper, and Enum Duplication

- One explicit repository class, `RegulatoryPackageRepository`, was identified;
  no duplicate repository implementation for configuration was found.
- Shared helpers/support classes have distinct concerns; no duplicate
  configuration helper was identified.
- Document and regulatory status enums represent different lifecycles. No exact
  duplicate enum was identified.
- Similar status values alone are not sufficient evidence for consolidation.

## 9. Reuse Analysis

| Feature | Decision | Reason |
| --- | --- | --- |
| Company identity fields | REUSE | Twelve existing company settings already cover required global fields |
| Pharmacy/store identity | REUSE + REFINE | Use Branch for operational location and document field precedence |
| Canonical master profile | DO NOT BUILD as a duplicate | Compose existing scoped sources; no new profile table justified |
| APJ | REUSE + REFINE | Pharmacist and authority records exist; make operational selection explicit |
| SIPA and STRA | REUSE | Existing pharmacist and authority fields cover them |
| PNG signature | REUSE + REFINE | Complete master exists; align accepted format with consumer requirements |
| PNG stamp | CONDITIONAL NEW ITEM | No existing implementation; reuse attachment lifecycle and audit if approved |
| System settings engine | REUSE | Active, permission-protected, typed, grouped, and broadly consumed |
| Environment configuration | REUSE | Correct home for secrets and deployment toggles |
| Document numbering engine | REUSE + EXTEND | Robust concurrency and format foundation; management and optional scoping gaps remain |
| Document number pattern/token DSL | DEFER | No current implemented requirement proves a new DSL is needed |
| Legacy template upload | REUSE as compatibility | Existing consumers and bridge must be traced before retirement |
| Enterprise template catalog/resolver | REUSE as authoritative target | Versioned, effective-dated, scoped, hashed, explainable |
| Header/footer | REFINE by document family | Receipt and official-letter needs differ; one universal setting would be incorrect |
| Official Reguler template | REUSE | Implemented from official workbook |
| Official Prekursor template | REUSE | Implemented from official workbook |
| Official Alkes template | REUSE | Correctly reuses regular layout family |
| Official BMHP template | REUSE | Correctly reuses regular layout family |
| Document registry | REUSE | Existing registry is already the platform integration target |
| New Configuration Engine | REJECT | Existing System Setting and domain masters already cover the responsibility |

## 10. Configuration Readiness

### 10.1 Strengths

- typed and grouped settings with labels, descriptions, examples, and impact;
- permission checks for viewing/editing sensitive configuration;
- attachment lifecycle for logo and signature assets;
- audit support for signature operations and selected critical settings;
- explicit technical configuration separated from operator settings;
- atomic number allocation with retry and row locking;
- deterministic template resolution with effective dating and scope;
- template hash, provenance, approval, and immutable status;
- compatibility adapters reuse existing numbering and registry services;
- official operational letter routing is isolated from regulatory validation.

### 10.2 Weaknesses

- no central field ownership and precedence matrix;
- not every setting update has a dedicated audit event;
- no consumer/owner registry for settings;
- numbering configuration is not exposed to authorized operators;
- no branch scope or versioned approval lifecycle for numbering;
- enterprise template governance is not exposed through a dedicated master UI;
- two template metadata generations remain visible in the architecture;
- official operational APJ selection is implicit when multiple pharmacists are
  active for a branch;
- PNG stamp is absent;
- configuration menu placement does not match responsibility.

## 11. Menu Architecture Recommendation

The existing top-level **Pengaturan** group is the correct configuration home.
Creating a second top-level `Master > System Configuration` would duplicate the
existing information architecture.

Recommended future structure, using existing routes and capabilities wherever
possible:

```text
Master Data
  Cabang
  Apoteker
  other operational masters

Pengaturan
  Profil Perusahaan / Apotek
    global company identity and branding from SystemSetting
  Pengaturan Sistem
    regional, tax, policy, print, upload, backup
  Pengaturan Dokumen
    Penomoran Dokumen
    Template Dokumen
    Tanda Tangan
    Stamp, only if approved

Laporan
  Registri Dokumen
  Laporan and analytics
```

Rules for the future menu refinement:

1. Branch and pharmacist remain under Master Data because users operate on
   records, not abstract configuration keys.
2. Template and signature management move conceptually from Laporan to
   Pengaturan Dokumen; their routes and services should be reused.
3. Registri Dokumen remains under Laporan because it is an operational/audit
   history, not a configuration master.
4. Do not expose `.env`, secrets, authority flags, signing keys, or storage
   credentials in the web configuration UI.
5. Use one canonical menu entry per destination. Contextual access should be a
   page action or dashboard link rather than an identical sidebar item.

## 12. Enterprise Readiness Assessment

Scoring scale: 1 means absent or unsafe; 10 means governed, complete, observable,
and operable at enterprise scale.

| Dimension | Score | Evidence and rationale |
| --- | ---: | --- |
| Scalability | 7.5/10 | Settings and platform records scale well; global numbering scope limits multi-branch flexibility |
| Maintainability | 7.0/10 | Strong services and adapters; duplicate template catalogs and distributed ownership increase cognitive load |
| Extensibility | 8.0/10 | Versioned templates, ports, adapters, and structured numbering are extensible without new engines |
| Configuration Readiness | 6.5/10 | Broad data coverage exists, but numbering/platform template governance is not operator-facing |
| Backward Compatibility | 9.0/10 | Legacy fallbacks and adapters are deliberately preserved; no breaking replacement is required |
| Enterprise Readiness | 7.5/10 | Core governance is strong; ownership, menu, audit coverage, and multi-branch numbering need refinement |
| **Overall** | **7.6/10** | Ready for refinement, not for a parallel configuration implementation |

### Severity Summary

| Severity | Count | Interpretation |
| --- | ---: | --- |
| Critical | 0 | No architecture blocker requiring emergency action |
| High | 5 | Ownership, numbering operability/scope, template authority, and APJ selection |
| Medium | 7 | Settings duplication, signature format, stamp, branding, menu, usage registry, regulatory UI |
| Low | 1 | Generic header/footer capability |

## 13. Architecture Recommendation

### 13.1 Canonical Ownership Matrix

Adopt the following ownership contract before implementation:

| Data | Canonical owner | Consumer rule |
| --- | --- | --- |
| Global organization name, email, website, NPWP, default logo | `SystemSetting` company group | Used when a document needs organization-level identity |
| Operational facility name/address/phone | `Branch` | Used for branch-bound operational transactions and letters |
| Regulatory legal facility identity | `RegulatoryFacilityProfile` | Used only for regulatory/compliance snapshots by effective date |
| Operational pharmacist/APJ identity | `Pharmacist` plus branch association | Used for internal operational documents after explicit APJ selection rule |
| Regulatory legal authority | `RegulatoryAuthorityAssignment` | Used only for regulatory/compliance documents by effective date |
| Signature image | `DocumentSignature` | Resolved by signer, validity, active state, and required format |
| Number format and sequence | `DocumentNumberSetting` and `DocumentNumberSequence` through `DocumentNumberService` | Only numbering authority |
| Template resolution | `DocumentPlatformTemplate` through `EloquentDocumentTemplateResolver` | Authoritative template selection |
| Legacy uploaded template file | `DocumentTemplate` | Compatibility/source asset until consumer migration is complete |
| Official layout/logo provenance | Versioned Document Platform template metadata and pinned source assets | Changed only by creating a new approved template version |

### 13.2 Principles

1. **Reuse before build.** No new settings engine, profile engine, numbering
   engine, template engine, registry engine, or signature engine.
2. **One authority per decision.** Fallback sources may exist, but precedence
   must be explicit and testable.
3. **Scope before storage.** Global, branch, regulatory, and document-template
   data must not be merged merely because field names match.
4. **Immutable issued documents.** Configuration changes affect future snapshots
   only and never rewrite issued document history.
5. **Version official assets.** A logo or layout change creates a new template
   version and hash.
6. **Fail closed for legal evidence.** Missing regulatory facility, authority,
   signature, or required legal asset must be explicit in regulatory flows.
7. **Operational documents stay operational.** Purchase Order letters continue
   to use procurement letter type and Document Platform without regulatory rule
   validation.
8. **Infrastructure configuration stays outside web settings.** Secrets and
   authority switches remain environment-managed.

## 14. Implementation Recommendation

This section is a recommendation for a later ERP v2.4 implementation. No item
below is implemented by this audit.

### Phase 0 - Governance Baseline

- approve the ownership matrix in Section 13;
- inventory every `SystemSetting` consumer, including dynamic-key reads;
- classify settings as authoritative, fallback, legacy, or unused-with-evidence;
- define whether document numbering must be global or branch-specific;
- define one operational APJ per branch or an explicit document-time signer
  selection rule;
- decide whether PNG stamp is branding or legal evidence.

### Phase 1 - Reuse Existing Configuration

- surface company profile fields as a focused view over the existing `company`
  setting group, not a new table;
- continue using Branch and Pharmacist masters;
- continue using `DocumentSignature` and attachment lifecycle;
- declare `DocumentNumberService` the only numbering service;
- declare the Enterprise Document Platform resolver the authoritative template
  decision path;
- keep legacy adapters and tables until consumer parity is verified.

### Phase 2 - Refine Operability

- provide a permission-controlled numbering management view over the existing
  number setting and sequence models;
- include preview, current period, last number, format explanation, and guarded
  reset behavior with actor, reason, and audit evidence;
- do not add a pattern DSL until approved formats cannot be represented by the
  current structured formatter;
- relocate template and signature navigation under Pengaturan Dokumen;
- make Enterprise Platform template version/effective-date governance visible;
- align signature upload guidance with PNG-only official letter consumption;
- add configuration change audit coverage for all high-impact settings.

### Phase 3 - Resolve Compatibility Debt

- trace all legacy `DocumentTemplateService` consumers;
- pin each consumer to the Enterprise Platform resolver;
- retain `document_templates` as a source-file record where needed;
- remove or hide duplicate System Setting document prefixes only after proving
  they have no runtime or external integration consumer;
- document fallback behavior for tax, formatting, pricing, print, and backup
  settings.

### Phase 4 - Conditional Capabilities

- add PNG stamp only after scope and legal ownership are approved;
- reuse attachment storage, checksum, permission, and audit patterns;
- prefer a new setting/asset relation within existing configuration ownership;
- create no `StampEngine`, `ProfileEngine`, or new Document Platform.

### Required ADRs Before Implementation

| ADR topic | Required decision |
| --- | --- |
| ADR-CFG-001 | Global versus branch-specific document numbering |
| ADR-CFG-002 | Canonical company/facility identity and precedence |
| ADR-CFG-003 | Legacy versus Enterprise template catalog authority |
| ADR-CFG-004 | Operational APJ selection when multiple pharmacists are active |
| ADR-CFG-005 | PNG stamp scope, legal meaning, validity, and approval |
| ADR-CFG-006 | Manual sequence reset governance and audit |

## 15. Final Decision

### Selected Option

**OPTION A + OPTION B**

- **REUSE EXISTING CONFIGURATION** as the foundation.
- **REFINE EXISTING CONFIGURATION** for ownership, operability, menu placement,
  audit coverage, and compatibility governance.
- **DO NOT IMPLEMENT A NEW GENERAL CONFIGURATION MODULE.**
- Use **OPTION C** only for the narrowly defined PNG stamp configuration after
  an explicit business and legal decision.

### Technical Justification

The repository already has all core configuration building blocks. A new module
would duplicate `SystemSetting`, Branch, document numbering, template
resolution, signature management, and Document Platform responsibilities. The
identified limitations are integration and governance gaps that are safer to
solve through refinement of existing components.

### Final Status

| Statement | Decision |
| --- | --- |
| Enterprise Configuration Audit | COMPLETE |
| Existing Configuration Foundation | VERIFIED |
| Reuse Before Build | APPROVED |
| New General Configuration Module | NOT RECOMMENDED |
| Configuration Refinement Required | YES |
| ERP v2.4 Pre-Implementation Assessment | PASS |
| Ready for controlled ERP v2.4 configuration design | YES, subject to ADRs in Section 14 |

## 16. Quality Gate Verification

| Quality gate | Result | Evidence |
| --- | --- | --- |
| No source code changed by this task | PASS | Task output is this Markdown document only |
| No migration changed or created | PASS | No migration operation performed |
| No database changed | PASS | No migration, seeder, SQL write, or application write executed |
| No workflow changed | PASS | Documentation-only audit |
| No business rule changed | PASS | Documentation-only audit |
| No API changed | PASS | No route, controller, request, or API file changed |
| Company/profile locations identified | PASS | Section 4.1 and 4.2 |
| System configuration identified | PASS | Sections 3.3 and 4.3-4.4 |
| Document configuration identified | PASS | Section 5 |
| Numbering implementation identified | PASS | Section 5.2 |
| Official templates identified | PASS | Section 6 |
| Duplication analyzed | PASS | Section 8 |
| Reuse/refine/new decisions justified | PASS | Sections 9 and 14 |
| Menu recommendation provided | PASS | Section 11 |
| Enterprise readiness scored | PASS | Section 12 |

The audit establishes ERP v2.4 configuration work as a controlled refinement of
the existing architecture, not a parallel implementation.
