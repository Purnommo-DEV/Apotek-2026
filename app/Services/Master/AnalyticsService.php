<?php

namespace App\Services\Master;

use App\Enums\MedicineStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Models\MedicalExamination;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Foundation\InventoryEngine;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AnalyticsService
{
    public function __construct(
        private readonly ReportService $reportService,
        private readonly InventoryEngine $inventoryEngine
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(?string $from = null, ?string $to = null, ?string $branchId = null, array $filters = []): array
    {
        $fromDate = $from ?: now()->subDays(6)->toDateString();
        $toDate = $to ?: now()->toDateString();

        $salesByDate = $this->salesByDate($fromDate, $toDate, $branchId, $filters);
        $examinationsByDate = $this->examinationsByDate($fromDate, $toDate, $branchId);
        $patientsByDate = $this->patientsByDate($fromDate, $toDate);
        $topMedicines = $this->topMedicines($fromDate, $toDate, $branchId, $filters);
        $topDoctors = $this->topDoctors($fromDate, $toDate, $branchId);
        $lowStocks = $this->lowStocks($branchId, $filters['medicine_id'] ?? null);
        $expiredStocks = $this->expiredStocks($branchId, $filters['medicine_id'] ?? null);
        $customerReturns = $this->customerReturnDashboard($fromDate, $toDate, $branchId, $filters);
        $deliveryException = $this->reportService->deliveryExceptionSummary($fromDate, $toDate, $branchId, $filters['medicine_id'] ?? null);
        $cards = [
            'sales_count' => (int) $salesByDate->sum('count'),
            'revenue_total' => round((float) $salesByDate->sum('revenue'), 2),
            'examinations_count' => (int) $examinationsByDate->sum('count'),
            'patients_count' => (int) $patientsByDate->sum('count'),
            'low_stock_count' => $lowStocks->count(),
            'expired_stock_count' => $expiredStocks->count(),
            'over_delivery_count' => $deliveryException['over_delivery_count'],
            'partial_receive_count' => $deliveryException['partial_receive_count'],
            'outstanding_receive_qty' => $deliveryException['qty_outstanding'],
        ];

        return [
            'cards' => $cards,
            'charts' => [
                'sales' => $this->chartRows($salesByDate, 'count'),
                'revenue' => $this->chartRows($salesByDate, 'revenue'),
                'examinations' => $this->chartRows($examinationsByDate, 'count'),
                'patients' => $this->chartRows($patientsByDate, 'count'),
            ],
            'tables' => [
                'top_medicines' => $topMedicines,
                'top_doctors' => $topDoctors,
                'low_stocks' => $lowStocks->take(10)->values(),
                'expired_stocks' => $expiredStocks->take(10)->values(),
            ],
            'recommendations' => $this->recommendations($cards, $topMedicines, $lowStocks, $expiredStocks),
            'customer_returns' => $customerReturns,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function customerReturnDashboard(string $from, string $to, ?string $branchId = null, array $filters = []): array
    {
        $reportFilters = $this->customerReturnReportFilters($from, $to, $branchId, $filters);
        $orders = $this->customerReturnOrders($reportFilters);
        $salesTotal = $this->salesTotal($from, $to, $branchId, $filters);
        $returnValue = round((float) $orders->sum('return_amount'), 2);
        $completed = $orders->where('status', ReturnOrderStatus::Completed)->count();
        $rejected = $orders->where('status', ReturnOrderStatus::Rejected)->count();
        $pending = $orders
            ->reject(fn (ReturnOrder $order): bool => in_array($order->status, [
                ReturnOrderStatus::Completed,
                ReturnOrderStatus::Rejected,
                ReturnOrderStatus::Cancelled,
            ], true))
            ->count();
        $trend = [
            'daily' => $this->customerReturnTrend($orders, 'daily'),
            'weekly' => $this->customerReturnTrend($orders, 'weekly'),
            'monthly' => $this->customerReturnTrend($orders, 'monthly'),
            'yearly' => $this->customerReturnTrend($orders, 'yearly'),
        ];
        $topProducts = $this->topCustomerReturnProducts($reportFilters);
        $topReasons = $this->topCustomerReturnReasons($reportFilters);
        $topCashiers = $this->topCustomerReturnCashiers($orders);
        $topBranches = $this->topCustomerReturnBranches($orders);
        $operationalKpi = $this->reportService->customerReturnAgingReport($reportFilters);
        $comparison = $this->customerReturnComparison($filters);
        $insights = $this->customerReturnInsights($orders, $topProducts, $topReasons, $topCashiers, $topBranches, $operationalKpi, $comparison);
        $recommendations = $this->customerReturnRecommendations($orders, $topProducts, $topReasons, $topCashiers, $topBranches, $operationalKpi, $comparison);

        return [
            'summary' => [
                'total_customer_return' => $orders->count(),
                'total_exchange' => $orders->filter(fn (ReturnOrder $order): bool => filled($order->exchange_sale_id))->count(),
                'total_return_value' => $returnValue,
                'total_exchange_value' => round((float) $orders->sum('exchange_amount'), 2),
                'net_sales_impact' => $returnValue,
                'return_rate' => $salesTotal > 0 ? round(($returnValue / $salesTotal) * 100, 2) : 0.0,
                'completed_return' => $completed,
                'pending_return' => $pending,
                'rejected_return' => $rejected,
            ],
            'trend' => $trend,
            'top_products' => $topProducts,
            'top_reasons' => $topReasons,
            'top_cashiers' => $topCashiers,
            'top_branches' => $topBranches,
            'operational_kpi' => $operationalKpi,
            'insights' => $insights,
            'recommendations' => $recommendations,
            'heatmap' => $this->customerReturnHeatmap($orders),
            'comparison' => $comparison,
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function salesByDate(string $from, string $to, ?string $branchId, array $filters = []): Collection
    {
        return Sale::query()
            ->selectRaw('DATE(sale_date) as label, COUNT(*) as count, COALESCE(SUM(grand_total), 0) as revenue')
            ->where('status', SaleStatus::Paid)
            ->whereDate('sale_date', '>=', $from)
            ->whereDate('sale_date', '<=', $to)
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($filters['cashier_id'] ?? null, fn (Builder $query, string $value) => $query->where('cashier_id', $value))
            ->when($filters['medicine_id'] ?? null, fn (Builder $query, string $value) => $query->whereHas('items', fn (Builder $items) => $items->where('medicine_id', $value)))
            ->groupByRaw('DATE(sale_date)')
            ->orderBy('label')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, string>
     */
    private function customerReturnReportFilters(string $from, string $to, ?string $branchId, array $filters): array
    {
        return collect([
            'date_from' => $from,
            'date_to' => $to,
            'branch_id' => $branchId ?: ($filters['branch_id'] ?? ''),
            'cashier_id' => $filters['cashier_id'] ?? '',
            'pharmacist_id' => $filters['pharmacist_id'] ?? '',
            'medicine_id' => $filters['medicine_id'] ?? '',
            'reason' => $filters['reason'] ?? '',
            'return_status' => $filters['return_status'] ?? '',
        ])
            ->map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '')
            ->filter(fn (string $value): bool => $value !== '')
            ->all();
    }

    /**
     * @param  array<string, string>  $filters
     * @return Collection<int, ReturnOrder>
     */
    private function customerReturnOrders(array $filters): Collection
    {
        return ReturnOrder::query()
            ->with([
                'branch:id,code,name',
                'sale:id,cashier_id,sale_number,grand_total',
                'sale.cashier:id,name',
                'pharmacistApprover:id,name',
            ])
            ->where('type', ReturnOrderType::Sale->value)
            ->whereDate('return_date', '>=', $filters['date_from'])
            ->whereDate('return_date', '<=', $filters['date_to'])
            ->when($filters['branch_id'] ?? null, fn (Builder $query, string $value) => $query->where('branch_id', $value))
            ->when($filters['cashier_id'] ?? null, fn (Builder $query, string $value) => $query->whereHas('sale', fn (Builder $saleQuery) => $saleQuery->where('cashier_id', $value)))
            ->when($filters['pharmacist_id'] ?? null, fn (Builder $query, string $value) => $query->where('pharmacist_approved_by', $value))
            ->when($filters['medicine_id'] ?? null, fn (Builder $query, string $value) => $query->whereHas('items', fn (Builder $itemQuery) => $itemQuery->where('medicine_id', $value)))
            ->when($filters['reason'] ?? null, function (Builder $query, string $value): void {
                $query->whereHas('items', function (Builder $itemQuery) use ($value): void {
                    $itemQuery->where(function (Builder $nested) use ($value): void {
                        $nested
                            ->where('reason_code', 'like', "%{$value}%")
                            ->orWhere('reason', 'like', "%{$value}%");
                    });
                });
            })
            ->when($filters['return_status'] ?? null, fn (Builder $query, string $value) => $query->where('status', $value))
            ->get();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function salesTotal(string $from, string $to, ?string $branchId, array $filters = []): float
    {
        return round((float) Sale::query()
            ->where('status', SaleStatus::Paid)
            ->whereDate('sale_date', '>=', $from)
            ->whereDate('sale_date', '<=', $to)
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when(($filters['cashier_id'] ?? null) !== null && ($filters['cashier_id'] ?? '') !== '', fn (Builder $query) => $query->where('cashier_id', $filters['cashier_id']))
            ->when(($filters['medicine_id'] ?? null) !== null && ($filters['medicine_id'] ?? '') !== '', fn (Builder $query) => $query->whereHas('items', fn (Builder $itemQuery) => $itemQuery->where('medicine_id', $filters['medicine_id'])))
            ->sum('grand_total'), 2);
    }

    /**
     * @return array{labels: array<int, string>, return_count: array<int, int>, exchange_count: array<int, int>, return_value: array<int, float>}
     */
    private function customerReturnTrend(Collection $orders, string $period): array
    {
        $grouped = $orders
            ->groupBy(fn (ReturnOrder $order): string => $this->trendLabel($order, $period))
            ->sortKeys();

        return [
            'labels' => $grouped->keys()->values()->all(),
            'return_count' => $grouped->map(fn (Collection $rows): int => $rows->count())->values()->all(),
            'exchange_count' => $grouped->map(fn (Collection $rows): int => $rows->filter(fn (ReturnOrder $order): bool => filled($order->exchange_sale_id))->count())->values()->all(),
            'return_value' => $grouped->map(fn (Collection $rows): float => round((float) $rows->sum('return_amount'), 2))->values()->all(),
        ];
    }

    private function trendLabel(ReturnOrder $order, string $period): string
    {
        $date = CarbonImmutable::parse($order->return_date ?? $order->created_at ?? now());

        return match ($period) {
            'weekly' => $date->format('o-\WW'),
            'monthly' => $date->format('Y-m'),
            'yearly' => $date->format('Y'),
            default => $date->toDateString(),
        };
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<int, array<string, mixed>>
     */
    private function topCustomerReturnProducts(array $filters): array
    {
        return $this->customerReturnItemsQuery($filters)
            ->leftJoin('medicines', 'medicines.id', '=', 'return_order_items.medicine_id')
            ->selectRaw('COALESCE(medicines.name, ?) as product_name, COUNT(return_order_items.id) as return_count, COALESCE(SUM(return_order_items.quantity), 0) as quantity_returned, COALESCE(SUM(return_order_items.line_total), 0) as return_value', ['-'])
            ->groupBy('return_order_items.medicine_id', 'medicines.name')
            ->orderByDesc('return_count')
            ->orderByDesc('return_value')
            ->limit(10)
            ->get()
            ->map(fn (mixed $row): array => [
                'product_name' => (string) $row->product_name,
                'return_count' => (int) $row->return_count,
                'quantity_returned' => round((float) $row->quantity_returned, 2),
                'return_value' => round((float) $row->return_value, 2),
            ])
            ->all();
    }

    /**
     * @param  array<string, string>  $filters
     * @return array<int, array<string, mixed>>
     */
    private function topCustomerReturnReasons(array $filters): array
    {
        $total = max((clone $this->customerReturnItemsQuery($filters))->count(), 1);

        return $this->customerReturnItemsQuery($filters)
            ->selectRaw("COALESCE(NULLIF(return_order_items.reason, ''), NULLIF(return_order_items.reason_code, ''), '-') as reason, COUNT(return_order_items.id) as total")
            ->groupByRaw("COALESCE(NULLIF(return_order_items.reason, ''), NULLIF(return_order_items.reason_code, ''), '-')")
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn (mixed $row): array => [
                'reason' => (string) $row->reason,
                'count' => (int) $row->total,
                'percentage' => round(((int) $row->total / $total) * 100, 2),
                'trend' => $this->reasonTrendLabel((string) $row->reason, $filters),
            ])
            ->all();
    }

    /**
     * @param  array<string, string>  $filters
     */
    private function reasonTrendLabel(string $reason, array $filters): string
    {
        $current = $this->customerReturnItemsQuery($filters)
            ->where(function (Builder $query) use ($reason): void {
                $query
                    ->where('return_order_items.reason', $reason)
                    ->orWhere('return_order_items.reason_code', $reason);
            })
            ->count();
        [$previousFrom, $previousTo] = $this->previousPeriod($filters['date_from'], $filters['date_to']);
        $previousFilters = array_merge($filters, [
            'date_from' => $previousFrom->toDateString(),
            'date_to' => $previousTo->toDateString(),
        ]);
        $previous = $this->customerReturnItemsQuery($previousFilters)
            ->where(function (Builder $query) use ($reason): void {
                $query
                    ->where('return_order_items.reason', $reason)
                    ->orWhere('return_order_items.reason_code', $reason);
            })
            ->count();

        return match (true) {
            $current > $previous => 'Naik',
            $current < $previous => 'Turun',
            default => 'Stabil',
        };
    }

    /**
     * @param  Collection<int, ReturnOrder>  $orders
     * @return array<int, array<string, mixed>>
     */
    private function topCustomerReturnCashiers(Collection $orders): array
    {
        return $orders
            ->groupBy(fn (ReturnOrder $order): string => $order->sale?->cashier?->name ?? '-')
            ->map(fn (Collection $rows, string $cashier): array => [
                'cashier_name' => $cashier,
                'return_count' => $rows->count(),
                'return_value' => round((float) $rows->sum('return_amount'), 2),
                'exchange_value' => round((float) $rows->sum('exchange_amount'), 2),
            ])
            ->sortByDesc('return_count')
            ->values()
            ->take(10)
            ->all();
    }

    /**
     * @param  Collection<int, ReturnOrder>  $orders
     * @return array<int, array<string, mixed>>
     */
    private function topCustomerReturnBranches(Collection $orders): array
    {
        return $orders
            ->groupBy(fn (ReturnOrder $order): string => $order->branch?->name ?? '-')
            ->map(function (Collection $rows, string $branch): array {
                $completed = $rows->where('status', ReturnOrderStatus::Completed)->count();

                return [
                    'branch_name' => $branch,
                    'return_count' => $rows->count(),
                    'return_value' => round((float) $rows->sum('return_amount'), 2),
                    'completion_rate' => $rows->count() > 0 ? round(($completed / $rows->count()) * 100, 2) : 0.0,
                ];
            })
            ->sortByDesc('return_count')
            ->values()
            ->take(10)
            ->all();
    }

    /**
     * @param  Collection<int, ReturnOrder>  $orders
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function customerReturnHeatmap(Collection $orders): array
    {
        return [
            'by_day' => $this->heatmapRows($orders, fn (ReturnOrder $order): string => CarbonImmutable::parse($order->return_date ?? $order->created_at ?? now())->format('l')),
            'by_hour' => $this->heatmapRows($orders, fn (ReturnOrder $order): string => CarbonImmutable::parse($order->created_at ?? now())->format('H:00')),
            'by_branch' => $this->heatmapRows($orders, fn (ReturnOrder $order): string => $order->branch?->name ?? '-'),
        ];
    }

    /**
     * @param  Collection<int, ReturnOrder>  $orders
     * @return array<int, array<string, mixed>>
     */
    private function heatmapRows(Collection $orders, callable $labelResolver): array
    {
        return $orders
            ->groupBy(fn (ReturnOrder $order): string => (string) ($labelResolver($order) ?: '-'))
            ->map(fn (Collection $rows, string $label): array => [
                'label' => $label,
                'count' => $rows->count(),
                'return_value' => round((float) $rows->sum('return_amount'), 2),
            ])
            ->sortByDesc('count')
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function customerReturnComparison(array $filters): array
    {
        $now = CarbonImmutable::now();
        $currentFrom = $now->startOfMonth();
        $currentTo = $now->endOfMonth();
        $previousFrom = $now->subMonthNoOverflow()->startOfMonth();
        $previousTo = $now->subMonthNoOverflow()->endOfMonth();
        $currentFilters = $this->customerReturnReportFilters($currentFrom->toDateString(), $currentTo->toDateString(), $filters['branch_id'] ?? null, $filters);
        $previousFilters = $this->customerReturnReportFilters($previousFrom->toDateString(), $previousTo->toDateString(), $filters['branch_id'] ?? null, $filters);
        $current = $this->customerReturnOrders($currentFilters);
        $previous = $this->customerReturnOrders($previousFilters);
        $currentApproval = $this->reportService->customerReturnAgingReport($currentFilters)['kpi']['average_approval_minutes'] ?? 0;
        $previousApproval = $this->reportService->customerReturnAgingReport($previousFilters)['kpi']['average_approval_minutes'] ?? 0;

        return [
            'current_month' => $currentFrom->format('Y-m'),
            'previous_month' => $previousFrom->format('Y-m'),
            'return_count' => $this->comparisonMetric($current->count(), $previous->count()),
            'return_value' => $this->comparisonMetric(round((float) $current->sum('return_amount'), 2), round((float) $previous->sum('return_amount'), 2)),
            'completion_rate' => $this->comparisonMetric($this->completionRate($current), $this->completionRate($previous)),
            'approval_sla' => $this->comparisonMetric(round((float) $currentApproval, 2), round((float) $previousApproval, 2)),
        ];
    }

    /**
     * @param  Collection<int, ReturnOrder>  $orders
     */
    private function completionRate(Collection $orders): float
    {
        if ($orders->isEmpty()) {
            return 0.0;
        }

        return round(($orders->where('status', ReturnOrderStatus::Completed)->count() / $orders->count()) * 100, 2);
    }

    /**
     * @return array{current: float|int, previous: float|int, delta: float|int}
     */
    private function comparisonMetric(float|int $current, float|int $previous): array
    {
        return [
            'current' => $current,
            'previous' => $previous,
            'delta' => round($current - $previous, 2),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function previousPeriod(string $from, string $to): array
    {
        $fromDate = CarbonImmutable::parse($from);
        $toDate = CarbonImmutable::parse($to);
        $days = $fromDate->diffInDays($toDate) + 1;
        $previousTo = $fromDate->subDay();

        return [$previousTo->subDays($days - 1), $previousTo];
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<ReturnOrderItem>
     */
    private function customerReturnItemsQuery(array $filters): Builder
    {
        return ReturnOrderItem::query()
            ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
            ->leftJoin('sales', 'sales.id', '=', 'return_orders.sale_id')
            ->where('return_orders.type', ReturnOrderType::Sale->value)
            ->whereDate('return_orders.return_date', '>=', $filters['date_from'])
            ->whereDate('return_orders.return_date', '<=', $filters['date_to'])
            ->when($filters['branch_id'] ?? null, fn (Builder $query, string $value) => $query->where('return_orders.branch_id', $value))
            ->when($filters['cashier_id'] ?? null, fn (Builder $query, string $value) => $query->where('sales.cashier_id', $value))
            ->when($filters['pharmacist_id'] ?? null, fn (Builder $query, string $value) => $query->where('return_orders.pharmacist_approved_by', $value))
            ->when($filters['medicine_id'] ?? null, fn (Builder $query, string $value) => $query->where('return_order_items.medicine_id', $value))
            ->when($filters['reason'] ?? null, function (Builder $query, string $value): void {
                $query->where(function (Builder $nested) use ($value): void {
                    $nested
                        ->where('return_order_items.reason_code', 'like', "%{$value}%")
                        ->orWhere('return_order_items.reason', 'like', "%{$value}%");
                });
            })
            ->when($filters['return_status'] ?? null, fn (Builder $query, string $value) => $query->where('return_orders.status', $value));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function customerReturnInsights(Collection $orders, array $topProducts, array $topReasons, array $topCashiers, array $topBranches, array $operationalKpi, array $comparison): array
    {
        $insights = [];

        if ($topProducts !== []) {
            $product = $topProducts[0];
            $insights[] = [
                'title' => 'Produk Retur Tertinggi',
                'message' => $product['product_name'].' merupakan produk dengan retur tertinggi pada periode ini.',
                'evidence' => $product['return_count'].' return dengan nilai '.currency($product['return_value']).'.',
                'confidence' => $product['return_count'] >= 5 ? 'High' : 'Medium',
            ];
        }

        if ($topReasons !== []) {
            $reason = $topReasons[0];
            $insights[] = [
                'title' => 'Alasan Retur Dominan',
                'message' => 'Alasan '.$reason['reason'].' menjadi alasan Retur Pelanggan paling sering.',
                'evidence' => $reason['count'].' transaksi atau '.$reason['percentage'].'%, trend '.$reason['trend'].'.',
                'confidence' => $reason['percentage'] >= 50 ? 'High' : 'Medium',
            ];
        }

        if ($topBranches !== []) {
            $branch = collect($topBranches)->sortByDesc('completion_rate')->first();
            $insights[] = [
                'title' => 'Completion Rate Cabang',
                'message' => ($branch['branch_name'] ?? '-').' memiliki completion rate terbaik pada periode ini.',
                'evidence' => ($branch['completion_rate'] ?? 0).'% dari '.($branch['return_count'] ?? 0).' return.',
                'confidence' => ($branch['return_count'] ?? 0) > 0 ? 'Medium' : 'Low',
            ];
        }

        if ($topCashiers !== []) {
            $cashier = $topCashiers[0];
            $insights[] = [
                'title' => 'Kasir Dengan Return Tertinggi',
                'message' => $cashier['cashier_name'].' memiliki jumlah Retur Pelanggan tertinggi.',
                'evidence' => $cashier['return_count'].' return dengan nilai '.currency($cashier['return_value']).'.',
                'confidence' => $cashier['return_count'] >= 5 ? 'High' : 'Medium',
            ];
        }

        $inspectionMinutes = (float) ($operationalKpi['kpi']['average_inspection_minutes'] ?? 0);
        if ($inspectionMinutes > 1440) {
            $insights[] = [
                'title' => 'Inspection Melebihi SLA',
                'message' => 'Inspection rata-rata melebihi SLA 1 hari.',
                'evidence' => 'Average inspection time '.($operationalKpi['kpi']['average_inspection_label'] ?? '0 menit').'.',
                'confidence' => 'High',
            ];
        }

        if (($comparison['return_count']['delta'] ?? 0) > 0) {
            $insights[] = [
                'title' => 'Return Naik Dibanding Bulan Lalu',
                'message' => 'Retur Pelanggan bulan ini meningkat dibanding bulan lalu.',
                'evidence' => 'Naik '.$comparison['return_count']['delta'].' transaksi.',
                'confidence' => 'Medium',
            ];
        }

        if ($insights === [] && $orders->count() === 0) {
            $insights[] = [
                'title' => 'Tidak Ada Retur Pelanggan',
                'message' => 'Tidak ada Retur Pelanggan pada periode filter.',
                'evidence' => 'Return count 0.',
                'confidence' => 'Medium',
            ];
        }

        return $insights;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function customerReturnRecommendations(Collection $orders, array $topProducts, array $topReasons, array $topCashiers, array $topBranches, array $operationalKpi, array $comparison): array
    {
        $recommendations = [];

        if ($topReasons !== []) {
            $reason = $topReasons[0];
            $recommendations[] = [
                'recommendation' => 'Review alasan retur yang paling sering terjadi.',
                'reason' => 'Reason dominan dapat menunjukkan masalah SOP, informasi produk, atau proses serah terima.',
                'evidence' => $reason['reason'].' muncul '.$reason['count'].' kali dengan porsi '.$reason['percentage'].'%.',
                'confidence' => $reason['percentage'] >= 40 ? 'High' : 'Medium',
            ];
        }

        if ($topProducts !== []) {
            $product = $topProducts[0];
            $recommendations[] = [
                'recommendation' => 'Evaluasi produk dengan return rate tinggi.',
                'reason' => 'Produk dengan retur tertinggi perlu ditinjau dari kualitas, edukasi penggunaan, atau kesesuaian kebutuhan customer.',
                'evidence' => $product['product_name'].' memiliki '.$product['return_count'].' return senilai '.currency($product['return_value']).'.',
                'confidence' => $product['return_count'] >= 5 ? 'High' : 'Medium',
            ];
        }

        if (($operationalKpi['summary']['waiting_approval'] ?? 0) > 0 || ($operationalKpi['summary']['waiting_completion'] ?? 0) > 0) {
            $recommendations[] = [
                'recommendation' => 'Prioritaskan transaksi yang melewati antrean operasional.',
                'reason' => 'Masih ada Retur Pelanggan yang menunggu persetujuan atau penyelesaian.',
                'evidence' => ($operationalKpi['summary']['waiting_approval'] ?? 0).' menunggu persetujuan, '.($operationalKpi['summary']['waiting_completion'] ?? 0).' menunggu penyelesaian.',
                'confidence' => 'High',
            ];
        }

        if ($topCashiers !== []) {
            $cashier = $topCashiers[0];
            $recommendations[] = [
                'recommendation' => 'Review SOP penyerahan obat pada kasir dengan return tertinggi.',
                'reason' => 'Konsentrasi return pada kasir tertentu dapat mengindikasikan kebutuhan coaching atau pengecekan ulang proses.',
                'evidence' => $cashier['cashier_name'].' mencatat '.$cashier['return_count'].' Retur Pelanggan.',
                'confidence' => $cashier['return_count'] >= 5 ? 'High' : 'Medium',
            ];
        }

        if ($topBranches !== []) {
            $branch = $topBranches[0];
            $recommendations[] = [
                'recommendation' => 'Evaluasi performa cabang dengan volume Retur Pelanggan tertinggi.',
                'reason' => 'Cabang dengan volume retur tinggi perlu dilihat bersama volume transaksi dan completion rate.',
                'evidence' => $branch['branch_name'].' mencatat '.$branch['return_count'].' return dengan completion rate '.$branch['completion_rate'].'%.',
                'confidence' => 'Medium',
            ];
        }

        if (($comparison['return_count']['delta'] ?? 0) > 0) {
            $recommendations[] = [
                'recommendation' => 'Bandingkan penyebab kenaikan Retur Pelanggan dengan bulan lalu.',
                'reason' => 'Return count meningkat dibanding bulan lalu.',
                'evidence' => 'Delta return count '.$comparison['return_count']['delta'].' transaksi.',
                'confidence' => 'Medium',
            ];
        }

        if ($recommendations === []) {
            $recommendations[] = [
                'recommendation' => 'Lanjutkan monitoring Retur Pelanggan secara berkala.',
                'reason' => 'Tidak ada anomali dominan pada periode filter.',
                'evidence' => $orders->count().' Retur Pelanggan pada periode filter.',
                'confidence' => 'Low',
            ];
        }

        return $recommendations;
    }

    private function examinationsByDate(string $from, string $to, ?string $branchId): Collection
    {
        return MedicalExamination::query()
            ->selectRaw('DATE(examination_date) as label, COUNT(*) as count')
            ->whereDate('examination_date', '>=', $from)
            ->whereDate('examination_date', '<=', $to)
            ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('branch_id', $branchId))
            ->groupByRaw('DATE(examination_date)')
            ->orderBy('label')
            ->get();
    }

    private function patientsByDate(string $from, string $to): Collection
    {
        return Patient::query()
            ->selectRaw('DATE(created_at) as label, COUNT(*) as count')
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->groupByRaw('DATE(created_at)')
            ->orderBy('label')
            ->get();
    }

    /**
     * @return array{labels: array<int, string>, data: array<int, float|int>}
     */
    private function chartRows(Collection $rows, string $field): array
    {
        return [
            'labels' => $rows->pluck('label')->map(fn ($value): string => (string) $value)->values()->all(),
            'data' => $rows->pluck($field)->map(fn ($value): float|int => is_numeric($value) ? (float) $value : 0)->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function topMedicines(string $from, string $to, ?string $branchId, array $filters = []): Collection
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('medicines', 'medicines.id', '=', 'sale_items.medicine_id')
            ->selectRaw('medicines.name, SUM(sale_items.quantity) as quantity, SUM(sale_items.line_total) as total')
            ->where('sales.status', SaleStatus::Paid)
            ->whereDate('sales.sale_date', '>=', $from)
            ->whereDate('sales.sale_date', '<=', $to)
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('sales.branch_id', $branchId))
            ->when($filters['cashier_id'] ?? null, fn (Builder $query, string $value) => $query->where('sales.cashier_id', $value))
            ->when($filters['medicine_id'] ?? null, fn (Builder $query, string $value) => $query->where('sale_items.medicine_id', $value))
            ->groupBy('medicines.id', 'medicines.name')
            ->orderByDesc('quantity')
            ->limit(10)
            ->get();
    }

    private function topDoctors(string $from, string $to, ?string $branchId): Collection
    {
        return MedicalExamination::query()
            ->join('doctors', 'doctors.id', '=', 'medical_examinations.doctor_id')
            ->selectRaw('doctors.name, COUNT(*) as total')
            ->whereDate('medical_examinations.examination_date', '>=', $from)
            ->whereDate('medical_examinations.examination_date', '<=', $to)
            ->when($branchId !== null && $branchId !== '', fn ($query) => $query->where('medical_examinations.branch_id', $branchId))
            ->groupBy('doctors.id', 'doctors.name')
            ->orderByDesc('total')
            ->limit(10)
            ->get();
    }

    private function lowStocks(?string $branchId, mixed $medicineId = null): Collection
    {
        $query = MedicineStock::query()
            ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
            ->join('branches', 'branches.id', '=', 'medicine_stocks.branch_id')
            ->selectRaw('medicine_stocks.id, medicines.name as medicine_name, branches.name as branch_name, medicine_stocks.quantity, medicines.minimum_stock, medicine_stocks.expired_at')
            ->where('medicines.status', MedicineStatus::Active->value)
            ->where(function (Builder $query): void {
                $query->where('medicines.uses_expiry', false)
                    ->orWhereDate('medicine_stocks.expired_at', '>=', now()->toDateString());
            })
            ->whereColumn('medicine_stocks.quantity', '<=', 'medicines.minimum_stock')
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('medicine_stocks.branch_id', $branchId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('medicine_stocks.medicine_id', $medicineId));

        $quarantineWarehouseIds = $this->inventoryEngine->quarantineWarehouseIds();
        if ($quarantineWarehouseIds !== []) {
            $query->where(function (Builder $query) use ($quarantineWarehouseIds): void {
                $query->whereNull('medicine_stocks.warehouse_id')
                    ->orWhereNotIn('medicine_stocks.warehouse_id', $quarantineWarehouseIds);
            });
        }

        return $query
            ->orderBy('medicine_stocks.quantity')
            ->limit(20)
            ->get();
    }

    private function expiredStocks(?string $branchId, mixed $medicineId = null): Collection
    {
        return MedicineStock::query()
            ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
            ->join('branches', 'branches.id', '=', 'medicine_stocks.branch_id')
            ->selectRaw('medicine_stocks.id, medicines.name as medicine_name, branches.name as branch_name, medicine_stocks.quantity, medicine_stocks.expired_at')
            ->where('medicine_stocks.quantity', '>', 0)
            ->whereDate('medicine_stocks.expired_at', '<', now()->toDateString())
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('medicine_stocks.branch_id', $branchId))
            ->when($medicineId !== null && $medicineId !== '', fn (Builder $query) => $query->where('medicine_stocks.medicine_id', $medicineId))
            ->orderBy('medicine_stocks.expired_at')
            ->limit(20)
            ->get();
    }

    /**
     * @param  array<string, int|float>  $cards
     * @return array<int, array<string, mixed>>
     */
    private function recommendations(array $cards, Collection $topMedicines, Collection $lowStocks, Collection $expiredStocks): array
    {
        $recommendations = [];

        if ((int) $cards['expired_stock_count'] > 0) {
            $firstExpired = $expiredStocks->first();
            $recommendations[] = [
                'recommendation' => 'Prioritaskan review dan tindak lanjut produk expired.',
                'reason' => 'Stok expired tidak boleh dibiarkan menjadi stok operasional.',
                'evidence' => (int) $cards['expired_stock_count'].' batch expired terdeteksi'.($firstExpired ? ', contoh '.$firstExpired->medicine_name.' di '.$firstExpired->branch_name : '').'.',
                'confidence' => 'High',
            ];
        }

        if ((int) $cards['low_stock_count'] > 0) {
            $firstLowStock = $lowStocks->first();
            $recommendations[] = [
                'recommendation' => 'Buat daftar pembelian untuk produk yang sudah mencapai minimum stock.',
                'reason' => 'Quantity stok berada di bawah atau sama dengan minimum stock.',
                'evidence' => (int) $cards['low_stock_count'].' stok menipis terdeteksi'.($firstLowStock ? ', contoh '.$firstLowStock->medicine_name.' di '.$firstLowStock->branch_name : '').'.',
                'confidence' => (int) $cards['low_stock_count'] >= 5 ? 'High' : 'Medium',
            ];
        }

        $topMedicine = $topMedicines->first();
        if ($topMedicine !== null) {
            $recommendations[] = [
                'recommendation' => 'Pantau ketersediaan produk terlaris pada cycle pembelian berikutnya.',
                'reason' => 'Produk dengan penjualan tinggi lebih berisiko stockout bila tidak dipantau.',
                'evidence' => $topMedicine->name.' terjual '.number($topMedicine->quantity ?? 0, 2).' dengan nilai '.currency($topMedicine->total ?? 0).'.',
                'confidence' => 'Medium',
            ];
        }

        if ((float) $cards['revenue_total'] <= 0 && (int) $cards['sales_count'] <= 0) {
            $recommendations[] = [
                'recommendation' => 'Review aktivitas penjualan pada periode filter.',
                'reason' => 'Tidak ada penjualan paid pada rentang tanggal yang dipilih.',
                'evidence' => 'Jumlah penjualan 0 dan pendapatan '.currency(0).'.',
                'confidence' => 'Medium',
            ];
        }

        return $recommendations;
    }
}
