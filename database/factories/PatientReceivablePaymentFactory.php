<?php

namespace Database\Factories;

use App\Models\PatientReceivable;
use App\Models\PatientReceivablePayment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientReceivablePayment>
 */
class PatientReceivablePaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_receivable_id' => PatientReceivable::factory(),
            'paid_by' => User::factory(),
            'payment_date' => now()->toDateString(),
            'amount' => 50000,
            'payment_method' => 'cash',
            'reference_number' => strtoupper(fake()->unique()->bothify('PAY-PAS-######')),
            'notes' => null,
        ];
    }
}
