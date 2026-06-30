<?php

namespace Database\Factories;

use App\Enums\PrescriptionStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Pharmacist;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prescription>
 */
class PrescriptionFactory extends Factory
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
            'medical_examination_id' => null,
            'doctor_id' => Doctor::factory(),
            'pharmacist_id' => Pharmacist::factory(),
            'created_by' => User::factory(),
            'verified_by' => null,
            'prescription_number' => strtoupper(fake()->unique()->bothify('RX-######')),
            'prescription_date' => now()->toDateString(),
            'verified_at' => null,
            'status' => PrescriptionStatus::PendingVerification,
            'notes' => null,
            'verification_notes' => null,
        ];
    }
}
