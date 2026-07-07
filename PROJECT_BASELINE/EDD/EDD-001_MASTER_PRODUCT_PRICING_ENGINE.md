# EDD-001 - Master Produk & Pricing Engine

## Status

```text
BASELINE REFERENCE
IMPLEMENTED
REGRESSION PASS
```

## Objective

Dokumen ini menjadi ringkasan baseline resmi untuk desain Master Produk, Cost Reference, Pricing Engine, Margin Mode, dan Tax interaction yang sudah tersedia pada source code.

## Design Principles

1. Backend engine menjadi single source of truth untuk pricing.
2. Frontend boleh melakukan preview UI, tetapi perhitungan final berasal dari backend.
3. Pricing simulation menggunakan endpoint backend.
4. Margin menggunakan state:
   - `auto`
   - `override`
5. Cost reference dapat berasal dari:
   - Purchase history.
   - Opening stock.
   - Manual cost reference.
6. Tax calculation memakai Tax Engine dan System Setting.
7. Product technical backing tetap memakai `Medicine` untuk backward compatibility.

## Backend Endpoint

```text
POST /products/pricing-simulation
```

Endpoint ini digunakan frontend untuk mengirim input pricing dan menerima hasil kalkulasi dari backend Pricing Engine.

## Cost Reference Quick Action

| Source | Action |
| --- | --- |
| Purchase History | Lihat Faktur |
| Opening Stock | Buka Opening Stock |
| Manual | Lihat Riwayat Manual |

## Out of Scope

- Rename table.
- Rename model.
- Rename API.
- Refactor Pricing Engine.
- Refactor Tax Engine.
- Refactor Cost Reference Engine.

## Regression Evidence

```text
CostReferenceEngineTest: PASS
BusinessAdjustmentTest: PASS
php artisan test: 282 passed (1582 assertions)
```

## Baseline Decision

EDD-001 is accepted as the official baseline reference for Master Produk and Pricing Engine in v1.0.0.

