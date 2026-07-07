<?php

namespace Database\Factories;

use App\Enums\PatientReceivableStatus;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\PatientReceivable;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientReceivable>
 */
class PatientReceivableFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amount = fake()->numberBetween(50000, 500000);

        return [
            'branch_id' => Branch::factory(),
            'patient_id' => Patient::factory(),
            'sale_id' => null,
            'created_by' => User::factory(),
            'invoice_number' => strtoupper(fake()->unique()->bothify('INV-PAS-######')),
            'invoice_date' => now()->toDateString(),
            'term_days' => 14,
            'due_date' => now()->addDays(14)->toDateString(),
            'amount' => $amount,
            'paid_amount' => 0,
            'remaining_amount' => $amount,
            'status' => PatientReceivableStatus::Unpaid,
            'notes' => null,
        ];
    }
}
