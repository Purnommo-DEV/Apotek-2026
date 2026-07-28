<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineUnit;
use App\Models\Permission;
use App\Models\PurchaseRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_create_system_roles_and_permissions(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $this->assertDatabaseHas('roles', [
            'name' => 'super-admin',
            'is_system' => true,
        ]);
        $this->assertDatabaseHas('roles', [
            'name' => 'purchasing',
            'display_name' => 'Purchasing',
            'is_system' => true,
        ]);
        $this->assertDatabaseHas('permissions', [
            'name' => 'roles.view',
            'module' => 'roles',
            'action' => 'view',
        ]);
        $this->assertTrue(Role::query()->where('name', 'super-admin')->first()->permissions()->exists());
    }

    public function test_user_without_permission_cannot_access_role_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('roles.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_role_and_permission_pages(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('roles.index'))
            ->assertOk();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('permissions.index'))
            ->assertOk();
    }

    public function test_role_can_be_created_updated_and_soft_deleted(): void
    {
        $user = $this->superAdmin();
        $permissions = Permission::query()->whereIn('name', ['roles.view', 'roles.create'])->pluck('id')->all();

        $createResponse = $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('roles.store'), [
                'name' => 'Branch Auditor',
                'display_name' => 'Branch Auditor',
                'description' => 'Audit role',
                'permission_ids' => $permissions,
            ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.name', 'branch-auditor');

        $role = Role::query()->where('name', 'branch-auditor')->firstOrFail();

        $this->assertCount(2, $role->permissions);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('roles.update', $role), [
                'name' => 'Branch Auditor Updated',
                'display_name' => 'Branch Auditor Updated',
                'description' => 'Updated',
                'permission_ids' => [$permissions[0]],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'branch-auditor-updated');

        $role->refresh();

        $this->assertSame('Branch Auditor Updated', $role->display_name);
        $this->assertCount(1, $role->permissions);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('roles.destroy', $role))
            ->assertOk();

        $this->assertSoftDeleted('roles', ['id' => $role->id]);
    }

    public function test_system_role_cannot_be_deleted(): void
    {
        $user = $this->superAdmin();
        $systemRole = Role::query()->where('name', 'super-admin')->firstOrFail();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('roles.destroy', $systemRole))
            ->assertForbidden();
    }

    public function test_permission_can_be_created_updated_and_soft_deleted(): void
    {
        $user = $this->superAdmin();

        $createResponse = $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('permissions.store'), [
                'module' => 'audit log',
                'action' => 'view',
                'display_name' => 'Audit Log - Lihat',
                'description' => 'Melihat audit log',
            ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.name', 'audit_log.view');

        $permission = Permission::query()->where('name', 'audit_log.view')->firstOrFail();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('permissions.update', $permission), [
                'module' => 'audit log',
                'action' => 'export',
                'display_name' => 'Audit Log - Export',
                'description' => 'Export audit log',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'audit_log.export');

        $permission->refresh();

        $this->assertSame('export', $permission->action);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('permissions.destroy', $permission))
            ->assertOk();

        $this->assertSoftDeleted('permissions', ['id' => $permission->id]);
    }

    public function test_system_permission_cannot_be_deleted(): void
    {
        $user = $this->superAdmin();
        $permission = Permission::query()->where('name', 'roles.view')->firstOrFail();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('permissions.destroy', $permission))
            ->assertForbidden();
    }

    public function test_permission_middleware_and_gate_allow_granted_permission(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $role = Role::query()->create([
            'name' => 'role-reader',
            'display_name' => 'Role Reader',
        ]);
        $role->permissions()->sync([
            Permission::query()->where('name', 'roles.view')->value('id'),
            Permission::query()->where('name', 'dashboard.view')->value('id'),
        ]);

        $user = User::factory()->create();
        $user->roles()->attach($role);
        $user->load('roles.permissions');

        $this->assertTrue(Gate::forUser($user)->allows('permission', 'roles.view'));
        $this->assertFalse(Gate::forUser($user)->allows('permission', 'roles.create'));

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('roles.index'))
            ->assertOk();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('roles.store'), [
                'name' => 'blocked',
                'display_name' => 'Blocked',
            ])
            ->assertForbidden();
    }

    public function test_datatable_endpoints_return_json(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('roles.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('permissions.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    public function test_operational_roles_keep_expected_permission_boundaries(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $cashier = Role::query()->where('name', 'kasir')->with('permissions')->firstOrFail();
        $pharmacist = Role::query()->where('name', 'apoteker')->with('permissions')->firstOrFail();
        $owner = Role::query()->where('name', 'owner')->with('permissions')->firstOrFail();
        $branchAdmin = Role::query()->where('name', 'admin-cabang')->with('permissions')->firstOrFail();
        $superAdmin = Role::query()->where('name', 'super-admin')->with('permissions')->firstOrFail();

        $this->assertTrue($cashier->permissions->contains('name', 'sales.create'));
        $this->assertFalse($cashier->permissions->contains('name', 'purchases.view'));
        $this->assertFalse($cashier->permissions->contains('name', 'reports.export'));

        $this->assertTrue($pharmacist->permissions->contains('name', 'returns.approve'));
        $this->assertFalse($pharmacist->permissions->contains('name', 'returns.delete'));

        $this->assertTrue($owner->permissions->contains('name', 'reports.export'));
        $this->assertFalse($owner->permissions->contains('name', 'sales.create'));

        $this->assertTrue($branchAdmin->permissions->contains('name', 'purchases.create'));
        $this->assertFalse($branchAdmin->permissions->contains('name', 'roles.delete'));

        $this->assertSame(Permission::query()->count(), $superAdmin->permissions->count());
    }

    public function test_purchasing_role_uses_existing_permissions_with_least_privilege_boundaries(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $purchasing = Role::query()
            ->where('name', 'purchasing')
            ->with('permissions')
            ->firstOrFail();
        $expectedPermissions = [
            'dashboard.view',
            'medicines.view',
            'procurement-letters.view',
            'purchase-requests.create',
            'purchase-requests.delete',
            'purchase-requests.edit',
            'purchase-requests.export',
            'purchase-requests.view',
            'purchases.create',
            'purchases.delete',
            'purchases.edit',
            'purchases.export',
            'purchases.view',
            'regulatory.download',
            'regulatory.generate',
            'regulatory.print',
            'regulatory.resolve',
            'regulatory.view',
            'return-reasons.view',
            'returns.create',
            'returns.delete',
            'returns.edit',
            'returns.export',
            'returns.view',
            'stocks.view',
            'supplier-invoices.create',
            'supplier-invoices.delete',
            'supplier-invoices.edit',
            'supplier-invoices.export',
            'supplier-invoices.view',
            'suppliers.view',
            'warehouses.view',
        ];
        $actualPermissions = $purchasing->permissions->pluck('name')->sort()->values()->all();

        sort($expectedPermissions);

        $this->assertSame($expectedPermissions, $actualPermissions);
        $this->assertFalse($purchasing->permissions->contains('name', 'purchase-requests.approve'));
        $this->assertFalse($purchasing->permissions->contains('name', 'supplier-invoices.approve'));
        $this->assertFalse($purchasing->permissions->contains('name', 'returns.approve'));
        $this->assertFalse($purchasing->permissions->contains('name', 'supplier-payments.view'));
        $this->assertFalse($purchasing->permissions->contains('name', 'financial-records.view'));
        $this->assertFalse($purchasing->permissions->contains('name', 'users.view'));
        $this->assertFalse($purchasing->permissions->contains('name', 'roles.view'));
        $this->assertFalse($purchasing->permissions->contains('name', 'permissions.view'));
        $this->assertFalse($purchasing->permissions->contains('name', 'settings.view'));
        $this->assertFalse($purchasing->permissions->contains('name', 'audit-trails.view'));
    }

    public function test_purchasing_role_can_access_procurement_pages_but_not_approval_finance_or_governance(): void
    {
        $user = $this->purchasingUser();
        $session = ['auth_last_activity' => now()->timestamp];

        foreach ([
            'procurement-dashboard.index',
            'purchase-requests.index',
            'purchases.index',
            'supplier-invoices.index',
            'returns.index',
        ] as $routeName) {
            $this->actingAs($user)
                ->withSession($session)
                ->get(route($routeName))
                ->assertOk();
        }

        foreach ([
            'approvals.index',
            'supplier-payments.index',
            'financial-records.index',
            'users.index',
            'roles.index',
            'permissions.index',
            'settings.index',
            'audit-trails.index',
        ] as $routeName) {
            $this->actingAs($user)
                ->withSession($session)
                ->get(route($routeName))
                ->assertForbidden();
        }
    }

    public function test_purchasing_operation_is_recorded_by_existing_audit_flow(): void
    {
        $user = $this->purchasingUser();
        $branch = Branch::factory()->create();
        $warehouse = Warehouse::factory()->create(['branch_id' => $branch->id]);
        $unit = MedicineUnit::factory()->create();
        $medicine = Medicine::factory()->create([
            'medicine_unit_id' => $unit->id,
            'base_unit_id' => $unit->id,
            'purchase_unit_id' => $unit->id,
        ]);
        $user->branches()->attach($branch, ['is_primary' => true, 'status' => 'active']);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('purchase-requests.store'), [
                'request_date' => '2026-07-13',
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'priority' => 'normal',
                'estimated_needed_date' => '2026-07-20',
                'notes' => 'Audit role Purchasing.',
                'items' => [[
                    'medicine_id' => $medicine->id,
                    'unit_id' => $unit->id,
                    'requested_quantity' => 2,
                ]],
            ])
            ->assertCreated();

        $purchaseRequest = PurchaseRequest::query()->firstOrFail();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'event' => 'purchase_request.created',
            'module' => 'purchase-requests',
            'auditable_id' => $purchaseRequest->id,
        ]);
    }

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }

    private function purchasingUser(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'purchasing')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }
}
