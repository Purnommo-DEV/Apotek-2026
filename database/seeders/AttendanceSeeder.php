<?php

namespace Database\Seeders;

use App\Enums\AttendanceRecordStatus;
use App\Enums\AttendanceRequestStatus;
use App\Enums\AttendanceRequestType;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;

class AttendanceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();
        $branch = Branch::query()->first();

        if ($user === null || $branch === null) {
            return;
        }

        AttendanceRecord::query()->updateOrCreate([
            'user_id' => $user->id,
            'attendance_date' => now()->toDateString(),
        ], [
            'branch_id' => $branch->id,
            'status' => AttendanceRecordStatus::CheckedIn,
            'check_in_at' => now()->setTime(8, 0),
            'break_minutes' => 0,
            'overtime_minutes' => 0,
            'notes' => 'Contoh check in dari seeder.',
        ]);

        AttendanceRequest::query()->updateOrCreate([
            'user_id' => $user->id,
            'type' => AttendanceRequestType::Overtime,
            'start_date' => now()->toDateString(),
        ], [
            'branch_id' => $branch->id,
            'end_date' => now()->toDateString(),
            'start_time' => '17:00',
            'end_time' => '19:00',
            'total_minutes' => 120,
            'reason' => 'Contoh pengajuan lembur.',
            'status' => AttendanceRequestStatus::Pending,
        ]);
    }
}
