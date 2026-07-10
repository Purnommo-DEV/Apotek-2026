# Changelog

Dokumen ini merangkum perubahan proyek dari awal sampai revisi terakhir.

## Daftar Isi

- [Phase 1 MVP](#phase-1-mvp)
- [Bug Fix Phase 1](#bug-fix-phase-1)
- [Phase 2](#phase-2)
- [Phase 3](#phase-3)
- [Phase 3.3 Business Adjustment](#phase-33-business-adjustment)
- [Phase 3.3 Final Business Audit](#phase-33-final-business-audit)
- [UI/UX Refinement](#uiux-refinement)
- [Phase 3.5 Product Refinement](#phase-35-product-refinement)
- [Numeric Formatting](#numeric-formatting)
- [Phase 1 Revision 1 Foundation Enhancement](#phase-1-revision-1-foundation-enhancement)
- [POS UI/UX Refinement](#pos-uiux-refinement)
- [Receipt Engine](#receipt-engine)
- [Receipt Revisions](#receipt-revisions)
- [Documentation Recap](#documentation-recap)
- [Phase 3.9 Production Readiness](#phase-39-production-readiness)

## Post Baseline Enhancement Phase 1

Implemented:

- BUG-001 Credit Note Supplier table server-side DataTables search/order/summary fix.
- UX-001 Return modal grouped into Supplier Return and Customer Return sections with type-aware disabling.
- DMS-001 Document Template Management for uploaded official Excel templates, active/default versioning, mapping metadata, history, Excel download, PDF metadata preview, and print-preview Excel download from the active managed template.
- EXP-001 Universal Export list/detail targets through existing `ImportExportService` and `ReportService`.
- Report Registry metadata updates for export governance.

Guardrail:

- Additive only.
- No business rule change.
- No transaction mutation.
- No new DocumentEngine, TemplateEngine, ExportEngine, PDFEngine, ExcelEngine, or PrintEngine.

Regression:

```text
php artisan test tests\Feature\CreditNoteTest.php tests\Feature\DocumentTemplateTest.php tests\Feature\ImportExportTest.php
Tests: 12 passed (67 assertions)
Duration: 14.21s

php artisan test tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\CreditNoteTest.php tests\Feature\SupplierDebtTest.php tests\Feature\DocumentRegistryTest.php tests\Feature\DocumentTemplateTest.php tests\Feature\ReportGovernanceTest.php tests\Feature\ReportTest.php tests\Feature\AnalyticsTest.php tests\Feature\ImportExportTest.php tests\Feature\AuthenticationTest.php
Tests: 71 passed (501 assertions)
Duration: 41.93s

php artisan test
Tests: 317 passed (1938 assertions)
Duration: 314.74s

npm.cmd run build
Status: PASS
Note: Vite chunk size warning remains as non-blocking frontend optimization debt.
```

## Supplier Account Statement

Implemented:

- Read-only Supplier Account Statement under reporting navigation.
- Supplier profile, outstanding debt, available credit note, net payable, outstanding invoice count.
- Purchase, supplier return, and credit note summaries.
- Credit note ledger table sourced from existing `CreditNoteLedger`.
- Supplier debt aging and supplier activity timeline.
- Permission-aware quick actions to Purchase, Supplier Return, Credit Note, and Supplier Debt.
- Preview, print, PDF export, and Excel-compatible CSV export governed through `ReportService`.
- Regression coverage in `SupplierAccountStatementTest`.

Guardrail:

- No migration.
- No business rule change.
- No transaction mutation.
- No new engine.

## Phase 1 MVP

Implemented:

- Laravel 12 application foundation.
- Authentication and password reset.
- Forced password change.
- Session timeout.
- Login history.
- Role and permission.
- Branch management.
- User management.
- Doctor management.
- Pharmacist management.
- Supplier management.
- Medicine/product master.
- Medicine support master.
- Stock management.
- Purchase.
- Sales/POS foundation.
- Cash session.
- Shift.
- Patient.
- Prescription.
- Basic reports.
- DataTables server-side.
- AJAX CRUD pattern.
- SweetAlert2 and Toastr feedback.

## Bug Fix Phase 1

Fixed:

- JavaScript `$ is not a function`.
- Auth/user/branch/doctor modules failing on add/edit.
- jQuery fallback and module initialization issues.
- CRUD submit errors caused by broken JS initialization.

## Phase 2

Implemented:

- Membership level.
- Patient membership.
- Membership history.
- Loyalty point transaction.
- Earn point from sale.
- Reverse point from voided sale.
- Expire due points.
- Promotions.
- Discount percent/amount.
- Buy X get Y support.
- Warehouse.
- Warehouse mapping.
- Warehouse transfer.
- Supplier debt.
- Supplier debt payment.
- Patient receivable.
- Patient receivable payment.
- REST API v1 foundation.
- API token authentication.
- API resources and response helper.

## Phase 3

Implemented:

- Patient queue.
- Queue call, recall, serve, skip, finish.
- Medical examination.
- Clinical subjective/objective/assessment/plan fields.
- Medical examination completion.
- Generate prescription from examination.
- Medical record summary.
- Medical record timeline.
- Medical record attachment.
- Medical record audit.
- Prescription integration with sale draft.

## Phase 3.3 Business Adjustment

Implemented:

- Business adjustment foundation for Master Produk, supplier, purchasing, pricing, inventory, POS, approval, and policy.
- Additional product fields: classification, photo, description, maximum stock, batch/expiry policy, and prescription requirement.
- Additional supplier fields: PKP flag, lead time, favorite supplier, and priority score.
- Customer type master and POS customer type selection.
- Product multi-price foundation through `product_prices`.
- Product-supplier relation and supplier comparison data through `product_suppliers`.
- Purchase price history through `product_price_histories`.
- `PricingEngine` for recommended price, automatic price update, rounding, customer type price, and supplier stats.
- `PolicyEngine` for System Setting based business policy.
- `InventoryEngine` for stock availability, reserved stock, expiry policy, and stock-minus handling.
- `ApprovalEngine` foundation with default approval matrices.
- Customer Type CRUD under Pengaturan using `settings.*` permission.
- Purchase item supplier comparison and price history endpoints/UI.
- Stock-minus policy enforcement with `STOCK-MINUS` batch recording.
- Prescription policy enforcement for restricted products.
- Sales report customer type filter, export column, and operational counters.
- Stock reservation foundation.
- Business adjustment seeder.
- Regression tests `BusinessAdjustmentTest` and `CustomerTypeTest`.

## Phase 3.3 Final Business Audit

Implemented:

- Stock opname now records physical count differences without directly changing stock.
- Stock opname differences create approval requests and only affect stock after approval.
- Stock adjustment now supports approval flow for non-approver users.
- POS sale approval requests added for stock-minus and restricted prescription products.
- Prescription and non-prescription sale transactions are explicitly separated by `transaction_type`.
- Sale return now supports mandatory exchange invoice reference with branch, patient, and paid-status validation.
- Purchase tax calculation now respects supplier PKP status and include/exclude/none tax policy.
- Product classification is centralized in `config/pharmacy.php`.
- NAKES default discount is configurable through System Setting.
- Supplier bonus item database structure prepared through purchase order item fields.
- Final business audit document added: `AI_DOCUMENTATION/FINAL_BUSINESS_REQUIREMENT_AUDIT_2026_07_02.md`.

Verified:

- Full backend suite passed: 235 tests, 1257 assertions.
- Frontend production build passed.

## UI/UX Refinement

Implemented:

- Emerald/blue/slate brand identity.
- Premium sidebar visual.
- Active sidebar indicator.
- Colored dashboard stat cards.
- Consistent buttons.
- Badge color system.
- Table accent and hover states.
- Modal and card refinements.
- Responsive improvements.
- Dashboard visual polish.

## Phase 3.5 Product Refinement

Implemented:

- Master Obat evolved into Master Produk.
- Product type support.
- Brand and sub-category.
- Internal barcode and manufacturer barcode.
- Multi unit conversion.
- Base unit, purchase unit, selling unit.
- Allow fraction sale.
- Product unit conversion service.
- Conversion data on purchase/sale/return/transfer/movement.
- FEFO alignment.

## Numeric Formatting

Implemented:

- AutoNumeric for nominal inputs.
- Thousand separator realtime.
- Indonesian numeric format with dot separator.
- Submit converts formatted number to raw numeric.
- Edit forms reformat database values.
- Formatter helper standard:
  - `currency()`
  - `number()`
  - `date_id()`
  - `datetime_id()`
  - `time_id()`
  - `percentage()`

## Phase 1 Revision 1 Foundation Enhancement

Implemented:

- Enterprise Document Numbering Engine.
- `DocumentNumberService`.
- `CodeGeneratorService`.
- `document_number_settings`.
- `document_number_sequences`.
- Auto code for master data.
- Manual code support.
- Auto barcode product.
- Concurrency-safe running number.
- System setting ready for prefix/reset changes.
- Product foundation future-ready for non-medicine products.

## POS UI/UX Refinement

Implemented:

- POS-focused layout.
- Cart refinement.
- Quick product search.
- Barcode search support.
- Multi unit sale.
- Split payment UI support.
- Cashier dashboard direction.
- Receipt/print integration.
- Better loading and transaction feedback.

## Receipt Engine

Implemented:

- `ReceiptService`.
- `PrintController`.
- Single receipt template.
- Print preview page.
- Browser print.
- PDF generation via Dompdf.
- Thermal template 58mm and 80mm.
- A4 template.
- Network print socket flow.
- Printer status.
- Print activity.
- Reprint.
- Multi copy.
- QR Code.

## Receipt Revisions

Revision 2:

- Added loading state during print.
- Added toast notification.
- Added printer status indicator.
- Added network print status feedback.
- Added print history through audit logs.
- Added reprint dialog with copy/printer/template.
- Disabled print button during processing.

Revision 3:

- Fixed short receipt splitting into extra pages.
- Added dynamic thermal page height.
- Improved `@page` CSS.
- Removed print layout fixed height risks.
- Ensured browser print only prints receipt area.

Revision 4:

- Fixed right-side clipping in PDF and browser print.
- Content width now subtracts margin from paper width.
- Long text wraps safely.
- Numeric column remains right aligned.
- Barcode invoice removed from receipt display.
- QR-only footer.
- QR PNG data URI added for Dompdf.
- PDF memory guard added.
- Stress test added for 105 sale items.

## Documentation Recap

Added:

- `AI_DOCUMENTATION/README.md`
- `AI_DOCUMENTATION/SYSTEM_OVERVIEW.md`
- `AI_DOCUMENTATION/MASTER_RULES.md`
- `AI_DOCUMENTATION/PROJECT_STATUS.md`
- `AI_DOCUMENTATION/DATABASE.md`
- `AI_DOCUMENTATION/SYSTEM_ARCHITECTURE.md`
- `AI_DOCUMENTATION/BUSINESS_FLOW.md`
- `AI_DOCUMENTATION/PHASE_1_ENTERPRISE_IMPLEMENTATION.md`
- `AI_DOCUMENTATION/PHASE_2_ENTERPRISE_IMPLEMENTATION.md`
- `AI_DOCUMENTATION/PHASE_3_ENTERPRISE_IMPLEMENTATION.md`
- `AI_DOCUMENTATION/UI_UX_GUIDELINE.md`
- `AI_DOCUMENTATION/POS_GUIDELINE.md`
- `AI_DOCUMENTATION/RECEIPT_ENGINE.md`
- `AI_DOCUMENTATION/SECURITY.md`
- `AI_DOCUMENTATION/CHANGELOG.md`

## Phase 3.9 Production Readiness

Implemented:

- Global security header middleware.
- Configurable security header and HSTS settings.
- Public liveness endpoint `/health`.
- Public readiness endpoint `/health/ready` for database, cache, and storage checks.
- Login route throttle for brute-force protection.
- Verified database backup creation with SHA-256 checksum note.
- Non-destructive production indexes for sales, purchases, stock, movements, audit logs, login histories, and database backups.
- Artisan command `system:backup-create`.
- Artisan command `system:backup-prune`.
- Scheduler entries for automatic backup and backup pruning.
- Structured log channels for audit, API, printing, security, and transactions.
- Production-first `.env.example`.
- Production readiness documentation.
- Regression test `ProductionReadinessTest`.
