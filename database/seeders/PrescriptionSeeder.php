<?php

namespace Database\Seeders;

use App\Enums\PrescriptionStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Pharmacist;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Database\Seeder;

class PrescriptionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $branch = Branch::query()->where('code', 'PST-001')->first();
        $patient = Patient::query()->first();
        $doctor = Doctor::query()->first();
        $pharmacist = Pharmacist::query()->first();
        $medicine = Medicine::query()->first();
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();

        if ($branch === null || $patient === null || $medicine === null) {
            return;
        }

        $prescription = Prescription::withTrashed()->firstOrNew([
            'prescription_number' => 'RX-000001',
        ]);

        $prescription->fill([
            'branch_id' => $branch->id,
            'patient_id' => $patient->id,
            'patient_visit_id' => null,
            'doctor_id' => $doctor?->id,
            'pharmacist_id' => $pharmacist?->id,
            'created_by' => $user?->id,
            'verified_by' => null,
            'prescription_date' => now()->toDateString(),
            'verified_at' => null,
            'status' => PrescriptionStatus::PendingVerification,
            'notes' => 'Resep awal untuk demo verifikasi apoteker.',
            'verification_notes' => null,
        ])->save();

        if ($prescription->trashed()) {
            $prescription->restore();
        }

        $prescription->items()->delete();
        $prescription->items()->create([
            'medicine_id' => $medicine->id,
            'quantity' => 10,
            'dose' => '500 mg',
            'usage_rule' => '3x sehari sesudah makan',
            'duration' => '5 hari',
            'notes' => 'Habiskan sesuai anjuran.',
        ]);
    }
}
