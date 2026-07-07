<?php

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Models\MembershipLevel;
use App\Models\Patient;
use App\Models\PatientMembership;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MembershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_membership_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('memberships.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_membership_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('memberships.index'))
            ->assertOk();
    }

    public function test_membership_level_can_be_created_updated_and_deleted(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('memberships.levels.store'), $this->levelPayload())
            ->assertCreated()
            ->assertJsonPath('data.code', 'SILVER')
            ->assertJsonPath('data.is_default', true);

        $level = MembershipLevel::query()->where('code', 'SILVER')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('memberships.levels.update', $level), $this->levelPayload([
                'code' => 'GOLD',
                'name' => 'Gold',
                'min_points' => 1000,
                'discount_percent' => 5,
            ]))
            ->assertOk()
            ->assertJsonPath('data.code', 'GOLD');

        $level->refresh();
        $this->assertSame('Gold', $level->name);
        $this->assertSame(1000, $level->min_points);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('memberships.levels.destroy', $level))
            ->assertOk();

        $this->assertSoftDeleted('membership_levels', ['id' => $level->id]);
    }

    public function test_patient_can_be_registered_as_member_and_history_is_recorded(): void
    {
        $actor = $this->superAdmin();
        $patient = Patient::factory()->create();
        $silver = MembershipLevel::factory()->create(['code' => 'SILVER']);
        $gold = MembershipLevel::factory()->create(['code' => 'GOLD']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('memberships.store'), [
                'patient_id' => $patient->id,
                'membership_level_id' => $silver->id,
                'member_number' => 'mem-000001',
                'registered_at' => '2026-06-30',
                'expired_at' => '2027-06-30',
                'status' => MembershipStatus::Active->value,
                'notes' => 'Registrasi awal.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.member_number', 'MEM-000001')
            ->assertJsonPath('data.status', MembershipStatus::Active->value);

        $membership = PatientMembership::query()->where('member_number', 'MEM-000001')->firstOrFail();

        $this->assertDatabaseHas('membership_histories', [
            'patient_id' => $patient->id,
            'membership_level_id' => $silver->id,
            'member_number' => 'MEM-000001',
            'status' => MembershipStatus::Active->value,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('memberships.update', $membership), [
                'patient_id' => $patient->id,
                'membership_level_id' => $gold->id,
                'member_number' => 'MEM-000001',
                'registered_at' => '2026-06-30',
                'expired_at' => '2027-06-30',
                'status' => MembershipStatus::Suspended->value,
                'notes' => 'Upgrade dan suspend sementara.',
            ])
            ->assertOk()
            ->assertJsonPath('data.membership_level_id', $gold->id)
            ->assertJsonPath('data.status', MembershipStatus::Suspended->value);

        $this->assertDatabaseHas('membership_histories', [
            'patient_id' => $patient->id,
            'membership_level_id' => $gold->id,
            'status' => MembershipStatus::Suspended->value,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('memberships.destroy', $membership))
            ->assertOk();

        $this->assertSoftDeleted('patient_memberships', ['id' => $membership->id]);
    }

    public function test_membership_datatables_return_json(): void
    {
        $actor = $this->superAdmin();

        MembershipLevel::factory()->count(2)->create();
        PatientMembership::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('memberships.levels.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('memberships.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('memberships.histories.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
    private function levelPayload(array $overrides = []): array
    {
        return array_replace([
            'code' => 'SILVER',
            'name' => 'Silver',
            'min_points' => 0,
            'discount_percent' => 2.5,
            'is_default' => true,
            'is_active' => true,
            'notes' => 'Level dasar member.',
        ], $overrides);
    }
}
