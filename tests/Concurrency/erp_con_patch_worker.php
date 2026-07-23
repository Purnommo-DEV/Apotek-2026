<?php

declare(strict_types=1);

use App\Models\ApprovalRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\ReturnOrder;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use App\Services\Master\CreditNoteService;
use App\Services\Master\PurchaseRequestService;
use App\Services\Master\PurchaseService;
use App\Services\Master\ReturnOrderService;
use App\Services\Master\SaleService;
use App\Services\Master\StockService;
use App\Services\Master\SupplierInvoiceService;
use App\Services\Master\WarehouseTransferService;
use App\Services\System\DatabaseBackupService;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

$encoded = $argv[1] ?? '';
$config = json_decode((string) base64_decode($encoded, true), true, 512, JSON_THROW_ON_ERROR);
$workerIndex = (int) ($config['worker_index'] ?? 0);
$iterations = (int) ($config['iterations'] ?? 1);
$startAt = (float) ($config['start_at'] ?? microtime(true));
$payload = (array) ($config['payload'] ?? []);
$scenario = (string) ($config['scenario'] ?? '');

if ($scenario === 'paired') {
    $operation = (array) ($payload['operations'][$workerIndex] ?? []);
    $scenario = (string) ($operation['scenario'] ?? '');
    $payload = (array) ($operation['payload'] ?? []);
}

$actor = User::query()->findOrFail((int) $config['actor_id']);
$actor->load('roles.permissions');

while (microtime(true) < $startAt) {
    usleep(10_000);
}

$result = [
    'worker' => $workerIndex,
    'scenario' => $scenario,
    'success' => 0,
    'controlled' => 0,
    'controlled_errors' => [],
    'unhandled' => [],
    'result_ids' => [],
    'numbers' => [],
    'latencies_ms' => [],
];

for ($iteration = 0; $iteration < $iterations; $iteration++) {
    $startedAt = hrtime(true);

    try {
        $operationResult = match ($scenario) {
            'sequence' => app(DocumentNumberService::class)->generate(
                (string) $payload['type'],
                Carbon::parse($payload['date'])
            ),
            'purchase_request_create' => app(PurchaseRequestService::class)->create(array_replace($payload, [
                'idempotency_key' => $payload['key_prefix'].'-'.$workerIndex.'-'.$iteration,
            ]), $actor),
            'purchase_request_update' => app(PurchaseRequestService::class)->update(
                PurchaseRequest::query()->findOrFail((int) $payload['purchase_request_id']),
                array_replace($payload['data'], [
                    'lock_version' => (int) $payload['lock_version'],
                    'notes' => 'Worker '.$workerIndex.' update',
                ]),
                $actor
            ),
            'stock_adjustment' => app(StockService::class)->adjust(array_replace($payload, [
                'idempotency_key' => $payload['key_prefix'].'-'.$workerIndex.'-'.$iteration,
                'reference_number' => $payload['reference_number'].'-'.$workerIndex.'-'.$iteration,
            ]), $actor),
            'operational_expense_replay' => app(FinancialRecordingService::class)->recordOperationalExpense(array_replace($payload, [
                'idempotency_key' => $payload['idempotency_key'],
            ]), $actor),
            'sale_create' => app(SaleService::class)->create(array_replace($payload, [
                'idempotency_key' => ($payload['key_mode'] ?? 'unique') === 'same'
                    ? $payload['idempotency_key']
                    : $payload['key_prefix'].'-'.$workerIndex.'-'.$iteration,
            ]), $actor),
            'stock_approval' => app(StockService::class)->approveAdjustmentRequest(
                ApprovalRequest::query()->findOrFail((int) $payload['approval_request_id']),
                $actor,
                'Concurrency approval worker '.$workerIndex
            ),
            'purchase_receive' => app(PurchaseService::class)->receive(
                PurchaseOrder::query()->findOrFail((int) $payload['purchase_order_id']),
                array_replace($payload['data'], [
                    'idempotency_key' => $payload['key_prefix'].'-'.$workerIndex.'-'.$iteration,
                ]),
                $actor
            ),
            'supplier_return' => app(ReturnOrderService::class)->create(array_replace($payload['data'], [
                'idempotency_key' => $payload['key_prefix'].'-'.$workerIndex.'-'.$iteration,
            ]), $actor),
            'customer_return' => app(ReturnOrderService::class)->create(array_replace($payload['data'], [
                'idempotency_key' => $payload['key_prefix'].'-'.$workerIndex.'-'.$iteration,
            ]), $actor),
            'supplier_invoice_create' => app(SupplierInvoiceService::class)->create($payload['data'], $actor),
            'stock_opname' => app(StockService::class)->opname($payload['data'], $actor),
            'warehouse_transfer_lifecycle' => (function () use ($payload, $actor) {
                $service = app(WarehouseTransferService::class);
                $transfer = $service->create($payload['data'], $actor);
                $transfer = $service->approve($transfer, $actor);
                $transfer = $service->ship($transfer, $actor);

                return $service->receive($transfer, $actor);
            })(),
            'credit_note_register' => app(CreditNoteService::class)->registerFromReturn(
                ReturnOrder::query()->findOrFail((int) $payload['return_order_id']),
                $actor,
                $payload['data']
            ),
            'database_backup' => app(DatabaseBackupService::class)->create($actor, (string) $payload['notes']),
            'database_restore' => (function () use ($payload, $actor): bool {
                app(DatabaseBackupService::class)->restoreFromPath(
                    (string) $payload['path'],
                    $actor,
                    (string) ($payload['original_name'] ?? basename((string) $payload['path']))
                );

                return true;
            })(),
            'held_read_transaction' => DB::transaction(function () use ($payload): array {
                $branch = DB::table('branches')
                    ->where('id', (int) $payload['branch_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
                usleep(max((int) ($payload['hold_milliseconds'] ?? 1000), 1) * 1000);

                return ['branch_id' => $branch->id];
            }),
            'credit_note_usage' => app(CreditNoteService::class)->syncPurchaseUsage(
                PurchaseOrder::query()->findOrFail((int) $payload['purchase_order_ids'][$workerIndex]),
                $actor,
                'partial',
                (float) $payload['amount']
            ),
            default => throw new RuntimeException('Unknown scenario: '.$scenario),
        };

        $result['success']++;
        if (is_string($operationResult)) {
            $result['numbers'][] = $operationResult;
        } elseif (is_array($operationResult)) {
            $result['result_ids'][] = $operationResult['amount'] ?? null;
        } elseif (is_object($operationResult) && method_exists($operationResult, 'getKey')) {
            $result['result_ids'][] = $operationResult->getKey();
        }
    } catch (ValidationException $exception) {
        $result['controlled']++;
        $result['controlled_errors'][] = [
            'iteration' => $iteration,
            'errors' => $exception->errors(),
        ];
    } catch (Throwable $exception) {
        $result['unhandled'][] = [
            'iteration' => $iteration,
            'class' => $exception::class,
            'code' => $exception->getCode(),
            'message' => $exception->getMessage(),
        ];
    } finally {
        $result['latencies_ms'][] = round((hrtime(true) - $startedAt) / 1_000_000, 3);
    }
}

echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
