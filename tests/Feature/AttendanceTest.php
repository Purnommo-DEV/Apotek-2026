<?php

namespace Tests\Feature;

use App\Enums\AttendanceRecordStatus;
use App\Enums\AttendanceRequestStatus;
use App\Enums\AttendanceRequestType;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\AttendanceSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_attendance(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('attendance.index'))
            ->assertForbidden();
    }

    public function test_attendance_check_in_break_and_check_out_flow(): void
    {
        Carbon::setTestNow('2026-06-30 08:00:00');

        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('attendance.check-in'), [
                'branch_id' => $branch->id,
                'attendance_date' => '2026-06-30',
                'check_in_at' => '2026-06-30 08:00:00',
                'notes' => 'Masuk pagi.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', AttendanceRecordStatus::CheckedIn->value);

        $record = AttendanceRecord::query()->where('user_id', $actor->id)->firstOrFail();

        Carbon::setTestNow('2026-06-30 12:00:00');
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('attendance.records.break.start', $record))
            ->assertOk()
            ->assertJsonPath('data.status', AttendanceRecordStatus::OnBreak->value);

        Carbon::setTestNow('2026-06-30 12:30:00');
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('attendance.records.break.end', $record))
            ->assertOk()
            ->assertJsonPath('data.status', AttendanceRecordStatus::CheckedIn->value)
            ->assertJsonPath('data.break_minutes', 30);

        Carbon::setTestNow('2026-06-30 17:10:00');
        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('attendance.records.check-out', $record), [
                'check_out_at' => '2026-06-30 17:10:00',
                'overtime_minutes' => 10,
            ])
            ->assertOk()
            ->assertJsonPath('data.status', AttendanceRecordStatus::CheckedOut->value)
            ->assertJsonPath('data.overtime_minutes', 10);

        $record->refresh();
        $this->assertSame(AttendanceRecordStatus::CheckedOut, $record->status);
        $this->assertSame(30, $record->break_minutes);

        Carbon::setTestNow();
    }

    public function test_duplicate_check_in_is_rejected(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();

        AttendanceRecord::factory()->create([
            'user_id' => $actor->id,
            'branch_id' => $branch->id,
            'attendance_date' => '2026-06-30',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('attendance.check-in'), [
                'branch_id' => $branch->id,
                'attendance_date' => '2026-06-30',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance_date');
    }

    public function test_overtime_request_can_be_approved_and_updates_record(): void
    {
        $actor = $this->superAdmin();
        $branch = Branch::factory()->create();
        $record = AttendanceRecord::factory()->create([
            'user_id' => $actor->id,
            'branch_id' => $branch->id,
            'attendance_date' => '2026-06-30',
        ]);

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('attendance.requests.store'), [
                'branch_id' => $branch->id,
                'type' => AttendanceRequestType::Overtime->value,
                'start_date' => '2026-06-30',
                'end_date' => '2026-06-30',
                'start_time' => '17:00',
                'end_time' => '19:00',
                'reason' => 'Tutup kas akhir bulan.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', AttendanceRequestStatus::Pending->value)
            ->assertJsonPath('data.total_minutes', 120);

        $attendanceRequest = AttendanceRequest::query()->findOrFail($response->json('data.id'));

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('attendance.requests.approve', $attendanceRequest), [
                'approval_notes' => 'Disetujui supervisor.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', AttendanceRequestStatus::Approved->value);

        $record->refresh();
        $attendanceRequest->refresh();

        $this->assertSame(120, $record->overtime_minutes);
        $this->assertSame(AttendanceRequestStatus::Approved, $attendanceRequest->status);
        $this->assertSame($actor->id, $attendanceRequest->approved_by);
    }

    public function test_attendance_datatables_return_json(): void
    {
        $actor = $this->superAdmin();

        AttendanceRecord::factory()->count(2)->create();
        AttendanceRequest::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('attendance.records.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('attendance.requests.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);
    }

    public function test_attendance_seeder_is_idempotent(): void
    {
        $email = 'configured-admin@example.test';
        config(['production.bootstrap_admin.email' => $email]);
        $user = User::factory()->create(['email' => $email]);
        Branch::factory()->create();

        $this->seed(AttendanceSeeder::class);
        $this->seed(AttendanceSeeder::class);

        $this->assertSame(1, AttendanceRecord::query()
            ->where('user_id', $user->id)
            ->whereDate('attendance_date', now()->toDateString())
            ->count());
        $this->assertSame(1, AttendanceRequest::query()
            ->where('user_id', $user->id)
            ->whereDate('start_date', now()->toDateString())
            ->count());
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
