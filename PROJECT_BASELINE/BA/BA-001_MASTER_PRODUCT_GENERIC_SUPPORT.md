# BA-001 - Master Product Generic Support

## Status

```text
IMPLEMENTED
REGRESSION PASS
BASELINE SYNCHRONIZED
```

## Objective

Master Produk mendukung produk non-obat tanpa mengubah engine utama, database naming, model naming, relation naming, atau API naming.

## Product Types

Baseline product type support:

- Medicine.
- Medical Device.
- BMHP.
- Vitamin.
- Herbal.
- Supplement.
- Cosmetic.
- Other.

## Approved Business Rule

1. Master Produk adalah domain bisnis utama.
2. `Medicine` tetap menjadi backing model teknis.
3. Tabel `medicines` tetap dipertahankan.
4. Foreign key `medicine_id` tetap dipertahankan.
5. API lama tetap dipertahankan.
6. Field khusus obat hanya berlaku untuk product type Medicine.
7. `dosage_form_id` wajib hanya untuk Medicine.
8. `medicine_group_id` wajib hanya untuk Medicine secara operasional.
9. Non-medicine memakai fallback internal untuk menjaga schema lama tetap kompatibel.
10. Batch wajib hanya jika `uses_batch = true`.
11. Expired wajib hanya jika `uses_expiry = true`.
12. Prescription policy hanya berlaku untuk Medicine.
13. Pricing, tax, cost reference, purchase, inventory, sales, dan financial engine tetap generic.

## Compatibility Defaults

Untuk produk non-obat yang tidak memakai field tertentu:

| Field | Default Internal |
| --- | --- |
| Batch | `NO-BATCH` |
| Expired Date | `2099-12-31` |
| Medicine Group | `PRODUCT-GENERAL` / Produk Umum |
| Dosage Form | `N/A` / Tidak Berlaku |

## Implementation Scope

Implemented areas:

- Master Produk conditional validation.
- Master Produk fallback support for non-medicine.
- Purchase conditional batch and expired validation.
- Opening Stock conditional batch and expired validation.
- Stock Adjustment conditional batch and expired validation.
- POS prescription policy restricted to Medicine.
- UI conditional medicine-specific fields.
- UI terminology alignment from Obat to Produk for generic contexts.

## Out of Scope

- Rename `Medicine` model.
- Rename `medicines` table.
- Rename `medicine_id`.
- Rename API.
- Major database refactor.
- Engine redesign.

## Regression Evidence

Targeted BA-001 regression:

```text
Tests: 47 passed (308 assertions)
```

Full regression:

```text
php artisan test
Tests: 282 passed (1582 assertions)
```

## Baseline Decision

BA-001 is accepted into `v1.0.0` baseline.

