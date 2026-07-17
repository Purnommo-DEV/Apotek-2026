<?php

namespace Tests\Feature;

use App\Enums\ProductType;
use App\Enums\StockMovementType;
use App\Enums\StockOpnameStatus;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\User;
use App\Services\Foundation\InventoryEngine;
use App\Support\ProductGenericSupport;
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

    public function test_stock_adjustment_requires_reference_and_reason_without_creating_side_effects(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $payload = $this->adjustmentPayload($references);
        unset($payload['reference_number'], $payload['notes']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.adjustments.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['reference_number', 'notes']);

        $this->assertDatabaseCount('medicine_stocks', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stock_adjustment_non_batch_non_expiry_product_uses_internal_defaults(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $references['medicine']->forceFill([
            'product_type' => ProductType::Other,
            'classification' => 'produk_lainnya',
            'uses_batch' => false,
            'uses_expiry' => false,
        ])->save();
        $payload = $this->adjustmentPayload($references);

        unset($payload['batch_number'], $payload['expired_at']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.adjustments.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('data.batch_number', ProductGenericSupport::DEFAULT_BATCH_NUMBER)
            ->assertJsonPath('data.quantity', '100.00');

        $stock = MedicineStock::query()
            ->where('branch_id', $references['branch']->id)
            ->where('medicine_id', $references['medicine']->id)
            ->where('batch_number', ProductGenericSupport::DEFAULT_BATCH_NUMBER)
            ->firstOrFail();

        $this->assertSame(ProductGenericSupport::DEFAULT_EXPIRY_DATE, $stock->expired_at?->toDateString());
        $this->assertSame('100.00', $stock->quantity);
    }

    public function test_stock_adjustment_requires_approval_for_non_approver(): void
    {
        $actor = $this->stockEditor();
        $references = $this->references();
        $actor->branches()->attach($references['branch']->id, [
            'is_primary' => true,
            'status' => 'active',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.adjustments.store'), $this->adjustmentPayload($references))
            ->assertAccepted()
            ->assertJsonPath('data.module', 'inventory')
            ->assertJsonPath('data.action', 'stock-adjustment')
            ->assertJsonPath('data.status', 'pending');

        $this->assertDatabaseCount('medicine_stocks', 0);
        $this->assertDatabaseHas('approval_requests', [
            'module' => 'inventory',
            'action' => 'stock-adjustment',
            'status' => 'pending',
            'requested_by' => $actor->id,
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

    public function test_stock_opname_records_difference_without_changing_stock_until_approval(): void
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
            ->assertJsonPath('data.status', StockOpnameStatus::PendingApproval->value)
            ->assertJsonPath('data.approval_status', 'pending');

        $stock->refresh();

        $this->assertSame('50.00', $stock->quantity);
        $this->assertDatabaseCount('stock_opnames', 1);
        $this->assertDatabaseHas('stock_opname_items', [
            'medicine_stock_id' => $stock->id,
            'system_quantity' => 50,
            'counted_quantity' => 45,
            'difference_quantity' => -5,
        ]);
        $this->assertDatabaseMissing('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::Opname->value,
        ]);

        $approval = ApprovalRequest::query()
            ->where('module', 'inventory')
            ->where('action', 'stock-adjustment')
            ->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.adjustments.approve', ['approvalRequest' => $approval]), [
                'approval_notes' => 'Selisih disetujui.',
            ])
            ->assertOk()
            ->assertJsonPath('data.quantity', '45.00');

        $stock->refresh();

        $this->assertSame('45.00', $stock->quantity);
        $this->assertDatabaseHas('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::Correction->value,
            'quantity_change' => -5,
            'quantity_after' => 45,
        ]);
        $this->assertDatabaseHas('approval_requests', [
            'id' => $approval->id,
            'status' => 'approved',
            'approved_by' => $actor->id,
        ]);
        $this->assertDatabaseHas('stock_opnames', [
            'id' => $approval->approvable_id,
            'status' => StockOpnameStatus::Completed->value,
        ]);
    }

    public function test_stock_opname_rejects_stale_approval_after_ledger_changes(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $stock = MedicineStock::factory()->create([
            'branch_id' => $references['branch']->id,
            'medicine_id' => $references['medicine']->id,
            'batch_number' => 'BATCH-STALE',
            'expired_at' => now()->addYear()->toDateString(),
            'quantity' => 50,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.opnames.store'), [
                'medicine_stock_id' => $stock->id,
                'opname_date' => now()->toDateString(),
                'counted_quantity' => 45,
                'notes' => 'Hitung fisik sebelum barang masuk susulan.',
            ])
            ->assertCreated();

        $approval = ApprovalRequest::query()
            ->where('module', 'inventory')
            ->where('action', 'stock-adjustment')
            ->firstOrFail();

        app(InventoryEngine::class)->applyToStock(
            $stock,
            StockMovementType::AdjustmentIn,
            5,
            $actor,
            [
                'reference_number' => 'ADJ-AFTER-COUNT',
                'notes' => 'Barang ditemukan setelah penghitungan fisik.',
            ]
        );

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('stocks.adjustments.approve', ['approvalRequest' => $approval]), [
                'approval_notes' => 'Coba setujui snapshot lama.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('approval_request');

        $this->assertSame('55.00', $stock->refresh()->quantity);
        $this->assertSame('pending', $approval->refresh()->status);
        $this->assertSame(StockOpnameStatus::PendingApproval, $approval->approvable->refresh()->status);
        $this->assertDatabaseMissing('stock_movements', [
            'medicine_stock_id' => $stock->id,
            'movement_type' => StockMovementType::Correction->value,
            'reference_number' => $approval->approvable->opname_number,
        ]);
    }

    public function test_inventory_snapshot_reconciles_with_continuous_movement_ledger(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        foreach ([
            [StockMovementType::AdjustmentIn, 100, 'INV-REC-001'],
            [StockMovementType::AdjustmentOut, 15, 'INV-REC-002'],
            [StockMovementType::Correction, 80, 'INV-REC-003'],
        ] as [$movementType, $quantity, $reference]) {
            $this->actingAs($actor)
                ->withSession(['auth_last_activity' => now()->timestamp])
                ->postJson(route('stocks.adjustments.store'), $this->adjustmentPayload($references, [
                    'movement_type' => $movementType->value,
                    'quantity' => $quantity,
                    'reference_number' => $reference,
                ]))
                ->assertCreated();
        }

        $stock = MedicineStock::query()->where('medicine_id', $references['medicine']->id)->firstOrFail();
        $movements = StockMovement::query()
            ->where('medicine_stock_id', $stock->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $movements);
        $expectedBefore = 0.0;
        foreach ($movements as $movement) {
            $this->assertEqualsWithDelta($expectedBefore, (float) $movement->quantity_before, 0.000001);
            $this->assertEqualsWithDelta(
                (float) $movement->quantity_before + (float) $movement->quantity_change,
                (float) $movement->quantity_after,
                0.000001
            );
            $expectedBefore = (float) $movement->quantity_after;
        }

        $this->assertSame('80.00', $stock->refresh()->quantity);
        $this->assertEqualsWithDelta(80, (float) $movements->sum('quantity_change'), 0.000001);
        $this->assertEqualsWithDelta(80, (float) $movements->last()->quantity_after, 0.000001);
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

    private function stockEditor(): User
    {
        $this->seed(PermissionSeeder::class);

        $role = Role::factory()->create([
            'name' => 'stock-editor',
            'display_name' => 'Stock Editor',
        ]);
        $role->permissions()->sync(Permission::query()
            ->whereIn('name', ['stocks.view', 'stocks.edit'])
            ->pluck('id')
            ->all());

        $user = User::factory()->create();
        $user->roles()->attach($role);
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
