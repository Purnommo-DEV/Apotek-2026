<?php

namespace Tests\Feature;

use App\Enums\ShiftSessionStatus;
use App\Enums\ShiftStatus;
use App\Models\Branch;
use App\Models\Pharmacist;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_shift_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('shifts.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_shift_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('shifts.index'))
            ->assertOk();
    }

    public function test_shift_can_be_created_updated_and_soft_deleted(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('shifts.store'), $this->shiftPayload())
            ->assertCreated()
            ->assertJsonPath('data.code', 'PG-001')
            ->assertJsonPath('data.name', 'Shift Pagi');

        $shift = Shift::query()->where('code', 'PG-001')->firstOrFail();

        $this->assertDatabaseHas('shifts', [
            'id' => $shift->id,
            'is_cross_day' => false,
        ]);

        $this->assertSame('08:00', $shift->start_time->format('H:i'));
        $this->assertSame('15:00', $shift->end_time->format('H:i'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('shifts.update', $shift), $this->shiftPayload([
                'code' => 'MLM-001',
                'name' => 'Shift Malam',
                'start_time' => '22:00',
                'end_time' => '06:00',
                'is_cross_day' => true,
                'status' => ShiftStatus::Inactive->value,
            ]))
            ->assertOk()
            ->assertJsonPath('data.code', 'MLM-001')
            ->assertJsonPath('data.is_cross_day', true)
            ->assertJsonPath('data.status', ShiftStatus::Inactive->value);

        $shift->refresh();

        $this->assertSame('Shift Malam', $shift->name);
        $this->assertTrue($shift->is_cross_day);
        $this->assertSame(ShiftStatus::Inactive, $shift->status);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('shifts.destroy', $shift))
            ->assertOk();

        $this->assertSoftDeleted('shifts', ['id' => $shift->id]);
    }

    public function test_shift_end_time_must_be_after_start_time_when_not_cross_day(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('shifts.store'), $this->shiftPayload([
                'start_time' => '22:00',
                'end_time' => '06:00',
                'is_cross_day' => false,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_time');
    }

    public function test_shift_session_can_be_opened_and_closed(): void
    {
        $actor = $this->superAdmin();
        $references = $this->sessionReferences();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('shifts.sessions.store'), $this->sessionPayload($references))
            ->assertCreated()
            ->assertJsonPath('data.status', ShiftSessionStatus::Open->value)
            ->assertJsonPath('data.branch_name', $references['branch']->name)
            ->assertJsonPath('data.pharmacist_name', $references['pharmacist']->name);

        $session = ShiftSession::query()->where('branch_id', $references['branch']->id)->firstOrFail();

        $this->assertSame(ShiftSessionStatus::Open, $session->status);
        $this->assertNotNull($session->opened_at);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('shifts.sessions.close', $session), [
                'closing_notes' => 'Shift selesai normal.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', ShiftSessionStatus::Closed->value);

        $session->refresh();

        $this->assertSame(ShiftSessionStatus::Closed, $session->status);
        $this->assertNotNull($session->closed_at);
        $this->assertSame('Shift selesai normal.', $session->closing_notes);
    }

    public function test_duplicate_open_shift_session_for_same_branch_shift_and_date_is_blocked(): void
    {
        $actor = $this->superAdmin();
        $references = $this->sessionReferences();

        ShiftSession::factory()->create([
            'branch_id' => $references['branch']->id,
            'shift_id' => $references['shift']->id,
            'user_id' => $references['user']->id,
            'pharmacist_id' => $references['pharmacist']->id,
            'shift_date' => '2026-06-29',
            'status' => ShiftSessionStatus::Open,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('shifts.sessions.store'), $this->sessionPayload($references))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('shift_id');
    }

    public function test_shift_datatables_return_json(): void
    {
        $actor = $this->superAdmin();

        Shift::factory()->count(3)->create();
        ShiftSession::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('shifts.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('shifts.sessions.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    public function test_shift_session_datatable_uses_configured_operational_timezone(): void
    {
        $actor = $this->superAdmin();
        $session = ShiftSession::factory()->create([
            'opened_at' => Carbon::parse('2026-07-16 15:05:00', 'UTC'),
            'closed_at' => Carbon::parse('2026-07-16 15:39:00', 'UTC'),
            'status' => ShiftSessionStatus::Closed,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('shifts.sessions.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $session->id)
            ->assertJsonPath('data.0.opened_at_label', datetime_id($session->opened_at))
            ->assertJsonPath('data.0.closed_at_label', datetime_id($session->closed_at));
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
     * @return array<string, mixed>
     */
    private function sessionReferences(): array
    {
        return [
            'branch' => Branch::factory()->create(),
            'shift' => Shift::factory()->create([
                'code' => 'PG-001',
                'name' => 'Shift Pagi',
            ]),
            'user' => User::factory()->create(),
            'pharmacist' => Pharmacist::factory()->create(),
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function shiftPayload(array $overrides = []): array
    {
        return array_replace([
            'code' => 'PG-001',
            'name' => 'Shift Pagi',
            'start_time' => '08:00',
            'end_time' => '15:00',
            'is_cross_day' => false,
            'status' => ShiftStatus::Active->value,
            'notes' => 'Shift operasional pagi.',
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function sessionPayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $references['branch']->id,
            'shift_id' => $references['shift']->id,
            'user_id' => $references['user']->id,
            'pharmacist_id' => $references['pharmacist']->id,
            'shift_date' => '2026-06-29',
            'opening_notes' => 'Shift dibuka.',
        ], $overrides);
    }
}
