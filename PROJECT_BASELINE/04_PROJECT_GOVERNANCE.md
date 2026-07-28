# 04 - Project Governance

## Purpose

Dokumen ini adalah Project Constitution untuk seluruh pengembangan Enterprise Pharmacy Management System setelah versi v1.0.0 memasuki baseline governance.

Governance ini berlaku untuk:

- Developer.
- AI Assistant.
- Business Analyst.
- QA.
- Project Owner.
- Stakeholder yang memberi requirement.

## Official Documentation Policy

`PROJECT_BASELINE/` adalah official documentation dan single source of truth.

`AI_DOCUMENTATION/` adalah working documentation untuk:

- Draft.
- Audit.
- Interview note.
- Analysis.
- Working note.
- Temporary document.
- Experimental document.

File lama di `AI_DOCUMENTATION/` tidak boleh dihapus atau dipindahkan hanya karena baseline dibuat.

## Development Lifecycle

Seluruh perubahan baru wajib mengikuti lifecycle berikut:

1. Interview User.
2. Business Analysis.
3. Business Adjustment.
4. Business Review.
5. Implementation.
6. Regression Test.
7. User Acceptance Test.
8. Documentation Synchronization.
9. Project Baseline Update.
10. Freeze.

## Business Analysis Rule

Seluruh hasil interview user wajib dianalisis lebih dulu. Requirement tidak boleh langsung diimplementasikan apabila menyentuh:

- Business rule.
- Workflow.
- Data structure.
- Permission.
- Reporting.
- Pricing.
- Tax.
- Financial recording.
- Inventory behavior.
- User-facing operational behavior.

## Business Adjustment Rule

Setiap perubahan business requirement wajib memiliki Business Adjustment.

Format umum:

```text
BA-[MODULE]-[NUMBER]
```

Contoh:

- `BA-MP-001` - Master Produk.
- `BA-PU-001` - Purchase.
- `BA-SL-001` - Sales.
- `BA-IV-001` - Inventory.
- `BA-FN-001` - Financial.

Business Adjustment minimal berisi:

- Project context.
- Current behavior.
- Problem statement.
- Expected behavior.
- Business rule.
- Impacted module.
- Out of scope.
- Acceptance criteria.
- Regression scope.
- UAT scope.

## Implementation Rule

Implementation hanya boleh dilakukan apabila:

- BA sudah dibuat.
- BA sudah direview.
- BA sudah disetujui.

Implementation tidak boleh:

- Membuat business rule baru di luar BA.
- Melakukan rename database tanpa EDD major change.
- Melakukan refactor besar tanpa approval.
- Mengubah engine stabil tanpa analisis dampak.

## Regression Test Rule

Setelah implementation selesai, regression test wajib dijalankan.

Minimal regression scope ditentukan oleh BA atau PATCH. Untuk perubahan core, gunakan full regression:

```text
php artisan test
```

Regression result harus dicatat dalam dokumen BA, PATCH, UAT, atau changelog resmi.

## User Acceptance Test Rule

Setelah regression PASS, UAT wajib dilakukan.

UAT minimal mencatat:

- Scenario.
- Step.
- Expected result.
- Actual result.
- Evidence.
- User decision.
- Status PASS, WARNING, atau FAIL.

## Documentation Synchronization

Dokumentasi baseline hanya boleh diperbarui setelah:

- Implementation selesai.
- Regression PASS.
- UAT PASS.
- Source code behavior sudah sesuai dokumen.

Dokumentasi tidak boleh menyatakan fitur selesai apabila source code belum selesai.

## Project Baseline Update

`PROJECT_BASELINE/` hanya boleh diperbarui apabila:

- BA selesai.
- Implementation selesai.
- Regression PASS.
- UAT PASS.
- Dokumentasi sinkron.

Jika belum memenuhi syarat, dokumen tetap berada di `AI_DOCUMENTATION/`.

## Freeze Rule

Setelah baseline versi dinyatakan freeze:

- Tidak boleh mengubah business rule versi tersebut secara langsung.
- Tidak boleh mengedit histori changelog untuk menghapus informasi.
- Tidak boleh membuat hotfix tanpa PATCH document.
- Tidak boleh membuat feature baru tanpa BA.

Kebutuhan baru wajib masuk sebagai dokumen baru.

## Versioning Strategy

Project memakai Semantic Versioning.

```text
vMAJOR.MINOR.PATCH
```

Release Candidate memakai prerelease identifier:

```text
vMAJOR.MINOR.PATCH-rc.NUMBER
```

Contoh:

- `v1.0.0` - Initial Release.
- `v1.1.0` - Business Enhancement.
- `v1.2.0` - Feature Enhancement.
- `v1.2.1` - Bug Fix.
- `v2.0.0` - Major Release atau breaking change.
- `v2.2.0-rc.1` - Immutable Release Candidate pertama untuk v2.2.0.

Tag Release Candidate tidak boleh dipindahkan atau ditimpa. Perubahan source,
dependency lock, environment template, migration, atau build setelah freeze
wajib menghasilkan RC berikutnya.

## Naming Convention

Gunakan prefix berdasarkan jenis dokumen dan module.

### Document Type

- `EDD` - Enterprise Design Document.
- `BA` - Business Adjustment.
- `PATCH` - Bug fix or hotfix.
- `UAT` - User Acceptance Test.
- `AUDIT` - Audit, RCA, or operational review.

### Module Code

- `MP` - Master Produk.
- `PU` - Purchase.
- `SL` - Sales.
- `IV` - Inventory.
- `FN` - Financial.
- `TX` - Tax.
- `PR` - Pricing.
- `CL` - Clinic.
- `RC` - Receipt.
- `CORE` - Cross-module core flow.

### Examples

- `EDD-MP-001_MASTER_PRODUCT_PRICING_ENGINE.md`
- `BA-MP-001_MASTER_PRODUCT_GENERIC_SUPPORT.md`
- `PATCH-PU-001_PURCHASE_RECEIVE_FIX.md`
- `UAT-CORE-001_CORE_BUSINESS_FLOW.md`
- `AUDIT-IV-001_INVENTORY_REVIEW.md`

## Definition of Done

Sebuah business requirement dinyatakan selesai apabila:

- Business Analysis selesai.
- Business Adjustment selesai.
- Business Review selesai.
- Implementation selesai.
- Regression Test PASS.
- UAT PASS.
- Documentation Synchronization selesai.
- Project Baseline diperbarui.
- Freeze dilakukan.

## Governance Status

Status governance v1.0.0:

```text
ACTIVE
```

Mulai versi ini seluruh feature baru, patch, hotfix, dan business adjustment wajib mengikuti governance ini.
