<?php

namespace Tests\Feature;

use App\Enums\PatientQueueStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientQueue;
use App\Models\Role;
use App\Models\ShiftSession;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_queue_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('queues.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_queue_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('queues.index'))
            ->assertOk();
    }

    public function test_queue_number_is_generated_per_branch_doctor_shift_and_day(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('queues.store'), $this->queuePayload($references))
            ->assertCreated()
            ->assertJsonPath('data.sequence', 1)
            ->assertJsonPath('data.status', PatientQueueStatus::Waiting->value);

        $first = PatientQueue::query()->firstOrFail();
        $this->assertStringEndsWith('-001', $first->queue_number);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('queues.store'), $this->queuePayload($references, [
                'patient_id' => Patient::factory()->create()->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.sequence', 2);

        $second = PatientQueue::query()->latest('id')->firstOrFail();
        $this->assertStringEndsWith('-002', $second->queue_number);
    }

    public function test_queue_dashboard_summary_returns_current_totals(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        PatientQueue::factory()->create([
            'branch_id' => $references['branch']->id,
            'doctor_id' => $references['doctor']->id,
            'shift_session_id' => $references['shiftSession']->id,
            'queue_date' => '2026-06-29',
            'queue_number' => 'DR-SH-001',
            'sequence' => 1,
            'status' => PatientQueueStatus::Called,
        ]);
        PatientQueue::factory()->create([
            'branch_id' => $references['branch']->id,
            'doctor_id' => $references['doctor']->id,
            'shift_session_id' => $references['shiftSession']->id,
            'queue_date' => '2026-06-29',
            'queue_number' => 'DR-SH-002',
            'sequence' => 2,
            'status' => PatientQueueStatus::Waiting,
        ]);
        PatientQueue::factory()->create([
            'branch_id' => $references['branch']->id,
            'doctor_id' => $references['doctor']->id,
            'shift_session_id' => $references['shiftSession']->id,
            'queue_date' => '2026-06-29',
            'queue_number' => 'DR-SH-003',
            'sequence' => 3,
            'status' => PatientQueueStatus::Finished,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('queues.summary', [
                'branch_id' => $references['branch']->id,
                'doctor_id' => $references['doctor']->id,
                'shift_session_id' => $references['shiftSession']->id,
                'queue_date' => '2026-06-29',
            ]))
            ->assertOk()
            ->assertJsonPath('data.active_number', 'DR-SH-001')
            ->assertJsonPath('data.waiting_total', 1)
            ->assertJsonPath('data.finished_total', 1);
    }

    public function test_queue_can_be_called_served_and_finished(): void
    {
        $actor = $this->superAdmin();
        $queue = PatientQueue::factory()->create([
            'status' => PatientQueueStatus::Waiting,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('queues.call', $queue))
            ->assertOk()
            ->assertJsonPath('data.status', PatientQueueStatus::Called->value);

        $queue->refresh();
        $this->assertSame(PatientQueueStatus::Called, $queue->status);
        $this->assertSame($actor->id, $queue->called_by);
        $this->assertNotNull($queue->called_at);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('queues.serve', $queue))
            ->assertOk()
            ->assertJsonPath('data.status', PatientQueueStatus::Serving->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('queues.finish', $queue))
            ->assertOk()
            ->assertJsonPath('data.status', PatientQueueStatus::Finished->value);

        $queue->refresh();
        $this->assertSame(PatientQueueStatus::Finished, $queue->status);
        $this->assertNotNull($queue->finished_at);
    }

    public function test_queue_can_be_skipped_and_recalled(): void
    {
        $actor = $this->superAdmin();
        $queue = PatientQueue::factory()->create([
            'status' => PatientQueueStatus::Waiting,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('queues.skip', $queue))
            ->assertOk()
            ->assertJsonPath('data.status', PatientQueueStatus::Skipped->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('queues.recall', $queue))
            ->assertOk()
            ->assertJsonPath('data.status', PatientQueueStatus::Called->value);
    }

    public function test_queue_rejects_invalid_status_transition(): void
    {
        $actor = $this->superAdmin();
        $queue = PatientQueue::factory()->create([
            'status' => PatientQueueStatus::Waiting,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('queues.finish', $queue))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_queue_can_be_cancelled(): void
    {
        $actor = $this->superAdmin();
        $queue = PatientQueue::factory()->create([
            'status' => PatientQueueStatus::Waiting,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('queues.destroy', $queue))
            ->assertOk();

        $this->assertSoftDeleted('patient_queues', ['id' => $queue->id]);
        $this->assertSame(PatientQueueStatus::Cancelled, PatientQueue::withTrashed()->findOrFail($queue->id)->status);
    }

    public function test_queue_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        PatientQueue::factory()->count(3)->create([
            'queue_date' => '2026-06-29',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('queues.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'queue_date' => '2026-06-29',
            ]))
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
     * @return array<string, mixed>
     */
    private function references(): array
    {
        $branch = Branch::factory()->create();

        return [
            'branch' => $branch,
            'doctor' => Doctor::factory()->create([
                'code' => 'DRT',
            ]),
            'patient' => Patient::factory()->create(),
            'shiftSession' => ShiftSession::factory()->create([
                'branch_id' => $branch->id,
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function queuePayload(array $references, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $references['branch']->id,
            'doctor_id' => $references['doctor']->id,
            'patient_id' => $references['patient']->id,
            'shift_session_id' => $references['shiftSession']->id,
            'queue_date' => '2026-06-29',
            'notes' => 'Pasien datang untuk pemeriksaan.',
        ], $overrides);
    }
}
