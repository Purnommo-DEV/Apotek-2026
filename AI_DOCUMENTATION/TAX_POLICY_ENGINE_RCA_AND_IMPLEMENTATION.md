# Tax Policy Engine RCA & Implementation

Tanggal: 2026-07-02

## Root Cause

Implementasi PPN sebelumnya memiliki lebih dari satu sumber aturan:

- Master Produk menyimpan `tax_percent`.
- Detail pembelian menerima `items.*.tax_percent` dari form.
- Detail penjualan/POS menerima `items.*.tax_percent` dari form dan fallback ke `medicine.tax_percent`.
- Retur hanya menghitung `quantity * unit_price`, sehingga tidak memiliki snapshot DPP dan PPN.

Kondisi ini berisiko menyebabkan double tax, triple tax, dan inkonsistensi ketika tarif PPN berubah.

## Permanent Rule

Master Produk tidak lagi menjadi sumber tarif PPN. Produk hanya menyimpan `tax_class`:

- `taxable`
- `non_taxable`
- `tax_exempt`

Tarif dan mode pajak berasal dari System Setting melalui `PolicyEngine` dan dihitung terpusat oleh `TaxEngine`.

## System Setting Pajak

Konfigurasi pajak terpusat:

- `default_ppn`
- `default_purchase_tax_policy`
- `default_purchase_tax_percent`
- `default_sales_tax_policy`
- `default_sales_tax_percent`
- `tax_rounding_method`
- `default_supplier_is_pkp`

Supplier memiliki:

- `is_pkp`
- `tax_number`
- `default_tax_mode`

## Transaction Snapshot

Item pembelian dan penjualan menyimpan snapshot:

- `tax_base`
- `tax_percent`
- `tax_mode`
- `tax_amount`
- `line_total`

Retur menyimpan porsi proporsional dari item asal:

- `discount_amount`
- `tax_base`
- `tax_percent`
- `tax_mode`
- `tax_amount`
- `line_total`

## Layer Fixed

- Database migration backward-compatible.
- `TaxClass` enum.
- `TaxEngine` service.
- `PolicyEngine` pajak.
- Medicine model/request/service/controller/UI.
- Supplier model/request/service/controller/UI.
- Purchase service/controller/UI.
- Sale service/controller/UI.
- Prescription sale draft payload.
- Return service/controller.
- Report summary DPP/PPN.
- API resources.
- Factories, seeders, import.

## Verification

- PHP lint: PASS.
- Targeted regression: 56 tests, 307 assertions PASS.
- Full regression: 243 tests, 1300 assertions PASS.
- Frontend build: PASS via `npm.cmd run build`.

## Status

PASS
