<?php

namespace Tests\Feature;

use App\Enums\BranchStatus;
use App\Enums\DoctorStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DoctorTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_doctor_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('doctors.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_doctor_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('doctors.index'))
            ->assertOk();
    }

    public function test_doctor_can_be_created_updated_and_soft_deleted(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create([
            'status' => BranchStatus::Active,
        ]);
        $loginUser = User::factory()->create();
        $loginUser->roles()->attach(Role::query()->where('name', 'dokter')->firstOrFail());

        $createResponse = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('doctors.store'), $this->doctorPayload([
                'user_id' => $loginUser->id,
                'schedules' => [
                    [
                        'branch_id' => $branch->id,
                        'day_of_week' => 1,
                        'start_time' => '08:00',
                        'end_time' => '12:00',
                        'quota' => 20,
                        'is_active' => true,
                    ],
                    [
                        'branch_id' => $branch->id,
                        'day_of_week' => 3,
                        'start_time' => '13:00',
                        'end_time' => '17:00',
                        'quota' => 15,
                        'is_active' => true,
                    ],
                ],
            ]));

        $createResponse
            ->assertCreated()
            ->assertJsonPath('data.code', 'DR-001')
            ->assertJsonPath('data.user_id', $loginUser->id);

        $doctor = Doctor::query()->where('code', 'DR-001')->firstOrFail();

        $this->assertSame(2, $doctor->schedules()->count());
        $this->assertDatabaseHas('doctors', [
            'id' => $doctor->id,
            'sip_number' => 'SIP-001',
            'str_number' => 'STR-001',
        ]);

        $updatePayload = $this->doctorPayload([
            'code' => 'DR-002',
            'name' => 'dr. Gigi Sehat',
            'specialization' => 'Gigi',
            'status' => DoctorStatus::Inactive->value,
            'user_id' => null,
            'schedules' => [
                [
                    'branch_id' => $branch->id,
                    'day_of_week' => 5,
                    'start_time' => '09:00',
                    'end_time' => '13:00',
                    'quota' => 12,
                    'is_active' => false,
                ],
            ],
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('doctors.update', $doctor), $updatePayload)
            ->assertOk()
            ->assertJsonPath('data.code', 'DR-002')
            ->assertJsonPath('data.status', DoctorStatus::Inactive->value);

        $doctor->refresh();

        $this->assertNull($doctor->user_id);
        $this->assertSame('Gigi', $doctor->specialization);
        $this->assertSame(1, $doctor->schedules()->count());
        $this->assertFalse($doctor->schedules()->first()->is_active);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('doctors.destroy', $doctor))
            ->assertOk();

        $this->assertSoftDeleted('doctors', ['id' => $doctor->id]);
        $this->assertDatabaseMissing('doctor_schedules', [
            'doctor_id' => $doctor->id,
        ]);
    }

    public function test_doctor_schedule_end_time_must_be_after_start_time(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $payload = $this->doctorPayload([
            'schedules' => [
                [
                    'branch_id' => $branch->id,
                    'day_of_week' => 1,
                    'start_time' => '14:00',
                    'end_time' => '10:00',
                    'quota' => 10,
                    'is_active' => true,
                ],
            ],
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('doctors.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('schedules.0.end_time');
    }

    public function test_doctor_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();
        Doctor::factory()->count(3)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('doctors.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
    private function doctorPayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'user_id' => null,
            'code' => 'DR-001',
            'name' => 'dr. Klinik Umum',
            'specialization' => 'Umum',
            'sip_number' => 'SIP-001',
            'str_number' => 'STR-001',
            'phone' => '021-111111',
            'email' => 'dokter@example.test',
            'service_fee' => 75000,
            'status' => DoctorStatus::Active->value,
            'notes' => 'Praktik reguler.',
            'schedules' => [
                [
                    'branch_id' => Branch::factory()->create()->id,
                    'day_of_week' => 1,
                    'start_time' => '08:00',
                    'end_time' => '12:00',
                    'quota' => 20,
                    'is_active' => true,
                ],
            ],
        ], $overrides);
    }
}
