<?php

declare(strict_types=1);

use App\Enums\PurchaseRequestPriority;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SalePaymentMethod;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Enums\TaxClass;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\CreditNoteLedger;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\Patient;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Master\CreditNoteService;
use App\Services\Master\PurchaseRequestService;
use App\Services\Master\PurchaseService;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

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
        ],
    ]);
    $phase = executePhase('Stock approval exact once', $workerPath, $databaseName, $actor, 'stock_approval', 4, 1, [
        'approval_request_id' => $approval->id,
    ]);
    requirePhase($report, $phase, 4, 1, 3);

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

    $report['integrity'] = [
        'negative_stock' => DB::table('medicine_stocks')->where('quantity', '<', 0)->count(),
        'movement_arithmetic_mismatch' => DB::table('stock_movements')->whereRaw('ABS((quantity_before + quantity_change) - quantity_after) > 0.0001')->count(),
        'unfinished_idempotency' => DB::table('transaction_idempotencies')->where('status', '!=', 'completed')->count(),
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
