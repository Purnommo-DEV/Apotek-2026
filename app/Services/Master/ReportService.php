<?php

namespace App\Services\Master;

use App\Enums\PrescriptionStatus;
use App\Enums\ProductType;
use App\Enums\PurchaseStatus;
use App\Enums\SaleStatus;
use App\Models\ApprovalRequest;
use App\Models\MedicineStock;
use App\Models\Prescription;
use App\Models\ProductPriceHistory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class ReportService
{
    /**
     * @return array<string, mixed>
     */
    public function summary(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, array $stockFilters = [], ?string $customerTypeId = null): array
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        $sales = $this->salesQuery($dateFrom, $dateTo, $branchId, $customerTypeId);
        $purchases = $this->purchasesQuery($dateFrom, $dateTo, $branchId);
        $prescriptions = $this->prescriptionsQuery($dateFrom, $dateTo, $branchId);
        $salesTax = $this->salesTaxSummary($dateFrom, $dateTo, $branchId, $customerTypeId);
        $purchaseTax = $this->purchaseTaxSummary($dateFrom, $dateTo, $branchId);

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'sales_count' => (clone $sales)->count(),
            'sales_total' => round((float) (clone $sales)->sum('grand_total'), 2),
            'purchase_count' => (clone $purchases)->count(),
            'purchase_total' => round((float) (clone $purchases)->sum('grand_total'), 2),
            'sales_dpp_total' => $salesTax['tax_base_total'],
            'sales_tax_total' => $salesTax['tax_total'],
            'purchase_dpp_total' => $purchaseTax['tax_base_total'],
            'purchase_tax_total' => $purchaseTax['tax_total'],
            'tax_payable_total' => round($salesTax['tax_total'] - $purchaseTax['tax_total'], 2),
            'prescription_count' => (clone $prescriptions)->count(),
            'prescription_pending' => (clone $prescriptions)->where('status', PrescriptionStatus::PendingVerification)->count(),
            'prescription_verified' => (clone $prescriptions)->where('status', PrescriptionStatus::Verified)->count(),
            'low_stock_count' => $this->lowStocksQuery($branchId, $stockFilters)->count(),
            'near_expiry_count' => $this->nearExpiryQuery($branchId, $stockFilters)->count(),
            'stock_minus_count' => MedicineStock::query()
                ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
                ->where('quantity', '<', 0)
                ->count(),
            'approval_pending_count' => ApprovalRequest::query()
                ->where('status', 'pending')
                ->count(),
            'price_change_count' => ProductPriceHistory::query()
                ->whereBetween('effective_date', [$from->toDateString(), $to->toDateString()])
                ->count(),
        ];
    }

    /**
     * @return Builder<Sale>
     */
    public function salesQuery(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, ?string $customerTypeId = null): Builder
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        return Sale::query()
            ->with(['branch:id,code,name', 'patient:id,patient_number,name', 'customerType:id,code,name', 'cashier:id,name,email'])
            ->where('status', SaleStatus::Paid)
            ->whereBetween('sale_date', [$from->startOfDay(), $to->endOfDay()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($customerTypeId !== null && $customerTypeId !== '', fn (Builder $query) => $query->where('customer_type_id', $customerTypeId))
            ->latest('sale_date')
            ->latest('id');
    }

    /**
     * @return Builder<MedicineStock>
     */
    public function lowStocksQuery(?string $branchId = null, array $filters = []): Builder
    {
        $query = MedicineStock::query()
            ->select('medicine_stocks.*')
            ->with([
                'branch:id,code,name',
                'medicine:id,code,barcode,name,product_type,brand,minimum_stock,medicine_category_id,medicine_manufacturer_id,medicine_unit_id,base_unit_id,purchase_unit_id,selling_unit_id',
                'medicine.unit:id,name,symbol',
                'medicine.manufacturer:id,name',
            ])
            ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
            ->whereNull('medicines.deleted_at')
            ->where('medicine_stocks.quantity', '>', 0)
            ->whereColumn('medicine_stocks.quantity', '<=', 'medicines.minimum_stock')
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('medicine_stocks.branch_id', $branchId));

        return $this->applyStockFilters($query, $filters)
            ->orderBy('medicine_stocks.quantity')
            ->orderBy('medicine_stocks.expired_at');
    }

    /**
     * @return Builder<MedicineStock>
     */
    public function nearExpiryQuery(?string $branchId = null, array $filters = []): Builder
    {
        $query = MedicineStock::query()
            ->select('medicine_stocks.*')
            ->with([
                'branch:id,code,name',
                'medicine:id,code,barcode,name,product_type,brand,medicine_category_id,medicine_manufacturer_id,medicine_unit_id,base_unit_id,purchase_unit_id,selling_unit_id',
                'medicine.unit:id,name,symbol',
                'medicine.manufacturer:id,name',
            ])
            ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
            ->whereNull('medicines.deleted_at')
            ->where('medicine_stocks.quantity', '>', 0)
            ->whereDate('medicine_stocks.expired_at', '>=', now()->toDateString())
            ->whereDate('medicine_stocks.expired_at', '<=', now()->addDays(90)->toDateString())
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('medicine_stocks.branch_id', $branchId));

        return $this->applyStockFilters($query, $filters)
            ->orderBy('medicine_stocks.expired_at')
            ->orderBy('medicine_stocks.id');
    }

    /**
     * @return Builder<PurchaseOrder>
     */
    private function purchasesQuery(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null): Builder
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        return PurchaseOrder::query()
            ->where('status', PurchaseStatus::Received)
            ->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId));
    }

    /**
     * @return array{tax_base_total: float, tax_total: float}
     */
    private function salesTaxSummary(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, ?string $customerTypeId = null): array
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        $row = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', SaleStatus::Paid)
            ->whereBetween('sales.sale_date', [$from->startOfDay(), $to->endOfDay()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('sales.branch_id', $branchId))
            ->when($customerTypeId !== null && $customerTypeId !== '', fn (Builder $query) => $query->where('sales.customer_type_id', $customerTypeId))
            ->selectRaw('COALESCE(SUM(sale_items.tax_base), 0) as tax_base_total, COALESCE(SUM(sale_items.tax_amount), 0) as tax_total')
            ->first();

        return [
            'tax_base_total' => round((float) ($row?->tax_base_total ?? 0), 2),
            'tax_total' => round((float) ($row?->tax_total ?? 0), 2),
        ];
    }

    /**
     * @return array{tax_base_total: float, tax_total: float}
     */
    private function purchaseTaxSummary(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null): array
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        $row = PurchaseOrderItem::query()
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->where('purchase_orders.status', PurchaseStatus::Received)
            ->whereBetween('purchase_orders.purchase_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('purchase_orders.branch_id', $branchId))
            ->selectRaw('COALESCE(SUM(purchase_order_items.tax_base), 0) as tax_base_total, COALESCE(SUM(purchase_order_items.tax_amount), 0) as tax_total')
            ->first();

        return [
            'tax_base_total' => round((float) ($row?->tax_base_total ?? 0), 2),
            'tax_total' => round((float) ($row?->tax_total ?? 0), 2),
        ];
    }

    /**
     * @return Builder<Prescription>
     */
    private function prescriptionsQuery(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null): Builder
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        return Prescription::query()
            ->whereBetween('prescription_date', [$from->toDateString(), $to->toDateString()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId));
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(?string $dateFrom, ?string $dateTo): array
    {
        $from = $dateFrom !== null && $dateFrom !== '' ? CarbonImmutable::parse($dateFrom) : now()->toImmutable()->startOfMonth();
        $to = $dateTo !== null && $dateTo !== '' ? CarbonImmutable::parse($dateTo) : now()->toImmutable();

        if ($from->greaterThan($to)) {
            return [$to, $from];
        }

        return [$from, $to];
    }

    /**
     * @param  Builder<MedicineStock>  $query
     * @param  array<string, string>  $filters
     * @return Builder<MedicineStock>
     */
    private function applyStockFilters(Builder $query, array $filters): Builder
    {
        $productType = $filters['product_type'] ?? null;

        if ($productType !== null && ProductType::tryFrom($productType) === null) {
            $productType = null;
        }

        return $query
            ->when($filters['medicine_id'] ?? null, fn (Builder $query, string $value) => $query->where('medicine_stocks.medicine_id', $value))
            ->when($productType, fn (Builder $query, string $value) => $query->where('medicines.product_type', $value))
            ->when($filters['category_id'] ?? null, fn (Builder $query, string $value) => $query->where('medicines.medicine_category_id', $value))
            ->when($filters['brand'] ?? null, fn (Builder $query, string $value) => $query->where('medicines.brand', 'like', "%{$value}%"))
            ->when($filters['manufacturer_id'] ?? null, fn (Builder $query, string $value) => $query->where('medicines.medicine_manufacturer_id', $value))
            ->when($filters['unit_id'] ?? null, function (Builder $query, string $value): void {
                $query->where(function (Builder $unitQuery) use ($value): void {
                    $unitQuery
                        ->where('medicines.medicine_unit_id', $value)
                        ->orWhere('medicines.base_unit_id', $value)
                        ->orWhere('medicines.purchase_unit_id', $value)
                        ->orWhere('medicines.selling_unit_id', $value);
                });
            })
            ->when($filters['batch_number'] ?? null, fn (Builder $query, string $value) => $query->where('medicine_stocks.batch_number', 'like', "%{$value}%"))
            ->when($filters['expired_from'] ?? null, fn (Builder $query, string $value) => $query->whereDate('medicine_stocks.expired_at', '>=', $value))
            ->when($filters['expired_to'] ?? null, fn (Builder $query, string $value) => $query->whereDate('medicine_stocks.expired_at', '<=', $value));
    }
}
