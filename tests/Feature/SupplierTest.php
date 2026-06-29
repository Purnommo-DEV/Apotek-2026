<?php

namespace Tests\Feature;

use App\Enums\SupplierStatus;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_supplier_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('suppliers.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_supplier_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('suppliers.index'))
            ->assertOk();
    }

    public function test_supplier_can_be_created_updated_and_soft_deleted(): void
    {
        $actor = $this->superAdmin();

        $createResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('suppliers.store'), $this->supplierPayload());

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.code', 'SUP-001')
            ->assertJsonPath('data.name', 'PT Farmasi Sehat');

        $supplier = Supplier::query()->where('code', 'SUP-001')->firstOrFail();

        $this->assertDatabaseHas('suppliers', [
            'id' => $supplier->id,
            'pic_name' => 'Budi Santoso',
            'city' => 'Jakarta',
            'payment_term_days' => 30,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('suppliers.update', $supplier), $this->supplierPayload([
                'code' => 'SUP-002',
                'name' => 'PT Farmasi Bandung',
                'city' => 'Bandung',
                'status' => SupplierStatus::Inactive->value,
                'payment_term_days' => 14,
            ]))
            ->assertOk()
            ->assertJsonPath('data.code', 'SUP-002')
            ->assertJsonPath('data.status', SupplierStatus::Inactive->value);

        $supplier->refresh();

        $this->assertSame('PT Farmasi Bandung', $supplier->name);
        $this->assertSame('Bandung', $supplier->city);
        $this->assertSame(14, $supplier->payment_term_days);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('suppliers.destroy', $supplier))
            ->assertOk();

        $this->assertSoftDeleted('suppliers', ['id' => $supplier->id]);
    }

    public function test_supplier_code_must_be_unique(): void
    {
        $actor = $this->superAdmin();
        Supplier::factory()->create([
            'code' => 'SUP-001',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('suppliers.store'), $this->supplierPayload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
    }

    public function test_supplier_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();
        Supplier::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('suppliers.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
    private function supplierPayload(array $overrides = []): array
    {
        return array_replace([
            'code' => 'SUP-001',
            'name' => 'PT Farmasi Sehat',
            'pic_name' => 'Budi Santoso',
            'phone' => '021-111111',
            'email' => 'supplier@example.test',
            'address' => 'Jl. Distribusi No. 1',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'postal_code' => '10110',
            'tax_number' => '01.234.567.8-999.002',
            'payment_term_days' => 30,
            'status' => SupplierStatus::Active->value,
            'notes' => 'Supplier reguler.',
        ], $overrides);
    }
}
