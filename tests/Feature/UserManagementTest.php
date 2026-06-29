<?php

namespace Tests\Feature;

use App\Enums\BranchStatus;
use App\Enums\UserStatus;
use App\Models\Branch;
use App\Models\LoginHistory;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_user_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_user_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('users.index'))
            ->assertOk();
    }

    public function test_user_can_be_created_updated_and_soft_deleted(): void
    {
        $actor = $this->superAdmin();
        $role = Role::query()->where('name', 'kasir')->firstOrFail();
        $branch = Branch::factory()->create([
            'status' => BranchStatus::Active,
        ]);

        $createResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('users.store'), [
                'name' => 'Kasir Cabang',
                'email' => 'kasir@example.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'status' => UserStatus::Active->value,
                'force_password_change' => true,
                'role_ids' => [$role->id],
                'branch_ids' => [$branch->id],
                'primary_branch_id' => $branch->id,
            ]);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.email', 'kasir@example.test')
            ->assertJsonPath('data.primary_branch_id', $branch->id);

        $user = User::query()->where('email', 'kasir@example.test')->firstOrFail();

        $this->assertTrue(Hash::check('password123', $user->password));
        $this->assertTrue($user->force_password_change);
        $this->assertDatabaseHas('role_user', [
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);
        $this->assertDatabaseHas('branch_user', [
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'is_primary' => true,
        ]);

        $newRole = Role::query()->where('name', 'apoteker')->firstOrFail();
        $newBranch = Branch::factory()->create([
            'status' => BranchStatus::Active,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('users.update', $user), [
                'name' => 'Apoteker Cabang',
                'email' => 'apoteker@example.test',
                'status' => UserStatus::Inactive->value,
                'force_password_change' => false,
                'role_ids' => [$newRole->id],
                'branch_ids' => [$newBranch->id],
                'primary_branch_id' => $newBranch->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.email', 'apoteker@example.test')
            ->assertJsonPath('data.status', UserStatus::Inactive->value);

        $user->refresh();

        $this->assertSame('Apoteker Cabang', $user->name);
        $this->assertFalse($user->force_password_change);
        $this->assertDatabaseMissing('role_user', [
            'user_id' => $user->id,
            'role_id' => $role->id,
        ]);
        $this->assertDatabaseHas('role_user', [
            'user_id' => $user->id,
            'role_id' => $newRole->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('users.destroy', $user))
            ->assertOk();

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('role_user', [
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseMissing('branch_user', [
            'user_id' => $user->id,
        ]);
    }

    public function test_primary_branch_must_be_mapped_to_user(): void
    {
        $actor = $this->superAdmin();
        $role = Role::query()->where('name', 'kasir')->firstOrFail();
        $mappedBranch = Branch::factory()->create();
        $otherBranch = Branch::factory()->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('users.store'), [
                'name' => 'Invalid Branch',
                'email' => 'invalid-branch@example.test',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'status' => UserStatus::Active->value,
                'role_ids' => [$role->id],
                'branch_ids' => [$mappedBranch->id],
                'primary_branch_id' => $otherBranch->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('primary_branch_id');
    }

    public function test_user_password_can_be_reset(): void
    {
        $actor = $this->superAdmin();
        $target = User::factory()->create([
            'password' => Hash::make('old-password'),
            'force_password_change' => false,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('users.reset-password', $target), [
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
                'force_password_change' => true,
            ])
            ->assertOk();

        $target->refresh();

        $this->assertTrue(Hash::check('new-password', $target->password));
        $this->assertTrue($target->force_password_change);
        $this->assertNotNull($target->password_changed_at);
    }

    public function test_user_can_be_activated_and_deactivated(): void
    {
        $actor = $this->superAdmin();
        $target = User::factory()->create([
            'status' => UserStatus::Active,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('users.deactivate', $target))
            ->assertOk();

        $this->assertSame(UserStatus::Inactive, $target->fresh()->status);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('users.activate', $target))
            ->assertOk();

        $this->assertSame(UserStatus::Active, $target->fresh()->status);
    }

    public function test_user_cannot_delete_current_account(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('users.destroy', $actor))
            ->assertForbidden();
    }

    public function test_login_history_endpoint_returns_json(): void
    {
        $actor = $this->superAdmin();
        $target = User::factory()->create();

        LoginHistory::query()->create([
            'user_id' => $target->id,
            'email' => $target->email,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Test Agent',
            'logged_in_at' => now(),
            'logged_out_at' => now(),
            'status' => 'logout',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('users.login-histories', [
                'user' => $target->id,
                'draw' => 1,
                'start' => 0,
                'length' => 10,
            ]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    public function test_user_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();
        User::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('users.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
