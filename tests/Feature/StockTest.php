<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_stock_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('stocks.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_stock_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('stocks.index'))
            ->assertOk();
    }

    public function test_stock_adjustment_in_creates_stock_and_movement(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.adjustments.store'), $this->adjustmentPayload($references))
            ->assertCreated()
            ->assertJsonPath('data.batch_number', 'BATCH-001')
            ->assertJsonPath('data.quantity', '100.00');

        $stock = MedicineStock::query()
            ->where('branch_id', $references['branch']->id)
            ->where('medicine_id', $references['medicine']->id)
            ->where('batch_number', 'BATCH-001')
            ->firstOrFail();

        $this->assertSame('100.00', $stock->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::AdjustmentIn->value,
            'quantity_before' => 0,
            'quantity_change' => 100,
            'quantity_after' => 100,
        ]);
    }

    public function test_stock_adjustment_out_decreases_stock_and_blocks_negative_stock(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $references['branch']->id,
            'medicine_id' => $references['medicine']->id,
            'batch_number' => 'BATCH-001',
            'expired_at' => '2027-06-29',
            'quantity' => 50,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.adjustments.store'), $this->adjustmentPayload($references, [
                'movement_type' => StockMovementType::AdjustmentOut->value,
                'quantity' => 20,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.quantity', '30.00');

        $stock->refresh();

        $this->assertSame('30.00', $stock->quantity);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.adjustments.store'), $this->adjustmentPayload($references, [
                'movement_type' => StockMovementType::AdjustmentOut->value,
                'quantity' => 40,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');
    }

    public function test_stock_correction_sets_final_quantity(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $references['branch']->id,
            'medicine_id' => $references['medicine']->id,
            'batch_number' => 'BATCH-001',
            'expired_at' => '2027-06-29',
            'quantity' => 50,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.adjustments.store'), $this->adjustmentPayload($references, [
                'movement_type' => StockMovementType::Correction->value,
                'quantity' => 70,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.quantity', '70.00');

        $stock->refresh();

        $this->assertSame('70.00', $stock->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::Correction->value,
            'quantity_before' => 50,
            'quantity_change' => 20,
            'quantity_after' => 70,
        ]);
    }

    public function test_stock_opname_records_difference_and_movement(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $references['branch']->id,
            'medicine_id' => $references['medicine']->id,
            'batch_number' => 'BATCH-001',
            'expired_at' => '2027-06-29',
            'quantity' => 50,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.opnames.store'), [
                'medicine_stock_id' => $stock->id,
                'opname_date' => '2026-06-29',
                'counted_quantity' => 45,
                'notes' => 'Selisih opname.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'completed');

        $stock->refresh();

        $this->assertSame('45.00', $stock->quantity);
        $this->assertDatabaseCount('stock_opnames', 1);
        $this->assertDatabaseHas('stock_opname_items', [
            'medicine_stock_id' => $stock->id,
            'system_quantity' => 50,
            'counted_quantity' => 45,
            'difference_quantity' => -5,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::Opname->value,
            'quantity_change' => -5,
            'quantity_after' => 45,
        ]);
    }

    public function test_stock_datatables_return_json(): void
    {
        $actor = $this->superAdmin();

        MedicineStock::factory()->count(3)->create();
        StockMovement::factory()->count(2)->create();
        StockOpname::factory()->count(1)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('stocks.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('stocks.movements.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
        return [
            'branch' => Branch::factory()->create(),
            'medicine' => Medicine::factory()->create([
                'minimum_stock' => 10,
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function adjustmentPayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $references['branch']->id,
            'medicine_id' => $references['medicine']->id,
            'batch_number' => 'BATCH-001',
            'expired_at' => '2027-06-29',
            'received_at' => '2026-06-29',
            'movement_type' => StockMovementType::AdjustmentIn->value,
            'quantity' => 100,
            'reference_number' => 'ADJ-001',
            'notes' => 'Penyesuaian stok.',
        ], $overrides);
    }
}
