<?php

declare(strict_types=1);

use App\Enums\CashSessionStatus;
use App\Enums\PurchaseRequestPriority;
use App\Enums\SalePaymentMethod;
use App\Enums\ShiftSessionStatus;
use App\Enums\StockMovementType;
use App\Enums\SupplierInvoiceStatus;
use App\Enums\SupplierPaymentStatus;
use App\Enums\TaxClass;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\StockOpname;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\PurchaseService;
use App\Services\Master\StockService;
use App\Services\Master\SupplierInvoiceService;
use App\Services\Master\SupplierPaymentService;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

set_time_limit(0);

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

if (config('database.default') !== 'mysql') {
    throw new RuntimeException('MySQL connection is required for the focused chaos harness.');
}

$databaseName = 'apotek_v22_chaos_'.now()->format('Ymd_His').'_'.bin2hex(random_bytes(3));
$adminPdo = DB::connection('mysql')->getPdo();
$workerPath = __DIR__.'/erp_con_patch_worker.php';
$report = [
    'database' => $databaseName,
    'started_at' => now()->toISOString(),
    'phases' => [],
    'integrity' => [],
    'failures' => [],
];

/** @return array<string, string> */
function chaosWorkerEnvironment(string $databaseName): array
{
    $environment = array_map(static fn (mixed $value): string => (string) $value, getenv());
    $environment['APP_ENV'] = 'testing';
    $environment['DB_CONNECTION'] = 'mysql';
    $environment['DB_DATABASE'] = $databaseName;
    $environment['CACHE_STORE'] = 'array';
    $environment['SESSION_DRIVER'] = 'array';
    $environment['QUEUE_CONNECTION'] = 'sync';
    $environment['MAIL_MAILER'] = 'array';
    $environment['LOG_CHANNEL'] = 'stderr';

    return $environment;
}

/**
 * @param  array<int, array{scenario: string, iterations: int, payload: array<string, mixed>}>  $operations
 * @return array<int, array<string, mixed>>
 */
function runChaosWorkers(string $workerPath, string $databaseName, int $actorId, array $operations): array
{
    $startAt = microtime(true) + 5.0;
    $processes = [];
    $environment = chaosWorkerEnvironment($databaseName);

    foreach ($operations as $worker => $operation) {
        $configuration = base64_encode(json_encode([
            'scenario' => $operation['scenario'],
            'worker_index' => $worker,
            'iterations' => $operation['iterations'],
            'start_at' => $startAt,
            'actor_id' => $actorId,
            'payload' => $operation['payload'],
        ], JSON_THROW_ON_ERROR));
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, $workerPath, $configuration],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            dirname(__DIR__, 2),
            $environment,
            ['bypass_shell' => true]
        );

        if (! is_resource($process)) {
            throw new RuntimeException('Failed to start chaos worker '.$worker.'.');
        }

        fclose($pipes[0]);
        $processes[] = compact('process', 'pipes', 'worker', 'operation');
    }

    $results = [];
    foreach ($processes as $entry) {
        $stdout = stream_get_contents($entry['pipes'][1]);
        $stderr = stream_get_contents($entry['pipes'][2]);
        fclose($entry['pipes'][1]);
        fclose($entry['pipes'][2]);
        $status = proc_get_status($entry['process']);
        $exitCode = proc_close($entry['process']);
        if ($exitCode === -1 && ($status['running'] ?? false) === false) {
            $exitCode = (int) ($status['exitcode'] ?? -1);
        }

        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', trim((string) $stdout)) ?: [])));
        $decoded = $lines === [] ? null : json_decode((string) end($lines), true);
        if ($exitCode !== 0 || ! is_array($decoded)) {
            $results[] = [
                'worker' => $entry['worker'],
                'scenario' => $entry['operation']['scenario'],
                'success' => 0,
                'controlled' => 0,
                'controlled_errors' => [],
                'unhandled' => [[
                    'class' => 'WorkerProcessFailure',
                    'code' => $exitCode,
                    'message' => trim((string) $stderr).' '.trim((string) $stdout),
                ]],
                'result_ids' => [],
                'numbers' => [],
                'latencies_ms' => [],
            ];

            continue;
        }

        $results[] = $decoded;
    }

    return $results;
}

/**
 * @param  array<int, array<string, mixed>>  $workers
 * @return array<string, mixed>
 */
function summarizeChaosPhase(string $name, array $workers, float $durationSeconds): array
{
    $latencies = collect($workers)->flatMap(fn (array $worker): array => $worker['latencies_ms'] ?? [])->sort()->values();
    $resultIds = collect($workers)->flatMap(fn (array $worker): array => $worker['result_ids'] ?? [])->filter(fn (mixed $id): bool => $id !== null)->values();
    $controlledErrors = collect($workers)->flatMap(fn (array $worker): array => $worker['controlled_errors'] ?? [])->values();
    $unhandled = collect($workers)->flatMap(fn (array $worker): array => $worker['unhandled'] ?? [])->values();
    $percentile = static function (float $value) use ($latencies): float {
        if ($latencies->isEmpty()) {
            return 0.0;
        }

        return (float) $latencies[max((int) ceil(($value / 100) * $latencies->count()) - 1, 0)];
    };

    return [
        'name' => $name,
        'attempts' => collect($workers)->sum(
            fn (array $worker): int => (int) ($worker['success'] ?? 0)
                + (int) ($worker['controlled'] ?? 0)
                + count($worker['unhandled'] ?? [])
        ),
        'success' => collect($workers)->sum('success'),
        'controlled' => collect($workers)->sum('controlled'),
        'controlled_errors' => $controlledErrors->all(),
        'unhandled_count' => $unhandled->count(),
        'unhandled' => $unhandled->all(),
        'unique_result_ids' => $resultIds->unique()->count(),
        'duration_seconds' => round($durationSeconds, 3),
        'throughput_per_second' => $durationSeconds > 0 ? round($latencies->count() / $durationSeconds, 2) : 0,
        'latency_ms' => [
            'p50' => $percentile(50),
            'p95' => $percentile(95),
            'max' => $latencies->isEmpty() ? 0 : (float) $latencies->last(),
        ],
    ];
}

/**
 * @param  array<int, array{scenario: string, iterations: int, payload: array<string, mixed>}>  $operations
 * @return array<string, mixed>
 */
function executeChaosPhase(
    string $name,
    string $workerPath,
    string $databaseName,
    User $actor,
    array $operations
): array {
    $attempts = collect($operations)->sum('iterations');
    echo '[RUN] '.$name.' ('.$attempts.' attempts)'.PHP_EOL;
    $startedAt = microtime(true);
    $workers = runChaosWorkers($workerPath, $databaseName, (int) $actor->id, $operations);
    $summary = summarizeChaosPhase($name, $workers, microtime(true) - $startedAt);
    echo '[DONE] '.$name.' success='.$summary['success'].' controlled='.$summary['controlled'].' unhandled='.$summary['unhandled_count'].PHP_EOL;

    return $summary;
}

/** @param array<string, mixed> $phase */
function requireChaosPhase(array &$report, array $phase, int $attempts, int $success, int $controlled = 0): void
{
    $report['phases'][] = $phase;
    if ($phase['attempts'] !== $attempts
        || $phase['success'] !== $success
        || $phase['controlled'] !== $controlled
        || $phase['unhandled_count'] !== 0) {
        $report['failures'][] = $phase['name'].' result mismatch.';
    }
}

try {
    $adminPdo->exec('CREATE DATABASE `'.$databaseName.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => $databaseName,
    ]);
    DB::purge('mysql');
    DB::reconnect('mysql');

    Artisan::call('migrate', ['--force' => true]);
    Artisan::call('db:seed', ['--class' => PermissionSeeder::class, '--force' => true]);
    Artisan::call('db:seed', ['--class' => RoleSeeder::class, '--force' => true]);
    Artisan::call('db:seed', ['--class' => BusinessAdjustmentSeeder::class, '--force' => true]);

    $actor = User::factory()->create();
    $actor->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
    $actor->load('roles.permissions');

    $branch = Branch::factory()->create();
    $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
    $unit = MedicineUnit::factory()->create();
    $supplier = Supplier::factory()->create();

    $adjustmentMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'selling_price' => 10000,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $adjustmentStock = MedicineStock::factory()->create([
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouse->id,
        'medicine_id' => $adjustmentMedicine->id,
        'batch_number' => 'CHAOS-ADJUST-SALE',
        'expired_at' => now()->addYear()->toDateString(),
        'quantity' => 10,
    ]);
    $phase = executeChaosPhase('Adjustment concurrent with sales', $workerPath, $databaseName, $actor, [
        [
            'scenario' => 'stock_adjustment',
            'iterations' => 1,
            'payload' => [
                'key_prefix' => 'chaos-adjust-sale',
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'medicine_id' => $adjustmentMedicine->id,
                'batch_number' => $adjustmentStock->batch_number,
                'expired_at' => $adjustmentStock->expired_at?->toDateString(),
                'received_at' => now()->toDateString(),
                'movement_type' => StockMovementType::AdjustmentIn->value,
                'quantity' => 1,
                'unit_id' => $unit->id,
                'reference_number' => 'CHAOS-ADJUST-SALE',
                'notes' => 'Adjustment bersamaan dengan sales.',
            ],
        ],
        [
            'scenario' => 'sale_create',
            'iterations' => 1,
            'payload' => [
                'key_mode' => 'same',
                'idempotency_key' => 'chaos-sale-adjust-command',
                'branch_id' => $branch->id,
                'sale_number' => 'CHAOS-SALE-ADJUST-001',
                'sale_date' => now()->toDateTimeString(),
                'transaction_type' => 'non_prescription',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 10000,
                'notes' => 'Sales bersamaan dengan adjustment.',
                'items' => [[
                    'medicine_id' => $adjustmentMedicine->id,
                    'unit_id' => $unit->id,
                    'quantity' => 1,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                ]],
            ],
        ],
    ]);
    requireChaosPhase($report, $phase, 2, 2);
    if ((float) $adjustmentStock->refresh()->quantity !== 10.0) {
        $report['failures'][] = 'Adjustment concurrent with sales produced an inventory mismatch.';
    }

    $purchaseService = app(PurchaseService::class);
    $createPurchase = static function (
        Medicine $medicine,
        string $key,
        string $batch,
        float $quantity = 5
    ) use ($purchaseService, $actor, $branch, $supplier, $unit): PurchaseOrder {
        return $purchaseService->create([
            'idempotency_key' => $key,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => null,
            'purchase_date' => now()->toDateString(),
            'notes' => 'Focused chaos purchase fixture.',
            'items' => [[
                'medicine_id' => $medicine->id,
                'unit_id' => $unit->id,
                'batch_number' => $batch,
                'expired_at' => now()->addYear()->toDateString(),
                'quantity' => $quantity,
                'unit_price' => 10000,
                'discount_percent' => 0,
            ]],
        ], $actor);
    };
    $receivePayload = static function (PurchaseOrder $purchase): array {
        $item = $purchase->items()->firstOrFail();

        return [
            'receipt_date' => now()->toDateString(),
            'check_product_match' => true,
            'check_qty_match' => true,
            'check_batch_match' => true,
            'check_expired_match' => true,
            'check_packaging_good' => true,
            'check_not_damaged' => true,
            'items' => [[
                'purchase_order_item_id' => $item->id,
                'received_quantity' => (float) $item->quantity,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at?->toDateString(),
                'item_condition' => 'good',
            ]],
            'notes' => 'Focused chaos receiving.',
        ];
    };

    $receivingMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'purchase_price' => 10000,
        'selling_price' => 15000,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $receivingStock = MedicineStock::factory()->create([
        'branch_id' => $branch->id,
        'warehouse_id' => null,
        'medicine_id' => $receivingMedicine->id,
        'batch_number' => 'CHAOS-SALE-RECEIVE',
        'expired_at' => now()->addYear()->toDateString(),
        'quantity' => 5,
    ]);
    $receivingPurchase = $createPurchase(
        $receivingMedicine,
        'chaos-sale-receiving-fixture',
        'CHAOS-SALE-RECEIVE'
    );
    $phase = executeChaosPhase('Sales concurrent with receiving', $workerPath, $databaseName, $actor, [
        [
            'scenario' => 'sale_create',
            'iterations' => 1,
            'payload' => [
                'key_mode' => 'same',
                'idempotency_key' => 'chaos-sale-receive-command',
                'branch_id' => $branch->id,
                'sale_number' => 'CHAOS-SALE-RECEIVE-001',
                'sale_date' => now()->toDateTimeString(),
                'transaction_type' => 'non_prescription',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 45000,
                'notes' => 'Sales bersamaan dengan receiving.',
                'items' => [[
                    'medicine_id' => $receivingMedicine->id,
                    'unit_id' => $unit->id,
                    'quantity' => 3,
                    'unit_price' => 15000,
                    'discount_percent' => 0,
                ]],
            ],
        ],
        [
            'scenario' => 'purchase_receive',
            'iterations' => 1,
            'payload' => [
                'purchase_order_id' => $receivingPurchase->id,
                'key_prefix' => 'chaos-receive-sale-command',
                'data' => $receivePayload($receivingPurchase),
            ],
        ],
    ]);
    requireChaosPhase($report, $phase, 2, 2);
    if ((float) $receivingStock->refresh()->quantity !== 7.0
        || $receivingPurchase->goodsReceipts()->count() !== 1) {
        $report['failures'][] = 'Sales concurrent with receiving produced an inventory mismatch.';
    }

    $destinationWarehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
    $transferMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $transferStock = MedicineStock::factory()->create([
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouse->id,
        'medicine_id' => $transferMedicine->id,
        'batch_number' => 'CHAOS-TRANSFER-OPNAME',
        'expired_at' => now()->addYear()->toDateString(),
        'quantity' => 10,
    ]);
    $phase = executeChaosPhase('Transfer concurrent with stock opname', $workerPath, $databaseName, $actor, [
        [
            'scenario' => 'warehouse_transfer_lifecycle',
            'iterations' => 1,
            'payload' => [
                'data' => [
                    'transfer_number' => 'CHAOS-TRANSFER-OPNAME-001',
                    'source_warehouse_id' => $warehouse->id,
                    'destination_warehouse_id' => $destinationWarehouse->id,
                    'requested_at' => now()->toDateTimeString(),
                    'notes' => 'Transfer bersamaan dengan stock opname.',
                    'items' => [[
                        'source_stock_id' => $transferStock->id,
                        'unit_id' => $unit->id,
                        'requested_quantity' => 5,
                        'notes' => 'Lima unit dipindahkan saat hitung fisik.',
                    ]],
                ],
            ],
        ],
        [
            'scenario' => 'stock_opname',
            'iterations' => 1,
            'payload' => [
                'data' => [
                    'idempotency_key' => 'chaos-transfer-opname-command',
                    'medicine_stock_id' => $transferStock->id,
                    'counted_quantity' => 5,
                    'unit_id' => $unit->id,
                    'opname_date' => now()->toDateString(),
                    'notes' => 'Hitung fisik bersamaan dengan transfer gudang.',
                ],
            ],
        ],
    ]);
    requireChaosPhase($report, $phase, 2, 2);
    $destinationQuantity = (float) MedicineStock::query()
        ->where('warehouse_id', $destinationWarehouse->id)
        ->where('medicine_id', $transferMedicine->id)
        ->where('batch_number', $transferStock->batch_number)
        ->sum('quantity');
    if ((float) $transferStock->refresh()->quantity !== 5.0 || $destinationQuantity !== 5.0) {
        $report['failures'][] = 'Transfer concurrent with stock opname violated stock conservation.';
    }
    $opname = StockOpname::query()
        ->where('notes', 'Hitung fisik bersamaan dengan transfer gudang.')
        ->firstOrFail();
    $pendingApproval = ApprovalRequest::query()
        ->where('approvable_type', StockOpname::class)
        ->where('approvable_id', $opname->id)
        ->where('status', 'pending')
        ->first();
    if ($pendingApproval !== null) {
        try {
            app(StockService::class)->approveAdjustmentRequest(
                $pendingApproval,
                $actor,
                'Stale snapshot harus ditolak setelah transfer.'
            );
            $report['failures'][] = 'Stale stock opname snapshot was approved after concurrent transfer.';
        } catch (ValidationException) {
            DB::transaction(function () use ($pendingApproval, $opname, $actor): void {
                $pendingApproval->forceFill([
                    'status' => 'rejected',
                    'approved_by' => $actor->id,
                    'approved_at' => now(),
                    'approval_notes' => 'Snapshot berubah selama transfer; lakukan recount.',
                ])->save();
                $opname->forceFill([
                    'status' => 'cancelled',
                    'completed_at' => now(),
                ])->save();
            });
            $report['transfer_opname_resolution'] = 'stale snapshot rejected and closed for recount';
        }
    } else {
        $report['transfer_opname_resolution'] = 'transfer committed before snapshot; opname completed against quantity 5';
    }

    $paymentMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'purchase_price' => 10000,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $paymentPurchase = $createPurchase(
        $paymentMedicine,
        'chaos-payment-closing-fixture',
        'CHAOS-PAYMENT-CLOSE'
    );
    $paymentPurchase = $purchaseService->receive(
        $paymentPurchase,
        $receivePayload($paymentPurchase) + ['idempotency_key' => 'chaos-payment-closing-receive'],
        $actor
    );
    $paymentReceipt = $paymentPurchase->goodsReceipts()->latest('id')->firstOrFail();
    $paymentReceiptItem = $paymentReceipt->items()->firstOrFail();
    $invoiceService = app(SupplierInvoiceService::class);
    $invoice = $invoiceService->create([
        'invoice_number' => 'CHAOS-INVOICE-CLOSE-001',
        'goods_receipt_id' => $paymentReceipt->id,
        'invoice_date' => now()->toDateString(),
        'due_date' => now()->addDays(30)->toDateString(),
        'other_cost' => 0,
        'notes' => 'Invoice untuk payment concurrent closing.',
        'items' => [[
            'goods_receipt_item_id' => $paymentReceiptItem->id,
            'invoice_quantity' => (float) $paymentReceiptItem->received_quantity,
        ]],
    ], $actor);
    $invoice = $invoiceService->register($invoice, $actor, 'Invoice diregistrasi.');
    $invoice = $invoiceService->verify($invoice, $actor, 'Invoice diverifikasi.');
    $invoice = $invoiceService->markAwaitingPayment($invoice, $actor, 'Invoice siap dibayar.');
    $paymentService = app(SupplierPaymentService::class);
    $payment = $paymentService->create([
        'payment_number' => 'CHAOS-PAYMENT-CLOSE-001',
        'supplier_invoice_id' => $invoice->id,
        'payment_date' => now()->toDateString(),
        'amount' => (float) $invoice->outstanding_amount,
        'payment_method' => 'cash',
        'reference_number' => 'CHAOS-PAYMENT-CLOSE-REF',
        'notes' => 'Pembayaran bersamaan dengan closing.',
    ], $actor);
    $payment = $paymentService->verify($payment, $actor, 'Pembayaran diverifikasi.');

    $shift = Shift::factory()->create([
        'code' => 'CHAOS-CLOSE',
        'name' => 'Chaos Closing Shift',
    ]);
    $shiftSession = ShiftSession::factory()->create([
        'branch_id' => $branch->id,
        'shift_id' => $shift->id,
        'user_id' => $actor->id,
        'shift_date' => now()->toDateString(),
        'status' => ShiftSessionStatus::Open,
    ]);
    $cashSession = CashSession::factory()->create([
        'branch_id' => $branch->id,
        'shift_session_id' => $shiftSession->id,
        'opened_by' => $actor->id,
        'cash_date' => now()->toDateString(),
        'opening_cash' => 500000,
        'status' => CashSessionStatus::Open,
        'opened_at' => now()->subHour(),
    ]);
    $phase = executeChaosPhase('Payment concurrent with cash closing', $workerPath, $databaseName, $actor, [
        [
            'scenario' => 'supplier_payment_settle',
            'iterations' => 1,
            'payload' => ['supplier_payment_id' => $payment->id],
        ],
        [
            'scenario' => 'cash_close',
            'iterations' => 1,
            'payload' => [
                'cash_session_id' => $cashSession->id,
                'data' => [
                    'expected_cash' => 550000,
                    'actual_cash' => 550000,
                    'closing_notes' => 'Closing bersamaan dengan settlement supplier.',
                ],
            ],
        ],
    ]);
    requireChaosPhase($report, $phase, 2, 2);
    if ($payment->refresh()->status !== SupplierPaymentStatus::Paid
        || $invoice->refresh()->status !== SupplierInvoiceStatus::Paid
        || $cashSession->refresh()->status !== CashSessionStatus::PendingApproval) {
        $report['failures'][] = 'Payment concurrent with cash closing did not finish consistently.';
    }

    $loadMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $requestPayload = [
        'key_prefix' => 'chaos-dashboard-pr',
        'request_number' => null,
        'request_date' => now()->toDateString(),
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouse->id,
        'priority' => PurchaseRequestPriority::Normal->value,
        'estimated_needed_date' => now()->addWeek()->toDateString(),
        'notes' => 'Transaksi berjalan selama dashboard dibuka.',
        'items' => [[
            'medicine_id' => $loadMedicine->id,
            'unit_id' => $unit->id,
            'requested_quantity' => 1,
            'notes' => 'Dashboard concurrency load.',
        ]],
    ];
    $dashboardOperations = [];
    for ($worker = 0; $worker < 10; $worker++) {
        $dashboardOperations[] = [
            'scenario' => 'purchase_request_create',
            'iterations' => 50,
            'payload' => $requestPayload,
        ];
    }
    $dashboardOperations[] = [
        'scenario' => 'dashboard_render',
        'iterations' => 20,
        'payload' => [],
    ];
    $phase = executeChaosPhase(
        'Dashboard during 500 transactions',
        $workerPath,
        $databaseName,
        $actor,
        $dashboardOperations
    );
    requireChaosPhase($report, $phase, 520, 520);
    if (DB::table('purchase_requests')->where('notes', 'Transaksi berjalan selama dashboard dibuka.')->count() !== 500) {
        $report['failures'][] = 'Dashboard concurrency phase did not persist exactly 500 transactions.';
    }

    $reportOperations = [];
    for ($worker = 0; $worker < 10; $worker++) {
        $reportOperations[] = [
            'scenario' => 'operational_expense_unique',
            'iterations' => 10,
            'payload' => [
                'key_prefix' => 'chaos-report-expense',
                'branch_id' => $branch->id,
                'transaction_date' => now()->toDateString(),
                'expense_category' => 'other',
                'payment_method' => 'cash',
                'amount' => 1000,
                'reference_number' => 'CHAOS-REPORT-EXPENSE',
                'notes' => 'Transaksi diproses saat laporan dibuka.',
            ],
        ];
    }
    $reportOperations[] = [
        'scenario' => 'report_summary',
        'iterations' => 20,
        'payload' => [
            'date_from' => now()->subDay()->toDateString(),
            'date_to' => now()->addDay()->toDateString(),
            'branch_id' => $branch->id,
        ],
    ];
    $phase = executeChaosPhase(
        'Report while transactions are processing',
        $workerPath,
        $databaseName,
        $actor,
        $reportOperations
    );
    requireChaosPhase($report, $phase, 120, 120);
    if (DB::table('financial_records')->where('reference_number', 'like', 'CHAOS-REPORT-EXPENSE-%')->count() !== 100) {
        $report['failures'][] = 'Report concurrency phase did not persist exactly 100 transactions.';
    }

    $report['integrity'] = [
        'negative_stock' => DB::table('medicine_stocks')->where('quantity', '<', 0)->count(),
        'movement_arithmetic_mismatch' => DB::table('stock_movements')
            ->whereRaw('ABS((quantity_before + quantity_change) - quantity_after) > 0.001')
            ->count(),
        'unfinished_idempotency' => DB::table('transaction_idempotencies')->where('status', '!=', 'completed')->count(),
        'duplicate_purchase_request_number' => DB::query()->fromSub(
            DB::table('purchase_requests')
                ->select('request_number')
                ->whereNotNull('request_number')
                ->groupBy('request_number')
                ->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
        'duplicate_sale_number' => DB::query()->fromSub(
            DB::table('sales')
                ->select('sale_number')
                ->whereNotNull('sale_number')
                ->groupBy('sale_number')
                ->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
        'duplicate_payment_number' => DB::query()->fromSub(
            DB::table('supplier_payments')
                ->select('payment_number')
                ->whereNotNull('payment_number')
                ->groupBy('payment_number')
                ->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
        'duplicate_stock_movement' => DB::query()->fromSub(
            DB::table('stock_movements')
                ->select('reference_number', 'medicine_stock_id', 'movement_type', 'quantity_change')
                ->whereNotNull('reference_number')
                ->groupBy('reference_number', 'medicine_stock_id', 'movement_type', 'quantity_change')
                ->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
    ];
    foreach ($report['integrity'] as $name => $value) {
        if ($value !== 0) {
            $report['failures'][] = $name.'='.$value;
        }
    }
} catch (Throwable $exception) {
    $report['failures'][] = $exception::class.': '.$exception->getMessage();
    $report['exception_trace'] = $exception->getTraceAsString();
} finally {
    $report['completed_at'] = now()->toISOString();
    $report['status'] = $report['failures'] === [] ? 'PASS' : 'FAIL';

    try {
        DB::disconnect('mysql');
        $adminPdo->exec('DROP DATABASE IF EXISTS `'.$databaseName.'`');
        $report['database_dropped'] = true;
    } catch (Throwable $cleanupException) {
        $report['database_dropped'] = false;
        $report['failures'][] = 'Cleanup failed: '.$cleanupException->getMessage();
        $report['status'] = 'FAIL';
    }

    $evidenceDirectory = storage_path('app/private/simulation/erp-v22-009');
    if (! is_dir($evidenceDirectory)) {
        mkdir($evidenceDirectory, 0775, true);
    }
    $evidencePath = $evidenceDirectory.'/focused-concurrency-'.now()->format('YmdHis').'.json';
    file_put_contents(
        $evidencePath,
        json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
    );
    $report['evidence_path'] = $evidencePath;

    echo 'ERP_V22_CHAOS_PAIRS_RESULT='.json_encode(
        $report,
        JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ).PHP_EOL;
}

exit($report['status'] === 'PASS' ? 0 : 1);
