<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AuditTrailTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_audit_trail(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('audit-trails.index'))
            ->assertForbidden();
    }

    public function test_auth_login_and_logout_are_recorded(): void
    {
        $user = User::factory()->create();

        Event::dispatch(new Login('web', $user, false));
        Event::dispatch(new Logout('web', $user));

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'event' => 'auth.login',
            'action' => 'login',
            'module' => 'auth',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $user->id,
            'event' => 'auth.logout',
            'action' => 'logout',
            'module' => 'auth',
        ]);
    }

    public function test_model_create_update_delete_are_recorded_for_authenticated_user(): void
    {
        $actor = $this->superAdmin();
        $this->actingAs($actor);

        $branch = Branch::factory()->create([
            'code' => 'AUD',
            'name' => 'Audit Branch',
        ]);
        $branch->fill(['name' => 'Audit Branch Updated'])->save();
        $branch->delete();

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $actor->id,
            'event' => 'model.created',
            'action' => 'created',
            'module' => 'branches',
            'auditable_type' => Branch::class,
            'auditable_id' => $branch->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $actor->id,
            'event' => 'model.updated',
            'action' => 'updated',
            'auditable_type' => Branch::class,
            'auditable_id' => $branch->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $actor->id,
            'event' => 'model.deleted',
            'action' => 'deleted',
            'auditable_type' => Branch::class,
            'auditable_id' => $branch->id,
        ]);
    }

    public function test_audit_trail_page_and_datatable_work(): void
    {
        $actor = $this->superAdmin();
        AuditLog::query()->create([
            'user_id' => $actor->id,
            'event' => 'model.created',
            'module' => 'branches',
            'action' => 'created',
            'description' => 'Branch created',
            'after' => ['name' => 'Cabang Audit'],
            'created_at' => now(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('audit-trails.index'))
            ->assertOk()
            ->assertSee('Peristiwa')
            ->assertSee('Tindakan')
            ->assertSee('Data - Dibuat');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('audit-trails.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'event' => 'model.created',
            ]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data'])
            ->assertJsonPath('data.0.event', 'model.created')
            ->assertJsonPath('data.0.event_label', 'Data - Dibuat')
            ->assertJsonPath('data.0.action_label', 'Dibuat');
    }

    public function test_audit_target_can_be_searched_using_its_displayed_label(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        AuditLog::query()->create([
            'user_id' => $actor->id,
            'event' => 'model.created',
            'module' => 'branches',
            'action' => 'created',
            'auditable_type' => Branch::class,
            'auditable_id' => $branch->id,
            'description' => 'Branch created',
            'created_at' => now(),
        ]);

        $columns = collect([
            ['created_at_label', 'created_at', true],
            ['user_name', 'user.name', true],
            ['event', 'event', true],
            ['action', 'action', true],
            ['module', 'module', true],
            ['auditable_label', 'auditable_label', true],
            ['changes_count', 'changes_count', false],
            ['ip_address', 'ip_address', true],
            ['description', 'description', true],
        ])->map(fn (array $column): array => [
            'data' => $column[0],
            'name' => $column[1],
            'searchable' => $column[2] ? 'true' : 'false',
            'orderable' => 'false',
            'search' => ['value' => '', 'regex' => 'false'],
        ])->all();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('audit-trails.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'columns' => $columns,
                'search' => ['value' => 'Branch #'.$branch->id, 'regex' => 'false'],
            ]))
            ->assertOk()
            ->assertJsonPath('recordsFiltered', 1)
            ->assertJsonPath('data.0.auditable_label', 'Branch #'.$branch->id);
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
