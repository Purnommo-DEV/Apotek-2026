<?php

namespace Database\Seeders;

use App\Enums\PharmacistStatus;
use App\Models\Pharmacist;
use Illuminate\Database\Seeder;

class PharmacistSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $pharmacist = Pharmacist::withTrashed()->firstOrNew([
            'code' => 'APT-001',
        ]);

        $pharmacist->fill([
            'name' => 'Apt. Klinik Utama',
            'sip_number' => 'SIPA-APT-001',
            'str_number' => 'STRA-APT-001',
            'phone' => '021-000002',
            'email' => 'apoteker@apotek.test',
            'address' => 'Alamat apoteker belum diatur',
            'status' => PharmacistStatus::Active,
            'notes' => 'Apoteker contoh untuk operasional awal.',
        ])->save();

        if ($pharmacist->trashed()) {
            $pharmacist->restore();
        }

        $pharmacist->sipHistories()->delete();
        $pharmacist->sipHistories()->create([
            'sip_number' => 'SIPA-APT-001',
            'issued_at' => now()->subYear()->toDateString(),
            'expired_at' => now()->addYears(4)->toDateString(),
            'is_active' => true,
            'notes' => 'SIP aktif seed awal.',
        ]);
    }
}
