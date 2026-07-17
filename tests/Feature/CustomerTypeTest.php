<?php

namespace Tests\Feature;

use App\Models\CustomerType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_customer_type_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('customer-types.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_customer_type_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('customer-types.index'))
            ->assertOk()
            ->assertSee('Jenis Pelanggan');
    }

    public function test_customer_type_can_be_created_and_listed(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('customer-types.store'), [
                'code' => 'member',
                'name' => 'Member',
                'default_discount_percent' => 5,
                'is_default' => false,
                'is_active' => true,
                'notes' => 'Harga member retail.',
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'Customer Type berhasil ditambahkan.')
            ->assertJsonPath('data.code', 'MEMBER');

        $this->assertDatabaseHas('customer_types', [
            'code' => 'MEMBER',
            'name' => 'Member',
            'default_discount_percent' => 5,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('customer-types.datatable'))
            ->assertOk()
            ->assertJsonPath('data.0.code', 'MEMBER')
            ->assertJsonPath('data.0.discount_label', '5,00%');
    }

    public function test_only_one_customer_type_can_be_default(): void
    {
        $user = $this->superAdmin();
        $general = CustomerType::query()->create([
            'code' => 'UMUM',
            'name' => 'Umum',
            'default_discount_percent' => 0,
            'is_default' => true,
            'is_active' => true,
        ]);
        $member = CustomerType::query()->create([
            'code' => 'MEMBER',
            'name' => 'Member',
            'default_discount_percent' => 5,
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('customer-types.update', ['customerType' => $member]), [
                'code' => 'member vip',
                'name' => 'Member VIP',
                'default_discount_percent' => 7.5,
                'is_default' => true,
                'is_active' => true,
                'notes' => 'Default baru.',
            ])
            ->assertOk()
            ->assertJsonPath('data.code', 'MEMBER-VIP')
            ->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('customer_types', [
            'id' => $general->id,
            'is_default' => false,
        ]);
        $this->assertDatabaseHas('customer_types', [
            'id' => $member->id,
            'code' => 'MEMBER-VIP',
            'is_default' => true,
        ]);
    }

    public function test_default_customer_type_cannot_be_deleted_but_regular_type_can(): void
    {
        $user = $this->superAdmin();
        $defaultType = CustomerType::query()->create([
            'code' => 'UMUM',
            'name' => 'Umum',
            'default_discount_percent' => 0,
            'is_default' => true,
            'is_active' => true,
        ]);
        $member = CustomerType::query()->create([
            'code' => 'MEMBER',
            'name' => 'Member',
            'default_discount_percent' => 5,
            'is_default' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('customer-types.destroy', ['customerType' => $defaultType]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Customer Type default tidak dapat dihapus.');

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('customer-types.destroy', ['customerType' => $member]))
            ->assertOk()
            ->assertJsonPath('message', 'Customer Type berhasil dihapus.');

        $this->assertSoftDeleted('customer_types', [
            'id' => $member->id,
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
}
