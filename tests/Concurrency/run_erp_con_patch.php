<?php

declare(strict_types=1);

use App\Enums\CashSessionStatus;
use App\Enums\PurchaseRequestPriority;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\ShiftSessionStatus;
use App\Enums\StockMovementType;
use App\Enums\TaxClass;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\CreditNote;
use App\Models\CreditNoteLedger;
use App\Models\DatabaseBackup;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\Patient;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\StockOpname;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\CreditNoteService;
use App\Services\Master\PurchaseRequestService;
use App\Services\Master\PurchaseService;
use App\Services\Master\ReturnOrderService;
use App\Services\System\DatabaseBackupService;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require dirname(__DIR__, 2).'/vendor/autoload.php';

set_time_limit(0);

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

if (config('database.default') !== 'mysql') {
    throw new RuntimeException('MySQL connection is required for the concurrency harness.');
}

$databaseName = 'apotek_con_patch_'.now()->format('Ymd_His').'_'.bin2hex(random_bytes(3));
$adminPdo = DB::connection('mysql')->getPdo();
$workerPath = __DIR__.'/erp_con_patch_worker.php';
$report = [
    'database' => $databaseName,
    'started_at' => now()->toISOString(),
    'phases' => [],
    'integrity' => [],
    'failures' => [],
];
$generatedBackupArtifacts = [];

/** @return array<string, string> */
function workerEnvironment(string $databaseName): array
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
 * @param  array<string, mixed>  $payload
 * @return array<int, array<string, mixed>>
 */
function runWorkers(string $workerPath, string $databaseName, int $actorId, string $scenario, int $workers, int $iterations, array $payload): array
{
    $startAt = microtime(true) + 5.0;
    $processes = [];
    $environment = workerEnvironment($databaseName);

    for ($worker = 0; $worker < $workers; $worker++) {
        $configuration = base64_encode(json_encode([
            'scenario' => $scenario,
            'worker_index' => $worker,
            'iterations' => $iterations,
            'start_at' => $startAt,
            'actor_id' => $actorId,
            'payload' => $payload,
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
            throw new RuntimeException('Failed to start worker '.$worker.' for '.$scenario.'.');
        }

        fclose($pipes[0]);
        $processes[] = compact('process', 'pipes', 'worker');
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
                'scenario' => $scenario,
                'success' => 0,
                'controlled' => 0,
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
function summarizePhase(string $name, array $workers, float $durationSeconds): array
{
    $latencies = collect($workers)->flatMap(fn (array $worker): array => $worker['latencies_ms'] ?? [])->sort()->values();
    $resultIds = collect($workers)->flatMap(fn (array $worker): array => $worker['result_ids'] ?? [])->filter(fn (mixed $id): bool => $id !== null)->values();
    $numbers = collect($workers)->flatMap(fn (array $worker): array => $worker['numbers'] ?? [])->values();
    $controlledErrors = collect($workers)
        ->flatMap(fn (array $worker): array => $worker['controlled_errors'] ?? [])
        ->values();
    $unhandled = collect($workers)->flatMap(fn (array $worker): array => $worker['unhandled'] ?? [])->values();
    $percentile = static function (float $value) use ($latencies): float {
        if ($latencies->isEmpty()) {
            return 0.0;
        }

        $index = (int) ceil(($value / 100) * $latencies->count()) - 1;

        return (float) $latencies[max($index, 0)];
    };

    return [
        'name' => $name,
        'attempts' => collect($workers)->sum(fn (array $worker): int => (int) ($worker['success'] ?? 0) + (int) ($worker['controlled'] ?? 0) + count($worker['unhandled'] ?? [])),
        'success' => collect($workers)->sum('success'),
        'controlled' => collect($workers)->sum('controlled'),
        'controlled_errors' => $controlledErrors->all(),
        'unhandled_count' => $unhandled->count(),
        'unhandled' => $unhandled->all(),
        'unique_result_ids' => $resultIds->unique()->count(),
        'unique_numbers' => $numbers->unique()->count(),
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
 * @param  array<string, mixed>  $payload
 * @return array<string, mixed>
 */
function executePhase(string $name, string $workerPath, string $databaseName, User $actor, string $scenario, int $workers, int $iterations, array $payload): array
{
    echo '[RUN] '.$name.' ('.($workers * $iterations).' attempts)'.PHP_EOL;
    $startedAt = microtime(true);
    $workerResults = runWorkers($workerPath, $databaseName, (int) $actor->id, $scenario, $workers, $iterations, $payload);
    $summary = summarizePhase($name, $workerResults, microtime(true) - $startedAt);
    echo '[DONE] '.$name.' success='.$summary['success'].' controlled='.$summary['controlled'].' unhandled='.$summary['unhandled_count'].PHP_EOL;

    return $summary;
}

/** @param array<string, mixed> $phase */
function requirePhase(array &$report, array $phase, int $attempts, int $success, int $controlled = 0): void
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
    $destinationWarehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
    $unit = MedicineUnit::factory()->create();
    $medicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'manual_cost_reference' => 12000,
        'minimum_stock' => 10,
        'maximum_stock' => 100,
    ]);

    $phase = executePhase('PR create 150', $workerPath, $databaseName, $actor, 'purchase_request_create', 10, 15, [
        'key_prefix' => 'stress-pr',
        'request_number' => null,
        'request_date' => now()->toDateString(),
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouse->id,
        'priority' => PurchaseRequestPriority::Normal->value,
        'estimated_needed_date' => now()->addWeek()->toDateString(),
        'notes' => 'PR concurrency stress.',
        'items' => [[
            'medicine_id' => $medicine->id,
            'unit_id' => $unit->id,
            'requested_quantity' => 1,
            'notes' => 'Stress item.',
        ]],
    ]);
    requirePhase($report, $phase, 150, 150);
    if ($phase['unique_result_ids'] !== 150 || $phase['unique_numbers'] !== 0) {
        $report['failures'][] = 'PR create 150 did not create exactly 150 unique results.';
    }

    $phase = executePhase('New stock row 300', $workerPath, $databaseName, $actor, 'stock_adjustment', 12, 25, [
        'key_prefix' => 'stress-stock',
        'branch_id' => $branch->id,
        'warehouse_id' => null,
        'medicine_id' => $medicine->id,
        'batch_number' => 'STRESS-ATOMIC-BATCH',
        'expired_at' => now()->addYear()->toDateString(),
        'received_at' => now()->toDateString(),
        'movement_type' => StockMovementType::AdjustmentIn->value,
        'quantity' => 1,
        'unit_id' => $unit->id,
        'reference_number' => 'STRESS-STOCK',
        'notes' => 'Atomic stock row stress.',
    ]);
    requirePhase($report, $phase, 300, 300);
    $stressStock = MedicineStock::query()->where('batch_number', 'STRESS-ATOMIC-BATCH')->first();
    if (! $stressStock instanceof MedicineStock
        || (float) $stressStock->quantity !== 300.0
        || MedicineStock::query()->where('batch_number', 'STRESS-ATOMIC-BATCH')->count() !== 1
        || $stressStock->movements()->count() !== 300) {
        $report['failures'][] = 'New stock row 300 integrity mismatch.';
    }

    $phase = executePhase('Expense idempotency 500', $workerPath, $databaseName, $actor, 'operational_expense_replay', 10, 50, [
        'idempotency_key' => 'stress-expense-single-command',
        'branch_id' => $branch->id,
        'transaction_date' => now()->toDateString(),
        'expense_category' => 'electricity',
        'payment_method' => 'cash',
        'amount' => 25000,
        'reference_number' => 'EXP-STRESS-001',
        'notes' => 'Single expense replayed 500 times.',
    ]);
    requirePhase($report, $phase, 500, 500);
    $expenseCount = DB::table('financial_records')->where('reference_number', 'EXP-STRESS-001')->count();
    if ($expenseCount !== 1 || $phase['unique_result_ids'] !== 1) {
        $report['failures'][] = 'Expense idempotency 500 created duplicate financial records.';
    }

    $phase = executePhase('Document sequence 1000', $workerPath, $databaseName, $actor, 'sequence', 10, 100, [
        'type' => 'stress-sequence',
        'date' => now()->toDateString(),
    ]);
    requirePhase($report, $phase, 1000, 1000);
    if ($phase['unique_numbers'] !== 1000) {
        $report['failures'][] = 'Document sequence 1000 contains duplicate numbers.';
    }

    $phase = executePhase('Document sequence 2000', $workerPath, $databaseName, $actor, 'sequence', 20, 100, [
        'type' => 'stress-sequence-2000',
        'date' => now()->toDateString(),
    ]);
    requirePhase($report, $phase, 2000, 2000);
    if ($phase['unique_numbers'] !== 2000) {
        $report['failures'][] = 'Document sequence 2000 contains duplicate numbers.';
    }

    $phase = executePhase('Document sequence burst 20', $workerPath, $databaseName, $actor, 'sequence', 20, 1, [
        'type' => 'stress-sequence-burst-20',
        'date' => now()->toDateString(),
    ]);
    requirePhase($report, $phase, 20, 20);
    if ($phase['unique_numbers'] !== 20) {
        $report['failures'][] = 'Document sequence burst 20 contains duplicate numbers.';
    }

    $phase = executePhase('Expense idempotency burst 50', $workerPath, $databaseName, $actor, 'operational_expense_replay', 50, 1, [
        'idempotency_key' => 'stress-expense-burst-50-single-command',
        'branch_id' => $branch->id,
        'transaction_date' => now()->toDateString(),
        'expense_category' => 'internet',
        'payment_method' => 'transfer',
        'amount' => 50000,
        'reference_number' => 'EXP-STRESS-BURST-050',
        'notes' => 'Single expense submitted by 50 simultaneous workers.',
    ]);
    requirePhase($report, $phase, 50, 50);
    $expenseBurstCount = DB::table('financial_records')->where('reference_number', 'EXP-STRESS-BURST-050')->count();
    if ($expenseBurstCount !== 1 || $phase['unique_result_ids'] !== 1) {
        $report['failures'][] = 'Expense idempotency burst 50 created duplicate financial records.';
    }

    $phase = executePhase('Document sequence burst 100', $workerPath, $databaseName, $actor, 'sequence', 100, 1, [
        'type' => 'stress-sequence-burst-100',
        'date' => now()->toDateString(),
    ]);
    requirePhase($report, $phase, 100, 100);
    if ($phase['unique_numbers'] !== 100) {
        $report['failures'][] = 'Document sequence burst 100 contains duplicate numbers.';
    }

    $saleMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'selling_price' => 10000,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $saleStock = MedicineStock::factory()->create([
        'branch_id' => $branch->id,
        'medicine_id' => $saleMedicine->id,
        'batch_number' => 'SALE-CONTENTION',
        'expired_at' => now()->addYear()->toDateString(),
        'quantity' => 5,
    ]);
    $patient = Patient::factory()->create();
    $salePayload = [
        'key_mode' => 'unique',
        'key_prefix' => 'sale-contention',
        'branch_id' => $branch->id,
        'patient_id' => $patient->id,
        'sale_number' => null,
        'sale_date' => now()->toDateTimeString(),
        'payment_method' => SalePaymentMethod::Cash->value,
        'paid_amount' => 10000,
        'notes' => 'Sale contention.',
        'items' => [[
            'medicine_id' => $saleMedicine->id,
            'unit_id' => $unit->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'discount_percent' => 0,
        ]],
    ];
    $phase = executePhase('POS stock contention', $workerPath, $databaseName, $actor, 'sale_create', 10, 1, $salePayload);
    requirePhase($report, $phase, 10, 5, 5);
    if ((float) $saleStock->refresh()->quantity !== 0.0) {
        $report['failures'][] = 'POS stock contention did not end at zero stock.';
    }

    $replayMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'selling_price' => 10000,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $replayStock = MedicineStock::factory()->create([
        'branch_id' => $branch->id,
        'medicine_id' => $replayMedicine->id,
        'batch_number' => 'SALE-REPLAY',
        'expired_at' => now()->addYear()->toDateString(),
        'quantity' => 5,
    ]);
    $replayPayload = array_replace($salePayload, [
        'key_mode' => 'same',
        'idempotency_key' => 'sale-replay-single-command',
        'patient_id' => null,
        'notes' => 'Sale replay.',
        'items' => [[
            'medicine_id' => $replayMedicine->id,
            'unit_id' => $unit->id,
            'quantity' => 1,
            'unit_price' => 10000,
            'discount_percent' => 0,
        ]],
    ]);
    $phase = executePhase('POS idempotency replay', $workerPath, $databaseName, $actor, 'sale_create', 10, 2, $replayPayload);
    requirePhase($report, $phase, 20, 20);
    if ($phase['unique_result_ids'] !== 1 || (float) $replayStock->refresh()->quantity !== 4.0) {
        $report['failures'][] = 'POS replay created duplicate sale side effects.';
    }

    $approval = ApprovalRequest::query()->create([
        'requested_by' => $actor->id,
        'module' => 'inventory',
        'action' => 'stock-adjustment',
        'status' => 'pending',
        'payload' => [
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'APPROVAL-ATOMIC',
            'expired_at' => now()->addYear()->toDateString(),
            'received_at' => now()->toDateString(),
            'movement_type' => StockMovementType::AdjustmentIn->value,
            'quantity' => 1,
            'unit_id' => $unit->id,
            'reference_number' => 'APPROVAL-ATOMIC',
            'notes' => 'Uji approval penyesuaian stok secara atomik.',
        ],
    ]);
    $phase = executePhase('Stock approval exact once', $workerPath, $databaseName, $actor, 'stock_approval', 4, 1, [
        'approval_request_id' => $approval->id,
    ]);
    requirePhase($report, $phase, 4, 1, 3);

    $shift = Shift::factory()->create([
        'code' => 'CHAOS-CASH',
        'name' => 'Chaos Cash Shift',
    ]);
    $shiftSession = ShiftSession::factory()->create([
        'branch_id' => $branch->id,
        'shift_id' => $shift->id,
        'user_id' => $actor->id,
        'shift_date' => now()->toDateString(),
        'status' => ShiftSessionStatus::Closed,
    ]);
    $cashSession = CashSession::factory()->create([
        'branch_id' => $branch->id,
        'shift_session_id' => $shiftSession->id,
        'opened_by' => $actor->id,
        'closed_by' => $actor->id,
        'cash_date' => now()->toDateString(),
        'opening_cash' => 500000,
        'expected_cash' => 750000,
        'actual_cash' => 750000,
        'variance' => 0,
        'status' => CashSessionStatus::PendingApproval,
        'opened_at' => now()->subHour(),
        'closed_at' => now(),
    ]);
    $phase = executePhase('Cash approve/reject exact once', $workerPath, $databaseName, $actor, 'paired', 2, 1, [
        'operations' => [
            [
                'scenario' => 'cash_approve',
                'payload' => ['cash_session_id' => $cashSession->id],
            ],
            [
                'scenario' => 'cash_reject',
                'payload' => ['cash_session_id' => $cashSession->id],
            ],
        ],
    ]);
    requirePhase($report, $phase, 2, 1, 1);
    $cashSession->refresh();
    if (! in_array($cashSession->status, [CashSessionStatus::Approved, CashSessionStatus::Rejected], true)) {
        $report['failures'][] = 'Cash approval race did not finish in exactly one terminal status.';
    }

    $prForUpdate = app(PurchaseRequestService::class)->create([
        'idempotency_key' => 'pr-update-fixture',
        'request_number' => null,
        'request_date' => now()->toDateString(),
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouse->id,
        'priority' => PurchaseRequestPriority::Normal->value,
        'estimated_needed_date' => now()->addWeek()->toDateString(),
        'notes' => 'Update fixture.',
        'items' => [[
            'medicine_id' => $medicine->id,
            'unit_id' => $unit->id,
            'requested_quantity' => 1,
        ]],
    ], $actor);
    $phase = executePhase('PR optimistic conflict', $workerPath, $databaseName, $actor, 'purchase_request_update', 2, 1, [
        'purchase_request_id' => $prForUpdate->id,
        'lock_version' => 0,
        'data' => [
            'request_number' => $prForUpdate->request_number,
            'request_date' => now()->toDateString(),
            'branch_id' => $branch->id,
            'warehouse_id' => $warehouse->id,
            'priority' => PurchaseRequestPriority::High->value,
            'estimated_needed_date' => now()->addWeek()->toDateString(),
            'items' => [[
                'medicine_id' => $medicine->id,
                'unit_id' => $unit->id,
                'requested_quantity' => 2,
            ]],
        ],
    ]);
    requirePhase($report, $phase, 2, 1, 1);

    $supplier = Supplier::factory()->create();
    $purchaseMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'purchase_price' => 10000,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $purchaseService = app(PurchaseService::class);
    $newPurchase = static function (string $key, string $batch) use ($purchaseService, $actor, $branch, $supplier, $purchaseMedicine, $unit): PurchaseOrder {
        return $purchaseService->create([
            'idempotency_key' => $key,
            'branch_id' => $branch->id,
            'supplier_id' => $supplier->id,
            'purchase_number' => null,
            'purchase_date' => now()->toDateString(),
            'notes' => 'Concurrency purchase fixture.',
            'items' => [[
                'medicine_id' => $purchaseMedicine->id,
                'unit_id' => $unit->id,
                'batch_number' => $batch,
                'expired_at' => now()->addYear()->toDateString(),
                'quantity' => 5,
                'unit_price' => 10000,
                'discount_percent' => 0,
            ]],
        ], $actor);
    };
    $receiveData = static function (PurchaseOrder $purchase): array {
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
                'received_quantity' => 5,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at?->toDateString(),
                'item_condition' => 'good',
            ]],
            'notes' => 'Concurrency receive.',
        ];
    };

    $receivePurchase = $newPurchase('receive-fixture', 'RECEIVE-ATOMIC');
    $phase = executePhase('PO receive exact once', $workerPath, $databaseName, $actor, 'purchase_receive', 2, 1, [
        'purchase_order_id' => $receivePurchase->id,
        'key_prefix' => 'receive-command',
        'data' => $receiveData($receivePurchase),
    ]);
    requirePhase($report, $phase, 2, 1, 1);

    $returnPurchase = $newPurchase('return-fixture', 'RETURN-ATOMIC');
    $returnPurchase = $purchaseService->receive($returnPurchase, $receiveData($returnPurchase) + [
        'idempotency_key' => 'return-fixture-receive',
    ], $actor);
    $goodsReceipt = $returnPurchase->goodsReceipts()->latest('id')->firstOrFail();
    $goodsReceiptItem = $goodsReceipt->items()->firstOrFail();
    $supplierReturnData = [
        'return_number' => null,
        'type' => ReturnOrderType::Purchase->value,
        'purchase_order_id' => $returnPurchase->id,
        'goods_receipt_id' => $goodsReceipt->id,
        'return_date' => now()->toDateString(),
        'notes' => 'Supplier return allocation stress.',
        'items' => [[
            'purchase_order_item_id' => $goodsReceiptItem->purchase_order_item_id,
            'goods_receipt_item_id' => $goodsReceiptItem->id,
            'quantity' => 5,
            'reason_code' => 'wrong_quantity',
        ]],
    ];
    $phase = executePhase('Supplier return allocation', $workerPath, $databaseName, $actor, 'supplier_return', 2, 1, [
        'key_prefix' => 'supplier-return-command',
        'data' => $supplierReturnData,
    ]);
    requirePhase($report, $phase, 2, 1, 1);

    $sourceStock = MedicineStock::factory()->create([
        'branch_id' => $branch->id,
        'medicine_id' => $saleMedicine->id,
        'batch_number' => 'CUSTOMER-RETURN-SOURCE',
        'expired_at' => now()->addYear()->toDateString(),
        'quantity' => 1,
    ]);
    $sourceSale = Sale::factory()->create([
        'branch_id' => $branch->id,
        'patient_id' => $patient->id,
        'cashier_id' => $actor->id,
        'sale_date' => now(),
        'status' => SaleStatus::Paid,
        'subtotal' => 10000,
        'grand_total' => 10000,
        'paid_amount' => 10000,
    ]);
    $sourceItem = SaleItem::factory()->create([
        'sale_id' => $sourceSale->id,
        'medicine_id' => $saleMedicine->id,
        'medicine_stock_id' => $sourceStock->id,
        'unit_id' => $unit->id,
        'quantity' => 1,
        'base_quantity' => 1,
        'unit_price' => 10000,
        'tax_base' => 10000,
        'line_total' => 10000,
    ]);
    $exchangeSale = Sale::factory()->create([
        'branch_id' => $branch->id,
        'patient_id' => $patient->id,
        'cashier_id' => $actor->id,
        'sale_date' => now(),
        'status' => SaleStatus::Paid,
        'subtotal' => 15000,
        'grand_total' => 15000,
        'paid_amount' => 15000,
    ]);
    SaleItem::factory()->create([
        'sale_id' => $exchangeSale->id,
        'medicine_id' => $saleMedicine->id,
        'medicine_stock_id' => $sourceStock->id,
        'unit_id' => $unit->id,
        'quantity' => 1,
        'base_quantity' => 1,
        'unit_price' => 15000,
        'tax_base' => 15000,
        'line_total' => 15000,
    ]);
    $customerReturnData = [
        'return_number' => null,
        'type' => ReturnOrderType::Sale->value,
        'sale_id' => $sourceSale->id,
        'exchange_sale_id' => $exchangeSale->id,
        'return_date' => now()->toDateString(),
        'customer_checklist' => [
            'invoice' => true,
            'receipt' => true,
            'packaging' => true,
            'seal' => true,
            'box' => true,
            'accessories' => true,
        ],
        'items' => [[
            'sale_item_id' => $sourceItem->id,
            'quantity' => 1,
            'reason_code' => 'damaged',
            'reason' => 'Concurrency customer return.',
        ]],
    ];
    $phase = executePhase('Customer return exact once', $workerPath, $databaseName, $actor, 'customer_return', 2, 1, [
        'key_prefix' => 'customer-return-command',
        'data' => $customerReturnData,
    ]);
    requirePhase($report, $phase, 2, 1, 1);

    $supplierReturn = ReturnOrder::query()
        ->where('goods_receipt_id', $goodsReceipt->id)
        ->firstOrFail();
    $supplierReturn->forceFill([
        'status' => ReturnOrderStatus::WaitingCreditNote,
        'credit_note_amount' => $supplierReturn->subtotal,
        'credit_note_date' => now()->toDateString(),
    ])->save();
    $creditNote = app(CreditNoteService::class)->registerFromReturn($supplierReturn, $actor, [
        'credit_note_number' => null,
        'credit_note_amount' => (float) $supplierReturn->subtotal,
    ]);
    $creditPurchases = collect([1, 2])->map(fn (int $index): PurchaseOrder => PurchaseOrder::factory()->create([
        'branch_id' => $branch->id,
        'supplier_id' => $supplier->id,
        'created_by' => $actor->id,
        'purchase_number' => 'PO-CN-CON-'.$index,
        'grand_total' => $creditNote->initial_amount,
        'cash_amount' => 0,
        'bank_amount' => 0,
        'paid_amount' => 0,
    ]));
    $phase = executePhase('Credit Note allocation', $workerPath, $databaseName, $actor, 'credit_note_usage', 2, 1, [
        'purchase_order_ids' => $creditPurchases->pluck('id')->values()->all(),
        'amount' => (float) $creditNote->initial_amount,
    ]);
    requirePhase($report, $phase, 2, 1, 1);

    $invoiceSourcePurchase = $newPurchase('paired-invoice-source', 'PAIRED-INVOICE-SOURCE');
    $invoiceSourcePurchase = $purchaseService->receive($invoiceSourcePurchase, array_merge(
        $receiveData($invoiceSourcePurchase),
        ['idempotency_key' => 'paired-invoice-source-receive']
    ), $actor);
    $invoiceSourceReceipt = $invoiceSourcePurchase->goodsReceipts()->latest('id')->firstOrFail();
    $invoiceSourceItem = $invoiceSourceReceipt->items()->firstOrFail();
    $pairedReceivePurchase = $newPurchase('paired-receive-invoice', 'PAIRED-RECEIVE-INVOICE');
    $phase = executePhase('Paired receiving and supplier invoice', $workerPath, $databaseName, $actor, 'paired', 2, 1, [
        'operations' => [
            [
                'scenario' => 'purchase_receive',
                'payload' => [
                    'purchase_order_id' => $pairedReceivePurchase->id,
                    'key_prefix' => 'paired-receive-invoice-command',
                    'data' => $receiveData($pairedReceivePurchase),
                ],
            ],
            [
                'scenario' => 'supplier_invoice_create',
                'payload' => [
                    'data' => [
                        'invoice_number' => 'PAIR-INV-001',
                        'goods_receipt_id' => $invoiceSourceReceipt->id,
                        'invoice_date' => now()->toDateString(),
                        'due_date' => now()->addDays(30)->toDateString(),
                        'other_cost' => 0,
                        'notes' => 'Invoice dibuat bersama proses receiving lain.',
                        'items' => [[
                            'goods_receipt_item_id' => $invoiceSourceItem->id,
                            'invoice_quantity' => (float) $invoiceSourceItem->received_quantity,
                        ]],
                    ],
                ],
            ],
        ],
    ]);
    requirePhase($report, $phase, 2, 2);
    if ($pairedReceivePurchase->goodsReceipts()->count() !== 1
        || DB::table('supplier_invoices')->where('invoice_number', 'PAIR-INV-001')->count() !== 1) {
        $report['failures'][] = 'Paired receiving and supplier invoice left incomplete documents.';
    }

    $opnameMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'selling_price' => 10000,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $opnameStock = MedicineStock::factory()->create([
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouse->id,
        'medicine_id' => $opnameMedicine->id,
        'batch_number' => 'PAIRED-SALE-OPNAME',
        'expired_at' => now()->addYear()->toDateString(),
        'quantity' => 10,
    ]);
    $phase = executePhase('Paired sales and stock opname', $workerPath, $databaseName, $actor, 'paired', 2, 1, [
        'operations' => [
            [
                'scenario' => 'sale_create',
                'payload' => [
                    'key_mode' => 'same',
                    'idempotency_key' => 'paired-sale-opname-command',
                    'branch_id' => $branch->id,
                    'sale_number' => 'PAIR-SALE-OPNAME-001',
                    'sale_date' => now()->toDateTimeString(),
                    'transaction_type' => 'non_prescription',
                    'payment_method' => SalePaymentMethod::Cash->value,
                    'paid_amount' => 10000,
                    'notes' => 'Sale bersamaan dengan stock opname batch yang sama.',
                    'items' => [[
                        'medicine_id' => $opnameMedicine->id,
                        'unit_id' => $unit->id,
                        'quantity' => 1,
                        'unit_price' => 10000,
                        'discount_percent' => 0,
                    ]],
                ],
            ],
            [
                'scenario' => 'stock_opname',
                'payload' => [
                    'data' => [
                        'idempotency_key' => 'paired-stock-opname-command',
                        'medicine_stock_id' => $opnameStock->id,
                        'counted_quantity' => 9,
                        'unit_id' => $unit->id,
                        'opname_date' => now()->toDateString(),
                        'notes' => 'Hitung fisik bersamaan dengan transaksi kasir.',
                    ],
                ],
            ],
        ],
    ]);
    requirePhase($report, $phase, 2, 2);
    $pairedOpname = StockOpname::query()->where('notes', 'Hitung fisik bersamaan dengan transaksi kasir.')->firstOrFail();
    if ((float) $opnameStock->refresh()->quantity !== 9.0
        || Sale::query()->where('sale_number', 'PAIR-SALE-OPNAME-001')->count() !== 1) {
        $report['failures'][] = 'Paired sales and stock opname produced a stock mismatch.';
    }
    $pendingOpnameApproval = ApprovalRequest::query()
        ->where('approvable_type', StockOpname::class)
        ->where('approvable_id', $pairedOpname->id)
        ->where('status', 'pending')
        ->first();
    if ($pendingOpnameApproval instanceof ApprovalRequest) {
        DB::transaction(function () use ($pendingOpnameApproval, $pairedOpname, $actor): void {
            $pendingOpnameApproval->forceFill([
                'status' => 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => 'Snapshot berubah karena sale bersamaan; lakukan recount.',
            ])->save();
            $pairedOpname->forceFill([
                'status' => 'cancelled',
                'completed_at' => now(),
            ])->save();
        });
        $report['paired_opname_resolution'] = 'stale snapshot rejected and closed for recount';
    } else {
        $report['paired_opname_resolution'] = 'sale committed before snapshot; opname completed against quantity 9';
    }

    $transferMedicine = Medicine::factory()->create([
        'medicine_unit_id' => $unit->id,
        'base_unit_id' => $unit->id,
        'purchase_unit_id' => $unit->id,
        'selling_price' => 10000,
        'tax_class' => TaxClass::NonTaxable->value,
        'tax_percent' => 0,
    ]);
    $transferStock = MedicineStock::factory()->create([
        'branch_id' => $branch->id,
        'warehouse_id' => $warehouse->id,
        'medicine_id' => $transferMedicine->id,
        'batch_number' => 'PAIRED-TRANSFER-SALE',
        'expired_at' => now()->addYear()->toDateString(),
        'quantity' => 10,
    ]);
    $phase = executePhase('Paired warehouse transfer and sales', $workerPath, $databaseName, $actor, 'paired', 2, 1, [
        'operations' => [
            [
                'scenario' => 'warehouse_transfer_lifecycle',
                'payload' => [
                    'data' => [
                        'transfer_number' => 'PAIR-TRF-001',
                        'source_warehouse_id' => $warehouse->id,
                        'destination_warehouse_id' => $destinationWarehouse->id,
                        'requested_at' => now()->toDateTimeString(),
                        'notes' => 'Transfer bersamaan dengan sales.',
                        'items' => [[
                            'source_stock_id' => $transferStock->id,
                            'unit_id' => $unit->id,
                            'requested_quantity' => 5,
                            'notes' => 'Lima unit ditransfer.',
                        ]],
                    ],
                ],
            ],
            [
                'scenario' => 'sale_create',
                'payload' => [
                    'key_mode' => 'same',
                    'idempotency_key' => 'paired-transfer-sale-command',
                    'branch_id' => $branch->id,
                    'sale_number' => 'PAIR-SALE-TRF-001',
                    'sale_date' => now()->toDateTimeString(),
                    'transaction_type' => 'non_prescription',
                    'payment_method' => SalePaymentMethod::Cash->value,
                    'paid_amount' => 50000,
                    'notes' => 'Sales bersamaan dengan transfer gudang.',
                    'items' => [[
                        'medicine_id' => $transferMedicine->id,
                        'unit_id' => $unit->id,
                        'quantity' => 5,
                        'unit_price' => 10000,
                        'discount_percent' => 0,
                    ]],
                ],
            ],
        ],
    ]);
    requirePhase($report, $phase, 2, 2);
    $destinationQuantity = (float) MedicineStock::query()
        ->where('warehouse_id', $destinationWarehouse->id)
        ->where('medicine_id', $transferMedicine->id)
        ->where('batch_number', 'PAIRED-TRANSFER-SALE')
        ->sum('quantity');
    if ((float) $transferStock->refresh()->quantity !== 0.0 || $destinationQuantity !== 5.0) {
        $report['failures'][] = 'Paired warehouse transfer and sales produced a stock mismatch.';
    }

    $creditSourcePurchase = $newPurchase('paired-credit-source', 'PAIRED-CREDIT-SOURCE');
    $creditSourcePurchase = $purchaseService->receive($creditSourcePurchase, array_merge(
        $receiveData($creditSourcePurchase),
        ['idempotency_key' => 'paired-credit-source-receive']
    ), $actor);
    $creditSourceReceipt = $creditSourcePurchase->goodsReceipts()->latest('id')->firstOrFail();
    $creditSourceReceiptItem = $creditSourceReceipt->items()->firstOrFail();
    $creditSourceReturn = app(ReturnOrderService::class)->create([
        'idempotency_key' => 'paired-credit-source-return',
        'return_number' => null,
        'type' => ReturnOrderType::Purchase->value,
        'purchase_order_id' => $creditSourcePurchase->id,
        'goods_receipt_id' => $creditSourceReceipt->id,
        'return_date' => now()->toDateString(),
        'notes' => 'Credit note source for paired workflow.',
        'items' => [[
            'purchase_order_item_id' => $creditSourceReceiptItem->purchase_order_item_id,
            'goods_receipt_item_id' => $creditSourceReceiptItem->id,
            'quantity' => 5,
            'reason_code' => 'wrong_quantity',
        ]],
    ], $actor);
    $creditSourceReturn->forceFill([
        'status' => ReturnOrderStatus::WaitingCreditNote,
        'credit_note_amount' => $creditSourceReturn->subtotal,
        'credit_note_date' => now()->toDateString(),
    ])->save();
    $pairedReturnPurchase = $newPurchase('paired-return-create', 'PAIRED-RETURN-CREATE');
    $pairedReturnPurchase = $purchaseService->receive($pairedReturnPurchase, array_merge(
        $receiveData($pairedReturnPurchase),
        ['idempotency_key' => 'paired-return-create-receive']
    ), $actor);
    $pairedReturnReceipt = $pairedReturnPurchase->goodsReceipts()->latest('id')->firstOrFail();
    $pairedReturnItem = $pairedReturnReceipt->items()->firstOrFail();
    $phase = executePhase('Paired supplier return and credit note', $workerPath, $databaseName, $actor, 'paired', 2, 1, [
        'operations' => [
            [
                'scenario' => 'supplier_return',
                'payload' => [
                    'key_prefix' => 'paired-supplier-return-command',
                    'data' => [
                        'return_number' => null,
                        'type' => ReturnOrderType::Purchase->value,
                        'purchase_order_id' => $pairedReturnPurchase->id,
                        'goods_receipt_id' => $pairedReturnReceipt->id,
                        'return_date' => now()->toDateString(),
                        'notes' => 'Supplier return dibuat bersama credit note lain.',
                        'items' => [[
                            'purchase_order_item_id' => $pairedReturnItem->purchase_order_item_id,
                            'goods_receipt_item_id' => $pairedReturnItem->id,
                            'quantity' => 5,
                            'reason_code' => 'wrong_quantity',
                        ]],
                    ],
                ],
            ],
            [
                'scenario' => 'credit_note_register',
                'payload' => [
                    'return_order_id' => $creditSourceReturn->id,
                    'data' => [
                        'credit_note_number' => null,
                        'credit_note_amount' => (float) $creditSourceReturn->subtotal,
                    ],
                ],
            ],
        ],
    ]);
    requirePhase($report, $phase, 2, 2);
    if (ReturnOrder::query()->where('goods_receipt_id', $pairedReturnReceipt->id)->count() !== 1
        || CreditNote::query()->where('return_order_id', $creditSourceReturn->id)->count() !== 1) {
        $report['failures'][] = 'Paired supplier return and credit note left incomplete documents.';
    }

    $backupReceivePurchase = $newPurchase('paired-receive-backup', 'PAIRED-RECEIVE-BACKUP');
    $backupNotes = 'Paired receiving and backup consistency snapshot.';
    $phase = executePhase('Paired receiving and backup', $workerPath, $databaseName, $actor, 'paired', 2, 1, [
        'operations' => [
            [
                'scenario' => 'purchase_receive',
                'payload' => [
                    'purchase_order_id' => $backupReceivePurchase->id,
                    'key_prefix' => 'paired-receive-backup-command',
                    'data' => $receiveData($backupReceivePurchase),
                ],
            ],
            [
                'scenario' => 'database_backup',
                'payload' => ['notes' => $backupNotes],
            ],
        ],
    ]);
    requirePhase($report, $phase, 2, 2);
    $pairedBackup = DatabaseBackup::query()->where('notes', 'like', $backupNotes.'%')->latest('id')->firstOrFail();
    if (! app(DatabaseBackupService::class)->verify($pairedBackup)
        || $backupReceivePurchase->goodsReceipts()->count() !== 1) {
        $report['failures'][] = 'Paired receiving and backup did not produce a verified recovery point.';
    }
    $generatedBackupArtifacts[] = ['disk' => $pairedBackup->disk, 'path' => $pairedBackup->path];
    $pairedBackupPath = Storage::disk($pairedBackup->disk)->path($pairedBackup->path);

    $phase = executePhase('Paired restore and active transaction', $workerPath, $databaseName, $actor, 'paired', 2, 1, [
        'operations' => [
            [
                'scenario' => 'held_read_transaction',
                'payload' => [
                    'branch_id' => $branch->id,
                    'hold_milliseconds' => 2000,
                ],
            ],
            [
                'scenario' => 'database_restore',
                'payload' => [
                    'path' => $pairedBackupPath,
                    'original_name' => $pairedBackup->file_name,
                ],
            ],
        ],
    ]);
    requirePhase($report, $phase, 2, 2);
    $report['paired_recovery'] = [
        'backup_verified' => app(DatabaseBackupService::class)->verify($pairedBackup->refresh()),
        'unfinished_operations' => DB::table('database_recovery_operations')
            ->whereNotIn('status', ['completed', 'rolled_back'])
            ->count(),
    ];
    if ($report['paired_recovery']['backup_verified'] !== true
        || $report['paired_recovery']['unfinished_operations'] !== 0) {
        $report['failures'][] = 'Paired restore and active transaction did not close recovery cleanly.';
    }

    $report['integrity'] = [
        'negative_stock' => DB::table('medicine_stocks')->where('quantity', '<', 0)->count(),
        'movement_arithmetic_mismatch' => DB::table('stock_movements')->whereRaw('ABS((quantity_before + quantity_change) - quantity_after) > 0.0001')->count(),
        'unfinished_idempotency' => DB::table('transaction_idempotencies')->where('status', '!=', 'completed')->count(),
        'pending_approvals' => DB::table('approval_requests')->where('status', 'pending')->count(),
        'duplicate_purchase_request_number' => DB::query()->fromSub(
            DB::table('purchase_requests')->select('request_number')->groupBy('request_number')->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
        'duplicate_financial_record_number' => DB::query()->fromSub(
            DB::table('financial_records')->select('record_number')->groupBy('record_number')->havingRaw('COUNT(*) > 1'),
            'duplicates'
        )->count(),
        'credit_note_negative_balance' => DB::query()->fromSub(
            CreditNoteLedger::query()
                ->selectRaw('credit_note_id, SUM(credit_amount - debit_amount) AS balance')
                ->groupBy('credit_note_id')
                ->havingRaw('SUM(credit_amount - debit_amount) < -0.0001'),
            'negative_balances'
        )->count(),
        'supplier_return_overallocation' => DB::query()->fromSub(
            DB::table('return_order_items as roi')
                ->join('return_orders as ro', 'ro.id', '=', 'roi.return_order_id')
                ->join('goods_receipt_items as gri', 'gri.id', '=', 'roi.goods_receipt_item_id')
                ->whereNotNull('roi.goods_receipt_item_id')
                ->whereNull('ro.deleted_at')
                ->selectRaw('roi.goods_receipt_item_id, SUM(roi.quantity) AS returned_quantity, MAX(gri.received_quantity) AS source_quantity')
                ->groupBy('roi.goods_receipt_item_id')
                ->havingRaw('SUM(roi.quantity) > MAX(gri.received_quantity) + 0.0001'),
            'overallocated'
        )->count(),
    ];

    foreach ($report['integrity'] as $check => $count) {
        if ((int) $count !== 0) {
            $report['failures'][] = 'Integrity check '.$check.' returned '.$count.'.';
        }
    }

    $report['completed_at'] = now()->toISOString();
    $report['status'] = $report['failures'] === [] ? 'PASS' : 'FAIL';
} catch (Throwable $exception) {
    $report['status'] = 'FAIL';
    $report['failures'][] = $exception::class.': '.$exception->getMessage();
    $report['trace'] = $exception->getTraceAsString();
} finally {
    try {
        foreach ($generatedBackupArtifacts as $artifact) {
            Storage::disk($artifact['disk'])->delete($artifact['path']);
        }
        DB::disconnect('mysql');
        $adminPdo->exec('DROP DATABASE IF EXISTS `'.$databaseName.'`');
        $report['database_dropped'] = true;
    } catch (Throwable $cleanupException) {
        $report['database_dropped'] = false;
        $report['failures'][] = 'Cleanup failed: '.$cleanupException->getMessage();
        $report['status'] = 'FAIL';
    }
}

echo 'ERP_CON_PATCH_RESULT='.json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
exit(($report['status'] ?? 'FAIL') === 'PASS' ? 0 : 1);
