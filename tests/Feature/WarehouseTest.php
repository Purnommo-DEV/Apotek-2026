<?php

namespace Tests\Feature;

use App\Enums\WarehouseStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseMapping;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_warehouse_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('warehouses.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_warehouse_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('warehouses.index'))
            ->assertOk();
    }

    public function test_warehouse_can_be_created_updated_and_deleted(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('warehouses.store'), $this->warehousePayload([
                'branch_id' => $branch->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.code', 'GDG-CBG-001')
            ->assertJsonPath('data.type', WarehouseType::Branch->value);

        $warehouse = Warehouse::query()->where('code', 'GDG-CBG-001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('warehouses.update', $warehouse), $this->warehousePayload([
                'branch_id' => null,
                'code' => 'GDG-PST-001',
                'name' => 'Gudang Pusat',
                'type' => WarehouseType::Central->value,
                'is_default' => true,
            ]))
            ->assertOk()
            ->assertJsonPath('data.code', 'GDG-PST-001')
            ->assertJsonPath('data.type', WarehouseType::Central->value);

        $warehouse->refresh();
        $this->assertNull($warehouse->branch_id);
        $this->assertTrue($warehouse->is_default);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('warehouses.destroy', $warehouse))
            ->assertOk();

        $this->assertSoftDeleted('warehouses', ['id' => $warehouse->id]);
    }

    public function test_warehouse_mapping_can_be_created_updated_and_deleted(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $anotherBranch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('warehouses.mappings.store'), [
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'is_primary' => true,
                'notes' => 'Gudang utama cabang.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.branch_id', $branch->id)
            ->assertJsonPath('data.is_primary', true);

        $mapping = WarehouseMapping::query()->where('warehouse_id', $warehouse->id)->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('warehouses.mappings.update', $mapping), [
                'branch_id' => $anotherBranch->id,
                'warehouse_id' => $warehouse->id,
                'is_primary' => false,
                'notes' => 'Dipindahkan mapping.',
            ])
            ->assertOk()
            ->assertJsonPath('data.branch_id', $anotherBranch->id)
            ->assertJsonPath('data.is_primary', false);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('warehouses.mappings.destroy', $mapping))
            ->assertOk();

        $this->assertDatabaseMissing('warehouse_mappings', ['id' => $mapping->id]);
    }

    public function test_warehouse_datatables_return_json(): void
    {
        $actor = $this->superAdmin();

        Warehouse::factory()->count(2)->create();
        WarehouseMapping::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('warehouses.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('warehouses.mappings.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function warehousePayload(array $overrides = []): array
    {
        return array_replace([
            'code' => 'GDG-CBG-001',
            'name' => 'Gudang Cabang',
            'type' => WarehouseType::Branch->value,
            'status' => WarehouseStatus::Active->value,
            'is_default' => false,
            'address' => 'Jl. Gudang No. 1',
            'phone' => '021000001',
            'notes' => 'Gudang test.',
        ], $overrides);
    }
}
