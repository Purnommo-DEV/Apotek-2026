# Phase 2 Enterprise Implementation

Dokumen ini menjelaskan implementasi final modul enterprise lanjutan untuk commercial, warehouse, receivable/debt, analytics, dan API.

## Daftar Isi

- [Scope](#scope)
- [Membership](#membership)
- [Loyalty Point](#loyalty-point)
- [Promotion](#promotion)
- [Warehouse](#warehouse)
- [Warehouse Transfer](#warehouse-transfer)
- [Supplier Debt](#supplier-debt)
- [Patient Receivable](#patient-receivable)
- [Analytics dan Reports](#analytics-dan-reports)
- [Import Export](#import-export)
- [REST API](#rest-api)

## Scope

Phase 2 final memperluas sistem menjadi platform operasional enterprise dengan membership, loyalty, promo, warehouse, hutang/piutang, analytics, import/export, dan API v1.

## Membership

Fitur:

- Membership level.
- Default level.
- Minimum points.
- Discount percent.
- Patient membership.
- Member number.
- Membership status.
- Membership history.

Service:

- `MembershipService`.

Model:

- `MembershipLevel`.
- `PatientMembership`.
- `MembershipHistory`.

## Loyalty Point

Fitur:

- Earn point dari sale.
- Manual point transaction.
- Reverse point saat sale void.
- Expire due point.
- Balance before/after.
- Level sync by balance.

Service:

- `LoyaltyPointService`.

Model:

- `LoyaltyPointTransaction`.

## Promotion

Fitur:

- Kode promo.
- Branch scope.
- Category scope.
- Supplier scope.
- Buy/get product scope.
- Discount percent.
- Discount amount.
- Minimum purchase.
- Buy X Get Y.
- Usage limit.
- Usage count.
- Active period.

Service:

- `PromotionService`.

Promotion dihitung saat sale dan disimpan pada `sales.promotion_id` serta `promo_discount_amount`.

## Warehouse

Fitur:

- Master warehouse.
- Warehouse type.
- Branch warehouse.
- Default warehouse.
- Warehouse mapping.
- Stock per warehouse.

Service:

- `WarehouseService`.

Model:

- `Warehouse`.
- `WarehouseMapping`.

## Warehouse Transfer

Fitur:

- Transfer number.
- Source warehouse.
- Destination warehouse.
- Requested, approved, rejected, shipped, received status.
- Item transfer.
- Unit conversion.
- Source stock out saat ship.
- Destination stock in saat receive.
- Stock movement.

Service:

- `WarehouseTransferService`.

## Supplier Debt

Fitur:

- Hutang supplier.
- Purchase reference.
- Invoice number.
- Invoice date.
- Due date.
- Amount.
- Paid amount.
- Remaining amount.
- Payment history.
- Status unpaid/partial/paid/overdue.

Service:

- `SupplierDebtService`.

## Patient Receivable

Fitur:

- Piutang pasien.
- Sale reference.
- Receivable number.
- Due date.
- Amount.
- Paid amount.
- Remaining amount.
- Payment history.
- Status unpaid/partial/paid/overdue.
- Auto create from credit/underpaid sale.

Service:

- `PatientReceivableService`.

## Analytics dan Reports

Analytics:

- Revenue summary.
- Sales trend.
- Examination trend.
- Patient trend.
- Top medicines.
- Top doctors.
- Low stock.
- Expired stock.

Reports:

- Operational summary.
- Sales datatable.
- Low stock datatable.
- Near expiry datatable.
- Sales export.

Service:

- `AnalyticsService`.
- `ReportService`.

## Import Export

Fitur:

- Import CSV master data.
- Export CSV.
- Export Excel-compatible HTML.
- Export PDF.

Targets:

- Patient.
- Supplier.
- Medicine/product.

Service:

- `ImportExportService`.

## REST API

API v1:

- Auth login/logout/me.
- API docs.
- Patients read.
- Medicines/products read.
- Doctors read.
- Sales read.
- Stocks read.

Support:

- Bearer token.
- Token hash storage.
- API response helper.
- API query builder.
- API resources.

