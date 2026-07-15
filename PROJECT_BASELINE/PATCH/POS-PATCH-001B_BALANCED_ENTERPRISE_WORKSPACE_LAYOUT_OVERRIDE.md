# POS-PATCH-001B - Balanced Enterprise Workspace Layout Override

## Document Control

| Item | Value |
| --- | --- |
| Patch | POS-PATCH-001B |
| Parent Patch | POS-PATCH-001 |
| Version | v1.3.23 |
| Release Date | 2026-07-12 |
| Type | Additive Presentation Layout Override |
| Status | IMPLEMENTED / PASS |

## Objective

POS-PATCH-001B replaces the POS-PATCH-001A direction with a balanced 4:8 Enterprise Workspace. The first row contains Product at 4 columns and Cart at 8 columns. The second row contains Payment at 4 columns and Transaction History at 8 columns with equal, stable card heights.

## Balanced Layout

### Header

- Spans all 12 columns.
- Displays existing Open Cash status, cashier, branch, shift, date, and live time as read-only context.

### First Row: Product 4 / Cart 8

- Product remains on the left with search, barcode scan, category, type, quick filters, and product list.
- Cart uses two-thirds of the workspace and remains the primary transaction area.
- Both panels share a stable responsive height and use internal scrolling where needed.

### Second Row: Payment 4 / History 8

- Payment is positioned at the lower left.
- Grand Total remains the largest payment element.
- Summary and payment controls appear before secondary transaction context and receipt preview.
- `BAYAR SEKARANG` remains the dominant submit action.
- Transaction History remains visible and open on the main page at the lower right.
- Payment and History use the same responsive height to avoid asymmetric cards and excessive empty space.

### Responsive Behavior

- Desktop and laptop preserve the 4:8 two-row grid.
- Tablet and smaller screens stack Header, Product, Cart, Payment, and History in cashier workflow order.
- Product and Cart remove fixed height on smaller screens; Payment expands naturally; History receives a constrained scrollable height.

## Presentation-Only Guardrail

Unchanged:

- Business rules and workflows.
- Cart, checkout, payment, tax, discount, stock, Cash, financial recording, audit, receipt, and Customer Return logic.
- Controllers, services, APIs, routes, models, requests, database, and migrations.
- JavaScript logic, events, AJAX, keyboard shortcuts, request payloads, and responses.
- Existing form names, IDs, and `data-*` selectors.

No new POS, Checkout, Workspace, or Layout engine was introduced.

## History Boundary

- Existing DataTable invoice search, branch/payment/status filters, Detail, Print, Void, and row actions remain available.
- New daily totals, a new Today filter, and a new Customer Return row action were not added because they require new data, controller/API behavior, or JavaScript events prohibited by this layout-only patch.

## Rollback Snapshot

Snapshot before POS-PATCH-001B:

`PROJECT_BASELINE/SNAPSHOTS/POS-PATCH-001B_PRE_BALANCED_OVERRIDE_2026-07-12.zip`

SHA256:

`ADA7CE1BA975DD9BAB130F0A7505A32A7CE6D18855B49310292E385B02F834FB`

The snapshot contains the v1.3.22 POS Blade, Sale JavaScript, and application CSS.

## JavaScript and DOM Verification

- Snapshot and final `public/js/modules/sale.js` SHA256: `D411B2E128FCC94923F3E730D15E4D9CBD939C450C2CCA7F7DBFF6C87B0AF5F4`.
- JavaScript result: byte-for-byte identical.
- Selector audit: 94 `data-*` selectors and 16 ID selectors checked; none missing.
- No inline event handlers were added.

## Files Changed

- `resources/views/master/sales/index.blade.php`
- `resources/css/app.css`
- `tests/Feature/SaleTest.php`
- `PROJECT_BASELINE/SNAPSHOTS/POS-PATCH-001B_PRE_BALANCED_OVERRIDE_2026-07-12.zip`
- Baseline and working documentation listed under Documentation Sync.

`public/js/modules/sale.js` and backend implementation files were not changed by POS-PATCH-001B.

## Regression Evidence

```text
SaleTest
CashTest
FinancialRecordingTest
ReceiptPrintTest
AuditTrailTest
ImportExportTest

Tests: 42 passed (303 assertions)
Duration: 46.19s
Status: PASS
```

Additional quality gates:

```text
PHP Pint: PASS
Blade view cache: PASS
JavaScript parse: PASS
Vite production build: PASS
DOM selector contract: PASS
JavaScript snapshot identity: PASS
git diff --check: PASS
```

## Backward Compatibility

- Existing POS submissions, calculations, payment options, focus behavior, shortcuts, barcode flow, DataTable behavior, receipt actions, and audit behavior remain compatible.
- POS-PATCH-001B can be rolled back independently to v1.3.22 through its dedicated snapshot.
- Pre-existing DOMAIN-002 model, service, route, and migration changes remain unrelated and untouched.

## Visual Verification

- Source review confirms 4:8 columns, equal second-row heights, restrained radius, internal scroll boundaries, and responsive stacking.
- Authenticated screenshots could not be captured because the required in-app browser runtime was unavailable in this session.
- Blade compilation, production build, DOM audit, and authenticated regression provide the verification baseline.

## Documentation Sync

- `PROJECT_BASELINE/00_PROJECT_STATUS.md`
- `PROJECT_BASELINE/01_PROJECT_IMPLEMENTATION_SUMMARY.md`
- `PROJECT_BASELINE/02_CHANGELOG.md`
- `PROJECT_BASELINE/PATCH/README.md`
- `PROJECT_BASELINE/README.md`
- `AI_DOCUMENTATION/PROJECT_STATUS.md`
- `AI_DOCUMENTATION/PROJECT_IMPLEMENTATION_SUMMARY.md`
- `AI_DOCUMENTATION/CHANGELOG.md`

## Final Status

| Review | Status |
| --- | --- |
| Balanced 4:8 Workspace | PASS |
| Proportional Card Height | PASS |
| Cart Visual Priority | PASS |
| Payment Visibility | PASS |
| History Visibility | PASS |
| Presentation-Only Guardrail | PASS |
| Regression | PASS |
| Backward Compatibility | PASS |
| Rollback Readiness | PASS |

POS-PATCH-001B is implemented and closed as the official v1.3.23 layout baseline.
