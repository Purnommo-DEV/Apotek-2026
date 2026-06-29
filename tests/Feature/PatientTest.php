<?php

namespace Tests\Feature;

use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use App\Enums\PatientVisitStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_patient_management(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('patients.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_patient_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('patients.index'))
            ->assertOk();
    }

    public function test_patient_can_be_created_updated_and_soft_deleted(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patients.store'), $this->patientPayload())
            ->assertCreated()
            ->assertJsonPath('data.patient_number', 'RM-000001')
            ->assertJsonPath('data.name', 'Siti Aminah');

        $patient = Patient::query()->where('patient_number', 'RM-000001')->firstOrFail();

        $this->assertDatabaseHas('patients', [
            'id' => $patient->id,
            'phone' => '081200000001',
            'city' => 'Jakarta',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->putJson(route('patients.update', $patient), $this->patientPayload([
                'patient_number' => 'RM-000002',
                'name' => 'Siti Updated',
                'city' => 'Bandung',
                'status' => PatientStatus::Inactive->value,
            ]))
            ->assertOk()
            ->assertJsonPath('data.patient_number', 'RM-000002')
            ->assertJsonPath('data.status', PatientStatus::Inactive->value);

        $patient->refresh();

        $this->assertSame('Siti Updated', $patient->name);
        $this->assertSame('Bandung', $patient->city);
        $this->assertSame(PatientStatus::Inactive, $patient->status);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->deleteJson(route('patients.destroy', $patient))
            ->assertOk();

        $this->assertSoftDeleted('patients', ['id' => $patient->id]);
    }

    public function test_patient_birth_date_cannot_be_in_the_future(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patients.store'), $this->patientPayload([
                'birth_date' => now()->addDay()->toDateString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('birth_date');
    }

    public function test_patient_visit_can_be_created(): void
    {
        $actor = $this->superAdmin();
        $patient = Patient::factory()->create();
        $branch = Branch::factory()->create();
        $doctor = Doctor::factory()->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('patients.visits.store'), [
                'patient_id' => $patient->id,
                'branch_id' => $branch->id,
                'doctor_id' => $doctor->id,
                'visit_number' => 'VIS-000001',
                'visit_date' => '2026-06-29T09:00',
                'complaint' => 'Demam dan batuk.',
                'diagnosis' => 'ISPA ringan.',
                'treatment_notes' => 'Edukasi dan obat simptomatik.',
                'status' => PatientVisitStatus::Completed->value,
                'notes' => 'Kontrol bila memburuk.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.visit_number', 'VIS-000001')
            ->assertJsonPath('data.patient_name', $patient->name)
            ->assertJsonPath('data.status', PatientVisitStatus::Completed->value);

        $this->assertDatabaseHas('patient_visits', [
            'patient_id' => $patient->id,
            'branch_id' => $branch->id,
            'doctor_id' => $doctor->id,
            'created_by' => $actor->id,
            'visit_number' => 'VIS-000001',
        ]);
    }

    public function test_patient_datatables_return_json(): void
    {
        $actor = $this->superAdmin();

        Patient::factory()->count(3)->create();
        PatientVisit::factory()->count(2)->create();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('patients.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('patients.visits.datatable', ['draw' => 1, 'start' => 0, 'length' => 10]))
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
    private function patientPayload(array $overrides = []): array
    {
        return array_replace([
            'patient_number' => 'RM-000001',
            'name' => 'Siti Aminah',
            'gender' => PatientGender::Female->value,
            'birth_date' => '1994-06-29',
            'identity_number' => '3171000000000001',
            'phone' => '081200000001',
            'email' => 'siti@example.test',
            'address' => 'Jl. Sehat No. 1',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'postal_code' => '10110',
            'emergency_contact_name' => 'Ahmad',
            'emergency_contact_phone' => '081200000002',
            'allergy_notes' => 'Alergi penisilin.',
            'status' => PatientStatus::Active->value,
            'notes' => 'Pasien umum.',
        ], $overrides);
    }
}
