<?php

namespace Database\Seeders;

use App\Enums\PatientQueueStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\PatientQueue;
use App\Models\ShiftSession;
use App\Models\User;
use App\Services\Master\PatientQueueService;
use Illuminate\Database\Seeder;

class PatientQueueSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (PatientQueue::query()->whereDate('queue_date', now()->toDateString())->exists()) {
            return;
        }

        $branch = Branch::query()->where('code', 'PST-001')->first();
        $patient = Patient::query()->first();
        $doctor = Doctor::query()->first();
        $shiftSession = ShiftSession::query()->where('branch_id', $branch?->id)->first();
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();

        if ($branch === null || $patient === null || $user === null) {
            return;
        }

        $queue = app(PatientQueueService::class)->create([
            'branch_id' => $branch->id,
            'doctor_id' => $doctor?->id,
            'patient_id' => $patient->id,
            'shift_session_id' => $shiftSession?->id,
            'queue_date' => now()->toDateString(),
            'notes' => 'Antrian seed awal.',
        ], $user);

        $queue->fill([
            'status' => PatientQueueStatus::Waiting,
        ])->save();
    }
}
