<?php

declare(strict_types=1);

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Models\ApprovalRequest;
use App\Models\CreditNote;
use App\Models\FinancialRecord;
use App\Models\GoodsReceipt;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\WarehouseTransfer;
use App\Services\Master\AnalyticsService;
use App\Services\Master\ProcurementDashboardService;
use App\Services\Master\ReportService;
use App\Services\Master\ReturnOrderService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

if (! app()->environment('local')) {
    throw new RuntimeException('Rekonsiliasi ERP-SIM-004 hanya boleh dijalankan pada environment local.');
}

$startedAt = microtime(true);
$admin = User::query()->where('email', 'admin.simulasi@apotek.local')->firstOrFail();
Auth::setUser($admin);
$branch = DB::table('branches')->where('code', 'APT-SBY-01')->first();
if ($branch === null) {
    throw new RuntimeException('Cabang baseline APT-SBY-01 tidak ditemukan.');
}

/** @var list<array{id: string, description: string, passed: bool, actual: mixed}> $checks */
$checks = [];
$assert = static function (string $id, string $description, bool $passed, mixed $actual = null) use (&$checks): void {
    $checks[] = compact('id', 'description', 'passed', 'actual');
};

$metrics = [
    'purchase_requests' => PurchaseRequest::query()->count(),
    'purchase_orders' => PurchaseOrder::query()->count(),
    'goods_receipts' => GoodsReceipt::query()->count(),
    'supplier_invoices' => SupplierInvoice::query()->count(),
    'supplier_payments' => SupplierPayment::query()->count(),
    'supplier_returns' => ReturnOrder::query()->withoutGlobalScopes()->where('type', ReturnOrderType::Purchase->value)->count(),
    'credit_notes' => CreditNote::query()->count(),
    'sales' => Sale::query()->count(),
    'sales_invoices' => Sale::query()->where('notes', 'like', 'MATRIX-SALES-INVOICE%')->count(),
    'customer_returns' => ReturnOrder::query()->withoutGlobalScopes()->where('type', ReturnOrderType::Sale->value)->count(),
    'warehouse_transfers' => WarehouseTransfer::query()->count(),
    'stock_adjustments' => StockMovement::query()->where('reference_number', 'like', 'MATRIX-ADJ-%')->count(),
    'stock_adjustment_movements' => StockMovement::query()->where('movement_type', 'like', 'adjustment_%')->count(),
    'stock_opnames' => StockOpname::query()->count(),
    'stock_snapshots' => MedicineStock::query()->count(),
    'stock_movements' => StockMovement::query()->count(),
    'financial_records' => FinancialRecord::query()->count(),
    'audit_logs' => DB::table('audit_logs')->count(),
    'approval_requests' => ApprovalRequest::query()->count(),
];

foreach ([
    'purchase_requests' => 300,
    'purchase_orders' => 500,
    'goods_receipts' => 500,
    'supplier_invoices' => 500,
    'supplier_payments' => 700,
    'supplier_returns' => 150,
    'credit_notes' => 150,
    'sales' => 2500,
    'sales_invoices' => 800,
    'customer_returns' => 300,
    'warehouse_transfers' => 500,
    'stock_adjustments' => 300,
    'stock_opnames' => 300,
] as $metric => $minimum) {
    $assert(
        'VOLUME-'.strtoupper(str_replace('_', '-', $metric)),
        "Volume {$metric} memenuhi minimum {$minimum}",
        $metrics[$metric] >= $minimum,
        $metrics[$metric]
    );
}

$negativeStocks = MedicineStock::query()->where('quantity', '<', 0)->count();
$assert('STOCK-NONNEGATIVE', 'Tidak ada snapshot stok negatif', $negativeStocks === 0, $negativeStocks);

$ledgerMismatches = DB::table('medicine_stocks as stocks')
    ->leftJoin('stock_movements as movements', 'movements.medicine_stock_id', '=', 'stocks.id')
    ->select('stocks.id', 'stocks.quantity', DB::raw('COALESCE(SUM(movements.quantity_change), 0) AS ledger_quantity'))
    ->groupBy('stocks.id', 'stocks.quantity')
    ->havingRaw('ABS(CAST(stocks.quantity AS DECIMAL(18,2)) - COALESCE(SUM(movements.quantity_change), 0)) > 0.001')
    ->get();
$assert('STOCK-LEDGER', 'Seluruh snapshot stok sama dengan akumulasi stock movement', $ledgerMismatches->isEmpty(), $ledgerMismatches->count());

$salesWithoutFinance = Sale::query()
    ->leftJoin('financial_records as records', function ($join): void {
        $join->on('records.reference_id', '=', 'sales.id')
            ->where('records.reference_type', '=', Sale::class);
    })
    ->whereNull('records.id')
    ->count();
$assert('FINANCE-SALE', 'Setiap sale memiliki financial record', $salesWithoutFinance === 0, $salesWithoutFinance);

$invoiceMismatches = SupplierInvoice::query()
    ->get(['id', 'grand_total', 'paid_amount', 'credit_note_amount', 'outstanding_amount'])
    ->filter(fn (SupplierInvoice $invoice): bool => abs(
        round((float) $invoice->grand_total - (float) $invoice->paid_amount - (float) $invoice->credit_note_amount, 2)
        - round((float) $invoice->outstanding_amount, 2)
    ) > 0.01);
$assert('FINANCE-INVOICE', 'Outstanding invoice sama dengan grand total dikurangi payment dan credit note', $invoiceMismatches->isEmpty(), $invoiceMismatches->count());

$receivableMismatches = DB::table('patient_receivables')
    ->whereRaw('ABS(CAST(amount AS DECIMAL(18,2)) - CAST(paid_amount AS DECIMAL(18,2)) - CAST(remaining_amount AS DECIMAL(18,2))) > 0.01')
    ->count();
$assert('FINANCE-RECEIVABLE', 'Piutang pelanggan merekonsiliasi nilai awal, pembayaran, dan sisa', $receivableMismatches === 0, $receivableMismatches);

$duplicateResults = [];
foreach ([
    'purchase_requests' => 'request_number',
    'purchase_orders' => 'purchase_number',
    'goods_receipts' => 'receipt_number',
    'supplier_invoices' => 'invoice_number',
    'supplier_payments' => 'payment_number',
    'sales' => 'sale_number',
    'return_orders' => 'return_number',
    'warehouse_transfers' => 'transfer_number',
] as $table => $column) {
    $duplicateResults[$table] = DB::table($table)
        ->select($column)
        ->whereNotNull($column)
        ->groupBy($column)
        ->havingRaw('COUNT(*) > 1')
        ->count();
}
$assert('DOCUMENT-UNIQUE', 'Tidak ada nomor dokumen bisnis duplikat', array_sum($duplicateResults) === 0, $duplicateResults);

$pendingApprovals = ApprovalRequest::query()->where('status', 'pending')->count();
$assert('APPROVAL-PENDING', 'Tidak ada approval tertinggal dalam status pending', $pendingApprovals === 0, $pendingApprovals);

$fefoSale = Sale::query()->where('sale_number', 'SL-SIM004-FEFO-001')->firstOrFail();
$fefoBatches = $fefoSale->items()->orderBy('id')->pluck('batch_number')->values()->all();
$expectedFefoBatches = [
    'SIM004-FEFO-D007',
    'SIM004-FEFO-D015',
    'SIM004-FEFO-D030',
    'SIM004-FEFO-D060',
    'SIM004-FEFO-D090',
];
$assert('POLICY-FEFO', 'Penjualan multi-batch mengikuti urutan tanggal kedaluwarsa', $fefoBatches === $expectedFefoBatches, $fefoBatches);

$expiredStockRemaining = (float) MedicineStock::query()
    ->whereHas('medicine', fn ($query) => $query->where('code', 'PRD-SIM004-FEFO'))
    ->where('batch_number', 'SIM004-FEFO-EXP')
    ->value('quantity');
$assert('POLICY-EXPIRED', 'Batch expired tidak ikut dialokasikan ke penjualan', $expiredStockRemaining === 2.0, $expiredStockRemaining);

$from = now()->subDays(31)->toDateString();
$to = now()->toDateString();
$report = app(ReportService::class)->summary($from, $to, (string) $branch->id, [], null, $admin);
$expectedPaidSales = Sale::query()
    ->where('branch_id', $branch->id)
    ->where('status', SaleStatus::Paid->value)
    ->whereDate('sale_date', '>=', $from)
    ->whereDate('sale_date', '<=', $to)
    ->count();
$assert('REPORT-SALES', 'Jumlah sales report sama dengan sumber transaksi paid', (int) $report['sales_count'] === $expectedPaidSales, [
    'report' => (int) $report['sales_count'],
    'source' => $expectedPaidSales,
]);

$expectedCustomerReturns = ReturnOrder::query()->withoutGlobalScopes()
    ->where('branch_id', $branch->id)
    ->where('type', ReturnOrderType::Sale->value)
    ->whereDate('return_date', '>=', $from)
    ->whereDate('return_date', '<=', $to)
    ->count();
$assert('REPORT-RETURN', 'Jumlah customer return report sama dengan sumber transaksi', (int) $report['customer_return_count'] === $expectedCustomerReturns, [
    'report' => (int) $report['customer_return_count'],
    'source' => $expectedCustomerReturns,
]);

$analytics = app(AnalyticsService::class)->summary($from, $to, (string) $branch->id);
$assert('DASHBOARD-ANALYTICS', 'KPI sales analytics sama dengan sumber transaksi paid', (int) $analytics['cards']['sales_count'] === $expectedPaidSales, [
    'analytics' => (int) $analytics['cards']['sales_count'],
    'source' => $expectedPaidSales,
]);

$returnDashboard = app(ReturnOrderService::class)->dashboard((string) $branch->id);
$expectedSupplierCompleted = ReturnOrder::query()->withoutGlobalScopes()
    ->where('branch_id', $branch->id)
    ->where('type', ReturnOrderType::Purchase->value)
    ->where('status', ReturnOrderStatus::Completed->value)
    ->count();
$assert('DASHBOARD-RETURN', 'KPI supplier return completed sama dengan sumber transaksi', (int) data_get($returnDashboard, 'cards.completed') === $expectedSupplierCompleted, [
    'dashboard' => (int) data_get($returnDashboard, 'cards.completed'),
    'source' => $expectedSupplierCompleted,
]);

$procurementDashboard = app(ProcurementDashboardService::class)->summary([
    'branch_id' => (string) $branch->id,
    'from_date' => $from,
    'to_date' => $to,
    'period' => 'custom',
]);
$procurementSections = array_keys($procurementDashboard);
$assert(
    'DASHBOARD-PROCUREMENT',
    'Dashboard procurement memuat modul, outstanding, dan stok',
    isset($procurementDashboard['modules'], $procurementDashboard['outstanding'], $procurementDashboard['stock']),
    $procurementSections
);

$auditModules = DB::table('audit_logs')
    ->whereIn('module', ['procurement', 'sales', 'inventory', 'returns', 'finance', 'reporting'])
    ->select('module', DB::raw('COUNT(*) AS total'))
    ->groupBy('module')
    ->pluck('total', 'module')
    ->all();
$assert('AUDIT-COVERAGE', 'Audit trail tersedia dalam volume operasional', $metrics['audit_logs'] > 10000, $auditModules);

$failed = collect($checks)->where('passed', false)->values();
$result = [
    'status' => $failed->isEmpty() ? 'PASS' : 'FAIL',
    'verified_at' => now()->toIso8601String(),
    'duration_seconds' => round(microtime(true) - $startedAt, 3),
    'checks_total' => count($checks),
    'checks_passed' => count($checks) - $failed->count(),
    'checks_failed' => $failed->count(),
    'metrics' => $metrics,
    'report_verification' => [
        'period' => compact('from', 'to'),
        'sales_count' => (int) $report['sales_count'],
        'customer_return_count' => (int) $report['customer_return_count'],
        'analytics_sales_count' => (int) $analytics['cards']['sales_count'],
        'procurement_dashboard_sections' => $procurementSections,
    ],
    'failures' => $failed->all(),
    'checks' => $checks,
];

$outputDirectory = storage_path('app/private/simulation');
if (! is_dir($outputDirectory) && ! mkdir($outputDirectory, 0775, true) && ! is_dir($outputDirectory)) {
    throw new RuntimeException("Tidak dapat membuat direktori {$outputDirectory}.");
}
file_put_contents(
    $outputDirectory.'/erp-sim-004-final-reconciliation.json',
    json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL,
    LOCK_EX
);

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
exit($result['status'] === 'PASS' ? 0 : 1);
