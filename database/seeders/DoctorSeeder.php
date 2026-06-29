<?php

namespace Database\Seeders;

use App\Enums\DoctorStatus;
use App\Models\Branch;
use App\Models\Doctor;
use Illuminate\Database\Seeder;

class DoctorSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branch = Branch::query()->where('code', 'PST-001')->first();

        if ($branch === null) {
            return;
        }

        $doctor = Doctor::withTrashed()->firstOrNew([
            'code' => 'DR-001',
        ]);

        $doctor->fill([
            'name' => 'dr. Klinik Umum',
            'specialization' => 'Umum',
            'sip_number' => 'SIP-DR-001',
            'str_number' => 'STR-DR-001',
            'phone' => '021-000001',
            'email' => 'dokter@apotek.test',
            'service_fee' => 75000,
            'status' => DoctorStatus::Active,
            'notes' => 'Dokter contoh untuk operasional awal.',
        ])->save();

        if ($doctor->trashed()) {
            $doctor->restore();
        }

        $doctor->schedules()->delete();
        $doctor->schedules()->createMany([
            [
                'branch_id' => $branch->id,
                'day_of_week' => 1,
                'start_time' => '08:00',
                'end_time' => '12:00',
                'quota' => 20,
                'is_active' => true,
            ],
            [
                'branch_id' => $branch->id,
                'day_of_week' => 3,
                'start_time' => '13:00',
                'end_time' => '17:00',
                'quota' => 20,
                'is_active' => true,
            ],
        ]);
    }
}
