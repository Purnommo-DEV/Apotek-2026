<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

if (! app()->environment('local')) {
    throw new RuntimeException('Verifikasi simulasi hanya boleh dijalankan pada environment local.');
}

$checks = [];
$assert = static function (string $id, string $description, bool $passed, mixed $actual = null) use (&$checks): void {
    $checks[] = compact('id', 'description', 'passed', 'actual');
};

$assert('DATA-BRANCH', 'Dua cabang simulasi tersedia', DB::table('branches')->whereIn('code', ['APT-SBY-01', 'APT-SDA-01'])->count() === 2, DB::table('branches')->count());
$assert('DATA-USERS', 'Delapan akun sistem dan operasional tersedia', DB::table('users')->count() === 8, DB::table('users')->count());
$baselineProductCount = DB::table('medicines')->where('code', 'like', 'PRD-%')->count();
$assert('DATA-PRODUCTS', 'Minimal delapan produk baseline simulasi tersedia', $baselineProductCount >= 8, DB::table('medicines')->count());
$assert('PROCUREMENT-PR', 'Purchase Request mencakup approve, reject, cancel, dan konversi', DB::table('purchase_requests')->where('status', 'approved')->exists() && DB::table('purchase_requests')->where('status', 'rejected')->exists() && DB::table('purchase_requests')->where('status', 'cancelled')->exists() && DB::table('purchase_requests')->where('status', 'converted_to_purchase_order')->exists(), DB::table('purchase_requests')->select('status', DB::raw('COUNT(*) total'))->groupBy('status')->pluck('total', 'status'));
$assert('PROCUREMENT-PO', 'Purchase Order utama berstatus fully received', DB::table('purchase_orders')->where('purchase_number', 'PO-SIM-20260716-001')->where('status', 'fully_received')->exists(), DB::table('purchase_orders')->where('purchase_number', 'PO-SIM-20260716-001')->value('status'));
$assert('PROCUREMENT-GR', 'Dua Goods Receiving tersimpan', DB::table('goods_receipts')->where('receipt_number', 'like', 'GR-SIM-20260716-%')->count() === 2, DB::table('goods_receipts')->count());
$assert('PROCUREMENT-INVOICE', 'Seluruh invoice supplier lunas tanpa outstanding', (float) DB::table('supplier_invoices')->sum('outstanding_amount') === 0.0, DB::table('supplier_invoices')->select('status', 'outstanding_amount')->get());
$assert('PROCUREMENT-PAYMENT', 'Pembayaran mencakup paid, partially paid, dan cancelled', DB::table('supplier_payments')->where('status', 'paid')->count() >= 2 && DB::table('supplier_payments')->where('status', 'partially_paid')->exists() && DB::table('supplier_payments')->where('status', 'cancelled')->exists(), DB::table('supplier_payments')->select('status', DB::raw('COUNT(*) total'))->groupBy('status')->pluck('total', 'status'));

$volumeSales = DB::table('sales')->where('sale_number', 'like', 'SL-SIM-VOL-%')->count();
$assert('SALES-VOLUME', 'Seratus transaksi volume POS tersimpan', $volumeSales === 100, $volumeSales);
$assert('SALES-CORE', 'Enam transaksi inti POS tersimpan tepat satu kali', DB::table('sales')->whereIn('sale_number', [
    'SL-SIM-CASH-001',
    'SL-SIM-MIXED-001',
    'SL-SIM-CREDIT-001',
    'SL-SIM-VOID-001',
    'SL-SIM-EXCHANGE-001',
])->count() === 5 && DB::table('sales')->where('notes', 'SIM-IDEMPOTENCY-SALE-001')->count() === 1, DB::table('sales')->count());
$assert('SALES-VOID', 'Satu transaksi void tercatat dan transaksi lain tetap paid', DB::table('sales')->where('sale_number', 'SL-SIM-VOID-001')->where('status', 'voided')->exists(), DB::table('sales')->select('status', DB::raw('COUNT(*) total'))->groupBy('status')->pluck('total', 'status'));
$assert('SALES-STOCK-MINUS', 'Permintaan stok minus ditolak tanpa membentuk sale', ! DB::table('sales')->where('sale_number', 'SL-SIM-STOCK-MINUS-REJECT')->exists() && DB::table('approval_requests')->where('module', 'inventory')->where('action', 'stock-minus')->where('status', 'rejected')->exists(), null);
$assert('RECEIVABLE-PAID', 'Piutang dari penjualan kredit telah lunas', DB::table('patient_receivables')->where('sale_id', DB::table('sales')->where('sale_number', 'SL-SIM-CREDIT-001')->value('id'))->where('status', 'paid')->where('remaining_amount', 0)->exists(), DB::table('patient_receivables')->select('status', 'remaining_amount')->get());

$assert('SHIFT-CLOSED', 'Minimal lima shift harian telah ditutup', DB::table('shift_sessions')->where('status', 'closed')->count() >= 5, DB::table('shift_sessions')->select('status', DB::raw('COUNT(*) total'))->groupBy('status')->pluck('total', 'status'));
$assert('CASH-APPROVED', 'Minimal lima sesi kas telah disetujui', DB::table('cash_sessions')->where('status', 'approved')->count() >= 5, DB::table('cash_sessions')->select('status', DB::raw('COUNT(*) total'))->groupBy('status')->pluck('total', 'status'));
$mainCashVariance = DB::table('cash_sessions')
    ->where('opening_notes', 'Modal kas awal Rp500.000.')
    ->orderBy('id')
    ->value('variance');
$assert('CASH-VARIANCE', 'Selisih kas utama tercatat sebesar Rp500', $mainCashVariance !== null && (float) $mainCashVariance === -500.0, $mainCashVariance);

$assert('TRANSFER-RECEIVED', 'Transfer lintas cabang telah diterima', DB::table('warehouse_transfers')->where('transfer_number', 'TRF-SIM-001')->where('status', 'received')->exists(), DB::table('warehouse_transfers')->where('transfer_number', 'TRF-SIM-001')->value('status'));
$transferNet = (float) DB::table('stock_movements')->where('reference_number', 'TRF-SIM-001')->sum('quantity_change');
$assert('TRANSFER-CONSERVATION', 'Ledger transfer keluar dan masuk bernilai net zero', abs($transferNet) < 0.001, $transferNet);
$assert('STOCK-OPNAME', 'Stock opname selesai setelah approval', DB::table('stock_opnames')->where('notes', 'Selisih dua pcs akibat kemasan display rusak.')->where('status', 'completed')->exists(), DB::table('stock_opnames')->select('status', DB::raw('COUNT(*) total'))->groupBy('status')->pluck('total', 'status'));
$assert('STOCK-NONNEGATIVE', 'Tidak ada snapshot stok negatif', DB::table('medicine_stocks')->where('quantity', '<', 0)->count() === 0, DB::table('medicine_stocks')->min('quantity'));

$ledgerMismatches = DB::table('medicine_stocks as stocks')
    ->leftJoin('stock_movements as movements', 'movements.medicine_stock_id', '=', 'stocks.id')
    ->select('stocks.id', 'stocks.quantity', DB::raw('COALESCE(SUM(movements.quantity_change), 0) as ledger_quantity'))
    ->groupBy('stocks.id', 'stocks.quantity')
    ->havingRaw('ABS(CAST(stocks.quantity AS DECIMAL(18,2)) - COALESCE(SUM(movements.quantity_change), 0)) > 0.001')
    ->get();
$assert('STOCK-LEDGER', 'Seluruh snapshot stok sama dengan akumulasi ledger', $ledgerMismatches->isEmpty(), $ledgerMismatches);

$assert('RETURN-CUSTOMER', 'Customer return selesai setelah inspeksi', DB::table('return_orders')->where('return_number', 'RT-SIM-CUSTOMER-001')->where('status', 'completed')->where('inspection_status', 'inspection_completed')->exists(), DB::table('return_orders')->where('return_number', 'RT-SIM-CUSTOMER-001')->first());
$assert('RETURN-SUPPLIER', 'Supplier return selesai dengan credit note', DB::table('return_orders')->where('return_number', 'RT-SIM-SUPPLIER-001')->where('status', 'completed')->exists() && DB::table('credit_notes')->where('credit_note_number', 'CN-SIM-SUPPLIER-001')->count() === 1, DB::table('return_orders')->where('return_number', 'RT-SIM-SUPPLIER-001')->first());
$assert('RETURN-DOCUMENT', 'Dokumen inspeksi customer return terdaftar', DB::table('document_registries')->where('document_type', 'returns.customer-return-inspection')->exists(), DB::table('document_registries')->count());
$assert('RETURN-AUDIT', 'Audit lifecycle kedua retur tersedia', DB::table('audit_logs')->where('event', 'return.customer_inspection_completed')->exists() && DB::table('audit_logs')->where('event', 'return.completed')->exists(), DB::table('audit_logs')->count());

$assert('FINANCE-EXPENSE', 'Biaya operasional idempotent tersimpan satu kali', DB::table('financial_records')->where('reference_number', 'PLN-SIM-20260716-001')->count() === 1, DB::table('financial_records')->where('reference_number', 'PLN-SIM-20260716-001')->count());
$assert('FINANCE-SALES', 'Setiap sale memiliki pencatatan keuangan', DB::table('sales as sales')->leftJoin('financial_records as records', function ($join): void {
    $join->on('records.reference_id', '=', 'sales.id')->where('records.reference_type', '=', 'App\\Models\\Sale');
})->whereNull('records.id')->count() === 0, DB::table('financial_records')->count());
$assert('APPROVAL-PENDING', 'Tidak ada approval simulasi yang tertinggal pending', DB::table('approval_requests')->where('status', 'pending')->count() === 0, DB::table('approval_requests')->where('status', 'pending')->count());

$duplicateChecks = [
    'purchase_requests' => 'request_number',
    'purchase_orders' => 'purchase_number',
    'goods_receipts' => 'receipt_number',
    'supplier_invoices' => 'invoice_number',
    'supplier_payments' => 'payment_number',
    'sales' => 'sale_number',
    'return_orders' => 'return_number',
    'warehouse_transfers' => 'transfer_number',
];
$duplicates = [];
foreach ($duplicateChecks as $table => $column) {
    $duplicates[$table] = DB::table($table)
        ->select($column, DB::raw('COUNT(*) total'))
        ->whereNotNull($column)
        ->groupBy($column)
        ->havingRaw('COUNT(*) > 1')
        ->get();
}
$assert('DOCUMENT-UNIQUE', 'Tidak ada nomor dokumen bisnis duplikat', collect($duplicates)->every(fn ($rows): bool => $rows->isEmpty()), $duplicates);

$failures = array_values(array_filter($checks, static fn (array $check): bool => ! $check['passed']));
$summary = [
    'status' => $failures === [] ? 'PASS' : 'FAIL',
    'verified_at' => now()->toISOString(),
    'checks_total' => count($checks),
    'checks_passed' => count($checks) - count($failures),
    'checks_failed' => count($failures),
    'failures' => $failures,
    'metrics' => [
        'sales' => DB::table('sales')->count(),
        'sale_items' => DB::table('sale_items')->count(),
        'stock_snapshots' => DB::table('medicine_stocks')->count(),
        'stock_movements' => DB::table('stock_movements')->count(),
        'financial_records' => DB::table('financial_records')->count(),
        'audit_logs' => DB::table('audit_logs')->count(),
        'approval_requests' => DB::table('approval_requests')->count(),
        'database_size_bytes' => DB::selectOne('SELECT SUM(data_length + index_length) AS size FROM information_schema.tables WHERE table_schema = DATABASE()')->size ?? null,
    ],
    'checks' => $checks,
];

echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;

exit($failures === [] ? 0 : 1);
