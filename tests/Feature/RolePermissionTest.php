<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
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

    private function superAdmin(): User
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $user->load('roles.permissions');

        return $user;
    }
}
