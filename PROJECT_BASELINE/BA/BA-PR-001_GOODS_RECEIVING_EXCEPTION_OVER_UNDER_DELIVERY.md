# BA-PR-001 - Goods Receiving Exception & Delivery Reconciliation

## Status

```text
IMPLEMENTED
REGRESSION PASS
BASELINE SYNCHRONIZED
```

## Objective

BA-PR-001 menyempurnakan Goods Receiving agar kondisi over delivery, under delivery, partial receive, supplier return dari selisih, dan procurement reconciliation dapat dibaca dengan jelas tanpa mengubah workflow utama Procurement, Supplier Return, Credit Note, Approval, Inventory, atau Financial.

Prinsip utama:

```text
Goods Receiving mencatat kondisi fisik barang yang benar-benar diterima.
Kesalahan pengiriman diselesaikan melalui Supplier Return, bukan manipulasi Qty Receive.
```

## Approved Business Rule

1. Qty receive boleh melebihi qty Purchase Order hanya setelah user melakukan konfirmasi over delivery.
2. Pilihan over delivery tersedia sebagai `Terima Seluruh Barang`, `Terima Sesuai PO`, atau `Batalkan Receive`.
3. Jika user memilih `Terima Seluruh Barang`, sistem menyimpan qty fisik yang diterima dan menandai status delivery sebagai `Over Received`.
4. Jika user memilih `Terima Sesuai PO`, input receive dikoreksi pada sisi UI menjadi outstanding PO sebelum submit.
5. Under delivery tetap disimpan sebagai partial receive dengan outstanding quantity yang dapat diterima pada receive berikutnya.
6. Checklist verifikasi qty bersifat dinamis; over delivery menampilkan label tidak sesuai Purchase Order dan warning bisnis.
7. Receive summary menampilkan Qty PO, Qty Receive, Qty Returned, Outstanding Receive, Net Receive, Selisih, dan Status.
8. Supplier Return dari selisih over delivery dibuat melalui shortcut yang mengisi referensi Purchase, Goods Receipt, item, qty selisih, dan Master Return Reason.
9. Return reason untuk over delivery memakai Master Return Reason existing dan tidak di-hardcode sebagai business flow.
10. Procurement reconciliation membedakan Qty Received gross dari Net Receive setelah retur.
11. Report Procurement dan Goods Receiving menampilkan Ordered, Received, Returned, Net, Outstanding, Over Delivery, dan Partial Receive.
12. Dashboard menampilkan KPI Over Delivery, Partial Receive, dan Outstanding Receive.
13. Audit trail mencatat Over Delivery, Under Delivery, Receive Confirmation, dan Supplier Return Shortcut.

## Implementation Scope

Implemented areas:

- Goods Receiving over delivery confirmation through existing purchase receive flow.
- Goods Receiving under delivery status and outstanding receive calculation.
- Dynamic receive checklist, warning, and receive summary on the purchase UI.
- Supplier Return shortcut from over delivery difference using existing return module.
- Master Return Reason seed support for `wrong_quantity` / over delivery.
- Procurement reconciliation gross receive, returned qty, net receive, outstanding, and over receive visibility.
- Goods Receiving and Procurement reporting summary/export extension.
- Analytics KPI for over delivery count, partial receive count, and outstanding receive qty.
- Audit trail extension through existing `AuditTrailService`.

## Service Reuse

Existing services reused:

- `PurchaseService`
- `ReturnOrderService`
- `CreditNoteService`
- `ReportService`
- `AnalyticsService`
- `ImportExportService`
- `AuditTrailService`

No dedicated receiving, delivery exception, reconciliation, or dashboard engine was introduced.

## Out of Scope

- New `ReceivingEngine`.
- New `DeliveryEngine`.
- New `ExceptionEngine`.
- New `ReconciliationEngine`.
- Procurement workflow replacement.
- Supplier Return workflow replacement.
- Credit Note workflow replacement.
- Approval workflow replacement.
- Inventory workflow replacement.
- Financial workflow replacement.
- Summary table or new reporting engine.

## Acceptance Criteria

| Criteria | Status |
| --- | --- |
| Goods Receiving supports Over Delivery after confirmation | PASS |
| Goods Receiving supports Under Delivery and outstanding qty | PASS |
| Receive stores physical qty instead of manipulating to PO qty | PASS |
| Dynamic checklist and business warnings are available | PASS |
| Receive summary shows PO, receive, return, outstanding, net, difference, and status | PASS |
| Supplier Return can be created from over delivery difference | PASS |
| Master Return Reason supports wrong quantity / over delivery | PASS |
| Procurement reconciliation separates gross receive from net receive | PASS |
| Procurement/Goods Receiving reporting includes delivery exception metrics | PASS |
| Dashboard includes Over Delivery, Partial Receive, and Outstanding Receive KPI | PASS |
| Required audit events are recorded | PASS |
| No new prohibited engine introduced | PASS |
| No workflow change introduced | PASS |
| No migration introduced for BA-PR-001 | PASS |

## Regression Evidence

Targeted regression:

```text
php artisan test tests\Feature\PurchaseTest.php tests\Feature\ReturnOrderTest.php tests\Feature\CreditNoteTest.php tests\Feature\ReportTest.php tests\Feature\AnalyticsTest.php
Tests: 55 passed (552 assertions)
Duration: 48.67s

php artisan test tests\Feature\ImportExportTest.php --stop-on-failure
Tests: 6 passed (32 assertions)
Duration: 4.68s
```

Static verification:

```text
PHP lint: PASS
JavaScript parse check: PASS
Blade view cache: PASS
Production build: PASS with existing non-blocking Vite chunk-size warning
git diff --check: PASS with CRLF normalization warning only
```

## Backward Compatibility

- Existing purchase receive route, status enum, purchase detail payload, supplier return lifecycle, credit note lifecycle, inventory posting, and financial posting remain compatible.
- New response fields are additive and keep existing summary fields available.
- Qty Received remains gross physical received quantity; Net Receive is added for returned-adjusted operational reading.
- Existing supplier return creation remains available without using the shortcut.

## Migration

No migration was introduced for BA-PR-001.

## Baseline Decision

BA-PR-001 is accepted into the current project baseline as an implemented procurement receiving enhancement.
