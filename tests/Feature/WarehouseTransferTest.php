<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Enums\WarehouseTransferStatus;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseTransferTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_warehouse_transfer_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('warehouse-transfers.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_warehouse_transfer_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('warehouse-transfers.index'))
            ->assertOk();
    }

    public function test_warehouse_transfer_can_be_approved_shipped_and_received(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('warehouse-transfers.store'), [
                'source_warehouse_id' => $references['source']->id,
                'destination_warehouse_id' => $references['destination']->id,
                'transfer_number' => 'TRF-000001',
                'requested_at' => '2026-06-30 09:00:00',
                'notes' => 'Kirim stok ke cabang.',
                'items' => [[
                    'source_stock_id' => $references['stock']->id,
                    'requested_quantity' => 4,
                    'notes' => 'Transfer batch utama.',
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.transfer_number', 'TRF-000001')
            ->assertJsonPath('data.status', WarehouseTransferStatus::Requested->value);

        $transfer = WarehouseTransfer::query()->where('transfer_number', 'TRF-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('warehouse-transfers.approve', $transfer))
            ->assertOk()
            ->assertJsonPath('data.status', WarehouseTransferStatus::Approved->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('warehouse-transfers.ship', $transfer))
            ->assertOk()
            ->assertJsonPath('data.status', WarehouseTransferStatus::Shipped->value)
            ->assertJsonPath('data.requested_quantity', 4)
            ->assertJsonPath('data.shipped_quantity', 4)
            ->assertJsonPath('data.received_quantity', 0)
            ->assertJsonPath('data.in_transit_quantity', 4)
            ->assertJsonPath('data.outstanding_to_ship', 0);

        $references['stock']->refresh();
        $this->assertSame('6.00', $references['stock']->quantity);
        $this->assertEqualsWithDelta(10, (float) $references['stock']->quantity + 4, 0.000001);
        $this->assertDatabaseHas('stock_movements', [
            'warehouse_id' => $references['source']->id,
            'medicine_id' => $references['medicine']->id,
            'movement_type' => StockMovementType::TransferOut->value,
            'reference_number' => 'TRF-000001',
            'quantity_change' => -4,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('warehouse-transfers.receive', $transfer))
            ->assertOk()
            ->assertJsonPath('data.status', WarehouseTransferStatus::Received->value)
            ->assertJsonPath('data.received_quantity', 4)
            ->assertJsonPath('data.in_transit_quantity', 0);

        $destinationStock = MedicineStock::query()
            ->where('warehouse_id', $references['destination']->id)
            ->where('medicine_id', $references['medicine']->id)
            ->where('batch_number', 'BATCH-TRF')
            ->firstOrFail();

        $this->assertSame('4.00', $destinationStock->quantity);
        $this->assertEqualsWithDelta(10, (float) $references['stock']->quantity + (float) $destinationStock->quantity, 0.000001);
        $this->assertEqualsWithDelta(0, (float) StockMovement::query()
            ->where('reference_number', 'TRF-000001')
            ->sum('quantity_change'), 0.000001);
        $this->assertDatabaseHas('stock_movements', [
            'warehouse_id' => $references['destination']->id,
            'medicine_id' => $references['medicine']->id,
            'movement_type' => StockMovementType::TransferIn->value,
            'reference_number' => 'TRF-000001',
            'quantity_change' => 4,
        ]);
    }

    public function test_warehouse_transfer_rejects_duplicate_source_batch_without_side_effects(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('warehouse-transfers.store'), [
                'source_warehouse_id' => $references['source']->id,
                'destination_warehouse_id' => $references['destination']->id,
                'transfer_number' => 'TRF-DUPLICATE',
                'requested_at' => now()->toDateTimeString(),
                'notes' => 'Validasi batch duplikat.',
                'items' => [
                    [
                        'source_stock_id' => $references['stock']->id,
                        'requested_quantity' => 3,
                    ],
                    [
                        'source_stock_id' => $references['stock']->id,
                        'requested_quantity' => 2,
                    ],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items.1.source_stock_id');

        $this->assertDatabaseMissing('warehouse_transfers', ['transfer_number' => 'TRF-DUPLICATE']);
        $this->assertSame('10.00', $references['stock']->refresh()->quantity);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_warehouse_transfer_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        WarehouseTransfer::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('warehouse-transfers.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function references(): array
    {
        $sourceBranch = Branch::factory()->create();
        $destinationBranch = Branch::factory()->create();
        $source = Warehouse::factory()->create(['branch_id' => $sourceBranch->id, 'code' => 'GDG-SRC']);
        $destination = Warehouse::factory()->create(['branch_id' => $destinationBranch->id, 'code' => 'GDG-DST']);
        $medicine = Medicine::factory()->create();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $sourceBranch->id,
            'warehouse_id' => $source->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'BATCH-TRF',
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => 10,
        ]);

        return compact('source', 'destination', 'medicine', 'stock');
    }
}
