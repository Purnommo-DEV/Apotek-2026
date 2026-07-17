<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

if (! app()->environment('local')) {
    throw new RuntimeException('Metrik simulasi hanya boleh dibaca pada environment local.');
}

/** @return array<string, int> */
$grouped = static function (Builder $query, string $column): array {
    return $query
        ->select($column, DB::raw('COUNT(*) AS total'))
        ->groupBy($column)
        ->orderBy($column)
        ->pluck('total', $column)
        ->map(static fn (mixed $value): int => (int) $value)
        ->all();
};

$matrixSales = static fn (): Builder => DB::table('sales')->where('sale_number', 'like', 'MATRIX-%');
$matrixCounts = [
    'purchase_requests' => DB::table('purchase_requests')->where('request_number', 'like', 'MATRIX-PR-%')->count(),
    'purchase_orders' => DB::table('purchase_orders')->where('purchase_number', 'like', 'MATRIX-PO-%')->count(),
    'goods_receipts' => DB::table('goods_receipts')->where('receipt_number', 'like', 'MATRIX-GR-%')->where('receipt_number', 'not like', 'MATRIX-GR-REJECT-%')->count(),
    'supplier_invoices' => DB::table('supplier_invoices')->where('invoice_number', 'like', 'MATRIX-INV-%')->count(),
    'supplier_payments' => DB::table('supplier_payments')->where('payment_number', 'like', 'MATRIX-PAY-%')->count(),
    'supplier_returns' => DB::table('return_orders')->where('return_number', 'like', 'MATRIX-SR-%')->count(),
    'credit_notes' => DB::table('credit_notes')->where('credit_note_number', 'like', 'MATRIX-CN-%')->count(),
    'pos_sales' => DB::table('sales')->where('sale_number', 'like', 'MATRIX-SALE-%')->count(),
    'same_day_return_sources' => DB::table('sales')->where('sale_number', 'like', 'MATRIX-RETURN-SALE-%')->count(),
    'exchange_sales' => DB::table('sales')->where('sale_number', 'like', 'MATRIX-EXCHANGE-SALE-%')->count(),
    'sales_invoices' => DB::table('sales')->where('notes', 'like', 'MATRIX-SALES-INVOICE%')->count(),
    'customer_returns' => DB::table('return_orders')->where('return_number', 'like', 'MATRIX-CR-%')->count(),
    'warehouse_transfers' => DB::table('warehouse_transfers')->where('transfer_number', 'like', 'MATRIX-TRF-%')->count(),
    'stock_adjustments' => DB::table('stock_movements')->where('reference_number', 'like', 'MATRIX-ADJ-%')->count(),
    'stock_opnames' => DB::table('stock_opnames')->where('notes', 'like', 'MATRIX-OPNAME-%')->count(),
    'operational_expenses' => DB::table('financial_records')->where('reference_number', 'like', 'MATRIX-EXP-%')->count(),
];

$receiptBase = DB::table('goods_receipts')
    ->where('receipt_number', 'like', 'MATRIX-GR-%')
    ->where('receipt_number', 'not like', 'MATRIX-GR-REJECT-%');
$receiptVariation = [
    'full' => (clone $receiptBase)->whereColumn('total_received_qty', 'total_ordered_qty')->count(),
    'partial' => (clone $receiptBase)->whereColumn('total_received_qty', '<', 'total_ordered_qty')->count(),
    'over' => (clone $receiptBase)->whereColumn('total_received_qty', '>', 'total_ordered_qty')->count(),
    'near_expired' => DB::table('goods_receipt_items')
        ->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
        ->where('goods_receipts.receipt_number', 'like', 'MATRIX-GR-%')
        ->whereDate('goods_receipt_items.expired_at', '<=', now()->addDays(90)->toDateString())
        ->whereDate('goods_receipt_items.expired_at', '>=', now()->toDateString())
        ->count(),
];

$customerReturnItems = DB::table('return_order_items')
    ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
    ->where('return_orders.return_number', 'like', 'MATRIX-CR-%');
$supplierReturnItems = DB::table('return_order_items')
    ->join('return_orders', 'return_orders.id', '=', 'return_order_items.return_order_id')
    ->where('return_orders.return_number', 'like', 'MATRIX-SR-%');
$opnameItems = DB::table('stock_opname_items')
    ->join('stock_opnames', 'stock_opnames.id', '=', 'stock_opname_items.stock_opname_id')
    ->where('stock_opnames.notes', 'like', 'MATRIX-OPNAME-%');

$documentColumns = [
    'purchase_requests' => 'request_number',
    'purchase_orders' => 'purchase_number',
    'goods_receipts' => 'receipt_number',
    'supplier_invoices' => 'invoice_number',
    'supplier_payments' => 'payment_number',
    'sales' => 'sale_number',
    'return_orders' => 'return_number',
    'warehouse_transfers' => 'transfer_number',
];
$duplicateDocumentCount = 0;
foreach ($documentColumns as $table => $column) {
    $duplicateDocumentCount += DB::query()->fromSub(
        DB::table($table)->select($column)->whereNotNull($column)->groupBy($column)->havingRaw('COUNT(*) > 1'),
        'duplicates'
    )->count();
}

$ledgerMismatchCount = DB::table('medicine_stocks as stocks')
    ->leftJoin('stock_movements as movements', 'movements.medicine_stock_id', '=', 'stocks.id')
    ->select('stocks.id', 'stocks.quantity', DB::raw('COALESCE(SUM(movements.quantity_change), 0) AS ledger_quantity'))
    ->groupBy('stocks.id', 'stocks.quantity')
    ->havingRaw('ABS(CAST(stocks.quantity AS DECIMAL(18,2)) - COALESCE(SUM(movements.quantity_change), 0)) > 0.001')
    ->count();

$result = [
    'generated_at' => now()->toISOString(),
    'matrix_counts' => $matrixCounts + ['generated_business_records' => array_sum($matrixCounts) - $matrixCounts['sales_invoices']],
    'master_variants' => [
        'suppliers' => DB::table('suppliers')->where('code', 'like', 'MATRIX-SUP-%')->count(),
        'warehouses' => DB::table('warehouses')->where('code', 'like', 'MATRIX-WH-%')->count(),
        'patients' => DB::table('patients')->where('patient_number', 'like', 'MATRIX-CUST-%')->count(),
        'customer_types' => DB::table('customer_types')->where('code', 'like', 'MATRIX-%')->count(),
        'products' => DB::table('medicines')->where('code', 'like', 'MATRIX-%')->count(),
    ],
    'status_distribution' => [
        'purchase_requests' => $grouped(DB::table('purchase_requests')->where('request_number', 'like', 'MATRIX-PR-%'), 'status'),
        'purchase_orders' => $grouped(DB::table('purchase_orders')->where('purchase_number', 'like', 'MATRIX-PO-%'), 'status'),
        'supplier_invoices' => $grouped(DB::table('supplier_invoices')->where('invoice_number', 'like', 'MATRIX-INV-%'), 'status'),
        'supplier_payments' => $grouped(DB::table('supplier_payments')->where('payment_number', 'like', 'MATRIX-PAY-%'), 'status'),
        'sales' => $grouped($matrixSales(), 'status'),
        'sales_payment_methods' => $grouped($matrixSales(), 'payment_method'),
        'supplier_returns' => $grouped(DB::table('return_orders')->where('return_number', 'like', 'MATRIX-SR-%'), 'status'),
        'customer_returns' => $grouped(DB::table('return_orders')->where('return_number', 'like', 'MATRIX-CR-%'), 'status'),
        'stock_adjustments' => $grouped(DB::table('stock_movements')->where('reference_number', 'like', 'MATRIX-ADJ-%'), 'movement_type'),
    ],
    'scenario_distribution' => [
        'receiving' => $receiptVariation,
        'credit_notes' => [
            'partial' => DB::table('return_orders')->where('return_number', 'like', 'MATRIX-SR-%')->whereColumn('credit_note_amount', '<', 'subtotal')->count(),
            'full' => DB::table('return_orders')->where('return_number', 'like', 'MATRIX-SR-%')->whereColumn('credit_note_amount', '>=', 'subtotal')->count(),
        ],
        'supplier_return_reasons' => $grouped(clone $supplierReturnItems, 'reason_code'),
        'customer_return_disposition' => $grouped(clone $customerReturnItems, 'inspection_result'),
        'stock_opname' => [
            'minus' => (clone $opnameItems)->where('difference_quantity', '<', 0)->count(),
            'match' => (clone $opnameItems)->where('difference_quantity', 0)->count(),
            'plus' => (clone $opnameItems)->where('difference_quantity', '>', 0)->count(),
        ],
    ],
    'system_totals' => [
        'sales' => DB::table('sales')->count(),
        'sale_items' => DB::table('sale_items')->count(),
        'stock_snapshots' => DB::table('medicine_stocks')->count(),
        'stock_movements' => DB::table('stock_movements')->count(),
        'financial_records' => DB::table('financial_records')->count(),
        'audit_logs' => DB::table('audit_logs')->count(),
        'approval_requests' => DB::table('approval_requests')->count(),
        'database_size_bytes' => DB::selectOne('SELECT SUM(data_length + index_length) AS size FROM information_schema.tables WHERE table_schema = DATABASE()')->size ?? null,
    ],
    'integrity' => [
        'negative_stocks' => DB::table('medicine_stocks')->where('quantity', '<', 0)->count(),
        'ledger_mismatches' => $ledgerMismatchCount,
        'duplicate_documents' => $duplicateDocumentCount,
        'pending_approvals' => DB::table('approval_requests')->where('status', 'pending')->count(),
        'queued_jobs' => DB::table('jobs')->count(),
        'failed_jobs' => DB::table('failed_jobs')->count(),
    ],
];

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
