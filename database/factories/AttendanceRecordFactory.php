<?php

namespace Database\Factories;

use App\Enums\AttendanceRecordStatus;
use App\Models\AttendanceRecord;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AttendanceRecord>
 */
class AttendanceRecordFactory extends Factory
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
            'attendance_date' => now()->toDateString(),
            'status' => AttendanceRecordStatus::CheckedIn,
            'check_in_at' => now()->setTime(8, 0),
            'break_minutes' => 0,
            'overtime_minutes' => 0,
            'notes' => null,
        ];
    }
}
