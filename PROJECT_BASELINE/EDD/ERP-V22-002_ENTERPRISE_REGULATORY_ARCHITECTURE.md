# ERP-V22-002 Enterprise Regulatory Architecture

## Document Control

| Atribut | Nilai |
| --- | --- |
| Document ID | ERP-V22-002 |
| Produk | Enterprise ERP v2.2 |
| Bagian | Part 2 - Enterprise Regulatory Architecture |
| Jenis dokumen | Enterprise Design Document / Architecture Baseline |
| Tanggal baseline | 24 Juli 2026 |
| Status | APPROVED |
| Baseline requirement | ERP-V22-001 |
| Baseline aplikasi | Enterprise ERP v2.1 |
| Fase | Dokumentasi arsitektur |
| Status implementasi | BELUM DIIMPLEMENTASIKAN |
| Dampak source code | NONE |
| Dampak migration/database | NONE |
| Dampak route/API/controller | NONE |
| Dampak workflow/business rule | NONE |
| Pemilik dokumen | Enterprise Architecture dan Regulatory Governance |

## Architecture-Only Declaration

Dokumen ini merancang target architecture untuk ERP v2.2 Part 3 sampai Part 6.
Nama komponen, contract, aggregate, port, adapter, lifecycle, permission, metric,
dan persistence responsibility pada dokumen ini adalah desain target. Komponen
tersebut tidak boleh dianggap tersedia pada runtime sampai Part implementasinya
lulus review, regression, dan certification.

Part 2 tidak:

- Mengubah business rule.
- Mengubah Purchase Request, approval, Purchase Order, receiving, inventory,
  finance, return, atau reporting workflow.
- Membuat migration, seeder, tabel, route, API, controller, job, atau source code.
- Membuat PDF generator, Excel generator, template, atau file output.
- Mengaktifkan Regulatory Rule baru.
- Mengubah dokumen historis.

## Relationship with ERP-V22-001

ERP-V22-001 menolak pembuatan `RegulatoryEngine` yang monolitik dan menduplikasi
Document, PDF, Excel, atau Report infrastructure. ERP-V22-002 menggunakan istilah
**Enterprise Regulatory Engine** sebagai logical bounded context dan enterprise
shared service yang tersusun dari resolver, package builder, immutable contracts,
serta ports.

Kedua keputusan konsisten:

- Regulatory concern berdiri sendiri dari Purchase Module.
- Tidak ada satu god class bernama engine yang memiliki seluruh responsibility.
- Renderer, template storage, document registry, numbering, signature, archive,
  audit, dan transaction engine tetap merupakan collaborator melalui port.
- Infrastructure existing digunakan kembali melalui adapter/wrapper.

## Normative Language

- **CURRENT**: perilaku yang telah diverifikasi pada source ERP v2.1.
- **TARGET**: architecture direction yang disetujui untuk ERP v2.2.
- **MUST**: constraint implementasi untuk Part berikutnya.
- **MAY**: extension point yang tidak wajib pada fase pertama.
- **PORT**: contract milik Regulatory bounded context.
- **ADAPTER**: integrasi port dengan service/model existing.
- **SNAPSHOT**: payload immutable dan self-contained pada effective time.
- **ARTIFACT**: hasil render PDF, Microsoft Excel, atau Print Friendly.

## 1. Executive Summary

ERP v2.1 memiliki procurement workflow yang stabil, enterprise policy services,
inventory and finance engines, document numbering, template management, PDF/Excel
rendering, print support, document registry, signatures, storage lifecycle,
backup/recovery, branch authorization, dan enterprise actor audit.

Kapabilitas tersebut belum membentuk Regulatory bounded context. Purchase
document masih dibentuk dari model live, satu Purchase Order menyimpan satu
`procurement_letter_id`, resolution menggunakan Product Type dan pilihan user,
template procurement dipetakan dengan string, serta Document Registry menyimpan
satu PDF path per registry version. Kondisi ini tidak cukup untuk:

- Regulatory classification yang versioned.
- Satu PO menjadi banyak Regulatory Document.
- NPP separation dan Narkotika cardinality.
- Canonical snapshot lintas PDF/Excel/print.
- Cross-module regulatory evidence.
- Deterministic replay dan audit lineage.

Architecture target:

```text
Approved Source Transaction
    -> Source Snapshot Adapter
    -> Canonical Source Snapshot
    -> Enterprise Regulatory Engine
       -> Snapshot Validator
       -> Regulatory Resolver
       -> Regulatory Document Package Builder
       -> Canonical Regulatory Snapshot Factory
    -> Document Platform
       -> Template Resolver
       -> Renderer Adapters
       -> Document Registry
       -> Evidence and Archive
```

Untuk use case pertama:

```text
Approved Purchase Order
    -> Canonical Purchase Snapshot
    -> Enterprise Regulatory Resolver
    -> Regulatory Document Package
    -> Canonical Regulatory Snapshot
    -> PDF / Microsoft Excel / Print Friendly
    -> Enterprise Document Registry
    -> Archive
```

Regulatory Engine adalah read-only terhadap transaksi sumber. Engine tidak
mengubah PO, stock, ledger, invoice, payment, approval, atau workflow. Semua
keputusan regulatory berasal dari versioned Regulatory Rule dan verified master
facts. User tidak memilih jenis surat.

Architecture decision:

| Keputusan | Status |
| --- | --- |
| Regulatory concern menjadi independent bounded context | APPROVED |
| Shared service berada dalam modular monolith pada implementasi awal | APPROVED |
| Canonical snapshot menjadi contract antar module | APPROVED |
| Resolver memakai declarative versioned rules | APPROVED |
| Satu source dapat menghasilkan satu package dengan banyak document | APPROVED |
| Renderer dan template tidak mempunyai business rule | APPROVED |
| Existing document infrastructure direuse melalui adapter | APPROVED |
| Cross-module extension memakai Snapshot Provider | APPROVED |
| Source transaction tidak dimutasi oleh Regulatory Engine | APPROVED |

## 2. Current ERP Architecture

### 2.1 Deployment and Application Shape

ERP v2.1 adalah Laravel 12 modular monolith pada PHP `^8.2`. Domain services
berada dalam satu deployable application dan menggunakan Eloquent, database
transactions, policies, queue configuration, filesystem disks, dan audit
services.

Dependency yang relevan:

- Dompdf 3.1 untuk current receipt/document PDF.
- PHPOffice PhpSpreadsheet 5.9 untuk Microsoft Excel dan spreadsheet-based PDF.
- TCPDF 6.10 sebagai PhpSpreadsheet PDF writer backend.
- Laravel database queue, job batches, dan failed jobs infrastructure.
- Laravel/Monolog channels untuk application, audit, printing, security, dan
  transactions.

Tidak ditemukan current class khusus bernama:

- `ProcurementService`.
- `PdfService`.
- `ExcelService`.
- `RegulatoryEngine`.
- `RegulatoryResolver`.
- `RegulatoryDocumentPackageBuilder`.
- Regulatory batch generation job.
- Dedicated metrics atau distributed tracing service.

Procurement responsibility saat ini tersebar secara sah pada
`PurchaseRequestService`, `PurchaseService`, `ProcurementLetterService`,
`ProcurementDashboardService`, supplier invoice/payment services, dan
`ReturnOrderService`.

### 2.2 Verified Service Ownership

| Concern | Current owner | Current behavior |
| --- | --- | --- |
| Purchase Request | `PurchaseRequestService` | Create, submit, approve, reject, cancel, convert |
| Purchase Order | `PurchaseService` | Create, update, submit, approve, order, receive, close, cancel |
| Procurement Letter | `ProcurementLetterService` | CRUD dan satu resolution per purchase |
| Approval | `ApprovalEngine` | Matrix dan authorization existing |
| Policy | `EnterprisePolicyOrchestrator`, `PolicyResolver`, adapters | Deterministic policy decision architecture |
| Inventory | `InventoryEngine`, `StockService` | Stock query, reserve, mutation, adjustment, opname |
| Finance | `FinancialRecordingService` | Financial effects dari source transaction |
| Supplier/customer return | `ReturnOrderService` | Return lifecycle, inspection, settlement, supplier flow |
| Document number | `DocumentNumberService` | Atomic sequence per type dan period |
| Print document | `ReceiptService` | Query model live dan membentuk array document |
| PDF receipt | `ReceiptService` + Dompdf | HTML to PDF |
| Excel template | `DocumentTemplateService` | Versioned uploaded workbook dan cell binding |
| Enterprise export | `ImportExportService` | PhpSpreadsheet Xlsx dan Pdf/TCPDF |
| Document registry | `DocumentRegistryService` | Version, hash, PDF storage, print history, archive |
| Signature asset | `DocumentSignatureService` | Image/file profile dengan validity period |
| Audit | `AuditTrailService` + `EnterpriseActorContext` | Human/System/Simulation/Automation/Replay context |
| Storage lifecycle | `AttachmentLifecycleService` | Stage, bind, publish, reconcile, delete journal |
| Backup/recovery | `DatabaseBackupService` | Database dan configured storage disks recovery set |
| Reporting | `ReportService` | Transaction/report aggregation dan registry |

### 2.3 Current Purchase and Document Flow

```mermaid
flowchart LR
    UI["Purchase UI"] --> PS["PurchaseService"]
    PS --> PL["ProcurementLetterService"]
    PL --> PO["PurchaseOrder.procurement_letter_id"]
    PO --> RS["ReceiptService"]
    RS --> Live["Query current Eloquent model"]
    Live --> Array["Print document array"]
    Array --> Dompdf["Dompdf PDF"]
    Array --> DTS["DocumentTemplateService Excel"]
    Array --> DRS["DocumentRegistryService"]
    DRS --> PDF["One PDF storage path"]
    DRS --> History["Print history + audit"]
```

Current path memiliki dua karakter utama:

1. `ReceiptService::purchaseDocument()` mengambil current Purchase Order beserta
   relation dan membentuk document array pada saat preview/render.
2. `DocumentRegistryService::ensureFromPrintDocument()` menghitung content hash,
   menaikkan version jika content berubah, dan mengarsipkan current registry
   version.

Transaction tetap current source of truth. Belum ada immutable canonical
regulatory snapshot yang menjadi source of truth output.

### 2.4 Current Document Infrastructure

`DocumentType` telah mendukung:

- Code.
- Source module.
- Print type.
- Default template.
- Retention days.
- Active status.
- Metadata.

`DocumentTemplate` telah mendukung:

- Document Type.
- Template key.
- Paper size.
- Category.
- Version.
- Default/active status.
- Storage and upload metadata.
- Mapping and preview metadata.

`DocumentRegistry` telah mendukung:

- Document Type dan branch.
- Document/source number.
- Polymorphic source.
- Source key.
- Version.
- Generated/published timestamps.
- Status.
- PDF storage path.
- Content hash.
- Metadata.
- Print history.

`DocumentRegistryStatus` current:

- Generated.
- Published.
- Archived.
- Superseded.
- Voided.

### 2.5 Current Security

Current controls:

- Model policies dan named permissions.
- Branch access pada Document Registry.
- Document preview mengotorisasi source model jika policy tersedia.
- `documents.view/create/edit/delete/export`.
- Signature access dibatasi terhadap user scope.
- Audit Trail menggunakan Enterprise Actor Context.
- CSRF dan authenticated web middleware dari Laravel.

Current gaps untuk target regulatory document:

- Download memakai `documents.view`, bukan permission khusus.
- Archive memakai `documents.delete`.
- Print/reprint/regenerate/issue/supersede/cancel/sign belum mempunyai permission
  terpisah.
- Current signature adalah visual signature asset, bukan bukti cryptographic
  digital signature.
- Registry hanya mempunyai satu `storage_path`, sehingga belum mewakili
  PDF/Excel/print artifacts secara terpisah.

### 2.6 Current Strengths

- Transaction boundaries dan row locking established.
- Idempotency existing pada Purchase create/receive.
- Number sequence memakai lock dan transaction retry.
- Policy contract dan immutable DTO pattern tersedia sebagai reference pattern.
- Document version, checksum, storage, print history, dan audit sudah ada.
- Queue, batch, failed job, log channels, backup, restore, dan storage lifecycle
  infrastructure tersedia.
- Branch authorization dan actor context enterprise sudah aktif.

### 2.7 Current Architecture Gaps

| Gap | Target impact |
| --- | --- |
| Purchase module menentukan satu procurement letter | Regulatory concern belum independen |
| Resolution berbasis Product Type dan user selection | Salah klasifikasi dapat terjadi |
| One PO to one letter | Package 1:N tidak tersedia |
| Render membaca model live | Historical output dapat mengikuti current model |
| String-based template mapping | Tidak deterministic/configurable |
| No canonical source/regulatory snapshot | Tidak ada SSOT lintas output |
| Registry one PDF path | Multi-artifact evidence belum lengkap |
| Coarse document permission | Separation of duties belum cukup |
| Signature image treated as signature profile | Cryptographic evidence belum tersedia |
| No metrics/traces | Performance dan failure trend tidak terukur |

## 3. Architecture Goal

### 3.1 Functional Goals

Enterprise Regulatory Architecture MUST:

- Menerima canonical snapshot dari source module.
- Memvalidasi schema, integrity, source status, dan effective time.
- Menentukan Regulatory Category setiap line secara otomatis.
- Menggunakan rule yang configurable, versioned, dan effective-dated.
- Mengelompokkan line tanpa hardcoded category branch.
- Menentukan Document Type.
- Membentuk Document Package 1:N.
- Menghasilkan Canonical Regulatory Snapshot.
- Menyediakan snapshot yang sama untuk PDF, Excel, print, dan archive.
- Meregistrasikan artifact, version, evidence, audit, dan lifecycle.
- Mendukung idempotent replay dan duplicate request.
- Digunakan kembali oleh module selain Purchase Order.

### 3.2 Quality Goals

| Quality attribute | Target |
| --- | --- |
| Modular | Source, resolver, package, renderer, registry terpisah |
| Configurable | Rule dan template tidak hardcoded |
| Immutable | Issued snapshot dan artifact tidak berubah |
| Extensible | Category/document/template baru tanpa core engine change |
| Explainable | Setiap result memiliki rule, fact, dan reason code |
| Auditable | Actor, source, version, hash, action, dan evidence lengkap |
| Idempotent | Retry tidak membuat package/document/number duplikat |
| Backward compatible | Existing routes/API/workflow tetap berjalan |
| Secure | Least privilege, facility scope, controlled signer authority |
| Observable | Log, metric, trace, audit, dan generation history |
| Recoverable | Database, template, artifacts, evidence, dan hashes dapat direstore |

### 3.3 Non-Goals

Regulatory Engine tidak:

- Mengapprove Purchase Order.
- Mengubah Purchase status.
- Menentukan reorder quantity.
- Mengubah stock.
- Menghitung ulang financial value.
- Membuat invoice/payment.
- Menentukan pricing/promotion.
- Menyimpan duplicate Product/Supplier/Branch/Pharmacist/Warehouse master.
- Menjadi renderer.
- Menjadi template editor.
- Menjadi file storage implementation.
- Menjadi report engine.

### 3.4 Success Criteria

Architecture dianggap berhasil jika:

- Purchase Module hanya mengirim contract, bukan memberikan model mutable.
- Semua regulatory decisions berada pada engine core.
- Semua artifact memakai snapshot yang identik.
- Semua dependencies mengarah melalui port.
- Category baru dapat ditambahkan melalui rule/master/template.
- Duplicate request menghasilkan existing logical result.
- Cross-module source memakai provider contract yang sama.
- Existing transaction engine tidak bergantung pada Regulatory implementation
  class.

## 4. Enterprise Architecture Principle

### 4.1 Independent Bounded Context

Regulatory Compliance adalah bounded context terpisah dari Procurement. Ownership:

| Concern | Owner |
| --- | --- |
| Purchase need, approval, supplier terms, PO lifecycle | Procurement |
| Product facts | Product Master |
| Facility and supplier identity | Master Data |
| APJ/SIPA authority | Pharmacist/Regulatory Master |
| Stock and batch mutation | Inventory |
| Financial recording | Finance |
| Regulatory classification and document decision | Regulatory Engine |
| Template selection and presentation | Document Platform |
| Artifact history and archive | Document Registry |

### 4.2 Shared Service, Not Immediate Microservice

Initial target adalah logical shared service di dalam Laravel modular monolith:

- Namespace/module boundary terpisah.
- Contract-first public facade.
- Tidak ada direct write ke aggregate module lain.
- Dependency inversion melalui ports.
- Internal calls, bukan network API.

Alasan:

- Tidak menambah distributed transaction.
- Tidak memerlukan API change pada Part 3.
- Dapat memanfaatkan transaction, actor context, policy, storage, dan audit
  existing.
- Boundary dapat diekstrak menjadi service terpisah di masa depan karena payload
  telah berupa versioned canonical contract.

### 4.3 Contract-First

Regulatory Engine hanya menerima:

- `CanonicalSourceSnapshot`.
- `RegulatoryOperationContext`.

Engine tidak menerima:

- Eloquent model.
- HTTP Request.
- Controller DTO.
- Blade data.
- Query Builder.
- Uploaded file.

### 4.4 Declarative Rules

Rule menggunakan allowlisted declarative operators dan data facts. Dilarang:

- Arbitrary PHP closure pada rule.
- `eval`.
- SQL fragment.
- Template formula sebagai business rule.
- `if/else` category switch di core resolver.
- Nama category/template sebagai substring authority.

### 4.5 Immutability

- Source snapshot immutable.
- Resolution result immutable.
- Issued Regulatory Snapshot immutable.
- Artifact content immutable.
- Correction membuat revision/superseding lineage.
- Master update tidak mengubah history.
- Number yang sudah issued tidak digunakan ulang.

### 4.6 Read-Only Regulatory Decision

Regulatory planning adalah read-only terhadap source module. Persistence
Regulatory hanya menyimpan:

- Snapshot.
- Resolution.
- Package.
- Document instances.
- Artifacts.
- Events.
- Evidence.

Engine tidak memanggil Inventory atau Finance mutation method.

### 4.7 Fail Closed

Missing classification, master fact, authority, supplier qualification, rule,
template, or integrity proof memblokir issuance. Tidak ada fallback diam-diam ke
Regular Document.

### 4.8 Idempotency and Determinism

Input snapshot hash + operation + rule set version + template profile context
harus menghasilkan plan yang sama. Time, random ID, current settings, dan live
query tidak boleh memengaruhi decision setelah snapshot dibuat.

### 4.9 Dependency Direction

```text
Source Modules
    -> Regulatory Contracts
        -> Regulatory Domain Core
            -> Regulatory Ports
                -> Existing Infrastructure Adapters
```

Domain core tidak mengimport controller, route, Blade, Eloquent aggregate source,
atau vendor renderer.

### 4.10 Architecture Layers

| Layer | Responsibility |
| --- | --- |
| Source Adapter | Membentuk canonical source snapshot |
| Application Gateway | Use case orchestration dan authorization context |
| Domain Core | Validation, regulatory resolution, package plan, canonical snapshot |
| Document Platform | Template resolution dan artifact rendering |
| Registry | Version, event, evidence, checksum, archive |
| Infrastructure Adapter | DB, queue, filesystem, renderer library, logs |

## 5. Regulatory Resolver

### 5.1 Public Responsibility

Enterprise Regulatory Resolver:

- Membaca Canonical Source Snapshot.
- Memvalidasi source contract.
- Mengambil Regulatory Rule Set untuk `effective_at`.
- Mengambil verified regulatory facts melalui snapshot/reference evidence.
- Menentukan Regulatory Route per line.
- Mendeteksi classification conflict.
- Menerapkan separation, grouping, dan cardinality.
- Menghasilkan explainable Regulatory Resolution Plan.

Resolver tidak:

- Membuat artifact.
- Mengambil template binary.
- Mengalokasikan number.
- Menulis source transaction.
- Mengirim dokumen.
- Mengubah workflow.

### 5.2 Canonical Source Input

Contract minimum:

| Bagian | Field konseptual |
| --- | --- |
| Contract | `schema_version`, `snapshot_id`, `snapshot_type` |
| Identity | `source_type`, `source_id`, `source_number`, `source_version` |
| Time | `captured_at`, `effective_at`, `approved_at` |
| Status | `source_status`, `source_eligibility` |
| Request | `request_id`, `correlation_id`, `idempotency_key`, `intent` |
| Actor | Enterprise Actor Context snapshot |
| Scope | Company/facility/branch/warehouse scope |
| Parties | Facility, supplier/customer, responsible professional |
| Lines | Stable line identity dan immutable facts |
| Approvals | Approval references dan evidence |
| Policy | Relevant policy decision/version references |
| Integrity | Canonicalization version dan source hash |

### 5.3 Canonical Purchase Snapshot

Purchase adapter minimum mengambil:

- PO identity, number, status, revision, approval timestamp.
- Branch/facility legal identity.
- Supplier legal identity dan qualification snapshot.
- APJ identity, SIPA/SIP, authority period, dan authority source.
- Order date, terms, currency, delivery destination.
- Line identity.
- Product identity and legal identity.
- Product Category.
- Active Regulatory Assignments and evidence.
- Active ingredients.
- Dosage form.
- Strength.
- Quantity, unit, conversion, dan package content.
- Monetary data hanya jika required document needs it.
- Purchase approval references.
- Existing procurement letter reference hanya sebagai compatibility evidence,
  bukan authority target.

### 5.4 Internal Components

| Component | Responsibility |
| --- | --- |
| Snapshot Contract Validator | Schema, required fields, hash, status |
| Regulatory Rule Provider Port | Rule set pada effective time |
| Classification Fact Provider Port | Verified classification facts |
| Supplier Qualification Port | Supplier/category eligibility |
| Authority Validation Port | APJ/SIPA/facility authority |
| Rule Evaluator | Evaluasi declarative predicates |
| Conflict Resolver | Priority/exclusivity tanpa category switch |
| Grouping Planner | Separation/grouping/cardinality |
| Explanation Builder | Fact, rule, result, reason codes |
| Coverage Validator | Set equality dan quantity integrity |

### 5.5 Declarative Rule Model

Rule target minimum:

| Attribute | Meaning |
| --- | --- |
| Rule ID/version | Stable identity |
| Legal source/version | Regulatory evidence |
| Effective period | Activation window |
| Source intents | Purchase, receiving, return, destruction, reporting |
| Predicate | Allowlisted fact comparison |
| Regulatory Route | Result category |
| Document Type | Planned document |
| Separation key | Category yang tidak boleh tercampur |
| Grouping expression | Allowlisted snapshot fields |
| Cardinality | Maximum distinct regulated identity |
| Required facts | Blocking prerequisites |
| Required authority | Role/license requirement |
| Supplier qualification | Allowed supplier scope |
| Retention policy | Archive minimum |
| Priority/exclusivity | Conflict semantics |
| Severity | Error/warning/information |
| Reason code/message key | Explainability |
| Approval state | Draft/reviewed/active/retired |

### 5.6 Allowlisted Operators

Initial generic operators:

- Equality and inequality.
- Set membership.
- Exists/not exists.
- Effective date range.
- Numeric range.
- All/any/none collection semantics.
- Verified evidence status.
- Classification exclusivity.
- String normalized equality for identifiers, not free-text contains.

Category baru menggunakan operator tersebut. Operator baru ditambahkan hanya jika
regulasi memperkenalkan semantic yang tidak dapat direpresentasikan; operator
adalah extension point, bukan category-specific branch.

### 5.7 Resolution Algorithm

1. Validate schema dan source hash.
2. Validate source eligibility.
3. Load exact rule set version untuk effective time.
4. Validate facility, party, actor, and authority facts.
5. Evaluate all applicable rules per line.
6. Resolve exclusivity and priority.
7. Require exactly one final Regulatory Route per line.
8. Validate supplier qualification.
9. Build grouping candidates.
10. Apply separation and cardinality.
11. Map each group to Document Type.
12. Validate line and quantity coverage.
13. Build explanations, blockers, warnings, and rule lineage.
14. Return immutable Regulatory Resolution Plan.

### 5.8 Resolution Output

`RegulatoryResolutionPlan` concept:

| Bagian | Content |
| --- | --- |
| Contract | Schema version dan resolution ID |
| Source | Snapshot ID/hash dan source identity |
| Rule set | ID, version, effective date, hash |
| Line decisions | Route, facts, rules, explanation |
| Document plans | Document Type, grouping key, line references |
| Coverage | Input/output set and quantity hashes |
| Authorities | Facility, supplier, signer validation results |
| Blockers | Blocking reason codes |
| Warnings | Non-blocking reason codes |
| Integrity | Resolution hash |

### 5.9 Error Handling

| Error | Code | Behavior | Retry |
| --- | --- | --- | --- |
| Missing template | `REG.TEMPLATE.REQUIRED_MISSING` | Package may plan; issuance blocked | After template activation |
| Invalid Regulatory Category | `REG.CLASSIFICATION.INVALID` | Resolution blocked | After master correction |
| Unknown product | `REG.PRODUCT.UNKNOWN` | Resolution blocked | After product correction |
| Mixed PO allowed | `REG.MIXED.SPLIT_APPLIED` | Split into document plans | Not needed |
| Mixed PO prohibited by supplier | `REG.MIXED.SOURCE_SPLIT_REQUIRED` | Issuance blocked; source workflow handles correction | After source correction |
| Missing master data | `REG.MASTER.REQUIRED_MISSING` | Resolution blocked | After master correction |
| Invalid snapshot | `REG.SNAPSHOT.INVALID` | Reject input; no persistence | New valid snapshot |
| Snapshot hash mismatch | `REG.SNAPSHOT.INTEGRITY_FAILED` | Security/audit error | Never reuse payload |
| Version conflict | `REG.VERSION.CONFLICT` | Reject stale command | Refresh and retry |
| Duplicate generation | `REG.IDEMPOTENCY.EXISTING_RESULT` | Return existing package/document | Automatic |
| Rule not active | `REG.RULE.ACTIVE_SET_MISSING` | Resolution blocked | After governance action |
| Supplier not qualified | `REG.SUPPLIER.NOT_QUALIFIED` | Issuance blocked | After supplier/master correction |
| Signer authority invalid | `REG.AUTHORITY.INVALID` | Issuance blocked | After valid authority |
| Coverage mismatch | `REG.COVERAGE.MISMATCH` | Critical invariant failure | Engineering investigation |
| Rendering failure | `REG.RENDER.FAILED` | Snapshot remains; artifact retry allowed | Idempotent retry |
| Storage failure | `REG.STORAGE.FAILED` | Artifact not published | Idempotent retry |
| Registry failure | `REG.REGISTRY.FAILED` | Artifact remains staged | Reconcile/retry |

### 5.10 Mixed Purchase Order

Resolver tidak mengubah atau memecah PO. Resolver:

- Menghasilkan beberapa document plans jika mixed PO legal dan supplier profile
  mengizinkan.
- Menghasilkan `source_split_required` jika commercial PO harus dipisahkan.
- Menjamin NPP separation.
- Menjamin one Narkotika regulated identity per planned document.
- Menjaga setiap source line tepat satu kali.

## 6. Regulatory Document Package

### 6.1 Definition

Regulatory Document Package adalah immutable logical aggregate yang menghubungkan
satu Canonical Source Snapshot dengan seluruh Regulatory Documents yang
ditentukan oleh satu resolution result.

Package bukan:

- Purchase Order baru.
- Folder file biasa.
- Zip file.
- Satu Regulatory Document.
- Replacement untuk Document Registry.

Package dapat diekspor menjadi bundle/manifest, tetapi identitas package tetap
independen dari bentuk storage.

### 6.2 Relationship

```mermaid
erDiagram
    CANONICAL_SOURCE_SNAPSHOT ||--o{ REGULATORY_DOCUMENT_PACKAGE : produces
    REGULATORY_DOCUMENT_PACKAGE ||--|{ REGULATORY_DOCUMENT_INSTANCE : contains
    REGULATORY_DOCUMENT_INSTANCE ||--|{ DOCUMENT_ARTIFACT : renders
    REGULATORY_DOCUMENT_INSTANCE ||--o{ DOCUMENT_EVENT : records
    REGULATORY_DOCUMENT_INSTANCE ||--o{ DOCUMENT_EVIDENCE : proves
    REGULATORY_DOCUMENT_INSTANCE ||--|| DOCUMENT_REGISTRY_ENTRY : registers
    REGULATORY_DOCUMENT_PACKAGE ||--o| REGULATORY_DOCUMENT_PACKAGE : supersedes
```

Satu source snapshot normalnya menghasilkan satu active package untuk satu
operation/rule set. Source revision atau valid superseding action dapat
menghasilkan package revision baru.

### 6.3 Package Structure

| Bagian | Content |
| --- | --- |
| Identity | Package ID, reference, version/revision |
| Source | Source type/ID/number/version/snapshot/hash |
| Context | Intent, effective time, branch/facility |
| Resolution | Resolution ID/hash dan rule set |
| Documents | Planned/issued document instances |
| Coverage | Source line/quantity set and hash |
| Lifecycle | Status, created/issued/closed timestamps |
| Actors | Created/resolved/issued/superseded actor contexts |
| Integrity | Package canonical hash |
| Lineage | Parent, previous revision, superseded by |
| Evidence | Approval, signature, delivery, acknowledgement |

### 6.4 Document Instance Structure

- Stable document instance ID.
- Package ID.
- Document Type ID/code/version.
- Independent document number.
- Source line references.
- Regulatory Routes.
- Rule references.
- Template profile and exact version.
- Canonical document payload.
- Content hash.
- Signer/authority snapshot.
- Artifacts and artifact hashes.
- Registry reference.
- Lifecycle state.
- Event history.
- Evidence references.
- Revision and supersession lineage.

### 6.5 Package Invariants

- Source snapshot hash valid.
- Resolution hash valid.
- At least one Document Instance for successful issuance.
- Every eligible source line appears exactly once.
- Sum quantity per source line remains equal.
- Separation rules never violated.
- Cardinality rules never violated.
- Document Type comes from active rule.
- Template version is approved and compatible.
- Number unique in its sequence scope.
- Issued payload cannot be edited.
- Cancelled/superseded number cannot be reused.

### 6.6 Version and Revision

Terminology:

| Term | Meaning |
| --- | --- |
| Contract version | Schema compatibility |
| Rule version | Regulation decision definition |
| Template version | Presentation definition |
| Package version | Semantic package content generation |
| Document revision | Corrected/reissued document lineage |
| Artifact version | Representation generated from exact document revision |

Rules:

- Re-render exact document revision with exact template version produces the same
  semantic artifact identity and must not create document revision baru.
- Template change after issuance does not alter existing document.
- Source change after issuance creates new source snapshot and package revision.
- Corrected document supersedes previous revision; previous remains retrievable.
- Revision reason and approval are mandatory.

### 6.7 Numbering Architecture

Identity hierarchy:

```text
Purchase Order Number
    != Document Package ID/Reference
    != Regulatory Document Number
```

Numbering principles:

- PO number remains owned by Procurement.
- Package uses internal immutable ID and optional operational reference.
- Every Regulatory Document Type uses an independent sequence.
- Number scope is configured by Document Type, facility/branch, and period where
  required.
- Number allocation occurs only after resolution, coverage, template, and
  authority validation.
- Allocation and document issuance are atomic from the logical use-case view.
- Voided/cancelled numbers remain reserved.
- Duplicate request returns existing number.

Current `DocumentNumberService` is reused through `DocumentNumberPort`. Its
type/period locking is a strong foundation. Contextual scope beyond current
global `type + period_key` is an additive Part 3 design concern; Part 2 does not
change persistence.

### 6.8 Traceability Chain

```text
Source transaction
-> Source approval
-> Canonical Source Snapshot + hash
-> Regulatory Rule Set + hash
-> Resolution Plan + hash
-> Package + hash
-> Document Revision + content hash
-> Template Version + hash
-> Artifact + checksum
-> Signature Evidence
-> Registry Entry
-> Delivery/Acknowledgement
-> Receiving/Return/Report Evidence
```

## 7. Canonical Regulatory Snapshot

### 7.1 Definition

Canonical Regulatory Snapshot adalah immutable, self-contained, versioned
representation dari keputusan package dan seluruh content yang diperlukan untuk
rendering, registry, archive, replay, dan audit.

Snapshot menjadi single source of truth untuk:

- PDF.
- Microsoft Excel.
- Print Friendly.
- Archive.
- Re-render.
- Verification.
- Audit evidence.
- Cross-module reference.

### 7.2 Snapshot Structure

| Section | Content |
| --- | --- |
| Contract | Schema name/version |
| Snapshot identity | ID, captured/issued time, locale |
| Source lineage | Source snapshot identity/hash |
| Resolution lineage | Rule set, resolution ID/hash |
| Package | Package ID/version/status |
| Facility | Legal facility snapshot |
| Parties | Supplier/customer/professional snapshots |
| Authority | Signer role, license, validity, evidence |
| Documents | Canonical document payloads |
| Lines | Display-ready and machine-readable values |
| Numbering | Exact issued numbers and sequence references |
| Template pins | Template profile/key/version/hash per format |
| Retention | Policy and legal hold metadata |
| Evidence | Approval and legal source references |
| Integrity | Canonicalization version and hashes |

### 7.3 Canonical Document Payload

Per document:

- Document title/type.
- Document number.
- City and issue date.
- Facility legal header.
- Supplier/party identity.
- Responsible pharmacist/signatory.
- Source reference.
- Item rows in final order.
- Product name.
- Dosage form.
- Strength.
- Quantity numeric.
- Quantity in words if required.
- Unit and package content.
- Regulatory and rule metadata for machine use.
- Optional commercial values only when document schema requires.
- Signature block.
- Footer, page note, copy label.
- Localization tokens resolved to deterministic display values.

### 7.4 No Recalculation

Renderer MUST NOT:

- Query Product, Supplier, Branch, Pharmacist, PO, or System Setting.
- Reclassify product.
- Regroup lines.
- Recalculate quantity, price, tax, or totals.
- Select signer.
- Select current template.
- Allocate number.
- Replace historical value with current master.

### 7.5 Hash Chain

Minimum hashes:

- `source_snapshot_hash`.
- `rule_set_hash`.
- `resolution_hash`.
- `package_hash`.
- `document_content_hash`.
- `template_hash`.
- `artifact_checksum`.

Canonical JSON:

- Sort object keys recursively.
- Preserve list order.
- Preserve decimal representation.
- Use UTF-8.
- Use explicit timezone and ISO-8601 timestamps.
- Exclude volatile runtime values.
- Include schema/canonicalization version.

### 7.6 Schema Evolution

- Additive optional field: minor contract version.
- Required semantic change: major contract version.
- Reader supports current and approved previous versions.
- Snapshot upgrader creates derived representation, never rewrites original.
- Unknown major version fails closed.
- Artifact stores snapshot schema version used.

### 7.7 Replay

Replay verifies hashes and reuses stored decisions. Replay does not reevaluate
current regulation or current master. Re-evaluation is a separate simulation or
reissue operation with a new source/effective context.

## 8. Renderer Architecture

### 8.1 Separation

Renderer is part of Document Platform, not Regulatory Engine. Regulatory Engine
produces snapshot; renderer consumes snapshot.

### 8.2 Renderer Port

Conceptual contract:

```text
render(
  CanonicalDocumentSnapshot,
  PinnedTemplateVersion,
  OutputFormat,
  RenderContext
) -> DocumentArtifactResult
```

`OutputFormat`:

- `pdf`
- `xlsx`
- `print_html`

### 8.3 Artifact Result

| Attribute | Meaning |
| --- | --- |
| Artifact ID | Stable identity |
| Document revision ID | Source document |
| Format/MIME | PDF/XLSX/HTML |
| Template version/hash | Exact template |
| Content checksum | Artifact integrity |
| Byte size | Operational evidence |
| Page/sheet count | Quality evidence |
| Generated at | Generation time |
| Duration | Performance |
| Renderer adapter/version | Reproducibility |
| Storage staging reference | Publication workflow |
| Warnings | Presentation warnings |

### 8.4 Existing Adapter Strategy

| Output | Existing capability | Target adapter |
| --- | --- | --- |
| Excel | `DocumentTemplateService` and PhpSpreadsheet | `SpreadsheetRendererAdapter` |
| Spreadsheet PDF | `ImportExportService::pdf()` and PhpSpreadsheet/TCPDF | `SpreadsheetPdfRendererAdapter` |
| Current HTML/PDF | `ReceiptService` and Dompdf | `LegacyReceiptRendererAdapter` |
| Print Friendly | Current Blade/HTML print | `PrintFriendlyRendererAdapter` |
| Storage | `AttachmentLifecycleService` | `ArtifactStorageAdapter` |

No library baru diperlukan oleh architecture. Adapter selection berdasarkan
template capability/profile, bukan Regulatory Category.

### 8.5 Official Layout Fidelity

- NPP templates refer to official form evidence defined in ERP-V22-001.
- Distributor templates carry provenance, hash, approval, and effective date.
- Renderer respects paper size, orientation, margins, row flow, signature block,
  copy label, and pagination from template profile.
- Rendering tests include minimum, one-page, multi-page, long text, multi-item,
  and extreme quantity.
- Template cannot remove mandatory fields.

### 8.6 Rendering Failure

- Snapshot remains valid if rendering fails.
- Artifact publication is all-or-nothing per artifact.
- One format failure does not corrupt successful formats.
- Retry uses same document revision and template version.
- Retry does not allocate number or create document revision.
- Partial batch failures are isolated and recorded.

### 8.7 Print Is an Event

Print Friendly artifact may be generated once and printed many times. Every print
attempt records event, printer, actor, copy count, status, and error. Print event
does not modify document content.

## 9. Template Engine

### 9.1 Definition

Template Engine adalah logical template registry, resolver, validator, and
projection service. Template Engine tidak mengevaluasi regulation.

### 9.2 Reuse

`DocumentTemplateService`, `DocumentTemplate`, `DocumentType`, uploaded workbook
storage, version history, cell mapping, preview, and audit are reused.

Target wrapper menambah semantics:

- Effective period.
- Profile dimensions.
- Schema compatibility.
- Legal/source provenance.
- Approval lifecycle.
- Format capability.
- Localization.
- Template hash.

### 9.3 Template Profile Dimensions

- Document Type.
- Output format.
- Distributor.
- Distributor branch/account.
- Facility/branch.
- Locale.
- Regulatory jurisdiction.
- Effective date.
- Paper profile.
- Delivery channel.

### 9.4 Resolution Precedence

Deterministic precedence:

1. Document Type + distributor + facility + locale + format + effective date.
2. Document Type + distributor + locale + format + effective date.
3. Document Type + facility + locale + format + effective date.
4. Document Type + locale + format + effective date.
5. Approved global default for Document Type + format.

Tie pada priority/version menghasilkan conflict dan issuance blocked. Latest ID
tidak boleh menjadi legal tie-breaker.

### 9.5 Template Version

- Upload creates immutable binary version.
- Activation does not overwrite previous binary.
- Exactly one active effective version per profile scope.
- Issued snapshot pins ID/version/hash.
- Deactivation affects future selection only.
- Rollback activates previous version through governed event.

### 9.6 Localization

Localization applies to:

- Labels.
- Date display.
- Decimal/thousand separator.
- Currency display if document needs currency.
- Quantity in words.
- City/administrative naming.

Localization does not change regulatory classification, quantity, source facts,
or document grouping.

### 9.7 Template Security

- Only allow approved file types.
- Macro-enabled workbook disabled unless separately approved and sandboxed.
- Formula injection neutralized for untrusted text.
- External links and remote assets blocked by default.
- Embedded images size-limited and validated.
- Mapping can only reference allowlisted snapshot paths.
- Template preview runs without source database access.
- Binary and mapping hashes stored.

### 9.8 Future Template

New template profile is added through registry and approval. Regulatory Engine
core does not change. If mandatory content schema changes, Document Type schema
version and template compatibility are updated together.

## 10. Document Registry

### 10.1 Target Role

Enterprise Document Registry is authoritative index of issued document identity,
lineage, artifacts, activities, evidence, and archive location. Source transaction
remains authority for transaction facts; canonical snapshot is authority for
issued document content.

### 10.2 Reuse and Extension

Reuse current:

- `DocumentRegistry`.
- `DocumentRegistryService`.
- `DocumentType`.
- Version and content hash.
- Polymorphic source.
- Branch scoping.
- Status.
- Print history.
- Storage integration.
- Audit.

Required target extension is conceptual in Part 2:

- Package reference.
- Document revision identity.
- Multiple artifacts.
- Artifact format/checksum.
- Download history.
- Delivery/acknowledgement events.
- Signature evidence.
- Rule/template/source snapshot references.
- Retention/legal hold.
- Supersession and cancellation lineage.

### 10.3 Registry Logical Model

| Record | Responsibility |
| --- | --- |
| Registry Entry | Document identity and current lifecycle |
| Artifact Entry | PDF/XLSX/HTML binary metadata |
| Activity Event | Generate, view, download, print, send |
| Evidence Entry | Approval, signature, acknowledgement, receipt |
| Revision Link | Previous/replacement relationship |
| Archive Record | Retention, legal hold, storage verification |

### 10.4 History

Registry history is append-only for:

- Resolution.
- Number allocation.
- Generation.
- Issuance.
- Artifact publication.
- Download.
- Print/reprint.
- Dispatch.
- Acknowledgement.
- Archive.
- Supersede.
- Cancel.
- Integrity verification.
- Restore verification.

### 10.5 Download and Print

- Download authorization checked per action, branch, Document Type, and lifecycle.
- Download records actor, timestamp, format, checksum, IP/session context where
  appropriate.
- Print records printer/channel, copy count, status, error, and artifact checksum.
- Archived document can be downloaded only by authorized role.
- Superseded/cancelled document displays visible status and replacement reference.

### 10.6 Digital Signature

Current `DocumentSignature` is reusable as visual signature profile. It is not
equivalent to cryptographic signing.

Target signature evidence:

- Signer actor and professional identity snapshot.
- Authority/license evidence.
- Signed document content hash.
- Signing method.
- Certificate/provider reference when cryptographic signing applies.
- Certificate fingerprint.
- Signed timestamp.
- Verification status and verified at.
- Revocation/expiration information without invalidating historical proof.

Signature provider is a port. Regulatory Engine does not store private keys.

### 10.7 Archive

- Artifact and metadata retained according to pinned retention policy.
- Archive is a lifecycle state, not deletion.
- Legal hold overrides normal disposal.
- Database and configured storage disks enter the same recovery set.
- Restore verifies registry, artifact path, checksum, template, and evidence.
- Disposal after retention requires separate governed process and audit evidence.

## 11. Master Data Integration

### 11.1 No Duplicate Master

Regulatory bounded context references and snapshots existing master. It does not
create duplicate Product, Supplier, Branch, Pharmacist, SIPA, Warehouse, Purchase
Order, Policy, or System Setting authorities.

### 11.2 Integration Matrix

| Master/domain | Current owner | Regulatory use | Access |
| --- | --- | --- | --- |
| Product/Medicine | Master Product | Identity, category, regulatory facts, ingredients, strength | Read/snapshot |
| Supplier | Supplier Master | Legal identity, qualification, profile | Read/snapshot |
| Branch/Facility | Branch Master | Legal facility, address, license, locale | Read/snapshot |
| Pharmacist | Pharmacist Master | APJ identity and professional data | Read/snapshot |
| SIPA/SIP history | Pharmacist Master | Authority effective at issuance | Read/snapshot |
| Warehouse | Warehouse Master | Source/destination context when relevant | Read/snapshot |
| Purchase Order | Procurement | Approved source facts | Snapshot provider |
| Policy decision | Enterprise Policy | Existing policy references/evidence | Read reference |
| System Setting | System | Operational limits/toggles only | Read adapter |
| Document Type/Template | Document Platform | Presentation definition | Port |
| Document number | Foundation | Independent sequence | Port |

### 11.3 Ownership Rules

- Product Master owns correction of classification evidence.
- Supplier Master owns qualification facts.
- Branch Master owns legal facility identity.
- Pharmacist Master owns professional identity; Regulatory authority adapter
  validates facility assignment/effective date.
- Policy Engine does not decide Regulatory Document Type.
- System Setting does not store legal rule text as loose key/value.
- Regulatory Rule Catalog owns regulatory decision definitions.

### 11.4 Snapshot Rule

Adapter copies facts and evidence into Canonical Source Snapshot. Engine does not
load live master after snapshot acceptance. Missing fact returns explicit blocker.

### 11.5 Warehouse Context

Warehouse is optional for PO regulatory order but required for receiving,
transfer, opname, adjustment, quarantine, and destruction evidence. Contract uses
optional typed scope; empty warehouse is valid only for intents whose schema does
not require it.

## 12. Cross Module Integration

### 12.1 Generic Source Provider

Every module integrates through:

```text
RegulatorySourceSnapshotProvider
    supports(source_type, intent)
    capture(source_identity, operation_context)
    -> CanonicalSourceSnapshot
```

Core engine does not import module model.

### 12.2 Cross-Module Matrix

| Source module | Current status | Regulatory intent | Possible package/document |
| --- | --- | --- | --- |
| Purchase Order | Implemented source | Order compliance | Regulatory order package |
| Goods Receiving | Implemented through `PurchaseService`/`GoodsReceipt` | Receipt evidence | Receiving verification/evidence |
| Supplier Return | Implemented in `ReturnOrderService` | Return to distributor | Supplier return document/evidence |
| Customer Return | Implemented in `ReturnOrderService` | Return/disposition evidence | Customer return/regulatory evidence |
| Stock Opname | Implemented in `StockService` | Inventory reconciliation | Opname evidence |
| Stock Adjustment | Implemented in `StockService`/approval | Adjustment evidence | Adjustment approval/evidence |
| Stock Destruction | Partial as return disposition/batch lifecycle | Destruction evidence | Destruction plan/record |
| Goods Destruction | Dedicated module not found | Future destruction evidence | Future source adapter |
| Audit Evidence | `AuditTrailService` implemented | Audit package | Evidence export/package |
| Regulatory Reporting | Reporting foundation implemented | Periodic regulatory report | Report snapshot/package |

### 12.3 Cross-Module Constraints

- Module remains owner of transaction/workflow.
- Provider only captures eligible state.
- Engine may return blocker/warning; it does not transition source.
- Every intent has its own source schema and applicable rules.
- Document Package can reference another package as evidence.
- Purchase package can be referenced by receiving, return, or reporting package.

### 12.4 Future Module Extension

Adding a module requires:

1. Source type and intent registration.
2. Snapshot schema/profile.
3. Snapshot provider adapter.
4. Applicable Regulatory Rules.
5. Document Types/templates if output is required.
6. Permissions.
7. Certification scenarios.

Regulatory Resolver core remains unchanged.

## 13. Compatibility Analysis

### 13.1 Service Compatibility Matrix

| Existing component | Strategy | Target use | Breaking change |
| --- | --- | --- | --- |
| `PurchaseService` | Adapter | Approved PO snapshot trigger/provider | None |
| `PurchaseRequestService` | Reuse unchanged | Upstream trace evidence only | None |
| `ProcurementLetterService` | Compatibility wrapper/shadow | Legacy result comparison | None during transition |
| `ProcurementDashboardService` | Extension later | Regulatory package health metrics | None |
| `EnterprisePolicyOrchestrator` | Reuse reference | Policy evidence, not regulatory routing | None |
| `PolicyEngine` | Reuse unchanged | Existing operational settings | None |
| `InventoryEngine` | Isolate | No mutation from Regulatory Engine | None |
| `FinancialRecordingService` | Isolate | No mutation/recalculation | None |
| `DocumentNumberService` | Port adapter | Independent regulatory numbers | Additive |
| `DocumentTemplateService` | Wrapper/extension | Template registry/resolver | Additive |
| `ImportExportService` | Renderer adapter | Spreadsheet/XLSX/PDF capability | Additive |
| `ReceiptService` | Legacy renderer adapter | Existing documents during transition | None |
| `DocumentRegistryService` | Wrapper/extension | Registry and archive | Additive |
| `DocumentSignatureService` | Reuse visual profile | Signer visual evidence | Additive |
| `AuditTrailService` | Reuse | Regulatory events | None |
| `EnterpriseActorContext` | Reuse | Human/system/automation actor | None |
| `AttachmentLifecycleService` | Reuse | Artifact staging/publication | None |
| `DatabaseBackupService` | Reuse | Database and artifacts recovery | None |
| `ReportService` | Adapter | Regulatory reporting source/output | None |

### 13.2 No Standalone ProcurementService

Audit tidak menemukan `ProcurementService`. Architecture tidak menciptakan
dependency kepada class yang tidak ada. Procurement facade target dibentuk dari
contract/adapter di atas `PurchaseService` dan related services.

### 13.3 Current Renderer Compatibility

Current paths remain available:

- `ReceiptService` current preview/PDF/print.
- `DocumentTemplateService::excelFromPrintDocument()`.
- `ImportExportService` standard exports.

Regulatory target path tidak langsung mengganti seluruh current print. Adoption
per Document Type:

1. Legacy current.
2. Shadow snapshot/plan.
3. Dual artifact comparison.
4. Regulatory authoritative.
5. Legacy path retained for historical replay.

### 13.4 Deprecation Candidates

Deprecation adalah staged, bukan removal pada Part 2:

| Current behavior | Target |
| --- | --- |
| User memilih `procurement_letter_id` | Engine automatic resolution |
| Product Type menjadi routing authority | Regulatory Assignment/rule |
| String contains category mapping | Document Type/rule identity |
| One PO one letter | One source one package many documents |
| Render query current model | Render immutable snapshot |
| One registry PDF path | Multiple artifact entries |
| `documents.view/delete` untuk banyak action | Granular regulatory permissions |

### 13.5 Backward Compatibility Controls

- No existing column removed during adoption.
- No existing route/API contract changed without version.
- Existing `procurement_letter_id` remains compatibility metadata.
- Existing document numbers/history remain unchanged.
- Shadow mode produces no authoritative artifact.
- Comparison records current vs target route, items, and content.
- Feature activation scoped per Document Type/branch.
- Rollback disables target authority without deleting snapshots/artifacts.
- Source workflow remains identical.

### 13.6 Adapter vs Wrapper

- **Adapter** converts existing interface/data to a Regulatory port contract.
- **Wrapper** adds target semantics around an existing service while preserving
  existing callers.
- **Extension** adds additive data/capability in a future Part.
- **Deprecation** stops new authority after parity, but retains historical read.

## 14. Sequence Diagram

### 14.1 Main Purchase Order Generation

```mermaid
sequenceDiagram
    actor User as Authorized User/APJ
    participant PO as Purchase Module
    participant SPA as Purchase Snapshot Adapter
    participant REG as Regulatory Gateway
    participant VAL as Snapshot Validator
    participant RES as Regulatory Resolver
    participant PKG as Package Builder
    participant TMP as Template Resolver
    participant NUM as Numbering Port
    participant SNAP as Regulatory Snapshot Factory
    participant REN as Renderer Ports
    participant DRS as Document Registry
    participant STO as Storage/Archive
    participant AUD as Audit/Telemetry

    User->>PO: Generate regulatory documents
    PO->>SPA: Capture approved PO
    SPA-->>PO: Canonical Purchase Snapshot + hash
    PO->>REG: Generate(snapshot, context)
    REG->>VAL: Validate schema/status/integrity
    VAL-->>REG: Valid
    REG->>RES: Resolve snapshot with rule set
    RES-->>REG: Resolution plan + explanations
    REG->>PKG: Build package plan and coverage
    PKG->>TMP: Resolve approved template versions
    TMP-->>PKG: Pinned templates
    PKG->>NUM: Allocate independent document numbers
    NUM-->>PKG: Reserved/issued numbers
    PKG->>SNAP: Create canonical regulatory snapshot
    SNAP-->>REG: Immutable snapshot + hashes
    REG->>DRS: Register package/document revisions
    DRS-->>REG: Registry identities
    REG->>REN: Render exact snapshot/templates
    REN-->>REG: PDF/XLSX/HTML artifacts + checksums
    REG->>STO: Stage and publish artifacts
    STO-->>REG: Storage evidence
    REG->>DRS: Link artifacts/evidence
    REG->>AUD: Record generation result
    REG-->>PO: Package reference and document list
    PO-->>User: Generation result
```

The future implementation must define atomic boundaries so number allocation,
snapshot persistence, registry, and artifact publication cannot leave an
untraceable issued number. Artifact storage uses staged publication and
reconciliation rather than a distributed transaction.

### 14.2 Duplicate Request

```mermaid
sequenceDiagram
    participant C1 as Request A
    participant C2 as Request B
    participant REG as Regulatory Gateway
    participant IDEM as Idempotency Store
    participant PKG as Package Repository

    par Concurrent request
        C1->>REG: Generate same idempotency key
        C2->>REG: Generate same idempotency key
    end
    REG->>IDEM: Lock key
    IDEM-->>REG: First owner / existing owner
    REG->>PKG: Create once or load existing
    PKG-->>REG: Same package/document identities
    REG-->>C1: Result
    REG-->>C2: Same logical result
```

### 14.3 Batch Generation

```mermaid
sequenceDiagram
    participant OP as Operator
    participant BATCH as Batch Coordinator
    participant QUEUE as Queue/Job Batch
    participant REG as Regulatory Gateway
    participant REN as Renderer Worker
    participant OBS as Observability

    OP->>BATCH: Submit eligible source list
    BATCH->>QUEUE: Dispatch after durable batch record
    loop Each source
        QUEUE->>REG: Resolve and snapshot idempotently
        REG->>REN: Render document artifacts
        REN-->>REG: Artifact result
        REG->>OBS: Record duration/status/error
    end
    BATCH-->>OP: Progress and final manifest
```

## 15. Component Diagram

### 15.1 Enterprise Components

```mermaid
flowchart LR
    subgraph Sources["Source Modules"]
        PO["Purchase Order"]
        GR["Goods Receiving"]
        SR["Supplier Return"]
        CR["Customer Return"]
        ST["Stock Operations"]
        RP["Regulatory Reporting"]
    end

    subgraph Adapters["Snapshot Provider Adapters"]
        PSA["Purchase Adapter"]
        GRA["Receiving Adapter"]
        RTA["Return Adapter"]
        STA["Stock Adapter"]
        RPA["Report Adapter"]
    end

    subgraph Regulatory["Enterprise Regulatory Engine"]
        GW["Regulatory Gateway"]
        CV["Contract Validator"]
        RR["Regulatory Resolver"]
        PB["Document Package Builder"]
        CS["Canonical Snapshot Factory"]
        EX["Explanation/Coverage"]
    end

    subgraph Ports["Enterprise Ports"]
        RULE["Rule Catalog Port"]
        MASTER["Master Fact Ports"]
        NUM["Numbering Port"]
        TPL["Template Port"]
        RENDER["Renderer Port"]
        REGISTRY["Registry Port"]
        SIGN["Signature Port"]
        EVID["Evidence/Archive Port"]
    end

    subgraph Existing["Existing Infrastructure Adapters"]
        POLICY["Policy/Settings"]
        PRODUCT["Product/Supplier/Branch/Pharmacist"]
        DNS["DocumentNumberService"]
        DTS["DocumentTemplateService"]
        IES["ImportExportService"]
        RCS["ReceiptService"]
        DRS["DocumentRegistryService"]
        ATS["AuditTrail/ActorContext"]
        ALS["Attachment/Backup/Storage"]
    end

    Sources --> Adapters
    Adapters --> GW
    GW --> CV
    CV --> RR
    RR --> EX
    RR --> PB
    PB --> CS
    RR --> RULE
    RR --> MASTER
    PB --> NUM
    PB --> TPL
    CS --> RENDER
    CS --> REGISTRY
    CS --> SIGN
    REGISTRY --> EVID

    RULE --> POLICY
    MASTER --> PRODUCT
    NUM --> DNS
    TPL --> DTS
    RENDER --> IES
    RENDER --> RCS
    REGISTRY --> DRS
    EVID --> ALS
    GW --> ATS
```

### 15.2 Deployment Boundary

```mermaid
flowchart TB
    subgraph Laravel["Laravel ERP Deployable"]
        Web["Existing Web/API/Controllers"]
        Domain["Existing Domain Services"]
        RegModule["Regulatory Module - Shared Service"]
        DocPlatform["Document Platform Adapters"]
        Queue["Laravel Queue Workers"]
    end

    DB[("Primary Database")]
    FS[("Configured Storage Disks")]
    Logs[("Logs/Audit")]
    Printer["Browser/Network Print"]

    Web --> Domain
    Domain --> RegModule
    RegModule --> DocPlatform
    RegModule --> Queue
    RegModule --> DB
    DocPlatform --> FS
    DocPlatform --> Printer
    Queue --> DocPlatform
    Laravel --> Logs
```

## 16. Document Lifecycle

### 16.1 State vs Activity

`Printed` dan `Downloaded` adalah repeatable activities, bukan exclusive document
states. Dokumen dapat di-download sebelum atau sesudah print dan dapat dicetak
berulang. Memodelkannya sebagai state linear akan menyebabkan state regression.

Lifecycle terdiri dari:

**State**

- Draft.
- Generated.
- Issued/Published.
- Archived.
- Superseded.
- Cancelled/Voided.

**Activity Event**

- Previewed.
- Downloaded.
- Printed.
- Reprinted.
- Dispatched.
- Acknowledged.
- Integrity Verified.
- Restored.

### 16.2 State Diagram

```mermaid
stateDiagram-v2
    [*] --> Draft
    Draft --> Generated: snapshot + number + content valid
    Generated --> Issued: authority/signature/publication complete
    Generated --> Cancelled: generation cancelled
    Issued --> Archived: retention/archive action
    Issued --> Superseded: replacement issued
    Issued --> Cancelled: governed void
    Archived --> Superseded: replacement issued
    Archived --> Cancelled: governed void
    Superseded --> [*]
    Cancelled --> [*]

    state Issued {
        [*] --> Available
        Available --> Available: Downloaded
        Available --> Available: Printed
        Available --> Available: Dispatched
        Available --> Available: Acknowledged
    }
```

### 16.3 Transition Matrix

| From | To | Preconditions | Evidence |
| --- | --- | --- | --- |
| None | Draft | Valid source and planning command | Actor/source |
| Draft | Generated | Resolution, coverage, template, number valid | Snapshot/hashes |
| Generated | Issued | Signer authority and artifact publication complete | Signature/publication |
| Generated | Cancelled | Authorized reason | Cancellation event |
| Issued | Archived | Retention/archive action | Archive event |
| Issued/Archived | Superseded | New valid revision issued | Replacement link |
| Issued/Archived | Cancelled | Void policy, approval, reason | Void evidence |

### 16.4 Lifecycle Invariants

- Printed/downloaded does not edit content.
- Archived does not delete artifact.
- Superseded document remains readable and visibly marked.
- Cancelled document number remains reserved.
- Reissue creates revision and lineage.
- Draft with no issued number may be discarded according to technical cleanup
  policy; issued evidence may not be deleted.
- Source cancellation does not silently delete regulatory document.

## 17. Security Model

### 17.1 Security Objectives

- Only authorized actors may resolve, generate, issue, sign, download, print,
  archive, supersede, or cancel.
- Controlled documents require valid facility and professional authority.
- Branch/facility boundaries are enforced.
- Artifact and signature evidence cannot be changed without detection.
- Audit covers human and unattended processes.

### 17.2 Target Permissions

| Permission | Action |
| --- | --- |
| `regulatory.view` | View package/document metadata |
| `regulatory.resolve` | Preview resolution |
| `regulatory.generate` | Generate draft/artifacts |
| `regulatory.issue` | Issue official document |
| `regulatory.download` | Download artifact |
| `regulatory.print` | First print |
| `regulatory.reprint` | Reprint with event |
| `regulatory.regenerate` | Re-render same revision |
| `regulatory.archive` | Archive |
| `regulatory.supersede` | Create replacement |
| `regulatory.cancel` | Governed cancellation/void |
| `regulatory.sign` | Apply authorized signature |
| `regulatory.rules.manage` | Manage rule lifecycle |
| `regulatory.templates.manage` | Manage template lifecycle |
| `regulatory.audit.view` | View full lineage/evidence |

Current `documents.*` permissions can map as compatibility roles during staged
adoption. Target permissions become authoritative only after role migration and
UAT.

### 17.3 Separation of Duties

- Rule author cannot self-approve rule activation.
- Template uploader cannot self-approve regulated template.
- APJ/signatory cannot use expired or out-of-scope authority.
- Generator may not automatically cancel/supersede without separate permission.
- Auditor is read-only.
- System/automation actor has explicit identifier, reason, and scope.

### 17.4 Authorization Context

Every command carries:

- Enterprise Actor.
- User ID if human/effective user.
- Branch/facility scope.
- Intent.
- Correlation ID.
- Reason for privileged action.
- Permission evidence.
- Source authorization result.

### 17.5 Artifact Security

- Official artifacts stored outside publicly enumerable paths.
- Download through authorized response or time-limited controlled link.
- Content-Disposition and MIME fixed from registry metadata.
- Filename sanitized.
- Checksum verified before download/print/sign.
- Signature image is not exposed as an unrestricted public asset.
- Artifact malware/file validation applies to uploaded templates/evidence.
- Encryption at rest follows deployment storage capability.

### 17.6 Digital Signature Security

- Private key never stored in snapshot or template.
- Signing occurs against document content hash.
- Provider response and certificate fingerprint stored as evidence.
- Visual image cannot assert cryptographic validity.
- Signer authority checked at signing time and snapshotted.
- Signature verification can be repeated without changing document.

### 17.7 Threat Controls

| Threat | Control |
| --- | --- |
| Wrong category | Verified facts + rule + fail closed |
| Template tampering | Version hash + approval |
| Artifact tampering | Checksum + signature evidence |
| Number collision | Atomic sequence + uniqueness + idempotency |
| Unauthorized download | Action permission + facility scope |
| Unauthorized reprint | Separate permission + event |
| Replay attack | Idempotency + source/rule/template hashes |
| Formula injection | Spreadsheet escaping and mapping validation |
| Path traversal | Managed storage paths and sanitized filenames |
| Sensitive log leakage | IDs/hashes only; no full regulated payload in logs |
| Privilege escalation | Policy + permission + authority + audit |

## 18. Observability

### 18.1 Structured Logging

Reuse current `printing`, `audit`, `security`, `transactions`, and application log
channels. Regulatory log fields:

- `correlation_id`
- `request_id`
- `idempotency_key_hash`
- `source_type`
- `source_id`
- `source_snapshot_hash`
- `package_id`
- `document_id`
- `document_type`
- `rule_set_version`
- `template_version`
- `renderer`
- `format`
- `status`
- `duration_ms`
- `error_code`
- `retry_count`
- `actor_type`
- `branch_id`

Full product, signer credential, regulated content, or private evidence must not
be written to operational logs.

### 18.2 Metrics

Target counters:

- `regulatory_resolution_total{result,intent}`
- `regulatory_package_total{status}`
- `regulatory_document_total{type,status}`
- `regulatory_artifact_total{format,status}`
- `regulatory_error_total{code}`
- `regulatory_idempotency_hit_total`
- `regulatory_print_total{status}`
- `regulatory_download_total{format}`
- `regulatory_signature_total{status}`
- `regulatory_archive_verify_total{status}`

Target histograms:

- `regulatory_resolution_duration_ms`
- `regulatory_package_duration_ms`
- `regulatory_render_duration_ms{format}`
- `regulatory_generation_duration_ms`
- `regulatory_artifact_size_bytes{format}`
- `regulatory_batch_completion_seconds`

Target gauges:

- Queue depth/oldest age.
- In-progress generation.
- Failed artifacts pending retry.
- Registry artifacts missing storage.
- Template/rule expiring soon.
- Unacknowledged dispatched documents.

### 18.3 Trace

Trace spans:

```text
regulatory.generate
  snapshot.capture
  snapshot.validate
  rules.load
  resolver.evaluate
  coverage.validate
  package.build
  templates.resolve
  numbers.allocate
  snapshot.persist
  registry.create
  render.pdf
  render.xlsx
  render.print_html
  storage.publish
  evidence.link
```

Trace adapter is optional infrastructure. Correlation ID remains mandatory even
without distributed tracing library.

### 18.4 Audit Event Taxonomy

- `regulatory.resolved`
- `regulatory.resolution_blocked`
- `regulatory.package_generated`
- `regulatory.document_issued`
- `regulatory.artifact_generated`
- `regulatory.document_downloaded`
- `regulatory.document_printed`
- `regulatory.document_dispatched`
- `regulatory.document_acknowledged`
- `regulatory.document_archived`
- `regulatory.document_superseded`
- `regulatory.document_cancelled`
- `regulatory.signature_applied`
- `regulatory.integrity_verified`
- `regulatory.restore_verified`

### 18.5 Alerts

Alert candidates:

- Any integrity/hash mismatch: Critical.
- Duplicate number: Critical.
- Coverage mismatch: Critical.
- Invalid controlled signer authority attempt: High.
- Rule set missing for active effective date: High.
- Template missing for controlled document: High.
- Batch failure rate above 1 percent: High.
- Queue oldest age above operational threshold: Medium.
- Artifact storage missing: High.
- Acknowledgement overdue: Medium.

### 18.6 Generation History

Generation history combines:

- Application command.
- Idempotency outcome.
- Resolution.
- Package/document state.
- Artifact attempts.
- Registry events.
- Audit actor.
- Error/retry.

History must be queryable by source number, package, document number, branch,
Document Type, date, status, actor, and correlation ID.

## 19. Performance Strategy

### 19.1 Current Constraints

- `ImportExportService` limits synchronous PDF to 2,000 rows.
- Large PDF runtime guard uses 384 MB memory and 120 seconds execution limit.
- Database queue, job batches, and failed jobs exist.
- No Regulatory batch jobs currently exist.

### 19.2 Target Workload Profile

Performance target assumes one regulatory document has up to 50 lines, approved
template cached, local/low-latency storage, and no external signature network
latency. Part 6 benchmarks define the final reference hardware and adjust SLO
without weakening integrity controls.

### 19.3 Architecture Targets

| Workload | Target |
| --- | --- |
| Resolve one source | p95 <= 250 ms |
| Build package + canonical snapshot | p95 <= 500 ms excluding render |
| Generate one document in one format | p95 <= 5 seconds |
| Generate one document in all three formats | p95 <= 10 seconds |
| Generate 100 documents | Complete <= 10 minutes, >= 99 percent first-attempt success |
| Generate 1,000 documents | Complete <= 60 minutes with scalable workers |
| 20 duplicate concurrent requests | Exactly one logical issue/number; all return same result |
| 50 independent concurrent requests | Zero duplicate number, zero lost line, zero deadlock after retry |
| Worker memory | <= 384 MB per render worker |

These are architecture acceptance targets, not current benchmark results.

### 19.4 Synchronous vs Asynchronous

- Single planning/resolution may run synchronously.
- Single small render may run synchronously if timeout budget permits.
- 100/1,000 document generation uses queue batch.
- Batch command persists before dispatch.
- Jobs are dispatched after durable transaction commit.
- Each document/format job is idempotent.
- Retry does not reissue number.

### 19.5 Scaling

- Separate resolver and renderer workload.
- Cache immutable rule/template metadata by version/hash.
- Do not cache authority or effective facts without version key.
- Eager load snapshot facts to prevent N+1.
- Chunk source list.
- Stream/stage artifact rather than retaining all batch bytes.
- Limit one large render per worker if memory requires.
- Horizontally scale renderer workers.
- Use backpressure when storage or queue latency rises.

### 19.6 Concurrency

- Idempotency lock per operation/source snapshot.
- Package repository unique identity.
- Numbering lock per sequence scope/period.
- Optimistic version check on package commands.
- Artifact unique identity per document revision/format/template hash.
- Transaction retry for deadlock/lock timeout.
- No external renderer/network call while holding long database locks.

### 19.7 Performance Certification

Part 6 measures:

- Cold/warm cache.
- Small/medium/large line count.
- PDF/XLSX/HTML separately.
- One/100/1,000 documents.
- Duplicate and independent concurrency.
- Storage latency.
- Queue recovery.
- Worker restart.
- Failure injection.
- Memory plateau and cleanup.

## 20. Risk Register

| ID | Risk | Likelihood | Impact | Mitigation | PIC | Residual |
| --- | --- | --- | --- | --- | --- | --- |
| AR-001 | Regulatory Engine becomes monolith | Medium | Critical | Bounded components and ports | Architecture Owner | Low |
| AR-002 | Source module leaks Eloquent model | Medium | High | Contract tests and dependency rules | Module Owners | Low |
| AR-003 | Rule language becomes arbitrary code | Medium | Critical | Allowlisted declarative operators | Regulatory Architecture | Low |
| AR-004 | Snapshot misses required fact | Medium | Critical | Versioned schema, required facts, fail closed | Product/Regulatory Owners | Low |
| AR-005 | Mixed PO loses/duplicates line | Medium | Critical | Coverage set/quantity hash | QA + Architecture | Low |
| AR-006 | Document number duplicated | Low | Critical | Atomic sequence, unique identity, idempotency | Platform Owner | Low |
| AR-007 | Number reserved but artifact unavailable | Medium | High | Staged publication and reconciliation | Document Platform | Medium |
| AR-008 | Renderer recalculates business data | Medium | Critical | Snapshot-only renderer contract | Document Platform | Low |
| AR-009 | Template conflict | Medium | High | Deterministic precedence and conflict block | Template Governance | Low |
| AR-010 | Template contains malicious formula/link | Medium | High | Validation/sanitization/sandbox rules | Security Owner | Low |
| AR-011 | Signature image mistaken for digital signature | Medium | Critical | Distinct visual vs cryptographic evidence | Compliance + Security | Low |
| AR-012 | Existing print behavior regresses | Medium | High | Compatibility adapter and phased rollout | QA | Low |
| AR-013 | Registry schema insufficient for artifacts | High | High | Additive Part 3 design and migration review | Data Architecture | Medium |
| AR-014 | Cross-module scope grows uncontrollably | Medium | High | Intent-specific roadmap and provider contract | Product Owner | Low |
| AR-015 | Queue retry issues duplicate document | Medium | Critical | Job idempotency and uniqueness | Platform Owner | Low |
| AR-016 | Current master changes historical output | Medium | Critical | Immutable snapshot and pinned versions | Audit Owner | Low |
| AR-017 | Metrics/log expose regulated data | Medium | High | Metadata-only structured logging | Security Owner | Low |
| AR-018 | Backup restores DB but misses artifacts | Low | Critical | Same recovery set and checksum validation | Infrastructure | Low |
| AR-019 | Rule/template effective date overlap | Medium | Critical | Activation conflict validation | Regulatory Owner | Low |
| AR-020 | Performance target not met at 1,000 docs | Medium | High | Queue batching, worker scaling, Part 6 benchmark | Operations | Medium |
| AR-021 | Legacy and target outputs diverge | Medium | High | Shadow parity and signed acceptance | QA + APJ | Low |
| AR-022 | Microservice extraction attempted too early | Low | High | Initial modular monolith ADR | Architecture Board | Low |

## 21. ADR

### ADR-ERP-V22-002-01 - Separate Regulatory Bounded Context

**Context:** Regulatory decision must be reusable and cannot remain embedded in
Purchase.

**Decision:** Regulatory Compliance becomes an independent bounded context/shared
service.

**Consequence:** Purchase sends canonical snapshot and receives package result.
Regulatory core owns classification/document decisions.

**Rejected:** Keep category branching inside `PurchaseService`.

### ADR-ERP-V22-002-02 - Modular Monolith First

**Context:** Current ERP is a Laravel modular monolith with local transactions,
services, storage, and audit.

**Decision:** Implement logical boundary in the same deployable first, behind
versioned contracts and ports.

**Consequence:** No network API or distributed transaction is required. Future
extraction remains possible.

**Rejected:** Immediate microservice because it adds consistency and operational
risk without current evidence.

### ADR-ERP-V22-002-03 - Canonical Source Snapshot

**Context:** Direct model access couples engine to source schema and mutable data.

**Decision:** Source modules provide immutable canonical snapshots.

**Consequence:** Engine is reusable, deterministic, and replayable.

**Rejected:** Pass Eloquent model or query callback.

### ADR-ERP-V22-002-04 - Declarative Resolver

**Context:** Category-specific `if/else` cannot scale with regulation changes.

**Decision:** Resolver evaluates versioned declarative rules with allowlisted
operators.

**Consequence:** Category/rule additions normally require data and certification,
not core code.

**Rejected:** Hardcoded switch, template-name parsing, or arbitrary scripting.

### ADR-ERP-V22-002-05 - Document Package Aggregate

**Context:** One source may require several independently numbered documents.

**Decision:** One source snapshot produces a package containing 1:N document
instances.

**Consequence:** Split, coverage, lineage, and evidence are first-class.

**Rejected:** Duplicate PO or one `procurement_letter_id` as target authority.

### ADR-ERP-V22-002-06 - Canonical Regulatory Snapshot

**Context:** Multiple render paths can produce inconsistent content.

**Decision:** All output and archive consume one immutable regulatory snapshot.

**Consequence:** Renderer has no query or recalculation and output parity is
provable.

**Rejected:** Each renderer builds its own data.

### ADR-ERP-V22-002-07 - Renderer Outside Regulatory Core

**Context:** Vendor rendering libraries are presentation infrastructure.

**Decision:** Regulatory core exposes renderer port; existing PhpSpreadsheet,
TCPDF, Dompdf, and print capabilities become adapters.

**Consequence:** Library or format changes do not alter Regulatory Rule.

**Rejected:** PDF/Excel generation inside resolver/package builder.

### ADR-ERP-V22-002-08 - Versioned Template Registry

**Context:** Official/distributor layouts vary and change.

**Decision:** Templates are immutable versions resolved by deterministic profile
precedence and effective date.

**Consequence:** Branch/distributor/localization changes do not alter engine core.

**Rejected:** Blade/file path hardcoded by category.

### ADR-ERP-V22-002-09 - Enterprise Document Registry

**Context:** Regulatory evidence needs download, print, artifact, signature,
revision, checksum, and archive history.

**Decision:** Extend current Document Registry as the authoritative document
index; do not create a duplicate registry.

**Consequence:** Existing registry, policies, storage, audit, and backup remain
the foundation.

**Rejected:** Store only file paths on Purchase Order or create a second registry.

### ADR-ERP-V22-002-10 - Activity Events Are Not Lifecycle States

**Context:** Print and download are repeatable and unordered.

**Decision:** Printed/Downloaded are append-only events; Generated, Issued,
Archived, Superseded, and Cancelled are states.

**Consequence:** Lifecycle remains coherent and complete.

**Rejected:** Linear Generated -> Printed -> Downloaded state machine.

### ADR-ERP-V22-002-11 - Independent Regulatory Numbering

**Context:** One PO can produce many documents and every document needs independent
identity.

**Decision:** PO, package, and Regulatory Document numbers are separate. Numbering
uses a port over existing atomic foundation.

**Consequence:** Number sequence is auditable, idempotent, and category-specific
without changing PO number.

**Rejected:** Reuse PO number for all regulatory documents.

### ADR-ERP-V22-002-12 - No Source Mutation

**Context:** Regulatory generation must not alter procurement, inventory,
financial, approval, or return outcomes.

**Decision:** Regulatory Engine is read-only toward source domains.

**Consequence:** Generation failure cannot partially mutate business transaction.

**Rejected:** Engine transitions PO or posts inventory/finance records.

## 22. Roadmap Part 3-6

### Part 3 - Enterprise Regulatory Master Data

Scope:

- Regulatory source/rule catalog design.
- Product Regulatory Assignment and evidence.
- Active ingredient, strength, form, package facts.
- Facility legal identity.
- APJ/SIPA authority assignment.
- Supplier qualification and distributor profile.
- Document Type, numbering profile, retention, and template profile.
- Conceptual aggregates translated into additive persistence design.
- Legacy mapping and reconciliation.

Architecture deliverables:

- Data dictionary.
- Aggregate ownership.
- Migration/rollback design.
- Activation governance.
- Master permission and audit.
- Compatibility mapping.

Exit criteria:

- No duplicate master.
- Every required fact has owner/evidence.
- Effective dates and uniqueness proven.
- Controlled product cannot become active without verification.
- Migration review approved before coding.

### Part 4 - Regulatory Engine Core

Scope:

- Versioned contracts.
- Purchase Snapshot Adapter.
- Snapshot Validator.
- Declarative Rule Provider/Evaluator.
- Regulatory Resolver.
- Coverage/Explanation.
- Package Builder.
- Canonical Regulatory Snapshot.
- Idempotency and numbering ports.
- Shadow mode with `ProcurementLetterService`.

Exit criteria:

- Deterministic resolution.
- NPP separation and Narkotika cardinality pass.
- Duplicate/concurrency contract pass.
- No source mutation.
- Legacy parity report available.

### Part 5 - Document Platform and Cross-Module Integration

Scope:

- Template profile resolver.
- PDF/XLSX/Print renderer adapters.
- Registry/artifact/event/evidence extension.
- Signature evidence.
- Delivery/acknowledgement.
- Queue/batch generation.
- Goods Receiving, return, stock, audit, and reporting provider adapters in
  approved priority.
- Security permissions and operational UI.

Exit criteria:

- Layout fidelity approved.
- Output data parity exact.
- Registry and archive complete.
- Cross-module traceability pass.
- 100/1,000 batch behavior meets agreed test plan.

### Part 6 - Enterprise Regulatory Certification

Scope:

- Regulatory requirement traceability.
- Full regression.
- Negative/security/concurrency/failure tests.
- Performance benchmark.
- Backup/restore/recovery.
- Template and rule activation audit.
- Operational UAT.
- Cutover, rollback, monitoring, incident, and support documentation.

Exit criteria:

- No Critical/High finding.
- No regulatory line loss/duplication.
- No unauthorized artifact action.
- No PDF/Excel/print content mismatch.
- Restore preserves checksums and evidence.
- Full regression pass.
- Regulatory Owner, APJ, Architecture, Security, QA, Operations, and Audit sign
  off.

## 23. Final Recommendation

### 23.1 Recommended Architecture

Implement Enterprise Regulatory Engine as a contract-first logical shared service
inside current Laravel modular monolith. Keep Regulatory Domain Core small:

- Validate snapshots.
- Resolve rules.
- Build package plans.
- Produce canonical regulatory snapshots.

All other concerns remain behind ports:

- Master facts.
- Numbering.
- Template.
- Renderer.
- Registry.
- Signature.
- Evidence/archive.
- Audit/observability.

### 23.2 Implementation Order

1. Approve Part 3 master data architecture and regulatory governance.
2. Define versioned contracts before persistence or UI.
3. Build resolver/package/snapshot with in-memory contract tests.
4. Add persistence and compatibility adapters.
5. Run shadow mode against current procurement letters.
6. Integrate template/render/registry.
7. Activate one Document Type at a time.
8. Extend to cross-module intents.
9. Complete Part 6 certification before production authority.

### 23.3 Mandatory Guardrails

- No Regulatory Rule in controller, Blade, template, renderer, or PurchaseService.
- No direct source model in Regulatory Domain Core.
- No renderer query to live transaction/master.
- No manual Document Type override for controlled product.
- No fallback to Regular when controlled facts are missing.
- No issued snapshot or artifact overwrite.
- No document number reuse.
- No Inventory or Finance mutation.
- No duplicate Document Registry.
- No cryptographic claim from visual signature image.
- No batch generation without idempotency and failure isolation.

### 23.4 Architecture Review Summary

| Area | Decision |
| --- | --- |
| Business boundary | Regulatory independent from Purchase |
| Runtime topology | Modular monolith first |
| Input | Canonical Source Snapshot |
| Decision | Declarative Regulatory Resolver |
| Aggregate | Regulatory Document Package |
| SSOT output | Canonical Regulatory Snapshot |
| Presentation | Renderer ports/adapters |
| Template | Versioned profile registry |
| Numbering | Independent per Regulatory Document |
| Registry | Extend existing enterprise registry |
| Master | Reference/snapshot existing owners |
| Security | Granular action permissions and authority |
| Operations | Log, metrics, trace, queue, recovery |
| Compatibility | Shadow, adapter, staged activation |

## 24. Final Decision

### 24.1 Quality Gate

| Quality Gate | Status | Evidence |
| --- | --- | --- |
| Enterprise Regulatory Architecture selesai | PASS | Sections 3-4 |
| Regulatory Resolver selesai didesain | PASS | Section 5 |
| Document Package selesai didesain | PASS | Section 6 |
| Canonical Snapshot selesai didesain | PASS | Section 7 |
| Renderer selesai didesain | PASS | Section 8 |
| Template Engine selesai didesain | PASS | Section 9 |
| Registry selesai didesain | PASS | Section 10 |
| Master Data Integration selesai | PASS | Section 11 |
| Cross Module Architecture selesai | PASS | Section 12 |
| Compatibility selesai | PASS | Section 13 |
| Sequence Diagram lengkap | PASS | Section 14 |
| Component Diagram lengkap | PASS | Section 15 |
| Lifecycle lengkap | PASS | Section 16 |
| Security selesai | PASS | Section 17 |
| Observability selesai | PASS | Section 18 |
| Performance targets selesai | PASS | Section 19 |
| Risk Register selesai | PASS | Section 20 |
| ADR lengkap | PASS | Section 21 |
| Roadmap Part 3-6 selesai | PASS | Section 22 |
| Tidak ada source code berubah | PASS | Documentation-only change |
| Tidak ada migration/database berubah | PASS | Documentation-only change |
| Tidak ada route/API/controller berubah | PASS | Documentation-only change |
| Tidak ada workflow/business rule berubah | PASS | Documentation-only change |

### 24.2 Decision

**Enterprise Regulatory Architecture = APPROVED**

**ERP v2.2 Architecture Foundation = READY**

**Ready for ERP v2.2 Part 3 = YES**

**Enterprise Regulatory Master Data = YES**

ERP-V22-002 menjadi mandatory architecture baseline untuk Part 3 sampai Part 6.
Deviation memerlukan Architecture Decision Record baru, impact analysis,
Regulatory Owner review, dan Architecture Board approval.

## Appendix A - Target Contract Catalog

| Contract | Producer | Consumer | Immutable |
| --- | --- | --- | --- |
| Canonical Source Snapshot | Source adapter | Regulatory Gateway | Yes |
| Regulatory Operation Context | Caller/Actor adapter | Regulatory Gateway | Yes |
| Regulatory Rule Set | Rule provider | Resolver | Yes per version |
| Regulatory Resolution Plan | Resolver | Package Builder | Yes |
| Regulatory Document Package | Package Builder | Snapshot/Registry | Yes per version |
| Canonical Regulatory Snapshot | Snapshot Factory | Renderer/Registry/Archive | Yes |
| Pinned Template Version | Template Resolver | Snapshot/Renderer | Yes |
| Document Artifact Result | Renderer | Registry/Storage | Yes |
| Signature Evidence | Signature Port | Registry | Yes |
| Delivery Evidence | Delivery Port | Registry | Yes |
| Integrity Verification Result | Verification service | Registry/Audit | Yes |

## Appendix B - Port Catalog

| Port | Direction | Existing adapter candidate |
| --- | --- | --- |
| RegulatorySourceSnapshotProvider | Inbound | Purchase/Return/Stock adapters |
| RegulatoryRuleProvider | Outbound | Future regulatory rule catalog |
| ClassificationFactProvider | Outbound | Product master adapter |
| FacilityFactProvider | Outbound | Branch adapter |
| SupplierQualificationProvider | Outbound | Supplier adapter |
| AuthorityValidationProvider | Outbound | Pharmacist/SIP adapter |
| PolicyEvidenceProvider | Outbound | Enterprise Policy adapter |
| DocumentNumberPort | Outbound | `DocumentNumberService` |
| TemplateRegistryPort | Outbound | `DocumentTemplateService` |
| DocumentRendererPort | Outbound | ImportExport/Receipt adapters |
| DocumentRegistryPort | Outbound | `DocumentRegistryService` |
| SignaturePort | Outbound | Signature service/provider adapter |
| ArtifactStoragePort | Outbound | `AttachmentLifecycleService` |
| AuditPort | Outbound | `AuditTrailService` |
| ActorContextPort | Outbound | `EnterpriseActorContext` |
| ArchiveRecoveryPort | Outbound | Backup/storage adapter |
| TelemetryPort | Outbound | Laravel logging/metric adapter |

## Appendix C - Permission Matrix

| Action | Purchasing | APJ | Document Admin | Auditor | System Worker |
| --- | --- | --- | --- | --- | --- |
| View | Scoped | Scoped | Scoped/global by role | Read-only | Service scope |
| Resolve preview | Yes | Yes | No | No | Explicit intent |
| Generate | Yes by role | Yes | No | No | Explicit intent |
| Issue | No by default | Yes | No | No | Only approved automation |
| Sign | No | Yes | No | No | No |
| Download | Scoped | Scoped | Scoped | Scoped read-only | No by default |
| Print | Scoped | Scoped | No | No | Configured print worker |
| Reprint | Permission + reason | Permission + reason | No | No | No |
| Manage template | No | Review | Yes | Read-only | No |
| Manage rule | No | Review/approve | No | Read-only | No |
| Archive | No | No | Yes | Read-only | Retention job |
| Supersede/cancel | Permission + approval | Approve/sign | Execute | Observe | No |
| View audit | Scoped | Scoped | Scoped | Yes | No |

Final role mapping is determined in Part 3 security design and UAT. Matrix ini
menetapkan separation intent, bukan mengubah current permissions.

## Appendix D - Architecture Traceability

| Requirement Part 2 | Architecture component |
| --- | --- |
| Purchase sends Canonical Purchase Snapshot | Source Adapter + Contract |
| Regulatory decisions isolated | Regulatory bounded context |
| No category if/else | Declarative Rule Evaluator |
| Automatic document type | Regulatory Resolver |
| Document Package | Package aggregate |
| Same source for all output | Canonical Regulatory Snapshot |
| Renderer has no rules | Renderer Port |
| Branch/distributor/future template | Template Profile Resolver |
| Independent numbers | DocumentNumberPort |
| History/download/print/archive/version | Enterprise Document Registry |
| Digital signature/evidence/audit | Signature/Evidence/Audit Ports |
| No duplicate master | Master adapters |
| Cross-module reuse | Source Snapshot Provider |
| Backward compatibility | Adapters, wrappers, shadow mode |
| Structured log/metric/trace | Telemetry Port |
| 1/100/1,000 generation | Queue batch and performance SLO |

## Appendix E - Architecture Definition of Done

Implementation architecture conforms to ERP-V22-002 only when:

- Dependency tests prevent source model/vendor renderer imports in Domain Core.
- Canonical contracts are versioned and validated.
- Rules and templates have effective version and governance.
- Resolver has no category-specific central switch.
- Package coverage proves every source line exactly once.
- Each regulatory document has independent number.
- Issued snapshot and artifacts are immutable.
- PDF, XLSX, and print use exact snapshot.
- Current infrastructure is adapted, not duplicated.
- Source transaction is not mutated.
- All privileged actions have explicit permission and actor.
- Print/download are events.
- Signature type is explicit.
- Metrics, logs, traces/correlation, audit, and history are available.
- Batch generation is idempotent and failure-isolated.
- Backup/restore verifies registry and artifact checksums.
- Legacy parity and full regression pass before authoritative activation.
