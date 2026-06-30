<?php

namespace Database\Seeders;

use App\Enums\MedicalRecordAttachmentCategory;
use App\Models\Branch;
use App\Models\MedicalExamination;
use App\Models\MedicalRecordAttachment;
use App\Models\MedicalRecordAudit;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;

class MedicalRecordSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $patient = Patient::query()->first();
        $branch = Branch::query()->first();
        $examination = MedicalExamination::query()->first();
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();

        if ($patient === null || $user === null) {
            return;
        }

        $attachment = MedicalRecordAttachment::query()->updateOrCreate([
            'patient_id' => $patient->id,
            'title' => 'Hasil laboratorium awal',
        ], [
            'branch_id' => $branch?->id,
            'medical_examination_id' => $examination?->id,
            'uploaded_by' => $user->id,
            'category' => MedicalRecordAttachmentCategory::Laboratory,
            'file_path' => 'medical-records/sample-laboratorium.pdf',
            'file_name' => 'sample-laboratorium.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 204800,
            'notes' => 'Contoh lampiran rekam medis untuk demo.',
            'is_active' => true,
        ]);

        MedicalRecordAudit::query()->updateOrCreate([
            'patient_id' => $patient->id,
            'medical_record_attachment_id' => $attachment->id,
            'action' => 'medical-record.attachment.created',
        ], [
            'actor_id' => $user->id,
            'source_type' => MedicalRecordAttachment::class,
            'source_id' => $attachment->id,
            'after' => [
                'title' => $attachment->title,
                'category' => $attachment->category->value,
                'file_name' => $attachment->file_name,
            ],
            'notes' => 'Lampiran rekam medis contoh dibuat oleh seeder.',
            'created_at' => now(),
        ]);
    }
}
