<?php

namespace Database\Factories;

use App\Enums\PatientQueueStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientQueue;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientQueue>
 */
class PatientQueueFactory extends Factory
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
            'doctor_id' => Doctor::factory(),
            'patient_id' => Patient::factory(),
            'patient_visit_id' => null,
            'shift_session_id' => null,
            'created_by' => User::factory(),
            'called_by' => null,
            'queue_number' => strtoupper(fake()->unique()->bothify('Q-######')),
            'queue_date' => now()->toDateString(),
            'sequence' => fake()->numberBetween(1, 99),
            'status' => PatientQueueStatus::Waiting,
            'called_at' => null,
            'serving_at' => null,
            'finished_at' => null,
            'skipped_at' => null,
            'cancelled_at' => null,
            'notes' => null,
        ];
    }
}
