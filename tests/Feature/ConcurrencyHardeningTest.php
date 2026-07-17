<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MedicineUnit;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\TransactionIdempotency;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Foundation\IdempotencyService;
use App\Services\Master\StockService;
use App\Support\TransactionRetry;
use Database\Seeders\BusinessAdjustmentSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class ConcurrencyHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_purchase_request_replay_returns_the_original_result(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $payload = $this->purchaseRequestPayload($references, [
            'idempotency_key' => 'pr-replay-001',
        ]);

        $first = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.store'), $payload)
            ->assertCreated();

        $second = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.store'), $payload)
            ->assertCreated();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('purchase_requests', 1);
        $this->assertDatabaseCount('purchase_request_items', 1);
        $this->assertDatabaseCount('purchase_request_status_histories', 1);
        $this->assertDatabaseCount('transaction_idempotencies', 1);
        $this->assertDatabaseHas('transaction_idempotencies', [
            'scope' => 'purchase-request:create',
            'status' => 'completed',
            'result_type' => PurchaseRequest::class,
        ]);
    }

    public function test_reusing_a_key_for_a_different_payload_is_rejected(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $payload = $this->purchaseRequestPayload($references, [
            'idempotency_key' => 'pr-replay-002',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.store'), $payload)
            ->assertCreated();

        $payload['notes'] = 'Payload yang berbeda.';
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertDatabaseCount('purchase_requests', 1);
    }

    public function test_idempotency_registry_rolls_back_with_failed_business_transaction(): void
    {
        $actor = User::factory()->create();
        $service = app(IdempotencyService::class);

        try {
            $service->execute('test:rollback', 'rollback-001', $actor, ['name' => 'Rollback'], function (): Branch {
                Branch::factory()->create(['name' => 'Rollback']);

                throw new RuntimeException('Force rollback.');
            });
            $this->fail('Runtime exception was not thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Force rollback.', $exception->getMessage());
        }

        $this->assertDatabaseMissing('branches', ['name' => 'Rollback']);
        $this->assertSame(0, TransactionIdempotency::query()->where('idempotency_key', 'rollback-001')->count());

        $branch = $service->execute(
            'test:rollback',
            'rollback-001',
            $actor,
            ['name' => 'Rollback'],
            fn (): Branch => Branch::factory()->create(['name' => 'Committed'])
        );

        $this->assertSame('Committed', $branch->name);
        $this->assertDatabaseCount('transaction_idempotencies', 1);
    }

    public function test_stale_purchase_request_update_is_rejected_without_lost_update(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.store'), $this->purchaseRequestPayload($references))
            ->assertCreated();

        $purchaseRequest = PurchaseRequest::query()->firstOrFail();
        $firstUpdate = $this->purchaseRequestPayload($references, [
            'lock_version' => 0,
            'priority' => 'urgent',
            'notes' => 'Update pertama.',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('purchase-requests.update', $purchaseRequest), $firstUpdate)
            ->assertOk()
            ->assertJsonPath('data.lock_version', 1);

        $staleUpdate = $this->purchaseRequestPayload($references, [
            'lock_version' => 0,
            'priority' => 'high',
            'notes' => 'Update stale.',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('purchase-requests.update', $purchaseRequest), $staleUpdate)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('lock_version');

        $purchaseRequest->refresh();
        $this->assertSame('urgent', $purchaseRequest->priority->value);
        $this->assertSame('Update pertama.', $purchaseRequest->notes);
        $this->assertSame(1, $purchaseRequest->lock_version);
    }

    public function test_same_stock_identity_reuses_one_row_for_distinct_adjustments(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $payload = [
            'branch_id' => $references['branch']->id,
            'medicine_id' => $references['medicine']->id,
            'batch_number' => 'ATOMIC-BATCH',
            'expired_at' => now()->addYear()->toDateString(),
            'received_at' => now()->toDateString(),
            'movement_type' => StockMovementType::AdjustmentIn->value,
            'quantity' => 2,
            'unit_id' => $references['unit']->id,
            'reference_number' => 'ADJ-ATOMIC',
            'notes' => 'Uji konsistensi identitas stok.',
        ];
        $service = app(StockService::class);

        $first = $service->adjust($payload + ['idempotency_key' => 'stock-command-001'], $actor);
        $second = $service->adjust($payload + ['idempotency_key' => 'stock-command-002'], $actor);

        $this->assertSame($first->id, $second->id);
        $this->assertSame('4.00', $second->refresh()->quantity);
        $this->assertDatabaseCount('medicine_stocks', 1);
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertNotNull(MedicineStock::query()->value('stock_identity'));
    }

    public function test_transaction_retry_recognizes_mysql_connection_loss(): void
    {
        $exception = $this->queryException('HY000', 2006, 'MySQL server has gone away.');

        $this->assertTrue(app(TransactionRetry::class)->isRetriable($exception));
    }

    public function test_transaction_retry_recognizes_integrity_conflict(): void
    {
        $exception = $this->queryException('23000', 1062, 'Duplicate entry.');

        $this->assertTrue(app(TransactionRetry::class)->isIntegrityConflict($exception));
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class, BusinessAdjustmentSeeder::class]);
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /** @return array<string, mixed> */
    private function references(): array
    {
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $unit = MedicineUnit::factory()->create();
        $medicine = Medicine::factory()->create([
            'medicine_unit_id' => $unit->id,
            'base_unit_id' => $unit->id,
            'purchase_unit_id' => $unit->id,
            'manual_cost_reference' => 12000,
            'minimum_stock' => 10,
            'maximum_stock' => 50,
        ]);

        return compact('branch', 'warehouse', 'unit', 'medicine');
    }

    /** @param array<string, mixed> $overrides */
    private function purchaseRequestPayload(array $references, array $overrides = []): array
    {
        return array_replace_recursive([
            'request_number' => null,
            'request_date' => now()->toDateString(),
            'branch_id' => $references['branch']->id,
            'warehouse_id' => $references['warehouse']->id,
            'priority' => 'normal',
            'estimated_needed_date' => now()->addWeek()->toDateString(),
            'notes' => 'Kebutuhan concurrency test.',
            'items' => [[
                'medicine_id' => $references['medicine']->id,
                'unit_id' => $references['unit']->id,
                'requested_quantity' => 5,
                'notes' => 'Stok buffer.',
            ]],
        ], $overrides);
    }

    private function queryException(string $sqlState, int $driverCode, string $message): QueryException
    {
        $pdoException = new PDOException($message, $driverCode);
        $pdoException->errorInfo = [$sqlState, $driverCode, $message];

        return new QueryException('mysql', 'concurrency test', [], $pdoException);
    }
}
