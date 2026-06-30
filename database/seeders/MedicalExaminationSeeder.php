<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalExamination;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Seeder;

class MedicalExaminationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (MedicalExamination::query()->where('examination_number', 'EX-000001')->exists()) {
            return;
        }

        $branch = Branch::query()->where('code', 'PST-001')->first();
        $patient = Patient::query()->first();
        $doctor = Doctor::query()->first();
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();

        if ($branch === null || $patient === null || $doctor === null) {
            return;
        }

        MedicalExamination::factory()->create([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'created_by' => $user?->id,
            'examination_number' => 'EX-000001',
            'examination_date' => now(),
        ]);
    }
}
