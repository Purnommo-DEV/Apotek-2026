<?php

namespace Database\Seeders;

use App\Enums\PatientGender;
use App\Enums\PatientStatus;
use App\Enums\PatientVisitStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;

class PatientSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $patient = Patient::withTrashed()->firstOrNew([
            'patient_number' => 'RM-000001',
        ]);

        $patient->fill([
            'name' => 'Pasien Contoh',
            'gender' => PatientGender::Female,
            'birth_date' => '1994-06-29',
            'identity_number' => '3171000000000001',
            'phone' => '081200000001',
            'email' => 'pasien@example.test',
            'address' => 'Alamat pasien contoh',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'postal_code' => '10000',
            'emergency_contact_name' => 'Kontak Darurat',
            'emergency_contact_phone' => '081200000002',
            'allergy_notes' => 'Tidak ada alergi tercatat.',
            'status' => PatientStatus::Active,
            'notes' => 'Pasien seed awal.',
        ])->save();

        if ($patient->trashed()) {
            $patient->restore();
        }

        $branch = Branch::query()->where('code', 'PST-001')->first();
        $doctor = Doctor::query()->first();
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();

        if ($branch !== null) {
            $patient->visits()->updateOrCreate([
                'visit_number' => 'VIS-000001',
            ], [
                'branch_id' => $branch->id,
                'doctor_id' => $doctor?->id,
                'created_by' => $user?->id,
                'visit_date' => now(),
                'complaint' => 'Keluhan contoh.',
                'diagnosis' => 'Diagnosis awal contoh.',
                'treatment_notes' => 'Catatan tindakan contoh.',
                'status' => PatientVisitStatus::Completed,
                'notes' => 'Kunjungan seed awal.',
            ]);
        }
    }
}
