<?php

namespace Tests\Feature;

use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BranchTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_branch_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('branches.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_branch_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('branches.index'))
            ->assertOk();
    }

    public function test_branch_can_be_created_updated_and_soft_deleted(): void
    {
        $user = $this->superAdmin();
        $mappedUser = User::factory()->create();

        $payload = $this->branchPayload([
            'user_ids' => [$user->id, $mappedUser->id],
            'primary_user_id' => $mappedUser->id,
        ]);

        $createResponse = $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('branches.store'), $payload);

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.code', 'CBG-001')
            ->assertJsonPath('data.primary_user_id', $mappedUser->id);

        $branch = Branch::query()->where('code', 'CBG-001')->firstOrFail();

        $this->assertSame(7, $branch->operatingHours()->count());
        $this->assertSame(2, $branch->users()->count());
        $this->assertDatabaseHas('branch_user', [
            'branch_id' => $branch->id,
            'user_id' => $mappedUser->id,
            'is_primary' => true,
        ]);

        $updatePayload = $this->branchPayload([
            'code' => 'CBG-002',
            'name' => 'Cabang Bandung',
            'city' => 'Bandung',
            'status' => BranchStatus::Inactive->value,
            'user_ids' => [$user->id],
            'primary_user_id' => $user->id,
        ]);
        $updatePayload['operating_hours'][0]['is_closed'] = true;
        $updatePayload['operating_hours'][0]['open_time'] = null;
        $updatePayload['operating_hours'][0]['close_time'] = null;

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('branches.update', $branch), $updatePayload)
            ->assertOk()
            ->assertJsonPath('data.code', 'CBG-002')
            ->assertJsonPath('data.status', BranchStatus::Inactive->value);

        $branch->refresh();

        $this->assertSame('Bandung', $branch->city);
        $this->assertSame(1, $branch->users()->count());
        $this->assertTrue($branch->operatingHours()->where('day_of_week', 0)->first()->is_closed);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('branches.destroy', $branch))
            ->assertOk();

        $this->assertSoftDeleted('branches', ['id' => $branch->id]);
        $this->assertDatabaseMissing('branch_user', [
            'branch_id' => $branch->id,
            'user_id' => $user->id,
        ]);
    }

    public function test_primary_user_must_be_mapped_to_branch(): void
    {
        $user = $this->superAdmin();
        $mappedUser = User::factory()->create();
        $otherUser = User::factory()->create();

        $payload = $this->branchPayload([
            'user_ids' => [$mappedUser->id],
            'primary_user_id' => $otherUser->id,
        ]);

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('branches.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('primary_user_id');
    }

    public function test_operating_hour_close_time_must_be_after_open_time(): void
    {
        $user = $this->superAdmin();
        $payload = $this->branchPayload();
        $payload['operating_hours'][1]['open_time'] = '18:00';
        $payload['operating_hours'][1]['close_time'] = '08:00';

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('branches.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('operating_hours.1.close_time');
    }

    public function test_branch_datatable_returns_json(): void
    {
        $user = $this->superAdmin();
        Branch::factory()->count(3)->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('branches.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
    private function branchPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'code' => 'CBG-001',
            'name' => 'Cabang Utama',
            'phone' => '021-111111',
            'address' => 'Jl. Sehat No. 1',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'postal_code' => '10110',
            'status' => BranchStatus::Active->value,
            'user_ids' => [],
            'primary_user_id' => null,
            'operating_hours' => collect(range(0, 6))
                ->map(fn (int $day): array => [
                    'day_of_week' => $day,
                    'open_time' => '08:00',
                    'close_time' => '21:00',
                    'is_closed' => false,
                ])
                ->all(),
        ], $overrides);
    }
}
