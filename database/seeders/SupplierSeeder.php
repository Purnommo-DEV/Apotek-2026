<?php

namespace Database\Seeders;

use App\Enums\SupplierStatus;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $supplier = Supplier::withTrashed()->firstOrNew([
            'code' => 'SUP-001',
        ]);

        $supplier->fill([
            'name' => 'PT Farmasi Nusantara',
            'pic_name' => 'Budi Santoso',
            'phone' => '021-000003',
            'email' => 'supplier@apotek.test',
            'address' => 'Alamat supplier belum diatur',
            'city' => 'Jakarta',
            'province' => 'DKI Jakarta',
            'postal_code' => '10000',
            'tax_number' => '01.234.567.8-999.001',
            'is_pkp' => true,
            'default_tax_mode' => 'exclude',
            'payment_term_days' => 30,
            'status' => SupplierStatus::Active,
            'notes' => 'Supplier contoh untuk operasional awal.',
        ])->save();

        if ($supplier->trashed()) {
            $supplier->restore();
        }
    }
}
