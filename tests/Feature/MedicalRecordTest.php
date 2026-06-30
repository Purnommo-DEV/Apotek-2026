<?php

namespace Tests\Feature;

use App\Enums\MedicalRecordAttachmentCategory;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalExamination;
use App\Models\MedicalRecordAttachment;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MedicalRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_access_medical_records(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('medical-records.index'))
            ->assertForbidden();
    }

    public function test_super_admin_can_access_medical_record_page(): void
    {
        $user = $this->superAdmin();

        $this->actingAs($user)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->get(route('medical-records.index'))
            ->assertOk();
    }

    public function test_medical_record_timeline_combines_visit_examination_prescription_and_attachment(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        PatientVisit::factory()->create([
            'patient_id' => $references['patient']->id,
            'branch_id' => $references['branch']->id,
            'doctor_id' => $references['doctor']->id,
            'visit_number' => 'VIS-000001',
            'visit_date' => '2026-06-30 08:00:00',
        ]);
        MedicalExamination::factory()->create([
            'patient_id' => $references['patient']->id,
            'branch_id' => $references['branch']->id,
            'doctor_id' => $references['doctor']->id,
            'examination_number' => 'EX-000010',
            'examination_date' => '2026-06-30 09:00:00',
        ]);
        Prescription::factory()->create([
            'patient_id' => $references['patient']->id,
            'branch_id' => $references['branch']->id,
            'doctor_id' => $references['doctor']->id,
            'prescription_number' => 'RX-000001',
            'prescription_date' => '2026-06-30',
        ]);
        MedicalRecordAttachment::factory()->create([
            'patient_id' => $references['patient']->id,
            'branch_id' => $references['branch']->id,
            'title' => 'Hasil lab darah',
            'category' => MedicalRecordAttachmentCategory::Laboratory,
            'created_at' => '2026-06-30 10:00:00',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('medical-records.timeline', [
                'patient_id' => $references['patient']->id,
            ]))
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonFragment(['type_label' => 'Kunjungan'])
            ->assertJsonFragment(['reference_number' => 'EX-000010'])
            ->assertJsonFragment(['reference_number' => 'RX-000001'])
            ->assertJsonFragment(['title' => 'Hasil lab darah']);
    }

    public function test_attachment_can_be_uploaded_updated_and_archived_without_deleting_record(): void
    {
        Storage::fake('public');

        $actor = $this->superAdmin();
        $references = $this->references();

        $response = $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('medical-records.attachments.store'), [
                'patient_id' => $references['patient']->id,
                'branch_id' => $references['branch']->id,
                'title' => 'Hasil laboratorium',
                'category' => MedicalRecordAttachmentCategory::Laboratory->value,
                'file' => UploadedFile::fake()->create('hasil-lab.pdf', 256, 'application/pdf'),
                'notes' => 'Hemoglobin normal.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Hasil laboratorium')
            ->assertJsonPath('data.status_label', 'Aktif');

        $attachment = MedicalRecordAttachment::query()->findOrFail($response->json('data.id'));

        Storage::disk('public')->assertExists($attachment->file_path);
        $this->assertDatabaseHas('medical_record_audits', [
            'patient_id' => $references['patient']->id,
            'medical_record_attachment_id' => $attachment->id,
            'action' => 'medical-record.attachment.created',
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('medical-records.attachments.update', $attachment), [
                '_method' => 'PUT',
                'patient_id' => $references['patient']->id,
                'branch_id' => $references['branch']->id,
                'title' => 'Hasil laboratorium revisi',
                'category' => MedicalRecordAttachmentCategory::Radiology->value,
                'notes' => 'Upload metadata diperbarui.',
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'Hasil laboratorium revisi')
            ->assertJsonPath('data.category', MedicalRecordAttachmentCategory::Radiology->value);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('medical-records.attachments.archive', $attachment), [
                'reason' => 'File diganti dengan versi terbaru.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status_label', 'Arsip');

        $attachment->refresh();

        $this->assertFalse($attachment->is_active);
        $this->assertNotNull($attachment->archived_at);
        $this->assertDatabaseHas('medical_record_attachments', ['id' => $attachment->id]);
        $this->assertDatabaseHas('medical_record_audits', [
            'medical_record_attachment_id' => $attachment->id,
            'action' => 'medical-record.attachment.archived',
        ]);
    }

    public function test_attachment_requires_patient_title_category_and_file(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->withHeaders(['Accept' => 'application/json'])
            ->post(route('medical-records.attachments.store'), [
                'patient_id' => '',
                'title' => '',
                'category' => '',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['patient_id', 'title', 'category', 'file']);
    }

    public function test_attachment_and_audit_datatables_return_json(): void
    {
        $actor = $this->superAdmin();
        $references = $this->references();

        MedicalRecordAttachment::factory()->count(2)->create([
            'patient_id' => $references['patient']->id,
            'branch_id' => $references['branch']->id,
        ]);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('medical-records.attachments.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'patient_id' => $references['patient']->id,
            ]))
            ->assertOk()
            ->assertJsonStructure(['draw', 'recordsTotal', 'recordsFiltered', 'data']);

        $this->actingAs($actor)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->getJson(route('medical-records.audits.datatable', [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'patient_id' => $references['patient']->id,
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
            'patient' => Patient::factory()->create([
                'allergy_notes' => 'Alergi penisilin.',
            ]),
        ];
    }
}
