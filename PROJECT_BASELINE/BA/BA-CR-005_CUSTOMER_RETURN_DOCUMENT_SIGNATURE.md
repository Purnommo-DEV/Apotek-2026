# BA-CR-005 - Customer Return Document & Signature Management

Status: IMPLEMENTED
Date: 2026-07-10
Domain: DOMAIN-002 Customer Return & Exchange Lifecycle Management
Version: v1.3.8

## Context

BA-CR-001 through BA-CR-004 completed Customer Return eligibility, exchange settlement, approval workflow, inspection, and stock disposition. BA-CR-005 closes the official document and signature governance layer for Customer Return.

The implementation must reuse the existing print, DMS, document number, document template, document signature, print history, and audit trail foundations.

## Expected Behavior

- System generates official Customer Return Note.
- System generates official Exchange Settlement Note.
- Document numbers use existing `DocumentNumberService`.
- Customer Return Note number uses CRN governance.
- Exchange Settlement Note number uses ESN governance.
- Documents are printable through existing PrintController.
- Documents can be previewed, printed, exported to PDF, exported through existing Excel template governance when available, and reprinted.
- Documents enter existing Document Registry with document type, source transaction, version, status, storage path, and metadata.
- Existing print history records printed by, printed at, action, status, printer, copy count, and reprint activity.
- Customer, Apoteker, and conditional Owner signature sections appear according to the completed process.
- Owner signature is absent when owner approval is not part of the workflow.
- Final documents are immutable through Document Registry versioning.

## Implementation Summary

- Added official print document types:
  - `returns.customer-return-note`
  - `returns.exchange-settlement-note`
- Added stable document number fields to `return_orders`:
  - `customer_return_note_number`
  - `exchange_settlement_note_number`
- Added `customer-return-note` and `exchange-settlement-note` defaults in `DocumentNumberService`.
- Extended `ReceiptService` to build Customer Return documents with:
  - Document number.
  - Date.
  - Return number.
  - Sales invoice number.
  - Customer.
  - Cashier.
  - Pharmacist.
  - Return items.
  - Exchange items.
  - Settlement values and status.
  - Approval rows.
  - Inspection rows/items.
  - Signature blocks.
- Extended print receipt Blade to render document title, approval, inspection, and signature sections.
- Extended `PrintController` to audit Customer Return document generated, previewed, printed, exported PDF, exported Excel, and reprinted events.
- Existing `DocumentRegistryService` handles registration, metadata, storage, immutable versioning, and print history.
- Existing `DocumentTemplateService` maps Customer Return documents to their own document type instead of supplier-return template fallback.
- Return UI exposes quick actions for Customer Return Note and Exchange Settlement Note.
- Added `PrintHistoryTest` for Customer Return document print/reprint history.

## Audit Events

- `return.customer_document_generated`
- `return.customer_document_previewed`
- `return.customer_document_printed`
- `return.customer_document_exported_pdf`
- `return.customer_document_exported_excel`
- `return.customer_document_reprinted`

## Architecture Guardrail

- No `DocumentEngine`.
- No `PDFEngine`.
- No `PrintEngine`.
- No `SignatureEngine`.
- No new `ReceiptEngine`.
- No `TemplateEngine`.
- Existing `ReceiptService`, `PrintController`, `DocumentRegistryService`, `DocumentTemplateService`, `DocumentNumberService`, Document Signature, and `AuditTrailService` are reused.
- Supplier Return behavior remains unchanged.
- Credit Note behavior remains unchanged.
- Supplier Account Statement remains unchanged.
- BA-PATCH-000 remains compatible.
- BA-CR-001 through BA-CR-004 remain compatible.
- Enterprise Core remains unchanged.

## Regression Evidence

```text
php artisan test tests/Feature/ReturnOrderTest.php tests/Feature/ReceiptPrintTest.php tests/Feature/DocumentRegistryTest.php tests/Feature/PrintHistoryTest.php tests/Feature/AuditTrailTest.php
Tests: 29 passed (327 assertions)
```

## Migration

- `2026_07_10_000005_add_customer_return_document_numbers.php`

## Out Of Scope

- Customer Return reporting by cashier/product/reason.
- Net sales report adjustment.
- Full customer-return analytics dashboard.
- New customer digital signature capture engine.
- New document, print, PDF, receipt, signature, or template engine.

## Breaking Change

None. This BA is additive and reuses existing DMS/print/signature governance.
