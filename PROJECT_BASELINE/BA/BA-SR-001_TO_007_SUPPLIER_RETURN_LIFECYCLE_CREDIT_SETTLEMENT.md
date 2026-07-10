# BA-SR-001..BA-SR-007 - Supplier Return Lifecycle & Credit Settlement

## Status

```text
IMPLEMENTED
REGRESSION PASS
UAT PASS
BASELINE SYNCHRONIZED
```

## Objective

Enhancement Module 001B menyempurnakan Supplier Return Management dari Module 001A menjadi lifecycle operasional yang lengkap, dapat dipantau, memiliki policy supplier, document control, shipment tracking, timeline, credit note reference, dan dashboard.

Implementasi ini wajib memakai fondasi Module 001A dan existing services. Tidak boleh membuat Supplier Return module baru dan tidak boleh membuat engine baru.

## Foundation Confirmation

Module 001B menggunakan fondasi berikut:

- Existing Return Order module.
- Existing `ReturnOrderService`.
- Existing `PurchaseService`.
- Existing `InventoryEngine`.
- Existing `PricingEngine`.
- Existing `CostReferenceEngine`.
- Existing `TaxEngine`.
- Existing `FinancialRecordingService`.
- Existing `AuditTrailService`.
- Existing `ApprovalEngine`.
- Existing `PolicyEngine`.

## Included Business Adjustments

| BA | Area | Status |
| --- | --- | --- |
| BA-SR-001 | Supplier Return Lifecycle | IMPLEMENTED |
| BA-SR-002 | Supplier Return Policy | IMPLEMENTED |
| BA-SR-003 | Return Document Management | IMPLEMENTED |
| BA-SR-004 | Return Shipment | IMPLEMENTED |
| BA-SR-005 | Supplier Return Timeline | IMPLEMENTED |
| BA-SR-006 | Credit Note Integration | IMPLEMENTED |
| BA-SR-007 | Supplier Return Dashboard | IMPLEMENTED |

## Approved Business Rule

1. Supplier return tetap merupakan dokumen turunan dari Purchase dan Goods Receipt.
2. Supplier return item tetap wajib berasal dari Goods Receipt Item.
3. Lifecycle purchase supplier return menggunakan alur:
   - Draft
   - Waiting Approval
   - Waiting Pickup
   - Shipping
   - Waiting Credit Note
   - Completed
4. Rejected dan Cancelled tersedia sebagai terminal state non-completed.
5. Status legacy Module 001A tetap didukung untuk backward compatibility.
6. Stock tidak berubah sebelum Completed.
7. Stock hanya berkurang saat Completed melalui `InventoryEngine`.
8. Purchase return financial reversal hanya diposting saat Completed melalui `FinancialRecordingService`.
9. Tax calculation tetap menggunakan `TaxEngine`.
10. Supplier policy bersifat warning dan tidak memblokir proses kecuali ada validasi existing yang gagal.
11. Return document metadata mencatat supplier invoice, return note, supporting document, dan catatan dokumen.
12. Shipment mencatat pickup method, courier, tracking number, pickup date, shipping date, delivered date, dan shipping history.
13. Supplier receive action membawa dokumen ke state Waiting Credit Note.
14. Credit note reference dicatat pada return order tanpa membuat engine baru.
15. Dashboard supplier return membaca data dari return order existing.
16. Semua lifecycle action wajib tercatat melalui audit trail.

## Implementation Scope

Implemented areas:

- Migration supplier return lifecycle and credit settlement enhancement:
  - Supplier policy fields.
  - Return order lifecycle actor and timestamp fields.
  - Return document metadata.
  - Shipment metadata.
  - Supplier received and credit note reference fields.
  - Credit settlement status and balance fields.
  - Policy warnings, supporting documents, and shipping history.
- Return status enum extension for new lifecycle states.
- Return order model relationships and casts.
- Return service lifecycle:
  - create draft
  - submit to Waiting Approval
  - approval request creation
  - approve to Waiting Pickup
  - send to Shipping
  - supplier receive to Waiting Credit Note
  - record credit note reference
  - complete with inventory and financial posting
  - reject
  - cancel
- Supplier policy persistence in supplier master.
- Return order dashboard summary.
- Return order timeline payload.
- UI actions for shipment, supplier receive, credit note, and dashboard monitoring.
- Regression tests for lifecycle, financial timing, supplier policy, and dashboard.

## Out of Scope

- Creating a new Supplier Return module.
- Creating `SupplierReturnEngine`.
- Creating a new inventory, pricing, tax, credit note, approval, policy, financial, or audit engine.
- Changing sale return workflow.
- Changing completed timing for stock and financial impact.
- Replacing purchase, goods receiving, inventory, tax, financial, or audit architecture.

## Acceptance Criteria

| Criteria | Status |
| --- | --- |
| Module 001A supplier return foundation remains compatible | PASS |
| Draft supplier return can be submitted to Waiting Approval | PASS |
| Approval moves purchase supplier return to Waiting Pickup | PASS |
| Shipment moves return to Shipping and records logistics data | PASS |
| Supplier receive moves return to Waiting Credit Note | PASS |
| Credit note reference can be recorded | PASS |
| Completed still triggers inventory decrease through existing `InventoryEngine` | PASS |
| Completed still posts financial reversal through existing `FinancialRecordingService` | PASS |
| Supplier policy warnings are stored without hard-blocking the workflow | PASS |
| Return document metadata and supporting documents are stored | PASS |
| Timeline is available from existing return order lifecycle data | PASS |
| Dashboard returns lifecycle monitoring summary | PASS |
| No new Supplier Return module introduced | PASS |
| No new business engine introduced | PASS |

## Regression Evidence

```text
php artisan test tests\Feature\ReturnOrderTest.php tests\Feature\PurchaseTest.php tests\Feature\FinancialRecordingTest.php tests\Feature\StockTest.php tests\Feature\CostReferenceEngineTest.php tests\Feature\AuditTrailTest.php
Tests: 62 passed (435 assertions)
Duration: 36.34s

php artisan test
Tests: 296 passed (1751 assertions)
Duration: 153.43s
```

## UAT Evidence

```text
UAT-001B Supplier Return Lifecycle & Credit Settlement: PASS
```

## Baseline Decision

BA-SR-001..BA-SR-007 are accepted into the current project baseline as Supplier Return Lifecycle & Credit Settlement Enhancement Module 001B.
