<?php

namespace Database\Factories;

use App\Enums\PatientVisitStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientVisit;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientVisit>
 */
class PatientVisitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'branch_id' => Branch::factory(),
            'doctor_id' => Doctor::factory(),
            'created_by' => User::factory(),
            'visit_number' => strtoupper(fake()->unique()->bothify('VIS-######')),
            'visit_date' => now(),
            'complaint' => fake()->sentence(),
            'diagnosis' => fake()->sentence(),
            'treatment_notes' => fake()->sentence(),
            'status' => PatientVisitStatus::Registered,
            'notes' => null,
        ];
    }
}
