<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_greenfield_bootstrap_admin_completes_first_login_password_rotation_and_logout(): void
    {
        config()->set('production.bootstrap_admin', [
            'name' => 'Administrator Greenfield',
            'email' => 'admin.greenfield@example.test',
            'password' => 'Bootstrap!2026Secure',
        ]);

        $this->seed(DatabaseSeeder::class);

        $admin = User::query()->where('email', 'admin.greenfield@example.test')->firstOrFail();
        $this->assertTrue($admin->force_password_change);

        $this->postJson(route('login.store'), [
            'email' => $admin->email,
            'password' => 'Bootstrap!2026Secure',
        ])
            ->assertOk()
            ->assertJsonPath('redirect', route('password.force.edit'));

        $this->putJson(route('password.force.update'), [
            'current_password' => 'Bootstrap!2026Secure',
            'password' => 'Operational!2026Secure',
            'password_confirmation' => 'Operational!2026Secure',
        ])->assertOk();

        $admin->refresh();
        $this->assertFalse($admin->force_password_change);
        $this->assertNotNull($admin->password_changed_at);
        $this->assertTrue(Hash::check('Operational!2026Secure', $admin->password));

        $this->postJson(route('logout'))->assertOk();
        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $admin->id,
            'status' => 'logout',
        ]);
    }

    public function test_login_page_can_be_rendered(): void
    {
        $this->get(route('login'))->assertOk();
    }

    public function test_active_user_can_login_with_remember_me(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'force_password_change' => false,
        ]);

        $response = $this->postJson(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
            'remember' => true,
        ]);

        $response
            ->assertOk()
            ->assertJsonPath('redirect', route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => 'success',
        ]);
        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_cashier_is_redirected_to_pos_after_login(): void
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);

        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'force_password_change' => false,
        ]);
        $user->roles()->attach(Role::query()->where('name', 'kasir')->firstOrFail());

        $this->postJson(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('redirect', route('sales.index'));
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'status' => UserStatus::Inactive,
        ]);

        $response = $this->postJson(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertUnprocessable();
        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'status' => 'failed',
            'failure_reason' => 'Akun tidak aktif.',
        ]);
    }

    public function test_user_with_forced_password_change_is_redirected_before_dashboard(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'force_password_change' => true,
        ]);

        $this->postJson(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertJsonPath('redirect', route('password.force.edit'));

        $this->get(route('dashboard'))->assertRedirect(route('password.force.edit'));
    }

    public function test_forced_password_can_be_changed(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
            'force_password_change' => true,
        ]);

        $response = $this
            ->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('password.force.update'), [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertOk()
            ->assertJsonPath('redirect', route('dashboard'));

        $user->refresh();

        $this->assertFalse($user->force_password_change);
        $this->assertTrue(Hash::check('new-password', $user->password));
        $this->assertNotNull($user->password_changed_at);
    }

    public function test_logout_marks_login_history_as_logout(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
        ]);

        $this->postJson(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        $this->postJson(route('logout'))->assertOk();

        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'status' => 'logout',
        ]);
    }

    public function test_password_reset_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->postJson(route('password.email'), [
            'email' => $user->email,
        ])->assertOk();

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_session_timeout_logs_out_user(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password'),
        ]);

        $this->postJson(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        $this
            ->withSession(['auth_last_activity' => now()->subMinutes(config('session.lifetime') + 1)->timestamp])
            ->getJson(route('dashboard'))
            ->assertStatus(419)
            ->assertJsonPath('redirect', route('login'));

        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', [
            'user_id' => $user->id,
            'status' => 'timeout',
        ]);
    }
}
