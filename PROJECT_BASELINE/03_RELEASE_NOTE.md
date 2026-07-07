# 03 - Release Note

## Release v1.0.0

Release date: 2026-07-07

## Major Feature

- Enterprise Pharmacy Management System baseline.
- Multi-branch pharmacy and clinic workflows.
- Master Produk with generic product type support.
- Purchase, receive, inventory, opening stock, stock adjustment, and stock opname.
- POS sales, payment, promotion, receipt, and reprint workflow.
- Clinic flow with patient, queue, examination, medical record, and prescription.
- Tax Engine, Pricing Engine, Cost Reference Engine, Financial Recording.
- Dashboard, analytics, reports, audit trail, and production readiness.

## Business Enhancement

- Master Produk supports Medicine, Medical Device, BMHP, Vitamin, Herbal, Supplement, Cosmetic, and Other.
- Product-specific conditional validation for medicine fields, batch, expired date, and prescription policy.
- User-facing terminology uses "Produk" in generic product contexts.
- Prescription policy applies only to product type Medicine.

## Bug Fix

- Prior hotfix and UAT issues have been folded into the v1.0.0 baseline after regression.

## Known Limitation

- Technical backing model and database naming still use `Medicine`, `medicines`, and `medicine_id` for backward compatibility.
- Future rename to `Product`, `products`, or `product_id` is out of scope for v1.0.0 and must be handled as a major release with a dedicated EDD.

## Migration

- No migration was added for the governance baseline task.
- Existing application migrations remain part of the source code baseline.

## Breaking Change

- None for the governance baseline task.

## Regression Status

```text
PASS
php artisan test
Tests: 282 passed (1582 assertions)
```

## UAT Status

```text
PASS per project context
```

