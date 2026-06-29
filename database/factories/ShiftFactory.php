<?php

namespace Database\Factories;

use App\Enums\ShiftStatus;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shift>
 */
class ShiftFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('SHF-###')),
            'name' => fake()->randomElement(['Shift Pagi', 'Shift Siang', 'Shift Sore']),
            'start_time' => '08:00',
            'end_time' => '15:00',
            'is_cross_day' => false,
            'status' => ShiftStatus::Active,
            'notes' => null,
        ];
    }
}
