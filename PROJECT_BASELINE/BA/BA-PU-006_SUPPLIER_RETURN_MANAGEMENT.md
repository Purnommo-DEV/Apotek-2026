# BA-PU-006 - Supplier Return Management

## Status

```text
IMPLEMENTED
REGRESSION PASS
BASELINE SYNCHRONIZED
```

## Objective

Supplier Return Management menyediakan dokumen retur supplier yang diturunkan dari Purchase dan Goods Receipt tanpa membuat engine baru. Seluruh movement stok tetap memakai `InventoryEngine`, financial posting tetap memakai `FinancialRecordingService`, dan lifecycle dokumen tetap berada di modul Return Order existing.

## Approved Business Rule

1. Supplier return adalah dokumen turunan dari Purchase Order dan Goods Receipt.
2. Supplier return wajib memiliki referensi purchase dan goods receipt yang valid.
3. Item supplier return wajib berasal dari Goods Receipt Item agar batch, expired date, dan stock source jelas.
4. Supplier pada goods receipt wajib sama dengan supplier pada purchase.
5. Qty retur tidak boleh melebihi qty received dikurangi qty retur yang masih aktif atau sudah completed.
6. Supplier return memakai workflow:
   - Draft
   - Submitted
   - Approved
   - Sent to Supplier
   - Completed
   - Cancelled
7. Stok tidak berubah saat Draft, Submitted, Approved, atau Sent to Supplier.
8. Stok hanya berkurang saat status Completed.
9. Pengurangan stok wajib melalui `InventoryEngine`.
10. Financial reversal untuk purchase return dibuat saat Completed melalui `FinancialRecordingService`.
11. Sale return tetap memakai flow lama: Pending -> Approved, stok masuk saat approve.
12. Purchase dan Goods Receiving tidak diubah menjadi retur; supplier return hanya membaca referensi dan histori.
13. Supplier memiliki flag `supports_expired_return` untuk indikator kebijakan retur ED.
14. Attachment supplier return dapat menyimpan foto, dokumen, atau surat retur.
15. Semua perubahan workflow dicatat melalui audit trail.

## Implementation Scope

Implemented areas:

- Migration supplier return enhancement:
  - `suppliers.supports_expired_return`
  - `return_orders.goods_receipt_id`
  - submit, send, completed actor/timestamp
  - `return_orders.attachments`
  - `return_order_items.goods_receipt_item_id`
  - reason code, item notes, sent quantity, completed quantity
- Supplier configuration for expired return support.
- Supplier return reason enum.
- Return status workflow expansion.
- Return model relationships for goods receipt, submitter, sender, and completer.
- Return service workflow:
  - create supplier return draft
  - submit
  - approve
  - send to supplier
  - complete
  - cancel
- UI supplier return form:
  - purchase selection
  - goods receipt selection
  - goods receipt item selection
  - structured reason
  - attachment upload
  - supplier ED return indicator
- Purchase detail integration:
  - Supplier Return History
  - Goods Receipt returned quantity
  - Purchase item returned and returnable quantity
- Financial recording timing adjusted for purchase return completed date.
- Expired product monitoring reads supplier expired return support.

## Out of Scope

- Creating a new `SupplierReturnEngine`.
- Creating a new `InventoryEngine`.
- Creating a new `PurchaseEngine`.
- Replacing purchase workflow.
- Replacing goods receiving workflow.
- Creating new journal engine.
- Changing sale return workflow beyond preserving compatibility.
- Renaming existing technical model/table names.

## Acceptance Criteria

| Criteria | Status |
| --- | --- |
| Supplier return created from valid Purchase and Goods Receipt | PASS |
| Supplier return item comes from Goods Receipt Item | PASS |
| Supplier mismatch blocked by service validation | PASS |
| Qty return cannot exceed received/remaining qty | PASS |
| Stock not changed before Completed | PASS |
| Stock decreases only when Completed | PASS |
| Financial return record created after Completed | PASS |
| Purchase detail shows supplier return history | PASS |
| Goods Receipt detail payload shows returned and returnable qty | PASS |
| Supplier ED return flag visible in supplier and return flows | PASS |
| No new return engine introduced | PASS |

## Regression Evidence

Targeted regression:

```text
php artisan test
Tests: 295 passed (1738 assertions)
Duration: 268.41s

php artisan test tests\Feature\ReturnOrderTest.php
Tests: 5 passed (37 assertions)

php artisan test tests\Feature\FinancialRecordingTest.php
Tests: 7 passed (55 assertions)

php artisan test tests\Feature\PurchaseTest.php
Tests: 21 passed (176 assertions)

php artisan test tests\Feature\SupplierTest.php
Tests: 5 passed (22 assertions)

php artisan test tests\Feature\ExpiredProductMonitoringTest.php
Tests: 2 passed (17 assertions)
```

## Baseline Decision

BA-PU-006 is accepted into the current project baseline as an implemented procurement enhancement.
