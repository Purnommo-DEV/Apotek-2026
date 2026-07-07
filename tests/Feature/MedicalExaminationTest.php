<?php

namespace Tests\Feature;

use App\Enums\MedicalExaminationStatus;
use App\Enums\PatientQueueStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalExamination;
use App\Models\Patient;
use App\Models\PatientQueue;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MedicalExaminationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_examination_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('examinations.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_examination_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('examinations.index'))
            ->assertOk();
    }

    public function test_examination_can_be_created_updated_and_cancelled(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('examinations.store'), $this->payload($references))
            ->assertCreated()
            ->assertJsonPath('data.examination_number', 'EX-000001')
            ->assertJsonPath('data.status', MedicalExaminationStatus::Draft->value)
            ->assertJsonPath('data.assessment_diagnosis', 'ISPA ringan');

        $examination = MedicalExamination::query()->where('examination_number', 'EX-000001')->firstOrFail();

        $this->assertDatabaseHas('medical_examinations', [
            'id' => $examination->id,
            'created_by' => $actor->id,
            'icd_code' => 'J06.9',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('examinations.update', $examination), $this->payload($references, [
                'examination_number' => 'EX-000002',
                'assessment_diagnosis' => 'Faringitis akut',
                'icd_code' => 'J02.9',
            ]))
            ->assertOk()
            ->assertJsonPath('data.examination_number', 'EX-000002')
            ->assertJsonPath('data.icd_code', 'J02.9');

        $examination->refresh();
        $this->assertSame('Faringitis akut', $examination->assessment_diagnosis);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('examinations.destroy', $examination))
            ->assertOk();

        $this->assertSoftDeleted('medical_examinations', ['id' => $examination->id]);
        $this->assertSame(MedicalExaminationStatus::Cancelled, MedicalExamination::withTrashed()->findOrFail($examination->id)->status);
    }

    public function test_examination_completion_updates_linked_queue_to_finished(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $queue = PatientQueue::factory()->create([
            'branch_id' => $references['branch']->id,
            'doctor_id' => $references['doctor']->id,
            'patient_id' => $references['patient']->id,
            'status' => PatientQueueStatus::Called,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('examinations.store'), $this->payload($references, [
                'patient_queue_id' => $queue->id,
            ]))
            ->assertCreated()
            ->assertJsonPath('data.patient_queue_id', $queue->id);

        $queue->refresh();
        $this->assertSame(PatientQueueStatus::Serving, $queue->status);

        $examination = MedicalExamination::query()->where('examination_number', 'EX-000001')->firstOrFail();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('examinations.complete', $examination))
            ->assertOk()
            ->assertJsonPath('data.status', MedicalExaminationStatus::Completed->value);

        $queue->refresh();
        $examination->refresh();

        $this->assertSame(PatientQueueStatus::Finished, $queue->status);
        $this->assertSame(MedicalExaminationStatus::Completed, $examination->status);
        $this->assertNotNull($examination->completed_at);
    }

    public function test_completed_examination_cannot_be_updated_or_cancelled(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();
        $examination = MedicalExamination::factory()->create([
            'branch_id' => $references['branch']->id,
            'doctor_id' => $references['doctor']->id,
            'patient_id' => $references['patient']->id,
            'status' => MedicalExaminationStatus::Completed,
            'completed_at' => now(),
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('examinations.update', $examination), $this->payload($references))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('examinations.destroy', $examination))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_examination_requires_subjective_and_assessment(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('examinations.store'), $this->payload($references, [
                'subjective_complaint' => '',
                'assessment_diagnosis' => '',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['subjective_complaint', 'assessment_diagnosis']);
    }

    public function test_examination_datatable_returns_json(): void
    {
        $actor = $this->superAdmin();

        MedicalExamination::factory()->count(3)->create([
            'examination_date' => '2026-06-29 09:00:00',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('examinations.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'date' => '2026-06-29',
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
        return [
            'branch' => Branch::factory()->create(),
            'doctor' => Doctor::factory()->create(),
            'patient' => Patient::factory()->create(),
        ];
    }

    /**
     * @param  array<string, mixed>  $references
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $references, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $references['branch']->id,
            'patient_id' => $references['patient']->id,
            'patient_visit_id' => null,
            'patient_queue_id' => null,
            'doctor_id' => $references['doctor']->id,
            'examination_number' => 'EX-000001',
            'examination_date' => '2026-06-29 09:00:00',
            'status' => MedicalExaminationStatus::Draft->value,
            'subjective_complaint' => 'Demam dan batuk sejak dua hari.',
            'subjective_disease_history' => 'Tidak ada riwayat penyakit berat.',
            'subjective_allergy_history' => 'Alergi penisilin.',
            'blood_pressure' => '120/80',
            'weight_kg' => 60,
            'height_cm' => 165,
            'temperature_celsius' => 37.5,
            'pulse_per_minute' => 88,
            'oxygen_saturation' => 98,
            'respiration_per_minute' => 18,
            'assessment_diagnosis' => 'ISPA ringan',
            'icd_code' => 'J06.9',
            'icd_name' => 'Acute upper respiratory infection, unspecified',
            'plan_treatment' => 'Terapi simptomatik.',
            'plan_education' => 'Istirahat dan cukup minum.',
            'plan_medication' => 'Paracetamol bila demam.',
            'plan_control' => 'Kontrol bila memburuk.',
            'control_date' => now()->addWeek()->toDateString(),
            'notes' => 'Pemeriksaan awal.',
        ], $overrides);
    }
}
