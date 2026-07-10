# FEATURE AUDIT MODULE 001B - SUPPLIER RETURN LIFECYCLE & CREDIT SETTLEMENT

Status: Working Audit Document
Tanggal Audit: 2026-07-08
Scope: Feature Audit / Gap Analysis / Business Adjustment Plan

Dokumen ini dibuat untuk mengevaluasi requirement Enhancement Module 001B terhadap implementasi Supplier Return Module 001A yang sudah masuk `PROJECT_BASELINE` versi `v1.1.0`.

Task ini tidak melakukan coding, migration, refactor, rename database/API/model, atau perubahan business rule. Dokumen ini berada di `AI_DOCUMENTATION/` karena Module 001B belum diimplementasikan, belum regression, dan belum UAT.

## Reference Baseline

- `PROJECT_BASELINE/BASELINE-001A_PROCUREMENT_MANAGEMENT.md`
- `PROJECT_BASELINE/BA/BA-PU-006_SUPPLIER_RETURN_MANAGEMENT.md`
- `PROJECT_BASELINE/AUDIT/REG-001A_PROCUREMENT_MANAGEMENT_REGRESSION.md`
- `PROJECT_BASELINE/UAT/UAT-001A_PROCUREMENT_MANAGEMENT.md`

## Audit Method

Audit dilakukan dengan menelusuri:

Database -> Model -> Enum -> Request -> Service -> Controller -> Policy -> View -> JavaScript -> Financial Recording -> Dashboard/Report -> Test

## Source Inspected

- `app/Enums/ReturnOrderStatus.php`
- `app/Enums/ReturnOrderType.php`
- `app/Enums/SupplierReturnReason.php`
- `app/Models/ReturnOrder.php`
- `app/Models/ReturnOrderItem.php`
- `app/Models/Supplier.php`
- `app/Policies/ReturnOrderPolicy.php`
- `app/Http/Requests/ReturnOrder/StoreReturnOrderRequest.php`
- `app/Http/Requests/ReturnOrder/ApproveReturnOrderRequest.php`
- `app/Http/Controllers/Master/ReturnOrderController.php`
- `app/Services/Master/ReturnOrderService.php`
- `app/Services/Foundation/FinancialRecordingService.php`
- `resources/views/master/returns/index.blade.php`
- `public/js/modules/return.js`
- `database/migrations/2026_06_29_000022_create_return_tables.php`
- `database/migrations/2026_07_08_000003_enhance_supplier_return_management.php`
- `tests/Feature/ReturnOrderTest.php`
- Supplier, report, analytics, and financial source related to supplier return, expired product, and purchase return recording.

## Executive Summary

Module 001A sudah menyediakan Supplier Return sebagai perluasan existing Return Order, bukan modul baru. Fondasi yang sudah ada:

- Create Supplier Return dari Purchase dan Goods Receipt.
- Validasi supplier, goods receipt, goods receipt item, batch, dan remaining returnable quantity.
- Workflow Draft -> Submitted -> Approved -> Sent to Supplier -> Completed / Rejected / Cancelled.
- Attachment dasar.
- Supplier flag `supports_expired_return`.
- Audit trail untuk create, submit, approve, reject, send, complete, cancel.
- Inventory impact hanya saat Completed.
- Financial reversal purchase return saat Completed.
- Purchase detail menampilkan supplier return history dan qty returnable.

Namun Module 001B meminta lifecycle setelah retur dibuat: pickup, shipping, supplier receive, credit note, settlement, dashboard, dan closing. Area tersebut sebagian besar belum tersedia sebagai struktur data dan workflow eksplisit.

## Audit Status

```text
COMPLETE
```

## Requirement Count

| Status | Count |
| --- | ---: |
| PASS | 5 |
| PARTIAL | 13 |
| NOT IMPLEMENTED | 21 |
| TOTAL | 39 |

## Biggest Gaps

1. Credit Settlement belum tersedia: tidak ada status Waiting Credit Note, credit note number, outstanding credit, credit balance, settlement status, atau supplier credit ledger.
2. Shipment lifecycle belum tersedia: tidak ada pickup method, courier, self delivery, tracking number, shipment status, atau shipping history khusus.
3. Supplier Return Policy masih dasar: hanya ada `supports_expired_return`, belum ada minimal ED, return window, required document, dan supplier requirement terstruktur.
4. Timeline/progress masih parsial: audit trail ada, tetapi belum ada timeline/progress khusus Supplier Return pada UI.
5. Dashboard Supplier Return belum tersedia: belum ada widget waiting pickup, shipping, waiting credit note, monthly return value, dan supplier ranking.

## Requirement Audit Matrix

### 1. Return Lifecycle

| Requirement | Current Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
| --- | --- | --- | --- | --- | --- | --- |
| Draft | PASS | `ReturnOrderStatus::Draft`, `ReturnOrderService::create`, `ReturnOrder::canBeSubmitted` | Supplier return purchase dibuat sebagai Draft. | User dapat membuat return tanpa langsung memengaruhi stok/financial. | Low. Existing behavior harus dipertahankan. | Pertahankan sebagai awal lifecycle. |
| Waiting Approval | PARTIAL | `ReturnOrderStatus::Submitted`, `ReturnOrderStatus::Pending`, `ReturnOrder::canBeApproved`, `ReturnOrderPolicy::approve` | Fungsi approval ada melalui Submitted/Pending, tetapi tidak ada status eksplisit `waiting_approval` dan belum menggunakan Approval Engine formal. | User belum melihat istilah waiting approval yang jelas; approval queue masih implicit. | Medium ke status mapping, permission, datatable, test return. | BA-SR-001: tambah lifecycle state/alias secara additive tanpa merusak Submitted/Pending lama. |
| Waiting Pickup | NOT IMPLEMENTED | Tidak ditemukan field/status pickup pada return domain | Tidak ada status, tanggal pickup, PIC pickup, atau pickup method. | Operasional tidak bisa membedakan return yang sudah approved tetapi belum diambil/dikirim. | High ke workflow dan UI action. | BA-SR-001 + BA-SR-004. |
| Shipping | PARTIAL | `ReturnOrderStatus::SentToSupplier`, `ReturnOrderService::sendToSupplier`, `sent_by`, `sent_at` | Ada status coarse "Sent to Supplier", tetapi belum ada shipping process, courier, tracking, atau status `shipping`. | Return yang sedang dikirim tidak dapat dilacak detail. | Medium/High ke transition existing SentToSupplier. | BA-SR-001 + BA-SR-004: perlu perluasan additive dari SentToSupplier. |
| Received by Supplier | PARTIAL | `ReturnOrderStatus::Completed`, `ReturnOrderService::complete`, `completed_by`, `completed_at` | Completed menggabungkan diterima supplier, stok keluar, dan financial reversal. Tidak ada step received by supplier terpisah. | User tidak tahu apakah barang sudah diterima supplier tetapi credit note belum selesai. | Critical karena saat ini inventory dan financial terjadi di Completed. | BA-SR-001: pisahkan supplier receive secara additive, tetap jaga inventory/financial 001A. |
| Rejected | PARTIAL | `ReturnOrderStatus::Rejected`, `ReturnOrderService::reject` | Rejected ada untuk rejection sebelum approve, bukan supplier rejection setelah pickup/shipping/receive. | Rejection oleh supplier setelah barang dikirim tidak bisa dicatat jelas. | Medium ke transition dan returnable quantity. | BA-SR-001: definisikan rejection pre-approval vs rejected by supplier. |
| Waiting Credit Note | NOT IMPLEMENTED | Tidak ditemukan credit note status pada enum/model/service | Tidak ada status menunggu credit note setelah supplier menerima return. | Staf tidak bisa follow up credit note supplier. | High ke financial posting dan settlement. | BA-SR-006. |
| Completed | PASS | `ReturnOrderStatus::Completed`, `ReturnOrderService::complete`, `ReturnOrder::canBeCompleted` | Completed tersedia dan menjadi titik stok keluar serta financial reversal. | Closing 001A berjalan. | Critical, harus dijaga saat 001B menambah credit settlement. | Pertahankan Completed existing; jika ada settlement, lakukan additive dan jelas kapan Completed lama tetap valid. |

### 2. Return Shipment

| Requirement | Current Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
| --- | --- | --- | --- | --- | --- | --- |
| Pickup Sales | NOT IMPLEMENTED | Tidak ditemukan pickup field/table | Tidak ada metode pickup oleh sales/supplier representative. | Staf tidak bisa menjadwalkan pengambilan supplier. | Medium/High ke workflow. | BA-SR-004. |
| Courier | NOT IMPLEMENTED | Tidak ditemukan courier field/table | Tidak ada courier name/service. | Pengiriman via kurir tidak bisa dilacak. | Medium. | BA-SR-004. |
| Self Delivery | NOT IMPLEMENTED | Tidak ditemukan delivery method field/table | Tidak ada mode kirim sendiri. | Operasional tidak bisa membedakan tanggung jawab pengiriman. | Medium. | BA-SR-004. |
| Tracking Number | NOT IMPLEMENTED | Tidak ditemukan tracking number pada return domain | Tidak ada nomor resi/tracking. | Follow up return ke supplier lemah. | Medium. | BA-SR-004. |
| Shipping History | PARTIAL | `sent_by`, `sent_at`, `AuditTrailService` event `return.sent_to_supplier` | Ada timestamp dan audit event saat send, tetapi tidak ada shipping history khusus multi event. | History pengiriman tidak lengkap untuk pickup, transit, received, failed delivery. | Medium/High. | BA-SR-004 + BA-SR-005. |

### 3. Supplier Return Timeline

| Requirement | Current Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
| --- | --- | --- | --- | --- | --- | --- |
| Activity Log | PASS | `ReturnOrderService::audit`, `AuditTrailService`, `audit_logs` | Activity return dicatat pada audit log untuk create/submit/approve/reject/send/complete/cancel. | Audit compliance dasar tersedia. | Low, jangan ubah audit event lama. | Reuse AuditTrailService. |
| History | PARTIAL | `ReturnOrderController::payload`, `PurchaseController` supplier return payload, datatable return | Ada detail workflow timestamp dan purchase return history, tetapi belum ada history timeline khusus Supplier Return. | User perlu buka beberapa tempat untuk melihat perjalanan return. | Medium. | BA-SR-005. |
| Timeline | PARTIAL | `public/js/modules/return.js::renderDetail` menampilkan Submitted/Approved/Sent/Completed timestamps | Timeline masih text ringkas, belum sequence visual lengkap. | Progress tidak mudah dipahami. | Low/Medium UI regression. | BA-SR-005: timeline component berbasis existing audit and timestamps. |
| Progress | PARTIAL | Return datatable status badge, action buttons, `can_submit/can_approve/can_send/can_complete` | Progress action ada, tetapi belum ada progress step untuk pickup/shipping/credit note. | User belum tahu next operational step setelah sent/completed. | Medium. | BA-SR-005 setelah BA-SR-001/004/006. |

### 4. Supplier Return Policy

| Requirement | Current Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
| --- | --- | --- | --- | --- | --- | --- |
| Return ED | PARTIAL | `suppliers.supports_expired_return`, `Supplier` model, supplier request/view/JS, return UI indicator | Ada boolean dukungan return ED, tetapi belum menjadi policy engine rule yang memblokir/mengarahkan proses. | User dapat melihat indikator, tetapi keputusan masih manual. | Medium ke supplier, return validation, expired product flow. | BA-SR-002. |
| Minimal ED | NOT IMPLEMENTED | Tidak ditemukan minimal ED return field/rule | Tidak ada minimal hari sebelum expired untuk retur ke supplier. | Return ED dapat terlambat atau ditolak supplier. | Medium/High ke expired product recommendation. | BA-SR-002. |
| Required Document | NOT IMPLEMENTED | Attachment ada, tetapi tidak ada required document policy | Tidak ada daftar dokumen wajib per supplier/alasan return. | Return bisa dikirim tanpa dokumen yang diminta supplier. | Medium. | BA-SR-002 + BA-SR-003. |
| Return Window | NOT IMPLEMENTED | Tidak ditemukan return window field/rule | Tidak ada batas hari retur dari receive/invoice date. | Return bisa melewati kebijakan supplier. | Medium/High ke validation dan UX. | BA-SR-002. |
| Supplier Requirement | PARTIAL | `Supplier.notes`, `supports_expired_return`, return indicator | Supplier requirement hanya free text/boolean, belum terstruktur. | Kebijakan supplier sulit difilter dan diaudit. | Medium. | BA-SR-002. |

### 5. Supplier Return Document

| Requirement | Current Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
| --- | --- | --- | --- | --- | --- | --- |
| Supplier Invoice | PARTIAL | `GoodsReceipt.supplier_invoice_number`, return goods receipt options, return detail `goods_receipt_number` | Invoice supplier bisa ditelusuri lewat Goods Receipt, tetapi tidak ada snapshot invoice di return document. | Jika invoice data berubah/kurang terlihat, return detail tidak cukup kuat sebagai dokumen klaim. | Medium ke payload/detail UI. | BA-SR-003. |
| Return Note | PARTIAL | `return_number`, `notes`, `approval_notes`, attachments | Ada nomor dan catatan, tetapi belum ada return note document/template/print. | Dokumen retur formal untuk supplier belum standar. | Low/Medium ke print/document engine. | BA-SR-003. |
| Photo | PASS | `attachments[]` accepts jpg/jpeg/png/webp/pdf, `ReturnOrderService::storeAttachments` | Foto dapat dilampirkan. | Bukti visual dasar tersedia. | Low. | Pertahankan, tambahkan kategori jika BA-SR-003 disetujui. |
| Attachment | PASS | `return_orders.attachments`, request validation max 5 files, return detail links | Attachment umum tersedia. | Dokumen pendukung dasar tersedia. | Low/Medium, jangan rusak file lama. | Reuse existing attachment field or migrate additive with document category. |
| Supporting Document | PARTIAL | `attachments` JSON | File pendukung ada, tetapi tidak ada tipe dokumen, required flag, expiry, atau checklist. | Kelengkapan dokumen tidak bisa dipastikan otomatis. | Medium. | BA-SR-003. |

### 6. Credit Settlement

| Requirement | Current Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
| --- | --- | --- | --- | --- | --- | --- |
| Waiting Credit Note | NOT IMPLEMENTED | Tidak ditemukan return credit status | Tidak ada tahap menunggu credit note dari supplier. | Follow up credit supplier tidak terlihat. | Critical ke workflow dan financial timing. | BA-SR-006. |
| Credit Note Created | NOT IMPLEMENTED | Tidak ditemukan credit note number/date/table | Tidak ada pencatatan credit note supplier. | Bukti pengurang hutang/kompensasi tidak terdokumentasi. | Critical ke financial posting. | BA-SR-006. |
| Outstanding Credit | NOT IMPLEMENTED | `FinancialRecordingService::recordReturnApproved` mencatat reversal paid, bukan outstanding credit | Tidak ada nilai credit yang masih harus diterima/dikompensasikan. | Finance tidak dapat memonitor saldo return ke supplier. | Critical. | BA-SR-006. |
| Credit Balance | NOT IMPLEMENTED | Tidak ditemukan supplier credit balance ledger | Tidak ada saldo kredit supplier. | Kredit retur tidak bisa dipakai untuk offset pembelian/hutang berikutnya. | Critical ke supplier debt/payment. | BA-SR-006. |
| Settlement Status | NOT IMPLEMENTED | Tidak ditemukan settlement status pada return/financial domain | Tidak ada status unpaid/partial/settled untuk credit note return. | Closing finance supplier return tidak jelas. | Critical. | BA-SR-006. |

### 7. Dashboard

| Requirement | Current Status | Source Code Locations | Gap Analysis | Business Impact | Regression Impact | Recommendation |
| --- | --- | --- | --- | --- | --- | --- |
| Waiting Pickup | NOT IMPLEMENTED | `AnalyticsService`, `ReportService`, dashboard views do not aggregate supplier return pickup | Tidak ada widget waiting pickup. | Supervisor tidak melihat bottleneck pickup. | Low/Medium after lifecycle exists. | BA-SR-007 after BA-SR-001/004. |
| Shipping | NOT IMPLEMENTED | Tidak ditemukan dashboard return shipment | Tidak ada widget return shipping. | Pengiriman return sulit dipantau harian. | Low/Medium. | BA-SR-007 after BA-SR-004. |
| Waiting Credit Note | NOT IMPLEMENTED | Tidak ditemukan dashboard credit note return | Tidak ada widget waiting credit note. | Finance tidak punya follow-up queue. | Medium after credit settlement exists. | BA-SR-007 after BA-SR-006. |
| Completed | NOT IMPLEMENTED | Return datatable bisa filter Completed, tetapi dashboard khusus tidak ada | Completed hanya terlihat di tabel retur, bukan dashboard KPI. | Management tidak melihat jumlah/nilai return selesai. | Low. | BA-SR-007. |
| Rejected | NOT IMPLEMENTED | Return datatable bisa filter Rejected, tetapi dashboard khusus tidak ada | Rejected tidak menjadi KPI dashboard. | Supplier issue tidak terlihat cepat. | Low. | BA-SR-007. |
| Monthly Return Value | NOT IMPLEMENTED | Tidak ditemukan aggregate monthly supplier return value | Tidak ada nilai retur bulanan. | Manajemen tidak tahu dampak nilai retur. | Medium, but read-only if based on existing financial/return data. | BA-SR-007. |
| Supplier Return Ranking | NOT IMPLEMENTED | Tidak ditemukan supplier ranking return | Tidak ada ranking supplier berdasarkan return count/value. | Evaluasi supplier tidak punya indikator return quality. | Medium. | BA-SR-007. |

## Business Adjustment Plan

### BA-SR-001 - Supplier Return Lifecycle

Recommended status: Required.

Scope:

- Extend existing Supplier Return lifecycle after 001A.
- Add explicit operational lifecycle states or aliases for Waiting Approval, Waiting Pickup, Shipping, Received by Supplier, Rejected, Waiting Credit Note, Completed.
- Preserve existing Draft, Submitted, Approved, Sent to Supplier, Completed, Rejected, Cancelled compatibility.
- Do not create new return module.
- Do not create SupplierReturnEngine.

Risk:

- High/Critical because status transitions affect permissions, returnable quantity calculation, stock movement timing, financial posting, datatable filters, and tests.

### BA-SR-002 - Supplier Return Policy

Recommended status: Required.

Scope:

- Add structured supplier return policy.
- Cover return ED, minimal ED, required document, return window, and supplier requirement.
- Reuse supplier master and Policy Engine patterns.
- Keep `supports_expired_return` backward compatible.

Risk:

- Medium/High because validation and expired product management will consume policy.

### BA-SR-003 - Supplier Return Document

Recommended status: Required.

Scope:

- Extend existing attachment support into categorized documents.
- Add supplier invoice reference/snapshot visibility.
- Add return note and supporting document checklist.
- Preserve existing `attachments` JSON so older returns stay readable.

Risk:

- Medium because file storage, validation, and UI detail can regress.

### BA-SR-004 - Return Shipment

Recommended status: Required.

Scope:

- Add pickup method: pickup sales, courier, self delivery.
- Add tracking number and shipping notes.
- Add shipping history.
- Reuse existing `sent_by` and `sent_at` where possible.

Risk:

- Medium/High because it extends the current SentToSupplier transition.

### BA-SR-005 - Supplier Return Timeline

Recommended status: Required.

Scope:

- Build Supplier Return timeline/progress from existing timestamps and audit events.
- Include future lifecycle/shipment/credit settlement events.
- Reuse AuditTrailService.

Risk:

- Medium, mostly UI/read-model unless timeline stores additional event rows.

### BA-SR-006 - Credit Note Integration

Recommended status: Critical.

Scope:

- Add Waiting Credit Note.
- Add credit note number/date/value.
- Add outstanding credit, credit balance, and settlement status.
- Integrate with Financial Recording without replacing existing purchase return reversal behavior.
- Define whether credit note offsets supplier debt, creates supplier balance, or settles separately.

Risk:

- Critical because it touches financial posting, supplier debt, payment status, purchase return reversal, and reporting.

### BA-SR-007 - Supplier Return Dashboard

Recommended status: Required after BA-SR-001/004/006.

Scope:

- Add widgets for waiting pickup, shipping, waiting credit note, completed, rejected.
- Add monthly return value.
- Add supplier return ranking.
- Use read-only aggregation first to reduce operational risk.

Risk:

- Medium because dashboard is read-heavy but depends on lifecycle and settlement fields.

## Recommended Implementation Order

1. BA-SR-001 - Supplier Return Lifecycle.
2. BA-SR-002 - Supplier Return Policy.
3. BA-SR-003 - Supplier Return Document.
4. BA-SR-004 - Return Shipment.
5. BA-SR-006 - Credit Note Integration.
6. BA-SR-005 - Supplier Return Timeline.
7. BA-SR-007 - Supplier Return Dashboard.

## Regression Risk Matrix

| Area | Risk | Reason | Required Regression |
| --- | --- | --- | --- |
| Existing Supplier Return create/edit/show | High | Must keep 001A returns readable and processable. | `ReturnOrderTest`, return UI smoke, payload tests. |
| Status transition | Critical | New lifecycle can break canSubmit/canApprove/canSend/canComplete. | Return policy/service tests, permission tests. |
| Inventory timing | Critical | 001A stock decreases only at Completed. | Stock movement tests, purchase return tests. |
| Financial posting | Critical | Credit note/settlement can conflict with existing purchase return reversal. | FinancialRecordingTest, supplier debt/payment tests. |
| Returnable quantity | High | New open statuses must count against remaining returnable qty. | Purchase detail and goods receipt payload tests. |
| Supplier policy | Medium/High | New policy can block existing return flows if not backward compatible. | Supplier tests, expired product monitoring tests. |
| Attachment/document | Medium | Existing attachments must still render. | Return create/detail tests and storage validation tests. |
| Dashboard | Medium | Aggregates must not slow or misreport operational metrics. | Analytics/report tests. |

## Backward Compatibility Requirements

Future implementation must ensure:

- Existing 001A supplier returns can still be opened.
- Existing 001A supplier returns can still be displayed in datatable and detail.
- Existing Draft/Submitted/Approved/SentToSupplier/Completed/Rejected/Cancelled statuses remain readable.
- Existing attachments JSON remains readable.
- Existing purchase return reversal records remain valid.
- Existing stock movement timing remains protected unless a future BA explicitly changes it.
- Returnable quantity logic includes all open statuses, including any new 001B open states.

## Audit Conclusion

Module 001A must remain the foundation for Module 001B. The current implementation correctly reuses `ReturnOrderService`, `InventoryEngine`, `FinancialRecordingService`, `TaxEngine`, and `AuditTrailService`.

Module 001B should be implemented as additive lifecycle enhancement after return creation, not as a new Supplier Return module.

Recommended BA list:

- BA-SR-001 Supplier Return Lifecycle.
- BA-SR-002 Supplier Return Policy.
- BA-SR-003 Supplier Return Document.
- BA-SR-004 Return Shipment.
- BA-SR-005 Supplier Return Timeline.
- BA-SR-006 Credit Note Integration.
- BA-SR-007 Supplier Return Dashboard.

Final audit status:

```text
Status Audit: COMPLETE
Requirement PASS: 5
Requirement PARTIAL: 13
Requirement NOT IMPLEMENTED: 21
Regression Risk: HIGH / CRITICAL for lifecycle, inventory, and credit settlement
Foundation: Module 001A Supplier Return remains mandatory foundation
Implementation: NOT STARTED for Module 001B
```
