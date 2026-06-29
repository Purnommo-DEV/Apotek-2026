<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DoctorSchedule>
 */
class DoctorScheduleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'doctor_id' => Doctor::factory(),
            'branch_id' => Branch::factory(),
            'day_of_week' => fake()->numberBetween(1, 6),
            'start_time' => '08:00',
            'end_time' => '12:00',
            'quota' => 20,
            'is_active' => true,
        ];
    }
}
