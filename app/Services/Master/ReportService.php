<?php

namespace App\Services\Master;

use App\Enums\FinancialRecordStatus;
use App\Enums\FinancialRecordType;
use App\Enums\MedicineStatus;
use App\Enums\PrescriptionStatus;
use App\Enums\ProductType;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Models\ApprovalRequest;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\MedicineStock;
use App\Models\Prescription;
use App\Models\ProductPriceHistory;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReportRegistry;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Foundation\InventoryEngine;
use App\Services\System\SystemSettingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ReportService
{
    private bool $registryDefaultsEnsured = false;

    public function __construct(
        private readonly SystemSettingService $systemSettingService,
        private readonly AuditTrailService $auditTrailService,
        private readonly InventoryEngine $inventoryEngine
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

    public function markGenerated(string $reportKey, ?User $actor = null, array $filters = []): ReportRegistry
    {
        $registry = $this->ensureRegistry($reportKey);
        $generatedAt = now();

        ReportRegistry::withoutEvents(function () use ($registry, $actor, $generatedAt): void {
            $registry->forceFill([
                'last_generated_at' => $generatedAt,
                'generated_by' => $actor?->id,
            ])->saveQuietly();
        });

        $registry->refresh();

        if ($actor !== null) {
            $this->auditTrailService->record(
                'report.generated',
                'generate',
                $actor->id,
                'reports',
                $registry,
                null,
                [
                    'report_key' => $registry->report_key,
                    'report_name' => $registry->report_name,
                    'filters' => $this->cleanFilters($filters),
                    'generated_at' => $generatedAt->toDateTimeString(),
                ],
                'Generate '.$registry->report_name.' dicatat oleh Report Governance.'
            );
        }

        return $registry;
    }

    public function recordPreview(string $reportKey, ?User $actor = null, array $filters = []): ReportRegistry
    {
        $registry = $this->markGenerated($reportKey, $actor, $filters);

        if ($actor !== null) {
            $this->auditTrailService->record(
                'report.previewed',
                'preview',
                $actor->id,
                'reports',
                $registry,
                null,
                [
                    'report_key' => $registry->report_key,
                    'report_name' => $registry->report_name,
                    'filters' => $this->cleanFilters($filters),
                ],
                'Preview '.$registry->report_name.' dicatat oleh Report Governance.'
            );
        }

        return $registry;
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
        $medicineId = (string) ($stockFilters['medicine_id'] ?? '');

        $sales = $this->salesQuery($dateFrom, $dateTo, $branchId, $customerTypeId, $medicineId);
        $purchases = $this->purchasesQuery($dateFrom, $dateTo, $branchId);
        $prescriptions = $this->prescriptionsQuery($dateFrom, $dateTo, $branchId);
        $salesTax = $this->salesTaxSummary($dateFrom, $dateTo, $branchId, $customerTypeId, $medicineId);
        $customerReturns = $this->customerReturnSummary($dateFrom, $dateTo, $branchId, $customerTypeId, $medicineId);
        $customerReturnManagerial = $this->customerReturnManagerialSummary([
            'date_from' => $dateFrom ?? '',
            'date_to' => $dateTo ?? '',
            'branch_id' => $branchId ?? '',
            'customer_type_id' => $customerTypeId ?? '',
            'medicine_id' => $medicineId,
        ]);
        $customerReturnTax = $this->customerReturnTaxSummary($dateFrom, $dateTo, $branchId, $customerTypeId, $medicineId);
        $purchaseTax = $this->purchaseTaxSummary($dateFrom, $dateTo, $branchId);
        $deliveryException = $this->deliveryExceptionSummary($dateFrom, $dateTo, $branchId);
        $salesTotal = round((float) (clone $sales)->sum('grand_total'), 2);
        $netSalesTotal = round($salesTotal - $customerReturns['return_total'], 2);
        $netSalesTaxTotal = round($salesTax['tax_total'] - $customerReturnTax['tax_total'], 2);

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'sales_count' => (clone $sales)->count(),
            'sales_total' => $salesTotal,
            'customer_return_count' => $customerReturns['count'],
            'customer_return_item_count' => $customerReturns['item_count'],
            'customer_return_total' => $customerReturns['return_total'],
            'customer_return_exchange_total' => $customerReturns['exchange_total'],
            'customer_return_paid_difference_total' => $customerReturns['paid_difference_total'],
            'customer_return_refund_difference_total' => $customerReturns['refund_difference_total'],
            'net_sales_total' => $netSalesTotal,
            'customer_return_percentage' => $salesTotal > 0 ? round(($customerReturns['return_total'] / $salesTotal) * 100, 2) : 0.0,
            'customer_return_completed_count' => $customerReturnManagerial['completed_return'],
            'customer_return_pending_count' => $customerReturnManagerial['pending_return'],
            'customer_return_net_sales_impact' => $customerReturnManagerial['net_sales_impact'],
            'purchase_count' => (clone $purchases)->count(),
            'purchase_total' => round((float) (clone $purchases)->sum('grand_total'), 2),
            'goods_receive_ordered_qty' => $deliveryException['qty_ordered'],
            'goods_receive_received_qty' => $deliveryException['qty_received'],
            'goods_receive_returned_qty' => $deliveryException['qty_returned'],
            'goods_receive_net_qty' => $deliveryException['qty_net_receive'],
            'goods_receive_outstanding_qty' => $deliveryException['qty_outstanding'],
            'goods_receive_over_delivery_count' => $deliveryException['over_delivery_count'],
            'goods_receive_partial_receive_count' => $deliveryException['partial_receive_count'],
            'sales_dpp_total' => $salesTax['tax_base_total'],
            'sales_tax_total' => $salesTax['tax_total'],
            'customer_return_dpp_total' => $customerReturnTax['tax_base_total'],
            'customer_return_tax_total' => $customerReturnTax['tax_total'],
            'net_sales_dpp_total' => round($salesTax['tax_base_total'] - $customerReturnTax['tax_base_total'], 2),
            'net_sales_tax_total' => $netSalesTaxTotal,
            'purchase_dpp_total' => $purchaseTax['tax_base_total'],
            'purchase_tax_total' => $purchaseTax['tax_total'],
            'tax_payable_total' => round($netSalesTaxTotal - $purchaseTax['tax_total'], 2),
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
                ->when($actor instanceof User, fn (Builder $query): Builder => $query->accessibleTo($actor))
                ->where('status', 'pending')
                ->count(),
            'price_change_count' => ProductPriceHistory::query()
                ->whereBetween('effective_date', [$from->toDateString(), $to->toDateString()])
                ->count(),
        ];
    }

    /**
     * @return array<string, float|int>
     */
    public function deliveryExceptionSummary(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, mixed $medicineId = null): array
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);
        $receipts = GoodsReceipt::query()
            ->with(['items.returnItems.returnOrder'])
            ->whereDate('receipt_date', '>=', $from->toDateString())
            ->whereDate('receipt_date', '<=', $to->toDateString())
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->whereHas('items', fn (Builder $items) => $items->where('medicine_id', $medicineId)))
            ->get();

        $totals = [
            'receipt_count' => $receipts->count(),
            'qty_ordered' => 0.0,
            'qty_received' => 0.0,
            'qty_returned' => 0.0,
            'qty_net_receive' => 0.0,
            'qty_outstanding' => 0.0,
            'qty_over_receive' => 0.0,
            'over_delivery_count' => 0,
            'partial_receive_count' => 0,
        ];

        $receiptGroups = $receipts->groupBy(fn (GoodsReceipt $receipt): string => $receipt->purchase_order_id
            ? 'purchase:'.$receipt->purchase_order_id
            : 'receipt:'.$receipt->id);

        foreach ($receiptGroups as $receiptGroup) {
            $snapshots = $receiptGroup->map(function (GoodsReceipt $receipt) use ($medicineId): array {
                $items = $medicineId !== null && $medicineId !== ''
                    ? $receipt->items->where('medicine_id', (int) $medicineId)
                    : $receipt->items;
                $useItemTotals = $medicineId !== null && $medicineId !== '';
                $ordered = round((float) ($useItemTotals ? $items->sum('ordered_quantity') : $receipt->total_ordered_qty), 2);
                $previous = round((float) ($useItemTotals ? $items->sum('previous_received_quantity') : $receipt->total_previous_received_qty), 2);
                $received = round((float) ($useItemTotals ? $items->sum('received_quantity') : $receipt->total_received_qty), 2);
                $returned = round($items->sum(fn (GoodsReceiptItem $item): float => $this->returnedQuantityForGoodsReceiptItem($item)), 2);

                return [
                    'ordered' => $ordered,
                    'received' => $received,
                    'returned' => $returned,
                    'gross_received' => round($previous + $received, 2),
                ];
            });

            foreach ($snapshots as $snapshot) {
                if ($snapshot['gross_received'] > $snapshot['ordered'] + 0.000001) {
                    $totals['over_delivery_count']++;
                } elseif ($snapshot['ordered'] - $snapshot['gross_received'] > 0.000001 && $snapshot['received'] > 0) {
                    $totals['partial_receive_count']++;
                }
            }

            $ordered = round((float) $snapshots->max('ordered'), 2);
            $received = round((float) $snapshots->max('gross_received'), 2);
            $returned = round((float) $snapshots->sum('returned'), 2);
            $netReceived = max(round($received - $returned, 2), 0);

            $totals['qty_ordered'] = round($totals['qty_ordered'] + $ordered, 2);
            $totals['qty_received'] = round($totals['qty_received'] + $received, 2);
            $totals['qty_returned'] = round($totals['qty_returned'] + $returned, 2);
            $totals['qty_net_receive'] = round($totals['qty_net_receive'] + $netReceived, 2);
            $totals['qty_outstanding'] = round($totals['qty_outstanding'] + max(round($ordered - $received, 2), 0), 2);
            $totals['qty_over_receive'] = round($totals['qty_over_receive'] + max(round($received - $ordered, 2), 0), 2);
        }

        return $totals;
    }

    private function returnedQuantityForGoodsReceiptItem(GoodsReceiptItem $item): float
    {
        return round($item->returnItems
            ->filter(fn (ReturnOrderItem $returnItem): bool => $returnItem->returnOrder?->status?->isOpenReturnable() === true || $returnItem->returnOrder?->status === ReturnOrderStatus::Completed)
            ->sum(fn (ReturnOrderItem $returnItem): float => (float) $returnItem->quantity), 2);
    }

    /**
     * @return Builder<Sale>
     */
    public function salesQuery(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, ?string $customerTypeId = null, ?string $medicineId = null): Builder
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);
        $impactStatuses = $this->customerReturnImpactStatusValues();

        return Sale::query()
            ->with(['branch:id,code,name', 'patient:id,patient_number,name', 'customerType:id,code,name', 'cashier:id,name,email'])
            ->withSum(['returnOrders as customer_return_total' => function (Builder $query) use ($from, $to, $impactStatuses): void {
                $query
                    ->where('type', ReturnOrderType::Sale->value)
                    ->whereIn('status', $impactStatuses)
                    ->whereDate('return_date', '>=', $from->toDateString())
                    ->whereDate('return_date', '<=', $to->toDateString());
            }], 'return_amount')
            ->where('status', SaleStatus::Paid)
            ->whereBetween('sale_date', [$from->startOfDay(), $to->endOfDay()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($customerTypeId !== null && $customerTypeId !== '', fn (Builder $query) => $query->where('customer_type_id', $customerTypeId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->whereHas('items', fn (Builder $items) => $items->where('medicine_id', $medicineId)))
            ->latest('sale_date')
            ->latest('id');
    }

    /**
     * @return Builder<ReturnOrderItem>
     */
    public function customerReturnItemsQuery(array $filters = []): Builder
    {
        [$from, $to] = $this->period($filters['date_from'] ?? null, $filters['date_to'] ?? null);
        $status = (string) ($filters['return_status'] ?? '');
        $reason = trim((string) ($filters['reason'] ?? ''));

        return ReturnOrderItem::query()
            ->select('return_order_items.*')
            ->with([
                'medicine:id,code,barcode,name,medicine_unit_id',
                'medicine.unit:id,name,symbol',
                'unit:id,name,symbol',
                'stock:id,batch_number,expired_at',
                'returnOrder:id,branch_id,sale_id,exchange_sale_id,patient_id,pharmacist_approved_by,return_number,return_date,return_amount,exchange_amount,difference_amount,difference_type,settlement_status,status,inspection_status,customer_return_note_number,exchange_settlement_note_number',
                'returnOrder.branch:id,code,name',
                'returnOrder.sale:id,sale_number,cashier_id,customer_type_id',
                'returnOrder.sale.cashier:id,name',
                'returnOrder.pharmacistApprover:id,name',
                'returnOrder.patient:id,patient_number,name',
                'returnOrder.exchangeSale:id,sale_number,grand_total',
            ])
            ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
            ->leftJoin('sales', 'sales.id', '=', 'return_orders.sale_id')
            ->where('return_orders.type', ReturnOrderType::Sale->value)
            ->whereDate('return_orders.return_date', '>=', $from->toDateString())
            ->whereDate('return_orders.return_date', '<=', $to->toDateString())
            ->when($status !== '', fn (Builder $query) => $query->where('return_orders.status', $status))
            ->when(($filters['branch_id'] ?? null) !== null && ($filters['branch_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.branch_id', $filters['branch_id']))
            ->when(($filters['customer_type_id'] ?? null) !== null && ($filters['customer_type_id'] ?? '') !== '', fn (Builder $query) => $query->where('sales.customer_type_id', $filters['customer_type_id']))
            ->when(($filters['patient_id'] ?? null) !== null && ($filters['patient_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.patient_id', $filters['patient_id']))
            ->when(($filters['cashier_id'] ?? null) !== null && ($filters['cashier_id'] ?? '') !== '', fn (Builder $query) => $query->where('sales.cashier_id', $filters['cashier_id']))
            ->when(($filters['pharmacist_id'] ?? null) !== null && ($filters['pharmacist_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.pharmacist_approved_by', $filters['pharmacist_id']))
            ->when(($filters['medicine_id'] ?? null) !== null && ($filters['medicine_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_order_items.medicine_id', $filters['medicine_id']))
            ->when($reason !== '', function (Builder $query) use ($reason): void {
                $query->where(function (Builder $nested) use ($reason): void {
                    $nested
                        ->where('return_order_items.reason_code', 'like', "%{$reason}%")
                        ->orWhere('return_order_items.reason', 'like', "%{$reason}%");
                });
            })
            ->orderByDesc('return_orders.return_date')
            ->orderByDesc('return_orders.id')
            ->orderBy('return_order_items.id');
    }

    /**
     * @return array<string, mixed>
     */
    public function customerReturnReport(array $filters = [], ?User $actor = null): array
    {
        foreach ([
            'reports.customer-returns',
            'reports.customer-returns.exchange',
            'reports.customer-returns.net-sales',
            'reports.customer-returns.cashier',
            'reports.customer-returns.product',
            'reports.customer-returns.reason',
            'reports.customer-returns.status',
            'reports.customer-returns.aging',
        ] as $reportKey) {
            $this->recordPreview($reportKey, $actor, $filters);
        }

        return [
            'summary' => $this->customerReturnManagerialSummary($filters),
            'net_sales' => $this->customerReturnNetSalesImpact($filters),
            'exchange' => $this->customerReturnExchangeRows($filters),
            'cashiers' => $this->customerReturnCashierRows($filters),
            'products' => $this->customerReturnProductRows($filters),
            'reasons' => $this->customerReturnReasonRows($filters),
            'statuses' => $this->customerReturnStatusRows($filters),
            'aging' => $this->customerReturnAgingReport($filters),
        ];
    }

    /**
     * @return array{headers: array<int, string>, rows: array<int, array<int, mixed>>, filename: string}
     */
    public function customerReturnExportRows(array $filters = []): array
    {
        $report = [
            'summary' => $this->customerReturnManagerialSummary($filters),
            'net_sales' => $this->customerReturnNetSalesImpact($filters),
            'exchange' => $this->customerReturnExchangeRows($filters),
            'cashiers' => $this->customerReturnCashierRows($filters),
            'products' => $this->customerReturnProductRows($filters),
            'reasons' => $this->customerReturnReasonRows($filters),
            'statuses' => $this->customerReturnStatusRows($filters),
            'aging' => $this->customerReturnAgingReport($filters),
        ];
        $rows = [
            ['Summary', 'Total Customer Return', $report['summary']['total_customer_return'], ''],
            ['Summary', 'Total Exchange', $report['summary']['total_exchange'], ''],
            ['Summary', 'Net Sales Impact', $report['summary']['net_sales_impact'], ''],
            ['Summary', 'Return Percentage', $report['summary']['return_percentage'], '%'],
            ['Ringkasan', 'Retur Selesai', $report['summary']['completed_return'], ''],
            ['Ringkasan', 'Retur Menunggu', $report['summary']['pending_return'], ''],
            ['Net Sales', 'Total Penjualan', $report['net_sales']['sales_total'], $report['net_sales']['source']],
            ['Net Sales', 'Total Return', $report['net_sales']['return_total'], $report['net_sales']['source']],
            ['Net Sales', 'Net Sales', $report['net_sales']['net_sales_total'], $report['net_sales']['source']],
            ['Net Sales', 'Return Percentage', $report['net_sales']['return_percentage'], '%'],
        ];

        foreach ($report['exchange'] as $row) {
            $rows[] = ['Exchange', $row['return_number'], $row['old_items'], $row['new_items'].' | Difference: '.$row['difference_amount']];
        }

        foreach ($report['cashiers'] as $row) {
            $rows[] = ['Kasir', $row['cashier_name'], $row['return_count'], 'Return: '.$row['return_value'].' | Exchange: '.$row['exchange_value'].' | Difference: '.$row['net_difference']];
        }

        foreach ($report['products'] as $row) {
            $rows[] = ['Produk', $row['product_name'], $row['quantity_returned'], 'Qty: '.$row['qty_return'].' | Value: '.$row['return_value']];
        }

        foreach ($report['reasons'] as $row) {
            $rows[] = ['Reason', $row['reason'], $row['count'], $row['percentage'].'%'];
        }

        foreach ($report['statuses'] as $row) {
            $rows[] = ['Status', $row['label'], $row['count'], 'Return: '.$row['return_value']];
        }

        foreach ($report['aging']['summary'] as $metric => $value) {
            $rows[] = ['Aging Summary', str($metric)->replace('_', ' ')->title()->toString(), is_scalar($value) ? $value : '', ''];
        }

        foreach ($report['aging']['kpi'] as $metric => $value) {
            if (! str_ends_with((string) $metric, '_label')) {
                continue;
            }

            $rows[] = ['Aging KPI', str((string) $metric)->replace(['average_', '_label'], ['', ''])->replace('_', ' ')->title()->toString(), $value, ''];
        }

        foreach ($report['aging']['sla'] as $row) {
            $rows[] = ['Aging SLA', $row['label'], $row['count'], 'Return: '.$row['return_value']];
        }

        foreach (['status', 'branch', 'cashier', 'pharmacist'] as $breakdown) {
            foreach ($report['aging']['breakdown'][$breakdown] as $row) {
                $rows[] = ['Aging '.str($breakdown)->title()->toString(), $row['label'], $row['count'], 'Open: '.$row['open_count'].' | Avg: '.$row['average_age_label']];
            }
        }

        return [
            'headers' => ['section', 'metric', 'value', 'notes'],
            'rows' => $rows,
            'filename' => 'customer-return-report',
        ];
    }

    /**
     * @return Builder<MedicineStock>
     */
    public function lowStocksQuery(?string $branchId = null, array $filters = []): Builder
    {
        $quarantineWarehouseIds = $this->inventoryEngine->quarantineWarehouseIds();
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
            ->where('medicines.status', MedicineStatus::Active->value)
            ->where(function (Builder $query): void {
                $query->where('medicines.uses_expiry', false)
                    ->orWhereDate('medicine_stocks.expired_at', '>=', now()->toDateString());
            })
            ->where('medicine_stocks.quantity', '>=', 0)
            ->whereColumn('medicine_stocks.quantity', '<=', 'medicines.minimum_stock')
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('medicine_stocks.branch_id', $branchId));

        if ($quarantineWarehouseIds !== []) {
            $query->where(function (Builder $query) use ($quarantineWarehouseIds): void {
                $query->whereNull('medicine_stocks.warehouse_id')
                    ->orWhereNotIn('medicine_stocks.warehouse_id', $quarantineWarehouseIds);
            });
        }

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
     * @return array<string, float|int>
     */
    private function customerReturnManagerialSummary(array $filters): array
    {
        $orders = $this->customerReturnReportOrdersQuery($filters);
        $salesTotal = $this->financialSalesTotal($filters);
        $returnTotal = round((float) (clone $orders)->sum('return_amount'), 2);
        $totalOrders = (clone $orders)->count();
        $completed = (clone $orders)->where('return_orders.status', ReturnOrderStatus::Completed->value)->count();
        $pending = (clone $orders)
            ->whereNotIn('return_orders.status', [
                ReturnOrderStatus::Completed->value,
                ReturnOrderStatus::Rejected->value,
                ReturnOrderStatus::Cancelled->value,
            ])
            ->count();

        return [
            'total_customer_return' => $totalOrders,
            'total_return_value' => $returnTotal,
            'total_exchange' => round((float) (clone $orders)->sum('exchange_amount'), 2),
            'net_sales_impact' => $returnTotal,
            'return_percentage' => $salesTotal > 0 ? round(($returnTotal / $salesTotal) * 100, 2) : 0.0,
            'completed_return' => $completed,
            'pending_return' => $pending,
        ];
    }

    /**
     * @return array{sales_total: float, return_total: float, net_sales_total: float, return_percentage: float, source: string}
     */
    private function customerReturnNetSalesImpact(array $filters): array
    {
        [$salesTotal, $returnTotal, $source] = $this->financialNetSalesValues($filters);

        return [
            'sales_total' => $salesTotal,
            'return_total' => $returnTotal,
            'net_sales_total' => round($salesTotal - $returnTotal, 2),
            'return_percentage' => $salesTotal > 0 ? round(($returnTotal / $salesTotal) * 100, 2) : 0.0,
            'source' => $source,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function customerReturnExchangeRows(array $filters): array
    {
        return $this->customerReturnReportOrdersQuery($filters)
            ->with([
                'items.medicine:id,name',
                'exchangeSale.items.medicine:id,name',
            ])
            ->latest('return_orders.return_date')
            ->limit(200)
            ->get()
            ->map(fn (ReturnOrder $returnOrder): array => [
                'return_number' => $returnOrder->return_number,
                'old_items' => $returnOrder->items
                    ->map(fn (ReturnOrderItem $item): string => ($item->medicine?->name ?? '-').' x '.number($item->quantity, 2))
                    ->implode(', ') ?: '-',
                'new_items' => $returnOrder->exchangeSale?->items
                    ->map(fn (SaleItem $item): string => ($item->medicine?->name ?? '-').' x '.number($item->quantity, 2))
                    ->implode(', ') ?: '-',
                'return_total' => round((float) $returnOrder->return_amount, 2),
                'exchange_total' => round((float) $returnOrder->exchange_amount, 2),
                'difference_amount' => round((float) $returnOrder->difference_amount, 2),
                'settlement_status' => $this->customerReturnSettlementStatusLabel($returnOrder->settlement_status),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function customerReturnCashierRows(array $filters): array
    {
        return $this->customerReturnReportOrdersQuery($filters, false)
            ->leftJoin('users as cashiers', 'cashiers.id', '=', 'sales.cashier_id')
            ->selectRaw('COALESCE(cashiers.name, ?) as cashier_name, COUNT(DISTINCT return_orders.id) as return_count, COALESCE(SUM(return_orders.return_amount), 0) as return_value, COALESCE(SUM(return_orders.exchange_amount), 0) as exchange_value, COALESCE(SUM(return_orders.difference_amount), 0) as net_difference', ['-'])
            ->groupBy('cashiers.id', 'cashiers.name')
            ->orderByDesc('return_value')
            ->get()
            ->map(fn (mixed $row): array => [
                'cashier_name' => (string) $row->cashier_name,
                'return_count' => (int) $row->return_count,
                'return_value' => round((float) $row->return_value, 2),
                'exchange_value' => round((float) $row->exchange_value, 2),
                'net_difference' => round((float) $row->net_difference, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function customerReturnProductRows(array $filters): array
    {
        return $this->customerReturnReportItemsBaseQuery($filters)
            ->leftJoin('medicines', 'medicines.id', '=', 'return_order_items.medicine_id')
            ->selectRaw('COALESCE(medicines.name, ?) as product_name, COUNT(return_order_items.id) as quantity_returned, COALESCE(SUM(return_order_items.line_total), 0) as return_value, COALESCE(SUM(return_order_items.quantity), 0) as qty_return', ['-'])
            ->groupBy('return_order_items.medicine_id', 'medicines.name')
            ->orderByDesc('return_value')
            ->get()
            ->map(fn (mixed $row): array => [
                'product_name' => (string) $row->product_name,
                'quantity_returned' => (int) $row->quantity_returned,
                'return_value' => round((float) $row->return_value, 2),
                'qty_return' => round((float) $row->qty_return, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function customerReturnReasonRows(array $filters): array
    {
        $total = max((clone $this->customerReturnReportItemsBaseQuery($filters))->count(), 1);

        return $this->customerReturnReportItemsBaseQuery($filters)
            ->selectRaw("COALESCE(NULLIF(return_order_items.reason, ''), NULLIF(return_order_items.reason_code, ''), '-') as reason, COUNT(return_order_items.id) as total")
            ->groupByRaw("COALESCE(NULLIF(return_order_items.reason, ''), NULLIF(return_order_items.reason_code, ''), '-')")
            ->orderByDesc('total')
            ->get()
            ->map(fn (mixed $row): array => [
                'reason' => (string) $row->reason,
                'count' => (int) $row->total,
                'percentage' => round(((int) $row->total / $total) * 100, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function customerReturnStatusRows(array $filters): array
    {
        $orders = $this->customerReturnReportOrdersQuery($filters);
        $buckets = [
            'draft' => ['label' => 'Draf', 'statuses' => [ReturnOrderStatus::Draft->value]],
            'submitted' => ['label' => 'Diajukan', 'statuses' => [ReturnOrderStatus::Submitted->value]],
            'waiting_approval' => ['label' => 'Menunggu Persetujuan', 'statuses' => [
                ReturnOrderStatus::WaitingApproval->value,
                ReturnOrderStatus::WaitingPharmacistApproval->value,
                ReturnOrderStatus::WaitingOwnerApproval->value,
                ReturnOrderStatus::Pending->value,
            ]],
            'inspection' => ['label' => 'Pemeriksaan', 'statuses' => [ReturnOrderStatus::Approved->value]],
            'completed' => ['label' => 'Selesai', 'statuses' => [ReturnOrderStatus::Completed->value]],
            'rejected' => ['label' => 'Ditolak', 'statuses' => [ReturnOrderStatus::Rejected->value]],
            'cancelled' => ['label' => 'Dibatalkan', 'statuses' => [ReturnOrderStatus::Cancelled->value]],
        ];

        return collect($buckets)
            ->map(function (array $bucket, string $code) use ($orders): array {
                $query = (clone $orders)->whereIn('return_orders.status', $bucket['statuses']);

                return [
                    'code' => $code,
                    'label' => $bucket['label'],
                    'count' => $query->count(),
                    'return_value' => round((float) (clone $query)->sum('return_amount'), 2),
                ];
            })
            ->values()
            ->all();
    }

    private function customerReturnSettlementStatusLabel(?string $status): string
    {
        return match ($status) {
            'pending' => 'Menunggu Perhitungan',
            'balanced' => 'Seimbang',
            'additional_payment_required' => 'Pembayaran Tambahan Tercatat',
            'refund_difference' => 'Selisih Refund Tercatat (Belum Dibayar)',
            'completed' => 'Selesai',
            'cancelled' => 'Dibatalkan',
            default => '-',
        };
    }

    /**
     * @return array{
     *     summary: array<string, int|string>,
     *     kpi: array<string, float|string>,
     *     sla: array<int, array<string, mixed>>,
     *     breakdown: array<string, array<int, array<string, mixed>>>
     * }
     */
    public function customerReturnAgingReport(array $filters): array
    {
        $orders = $this->customerReturnAgingOrders($filters);
        $averageApproval = $this->averageDurationMinutes($orders, 'submitted_at', 'approved_at');
        $averageInspection = $this->averageDurationMinutes($orders, 'inspection_started_at', 'inspection_completed_at');
        $averageInventoryPosting = $this->averageDurationMinutes($orders, 'inspection_completed_at', 'inventory_posted_at');
        $averageCompletion = $this->averageDurationMinutes($orders, 'created_at', 'completed_at');

        return [
            'summary' => [
                'waiting_approval' => $orders->filter(fn (ReturnOrder $order): bool => $this->isWaitingApproval($order))->count(),
                'waiting_inspection' => $orders->filter(fn (ReturnOrder $order): bool => $this->isWaitingInspection($order))->count(),
                'waiting_inventory_posting' => $orders->filter(fn (ReturnOrder $order): bool => $this->isWaitingInventoryPosting($order))->count(),
                'waiting_completion' => $orders->filter(fn (ReturnOrder $order): bool => $this->isWaitingCompletion($order))->count(),
                'completed_today' => $orders->filter(fn (ReturnOrder $order): bool => $this->completedWithin($order, now()->startOfDay(), now()->endOfDay()))->count(),
                'completed_this_week' => $orders->filter(fn (ReturnOrder $order): bool => $this->completedWithin($order, now()->startOfWeek(), now()->endOfWeek()))->count(),
                'average_resolution_time' => $this->minutesLabel($averageCompletion),
            ],
            'kpi' => [
                'average_approval_minutes' => $averageApproval,
                'average_approval_label' => $this->minutesLabel($averageApproval),
                'average_inspection_minutes' => $averageInspection,
                'average_inspection_label' => $this->minutesLabel($averageInspection),
                'average_inventory_posting_minutes' => $averageInventoryPosting,
                'average_inventory_posting_label' => $this->minutesLabel($averageInventoryPosting),
                'average_completion_minutes' => $averageCompletion,
                'average_completion_label' => $this->minutesLabel($averageCompletion),
            ],
            'sla' => $this->customerReturnAgingSlaRows($orders),
            'breakdown' => [
                'status' => $this->customerReturnAgingBreakdownRows($orders, fn (ReturnOrder $order): string => $order->status?->label() ?? '-'),
                'branch' => $this->customerReturnAgingBreakdownRows($orders, fn (ReturnOrder $order): string => $order->branch?->name ?? '-'),
                'cashier' => $this->customerReturnAgingBreakdownRows($orders, fn (ReturnOrder $order): string => $order->sale?->cashier?->name ?? '-'),
                'pharmacist' => $this->customerReturnAgingBreakdownRows($orders, fn (ReturnOrder $order): string => $order->pharmacistApprover?->name ?? 'Belum Ada Apoteker'),
            ],
        ];
    }

    /**
     * @return Collection<int, ReturnOrder>
     */
    private function customerReturnAgingOrders(array $filters): Collection
    {
        return $this->customerReturnReportOrdersQuery($filters)
            ->with([
                'branch:id,code,name',
                'sale:id,cashier_id,sale_number',
                'sale.cashier:id,name',
                'pharmacistApprover:id,name',
            ])
            ->latest('return_orders.return_date')
            ->get();
    }

    private function isWaitingApproval(ReturnOrder $order): bool
    {
        return in_array($this->statusValue($order), [
            ReturnOrderStatus::Submitted->value,
            ReturnOrderStatus::WaitingApproval->value,
            ReturnOrderStatus::WaitingPharmacistApproval->value,
            ReturnOrderStatus::WaitingOwnerApproval->value,
            ReturnOrderStatus::Pending->value,
        ], true);
    }

    private function isWaitingInspection(ReturnOrder $order): bool
    {
        return $this->statusValue($order) === ReturnOrderStatus::Approved->value
            && $order->inspection_completed_at === null;
    }

    private function isWaitingInventoryPosting(ReturnOrder $order): bool
    {
        return $this->statusValue($order) === ReturnOrderStatus::Approved->value
            && $order->inspection_completed_at !== null
            && $order->inventory_posted_at === null;
    }

    private function isWaitingCompletion(ReturnOrder $order): bool
    {
        return $this->statusValue($order) !== ReturnOrderStatus::Completed->value
            && $order->inventory_posted_at !== null
            && $order->completed_at === null;
    }

    private function completedWithin(ReturnOrder $order, mixed $from, mixed $to): bool
    {
        if ($this->statusValue($order) !== ReturnOrderStatus::Completed->value || $order->completed_at === null) {
            return false;
        }

        $completedAt = CarbonImmutable::parse($order->completed_at);
        $fromAt = CarbonImmutable::parse($from);
        $toAt = CarbonImmutable::parse($to);

        return $completedAt->greaterThanOrEqualTo($fromAt) && $completedAt->lessThanOrEqualTo($toAt);
    }

    /**
     * @param  Collection<int, ReturnOrder>  $orders
     */
    private function averageDurationMinutes(Collection $orders, string $startField, string $endField): float
    {
        $durations = $orders
            ->map(fn (ReturnOrder $order): ?float => $this->durationMinutes($order->{$startField}, $order->{$endField}))
            ->filter(fn (?float $minutes): bool => $minutes !== null);

        if ($durations->isEmpty()) {
            return 0.0;
        }

        return round((float) $durations->avg(), 2);
    }

    private function durationMinutes(mixed $start, mixed $end): ?float
    {
        if ($start === null || $end === null) {
            return null;
        }

        return max(0, (float) CarbonImmutable::parse($start)->diffInMinutes(CarbonImmutable::parse($end)));
    }

    private function minutesLabel(float $minutes): string
    {
        if ($minutes <= 0) {
            return '0 menit';
        }

        if ($minutes < 60) {
            return number_format($minutes, 0, ',', '.').' menit';
        }

        if ($minutes < 1440) {
            return number_format($minutes / 60, 1, ',', '.').' jam';
        }

        return number_format($minutes / 1440, 1, ',', '.').' hari';
    }

    /**
     * @param  Collection<int, ReturnOrder>  $orders
     * @return array<int, array<string, mixed>>
     */
    private function customerReturnAgingSlaRows(Collection $orders): array
    {
        $buckets = [
            'under_1_day' => ['label' => '< 1 Hari', 'min' => 0, 'max' => 1440],
            'one_to_three_days' => ['label' => '1-3 Hari', 'min' => 1440, 'max' => 4320],
            'over_three_days' => ['label' => '> 3 Hari', 'min' => 4320, 'max' => null],
        ];

        return collect($buckets)
            ->map(function (array $bucket, string $code) use ($orders): array {
                $bucketOrders = $orders->filter(function (ReturnOrder $order) use ($bucket): bool {
                    $minutes = $this->resolutionClockMinutes($order);

                    return $minutes >= $bucket['min']
                        && ($bucket['max'] === null || $minutes < $bucket['max']);
                });

                return [
                    'code' => $code,
                    'label' => $bucket['label'],
                    'count' => $bucketOrders->count(),
                    'return_value' => round((float) $bucketOrders->sum('return_amount'), 2),
                ];
            })
            ->values()
            ->all();
    }

    private function resolutionClockMinutes(ReturnOrder $order): float
    {
        $start = $order->created_at ?? $order->submitted_at ?? $order->return_date ?? now();
        $end = $order->completed_at ?? now();

        return max(0, (float) CarbonImmutable::parse($start)->diffInMinutes(CarbonImmutable::parse($end)));
    }

    /**
     * @param  Collection<int, ReturnOrder>  $orders
     * @return array<int, array<string, mixed>>
     */
    private function customerReturnAgingBreakdownRows(Collection $orders, callable $labelResolver): array
    {
        return $orders
            ->groupBy(fn (ReturnOrder $order): string => (string) ($labelResolver($order) ?: '-'))
            ->map(function (Collection $group, string $label): array {
                $averageAge = round((float) $group->map(fn (ReturnOrder $order): float => $this->resolutionClockMinutes($order))->avg(), 2);

                return [
                    'label' => $label,
                    'count' => $group->count(),
                    'open_count' => $group->filter(fn (ReturnOrder $order): bool => ! in_array($this->statusValue($order), [
                        ReturnOrderStatus::Completed->value,
                        ReturnOrderStatus::Rejected->value,
                        ReturnOrderStatus::Cancelled->value,
                    ], true))->count(),
                    'average_age_minutes' => $averageAge,
                    'average_age_label' => $this->minutesLabel($averageAge),
                    'return_value' => round((float) $group->sum('return_amount'), 2),
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    private function statusValue(ReturnOrder $order): string
    {
        return $order->status instanceof ReturnOrderStatus
            ? $order->status->value
            : (string) $order->status;
    }

    /**
     * @return Builder<ReturnOrder>
     */
    private function customerReturnReportOrdersQuery(array $filters, bool $selectReturnOrders = true): Builder
    {
        [$from, $to] = $this->period($filters['date_from'] ?? null, $filters['date_to'] ?? null);
        $reason = trim((string) ($filters['reason'] ?? ''));

        $query = ReturnOrder::query()
            ->leftJoin('sales', 'sales.id', '=', 'return_orders.sale_id')
            ->where('return_orders.type', ReturnOrderType::Sale->value)
            ->whereDate('return_orders.return_date', '>=', $from->toDateString())
            ->whereDate('return_orders.return_date', '<=', $to->toDateString())
            ->when(($filters['branch_id'] ?? null) !== null && ($filters['branch_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.branch_id', $filters['branch_id']))
            ->when(($filters['customer_type_id'] ?? null) !== null && ($filters['customer_type_id'] ?? '') !== '', fn (Builder $query) => $query->where('sales.customer_type_id', $filters['customer_type_id']))
            ->when(($filters['patient_id'] ?? null) !== null && ($filters['patient_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.patient_id', $filters['patient_id']))
            ->when(($filters['cashier_id'] ?? null) !== null && ($filters['cashier_id'] ?? '') !== '', fn (Builder $query) => $query->where('sales.cashier_id', $filters['cashier_id']))
            ->when(($filters['pharmacist_id'] ?? null) !== null && ($filters['pharmacist_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.pharmacist_approved_by', $filters['pharmacist_id']))
            ->when(($filters['return_status'] ?? null) !== null && ($filters['return_status'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.status', $filters['return_status']))
            ->when(($filters['medicine_id'] ?? null) !== null && ($filters['medicine_id'] ?? '') !== '', function (Builder $query) use ($filters): void {
                $query->whereHas('items', fn (Builder $itemQuery) => $itemQuery->where('medicine_id', $filters['medicine_id']));
            })
            ->when($reason !== '', function (Builder $query) use ($reason): void {
                $query->whereHas('items', function (Builder $itemQuery) use ($reason): void {
                    $itemQuery->where(function (Builder $nested) use ($reason): void {
                        $nested
                            ->where('reason_code', 'like', "%{$reason}%")
                            ->orWhere('reason', 'like', "%{$reason}%");
                    });
                });
            });

        return $selectReturnOrders ? $query->select('return_orders.*') : $query;
    }

    /**
     * @return Builder<ReturnOrderItem>
     */
    private function customerReturnReportItemsBaseQuery(array $filters): Builder
    {
        [$from, $to] = $this->period($filters['date_from'] ?? null, $filters['date_to'] ?? null);
        $reason = trim((string) ($filters['reason'] ?? ''));

        return ReturnOrderItem::query()
            ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
            ->leftJoin('sales', 'sales.id', '=', 'return_orders.sale_id')
            ->where('return_orders.type', ReturnOrderType::Sale->value)
            ->whereDate('return_orders.return_date', '>=', $from->toDateString())
            ->whereDate('return_orders.return_date', '<=', $to->toDateString())
            ->when(($filters['branch_id'] ?? null) !== null && ($filters['branch_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.branch_id', $filters['branch_id']))
            ->when(($filters['customer_type_id'] ?? null) !== null && ($filters['customer_type_id'] ?? '') !== '', fn (Builder $query) => $query->where('sales.customer_type_id', $filters['customer_type_id']))
            ->when(($filters['patient_id'] ?? null) !== null && ($filters['patient_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.patient_id', $filters['patient_id']))
            ->when(($filters['cashier_id'] ?? null) !== null && ($filters['cashier_id'] ?? '') !== '', fn (Builder $query) => $query->where('sales.cashier_id', $filters['cashier_id']))
            ->when(($filters['pharmacist_id'] ?? null) !== null && ($filters['pharmacist_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.pharmacist_approved_by', $filters['pharmacist_id']))
            ->when(($filters['return_status'] ?? null) !== null && ($filters['return_status'] ?? '') !== '', fn (Builder $query) => $query->where('return_orders.status', $filters['return_status']))
            ->when(($filters['medicine_id'] ?? null) !== null && ($filters['medicine_id'] ?? '') !== '', fn (Builder $query) => $query->where('return_order_items.medicine_id', $filters['medicine_id']))
            ->when($reason !== '', function (Builder $query) use ($reason): void {
                $query->where(function (Builder $nested) use ($reason): void {
                    $nested
                        ->where('return_order_items.reason_code', 'like', "%{$reason}%")
                        ->orWhere('return_order_items.reason', 'like', "%{$reason}%");
                });
            });
    }

    /**
     * @return array{0: float, 1: float, 2: string}
     */
    private function financialNetSalesValues(array $filters): array
    {
        $salesTotal = $this->financialTotal(FinancialRecordType::SalePaid, $filters);
        $returnTotal = $this->financialTotal(FinancialRecordType::SaleReturn, $filters);

        if ($salesTotal > 0 || $returnTotal > 0) {
            return [$salesTotal, $returnTotal, 'financial_records'];
        }

        $salesTotal = round((float) $this->salesQuery($filters['date_from'] ?? null, $filters['date_to'] ?? null, $filters['branch_id'] ?? null, $filters['customer_type_id'] ?? null, $filters['medicine_id'] ?? null)->sum('grand_total'), 2);
        $returnTotal = round((float) $this->customerReturnReportOrdersQuery($filters)
            ->whereIn('return_orders.status', $this->customerReturnImpactStatusValues())
            ->sum('return_amount'), 2);

        return [$salesTotal, $returnTotal, 'transaction_snapshot'];
    }

    private function financialSalesTotal(array $filters): float
    {
        $salesTotal = $this->financialTotal(FinancialRecordType::SalePaid, $filters);

        if ($salesTotal > 0) {
            return $salesTotal;
        }

        return round((float) $this->salesQuery($filters['date_from'] ?? null, $filters['date_to'] ?? null, $filters['branch_id'] ?? null, $filters['customer_type_id'] ?? null, $filters['medicine_id'] ?? null)->sum('grand_total'), 2);
    }

    private function financialTotal(FinancialRecordType $type, array $filters): float
    {
        [$from, $to] = $this->period($filters['date_from'] ?? null, $filters['date_to'] ?? null);
        $customerTypeId = $filters['customer_type_id'] ?? null;
        $medicineId = $filters['medicine_id'] ?? null;
        $patientId = $filters['patient_id'] ?? null;
        $cashierId = $filters['cashier_id'] ?? null;
        $pharmacistId = $filters['pharmacist_id'] ?? null;

        $query = FinancialRecord::query()
            ->where('transaction_type', $type->value)
            ->where('status', FinancialRecordStatus::Posted->value)
            ->whereBetween('transaction_date', [$from->startOfDay(), $to->endOfDay()])
            ->when(($filters['branch_id'] ?? null) !== null && ($filters['branch_id'] ?? '') !== '', fn (Builder $query) => $query->where('branch_id', $filters['branch_id']));

        if ($type === FinancialRecordType::SalePaid && collect([$customerTypeId, $medicineId, $patientId, $cashierId])->contains(fn (mixed $value): bool => $value !== null && $value !== '')) {
            $sales = Sale::query()
                ->select('id')
                ->when($customerTypeId !== null && $customerTypeId !== '', fn (Builder $sales) => $sales->where('customer_type_id', $customerTypeId))
                ->when($patientId !== null && $patientId !== '', fn (Builder $sales) => $sales->where('patient_id', $patientId))
                ->when($cashierId !== null && $cashierId !== '', fn (Builder $sales) => $sales->where('cashier_id', $cashierId))
                ->when($medicineId !== null && $medicineId !== '', fn (Builder $sales) => $sales->whereHas('items', fn (Builder $items) => $items->where('medicine_id', $medicineId)));

            $query
                ->where('reference_type', (new Sale)->getMorphClass())
                ->whereIn('reference_id', $sales);
        } elseif ($type === FinancialRecordType::SaleReturn && collect([$customerTypeId, $medicineId, $patientId, $cashierId, $pharmacistId])->contains(fn (mixed $value): bool => $value !== null && $value !== '')) {
            $returns = ReturnOrder::query()
                ->select('id')
                ->when($customerTypeId !== null && $customerTypeId !== '', fn (Builder $returns) => $returns->whereHas('sale', fn (Builder $sales) => $sales->where('customer_type_id', $customerTypeId)))
                ->when($patientId !== null && $patientId !== '', fn (Builder $returns) => $returns->where('patient_id', $patientId))
                ->when($cashierId !== null && $cashierId !== '', fn (Builder $returns) => $returns->whereHas('sale', fn (Builder $sales) => $sales->where('cashier_id', $cashierId)))
                ->when($pharmacistId !== null && $pharmacistId !== '', fn (Builder $returns) => $returns->where('pharmacist_approved_by', $pharmacistId))
                ->when($medicineId !== null && $medicineId !== '', fn (Builder $returns) => $returns->whereHas('items', fn (Builder $items) => $items->where('medicine_id', $medicineId)));

            $query
                ->where('reference_type', (new ReturnOrder)->getMorphClass())
                ->whereIn('reference_id', $returns);
        }

        return round((float) $query->sum('grand_total'), 2);
    }

    /**
     * @return Builder<PurchaseOrder>
     */
    private function purchasesQuery(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null): Builder
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        return PurchaseOrder::query()
            ->whereIn('status', PurchaseStatus::receivedValues())
            ->whereDate('purchase_date', '>=', $from->toDateString())
            ->whereDate('purchase_date', '<=', $to->toDateString())
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId));
    }

    /**
     * @return array{tax_base_total: float, tax_total: float}
     */
    private function salesTaxSummary(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, ?string $customerTypeId = null, ?string $medicineId = null): array
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        $row = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', SaleStatus::Paid)
            ->whereBetween('sales.sale_date', [$from->startOfDay(), $to->endOfDay()])
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('sales.branch_id', $branchId))
            ->when($customerTypeId !== null && $customerTypeId !== '', fn (Builder $query) => $query->where('sales.customer_type_id', $customerTypeId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('sale_items.medicine_id', $medicineId))
            ->selectRaw('COALESCE(SUM(sale_items.tax_base), 0) as tax_base_total, COALESCE(SUM(sale_items.tax_amount), 0) as tax_total')
            ->first();

        return [
            'tax_base_total' => round((float) ($row?->tax_base_total ?? 0), 2),
            'tax_total' => round((float) ($row?->tax_total ?? 0), 2),
        ];
    }

    /**
     * @return array{count: int, item_count: int, return_total: float, exchange_total: float, paid_difference_total: float, refund_difference_total: float}
     */
    private function customerReturnSummary(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, ?string $customerTypeId = null, ?string $medicineId = null): array
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);
        $orders = $this->customerReturnOrdersQuery($dateFrom, $dateTo, $branchId, $customerTypeId, $medicineId);
        $items = ReturnOrderItem::query()
            ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
            ->leftJoin('sales', 'sales.id', '=', 'return_orders.sale_id')
            ->where('return_orders.type', ReturnOrderType::Sale->value)
            ->whereIn('return_orders.status', $this->customerReturnImpactStatusValues())
            ->whereDate('return_orders.return_date', '>=', $from->toDateString())
            ->whereDate('return_orders.return_date', '<=', $to->toDateString())
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('return_orders.branch_id', $branchId))
            ->when($customerTypeId !== null && $customerTypeId !== '', fn (Builder $query) => $query->where('sales.customer_type_id', $customerTypeId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('return_order_items.medicine_id', $medicineId));

        return [
            'count' => (clone $orders)->count(),
            'item_count' => (clone $items)->count(),
            'return_total' => round((float) (clone $orders)->sum('return_amount'), 2),
            'exchange_total' => round((float) (clone $orders)->sum('exchange_amount'), 2),
            'paid_difference_total' => round((float) (clone $orders)->where('difference_amount', '>', 0)->sum('difference_amount'), 2),
            'refund_difference_total' => round(abs((float) (clone $orders)->where('difference_amount', '<', 0)->sum('difference_amount')), 2),
        ];
    }

    /**
     * @return array{tax_base_total: float, tax_total: float}
     */
    private function customerReturnTaxSummary(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, ?string $customerTypeId = null, ?string $medicineId = null): array
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        $row = ReturnOrderItem::query()
            ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
            ->leftJoin('sales', 'sales.id', '=', 'return_orders.sale_id')
            ->where('return_orders.type', ReturnOrderType::Sale->value)
            ->whereIn('return_orders.status', $this->customerReturnImpactStatusValues())
            ->whereDate('return_orders.return_date', '>=', $from->toDateString())
            ->whereDate('return_orders.return_date', '<=', $to->toDateString())
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('return_orders.branch_id', $branchId))
            ->when($customerTypeId !== null && $customerTypeId !== '', fn (Builder $query) => $query->where('sales.customer_type_id', $customerTypeId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('return_order_items.medicine_id', $medicineId))
            ->selectRaw('COALESCE(SUM(return_order_items.tax_base), 0) as tax_base_total, COALESCE(SUM(return_order_items.tax_amount), 0) as tax_total')
            ->first();

        return [
            'tax_base_total' => round((float) ($row?->tax_base_total ?? 0), 2),
            'tax_total' => round((float) ($row?->tax_total ?? 0), 2),
        ];
    }

    /**
     * @return Builder<ReturnOrder>
     */
    private function customerReturnOrdersQuery(?string $dateFrom = null, ?string $dateTo = null, ?string $branchId = null, ?string $customerTypeId = null, ?string $medicineId = null): Builder
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        return ReturnOrder::query()
            ->leftJoin('sales', 'sales.id', '=', 'return_orders.sale_id')
            ->where('return_orders.type', ReturnOrderType::Sale->value)
            ->whereIn('return_orders.status', $this->customerReturnImpactStatusValues())
            ->whereDate('return_orders.return_date', '>=', $from->toDateString())
            ->whereDate('return_orders.return_date', '<=', $to->toDateString())
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('return_orders.branch_id', $branchId))
            ->when($customerTypeId !== null && $customerTypeId !== '', fn (Builder $query) => $query->where('sales.customer_type_id', $customerTypeId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->whereHas('items', fn (Builder $items) => $items->where('medicine_id', $medicineId)))
            ->select('return_orders.*');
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
            ->whereDate('purchase_orders.purchase_date', '>=', $from->toDateString())
            ->whereDate('purchase_orders.purchase_date', '<=', $to->toDateString())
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
     * @return array{0: string, 1: string}
     */
    private function periodBounds(?string $dateFrom, ?string $dateTo): array
    {
        [$from, $to] = $this->period($dateFrom, $dateTo);

        return [$from->toDateString(), $to->toDateString()];
    }

    /**
     * @return array<int, string>
     */
    private function customerReturnImpactStatusValues(): array
    {
        return [
            ReturnOrderStatus::Approved->value,
            ReturnOrderStatus::Completed->value,
        ];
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
            'reports.customer-returns' => $this->definition('Laporan Retur Pelanggan', 'returns', 'returns', ['date_from', 'date_to', 'branch_id', 'customer_type_id', 'patient_id', 'cashier_id', 'pharmacist_id', 'medicine_id', 'return_status', 'reason'], ['csv', 'excel', 'pdf'], 'reports.view'),
            'reports.customer-returns.exchange' => $this->definition('Customer Return Exchange Report', 'returns', 'returns', ['date_from', 'date_to', 'branch_id', 'customer_type_id', 'patient_id', 'cashier_id', 'pharmacist_id', 'medicine_id', 'return_status', 'reason'], ['excel', 'pdf'], 'reports.view'),
            'reports.customer-returns.net-sales' => $this->definition('Customer Return Net Sales Impact', 'sales', 'reports', ['date_from', 'date_to', 'branch_id', 'customer_type_id'], ['excel', 'pdf'], 'reports.view'),
            'reports.customer-returns.cashier' => $this->definition('Customer Return per Kasir', 'returns', 'returns', ['date_from', 'date_to', 'branch_id', 'customer_type_id', 'patient_id', 'cashier_id', 'pharmacist_id', 'return_status', 'reason'], ['excel', 'pdf'], 'reports.view'),
            'reports.customer-returns.product' => $this->definition('Customer Return per Produk', 'returns', 'returns', ['date_from', 'date_to', 'branch_id', 'customer_type_id', 'patient_id', 'cashier_id', 'pharmacist_id', 'medicine_id', 'return_status', 'reason'], ['excel', 'pdf'], 'reports.view'),
            'reports.customer-returns.reason' => $this->definition('Customer Return per Alasan', 'returns', 'returns', ['date_from', 'date_to', 'branch_id', 'customer_type_id', 'patient_id', 'cashier_id', 'pharmacist_id', 'medicine_id', 'return_status', 'reason'], ['excel', 'pdf'], 'reports.view'),
            'reports.customer-returns.status' => $this->definition('Customer Return Status', 'returns', 'returns', ['date_from', 'date_to', 'branch_id', 'customer_type_id', 'patient_id', 'cashier_id', 'pharmacist_id', 'medicine_id', 'return_status', 'reason'], ['excel', 'pdf'], 'reports.view'),
            'reports.customer-returns.aging' => $this->definition('Customer Return Operational KPI Aging', 'returns', 'returns', ['date_from', 'date_to', 'branch_id', 'cashier_id', 'pharmacist_id', 'return_status'], ['excel', 'pdf'], 'reports.view'),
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
            'analytics.customer-returns.dashboard' => $this->definition('Dashboard Eksekutif Retur Pelanggan', 'dashboard', 'analytics', ['from', 'to', 'branch_id', 'cashier_id', 'pharmacist_id', 'medicine_id', 'reason', 'return_status'], ['excel', 'pdf'], 'analytics.view'),
            'analytics.customer-returns.insights' => $this->definition('Customer Return Business Insight', 'business-intelligence', 'analytics', ['from', 'to', 'branch_id', 'cashier_id', 'pharmacist_id', 'medicine_id', 'reason', 'return_status'], ['excel', 'pdf'], 'analytics.view'),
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
