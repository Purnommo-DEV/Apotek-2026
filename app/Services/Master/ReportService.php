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
use App\Models\ReportRegistry;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\System\SystemSettingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReportService
{
    private bool $registryDefaultsEnsured = false;

    public function __construct(
        private readonly SystemSettingService $systemSettingService,
        private readonly AuditTrailService $auditTrailService
    ) {}

    /**
     * @return Builder<ReportRegistry>
     */
    public function registryQuery(array $filters = []): Builder
    {
        $this->ensureRegistryDefaults();
        $term = trim((string) ($filters['search'] ?? $filters['term'] ?? ''));

        return ReportRegistry::query()
            ->with(['generator:id,name', 'lastExporter:id,name'])
            ->when($term !== '', function (Builder $query) use ($term): void {
                $query->where(function (Builder $nested) use ($term): void {
                    $nested
                        ->where('report_key', 'like', "%{$term}%")
                        ->orWhere('report_name', 'like', "%{$term}%")
                        ->orWhere('report_category', 'like', "%{$term}%")
                        ->orWhere('source_module', 'like', "%{$term}%");
                });
            })
            ->when(filled($filters['category'] ?? null), fn (Builder $query) => $query->where('report_category', $filters['category']))
            ->when(filled($filters['source_module'] ?? null), fn (Builder $query) => $query->where('source_module', $filters['source_module']))
            ->orderBy('report_category')
            ->orderBy('report_name');
    }

    /**
     * @return Collection<int, ReportRegistry>
     */
    public function registries(): Collection
    {
        return $this->registryQuery()->get();
    }

    public function markGenerated(string $reportKey, ?User $actor = null): ReportRegistry
    {
        $registry = $this->ensureRegistry($reportKey);

        ReportRegistry::withoutEvents(function () use ($registry, $actor): void {
            $registry->forceFill([
                'last_generated_at' => now(),
                'generated_by' => $actor?->id,
            ])->saveQuietly();
        });

        return $registry->refresh();
    }

    public function recordExport(string $reportKey, string $format, ?User $actor = null, array $filters = []): ReportRegistry
    {
        $registry = $this->ensureRegistry($reportKey);
        $format = strtolower($format);
        $generatedAt = now();

        ReportRegistry::withoutEvents(function () use ($registry, $actor, $generatedAt): void {
            $registry->forceFill([
                'last_generated_at' => $generatedAt,
                'last_exported_at' => $generatedAt,
                'generated_by' => $actor?->id,
                'last_exported_by' => $actor?->id,
            ])->saveQuietly();
        });

        $registry->refresh();
        $this->auditTrailService->record(
            'report.exported',
            'export',
            $actor?->id,
            'reports',
            $registry,
            null,
            [
                'report_key' => $registry->report_key,
                'report_name' => $registry->report_name,
                'format' => $format,
                'filters' => $this->cleanFilters($filters),
                'generated_at' => $generatedAt->toDateTimeString(),
            ],
            'Export '.$registry->report_name.' format '.strtoupper($format).' dicatat oleh Report Governance.'
        );

        return $registry;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, array $stockFilters = [], ?string $customerTypeId = null, ?User $actor = null): array
    {
        $this->markGenerated('reports.operational-summary', $actor);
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
        $nearExpiredDays = $this->nearExpiredDays();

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
            ->whereDate('medicine_stocks.expired_at', '<=', now()->addDays($nearExpiredDays)->toDateString())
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
            ->whereIn('status', PurchaseStatus::receivedValues())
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
            ->whereIn('purchase_orders.status', PurchaseStatus::receivedValues())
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

    private function nearExpiredDays(): int
    {
        $configured = (int) ($this->systemSettingService->values()['expired_warning_days'] ?? 90);

        return max(1, $configured);
    }

    private function ensureRegistry(string $reportKey): ReportRegistry
    {
        $definition = $this->reportDefinitions()[$reportKey] ?? $this->fallbackDefinition($reportKey);

        return ReportRegistry::withoutEvents(fn (): ReportRegistry => ReportRegistry::query()->updateOrCreate([
            'report_key' => $reportKey,
        ], [
            'report_name' => $definition['name'],
            'report_category' => $definition['category'],
            'source_module' => $definition['source_module'],
            'available_filters' => $definition['filters'],
            'export_formats' => $definition['export_formats'],
            'permission' => $definition['permission'],
        ]));
    }

    private function ensureRegistryDefaults(): void
    {
        if ($this->registryDefaultsEnsured) {
            return;
        }

        foreach (array_keys($this->reportDefinitions()) as $reportKey) {
            $this->ensureRegistry($reportKey);
        }

        $this->registryDefaultsEnsured = true;
    }

    /**
     * @return array<string, array{name: string, category: string, source_module: string, filters: array<int, string>, export_formats: array<int, string>, permission: string}>
     */
    private function reportDefinitions(): array
    {
        return [
            'reports.operational-summary' => $this->definition('Ringkasan Operasional', 'operational', 'reports', ['date_from', 'date_to', 'branch_id', 'customer_type_id', 'medicine_id', 'product_type', 'category_id', 'brand', 'manufacturer_id', 'unit_id', 'batch_number', 'expired_to'], [], 'reports.view'),
            'reports.sales' => $this->definition('Laporan Penjualan', 'sales', 'sales', ['date_from', 'date_to', 'branch_id', 'customer_type_id'], ['csv'], 'reports.view'),
            'reports.low-stocks' => $this->definition('Laporan Stok Rendah', 'inventory', 'stocks', ['branch_id', 'medicine_id', 'product_type', 'category_id', 'brand', 'manufacturer_id', 'unit_id', 'batch_number', 'expired_to'], [], 'reports.view'),
            'reports.near-expiry' => $this->definition('Laporan Dekat Expired', 'inventory', 'stocks', ['branch_id', 'medicine_id', 'product_type', 'category_id', 'brand', 'manufacturer_id', 'unit_id', 'batch_number', 'expired_to'], [], 'reports.view'),
            'expired-products.report' => $this->definition('Expired Product Report', 'inventory', 'expired-products', ['supplier_id', 'category_id', 'product_type', 'status_ed', 'branch_id', 'warehouse_id', 'expired_from', 'expired_to'], [], 'stocks.view'),
            'procurement.operational' => $this->definition('Operational Procurement Report', 'procurement', 'purchases', ['status', 'branch_id', 'supplier_id', 'order_method'], ['csv', 'excel', 'pdf'], 'purchases.view'),
            'goods-receiving.report' => $this->definition('Goods Receiving Report', 'procurement', 'goods-receipts', ['branch_id', 'supplier_id', 'receipt_date_from', 'receipt_date_to', 'supplier_invoice_number'], ['csv', 'excel', 'pdf'], 'purchases.view'),
            'supplier-returns.report' => $this->definition('Supplier Return Report', 'returns', 'returns', ['type', 'status', 'branch_id'], ['csv', 'excel', 'pdf'], 'returns.view'),
            'credit-notes.report' => $this->definition('Credit Note Report', 'finance', 'credit-notes', ['supplier_id', 'branch_id', 'status', 'expired'], ['csv', 'excel', 'pdf'], 'credit-notes.view'),
            'credit-notes.ledger' => $this->definition('Credit Note Ledger', 'finance', 'credit-notes', ['supplier_id', 'credit_note_id', 'entry_type', 'date_from', 'date_to'], [], 'credit-notes.view'),
            'supplier-debts.report' => $this->definition('Supplier Debt Report', 'finance', 'supplier-debts', ['supplier_id', 'branch_id', 'status', 'due_date'], ['csv', 'excel', 'pdf'], 'supplier-debts.view'),
            'supplier-account-statements.report' => $this->definition('Supplier Account Statement', 'finance', 'suppliers', ['supplier_id', 'date_from', 'date_to'], ['csv', 'excel', 'pdf'], 'reports.view'),
            'analytics.dashboard' => $this->definition('Operational Analytics Dashboard', 'dashboard', 'analytics', ['from', 'to', 'branch_id'], ['csv', 'excel', 'pdf'], 'analytics.view'),
            'dashboard.enterprise' => $this->definition('Enterprise Operational Dashboard', 'dashboard', 'dashboard', ['branch_id'], ['csv', 'excel', 'pdf'], 'dashboard.view'),
            'audit.viewer' => $this->definition('Audit Viewer', 'audit', 'audit-trails', ['event', 'module', 'user_id', 'from', 'to'], [], 'audit-trails.view'),
            'documents.registry' => $this->definition('Document Registry Dashboard', 'governance', 'documents', ['document_type', 'source_module', 'status', 'branch_id', 'from', 'to'], ['csv', 'excel', 'pdf'], 'documents.view'),
            'reports.registry' => $this->definition('Report Registry', 'governance', 'reports', ['report_category', 'source_module'], ['csv', 'excel', 'pdf'], 'reports.view'),
            'master-data.patients' => $this->definition('Export Master Pasien', 'master-data', 'patients', ['target', 'format'], ['csv', 'excel', 'pdf'], 'import-export.export'),
            'master-data.medicines' => $this->definition('Export Master Produk', 'master-data', 'medicines', ['target', 'format'], ['csv', 'excel', 'pdf'], 'import-export.export'),
            'master-data.suppliers' => $this->definition('Export Master Supplier', 'master-data', 'suppliers', ['target', 'format'], ['csv', 'excel', 'pdf'], 'import-export.export'),
        ];
    }

    /**
     * @return array{name: string, category: string, source_module: string, filters: array<int, string>, export_formats: array<int, string>, permission: string}
     */
    private function definition(string $name, string $category, string $sourceModule, array $filters, array $exportFormats, string $permission): array
    {
        return [
            'name' => $name,
            'category' => $category,
            'source_module' => $sourceModule,
            'filters' => array_values($filters),
            'export_formats' => array_values($exportFormats),
            'permission' => $permission,
        ];
    }

    /**
     * @return array{name: string, category: string, source_module: string, filters: array<int, string>, export_formats: array<int, string>, permission: string}
     */
    private function fallbackDefinition(string $reportKey): array
    {
        return $this->definition(
            str($reportKey)->replace(['.', '-'], ' ')->title()->toString(),
            'custom',
            str($reportKey)->before('.')->slug('-')->toString() ?: 'reports',
            [],
            [],
            'reports.view'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function cleanFilters(array $filters): array
    {
        return collect($filters)
            ->filter(fn (mixed $value): bool => $value !== null && $value !== '')
            ->map(fn (mixed $value): mixed => is_scalar($value) ? (string) $value : $value)
            ->all();
    }
}
