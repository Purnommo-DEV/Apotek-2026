<?php

namespace Database\Factories;

use App\Enums\MedicalExaminationStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\MedicalExamination;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicalExamination>
 */
class MedicalExaminationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'patient_id' => Patient::factory(),
            'patient_visit_id' => null,
            'patient_queue_id' => null,
            'doctor_id' => Doctor::factory(),
            'created_by' => User::factory(),
            'examination_number' => strtoupper(fake()->unique()->bothify('EX-######')),
            'examination_date' => now(),
            'status' => MedicalExaminationStatus::Draft,
            'subjective_complaint' => 'Demam dan batuk.',
            'subjective_disease_history' => 'Tidak ada riwayat penyakit berat.',
            'subjective_allergy_history' => 'Tidak ada alergi.',
            'blood_pressure' => '120/80',
            'weight_kg' => 60,
            'height_cm' => 165,
            'temperature_celsius' => 37.2,
            'pulse_per_minute' => 82,
            'oxygen_saturation' => 98,
            'respiration_per_minute' => 18,
            'assessment_diagnosis' => 'ISPA ringan.',
            'icd_code' => 'J06.9',
            'icd_name' => 'Acute upper respiratory infection, unspecified',
            'plan_treatment' => 'Terapi simptomatik.',
            'plan_education' => 'Istirahat cukup dan hidrasi.',
            'plan_medication' => 'Paracetamol bila demam.',
            'plan_control' => 'Kontrol bila memburuk.',
            'control_date' => now()->addWeek()->toDateString(),
            'notes' => null,
            'completed_at' => null,
        ];
    }
}
