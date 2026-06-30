<?php

namespace Database\Factories;

use App\Enums\AttendanceRequestStatus;
use App\Enums\AttendanceRequestType;
use App\Models\AttendanceRequest;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRequest>
 */
class AttendanceRequestFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'branch_id' => Branch::factory(),
            'type' => AttendanceRequestType::Leave,
            'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'start_time' => null,
            'end_time' => null,
            'total_minutes' => null,
            'reason' => fake()->sentence(),
            'status' => AttendanceRequestStatus::Pending,
        ];
    }
}
