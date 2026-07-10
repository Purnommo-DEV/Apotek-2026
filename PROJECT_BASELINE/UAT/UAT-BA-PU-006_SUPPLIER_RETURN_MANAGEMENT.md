# UAT-BA-PU-006 - Supplier Return Management

## Status

```text
PASS - TECHNICAL FLOW VERIFIED
```

## Scope

UAT scope covers Supplier Return Management as a procurement enhancement:

1. Create supplier return from Purchase and Goods Receipt.
2. Select Goods Receipt Item as return source.
3. Submit supplier return.
4. Approve supplier return.
5. Send supplier return to supplier.
6. Complete supplier return.
7. Verify stock decreases only after Completed.
8. Verify financial reversal is created only after Completed.
9. Verify purchase detail shows supplier return history.
10. Verify goods receipt payload shows returned and returnable qty.

## UAT Scenarios

| Scenario | Expected Result | Status |
| --- | --- | --- |
| Create supplier return from Purchase + Goods Receipt | Return status is Draft and goods receipt is linked | PASS |
| Submit Draft return | Status changes to Submitted | PASS |
| Approve Submitted return | Status changes to Approved; stock unchanged | PASS |
| Send Approved return | Status changes to Sent to Supplier; stock unchanged | PASS |
| Complete Sent return | Status changes to Completed; stock decreases through InventoryEngine | PASS |
| Check financial recording | Purchase return reversal exists after Completed | PASS |
| Check purchase detail | Supplier Return History and return quantities are visible in payload/UI | PASS |
| Check supplier ED flag | Supplier setting can mark expired return support | PASS |

## Regression Reference

```text
Full regression:
php artisan test
Tests: 295 passed (1738 assertions)
Duration: 268.41s

ReturnOrderTest: 5 passed (37 assertions)
FinancialRecordingTest: 7 passed (55 assertions)
PurchaseTest: 21 passed (176 assertions)
SupplierTest: 5 passed (22 assertions)
ExpiredProductMonitoringTest: 2 passed (17 assertions)
```

## Acceptance Decision

The supplier return business flow is technically verified and ready for operational review.
