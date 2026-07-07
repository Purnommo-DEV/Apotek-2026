<?php

namespace Database\Seeders;

use App\Enums\MedicineStatus;
use App\Models\DosageForm;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use Illuminate\Database\Seeder;

class MedicineSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $category = $this->support(MedicineCategory::class, 'KAT-OBAT-BEBAS', [
            'name' => 'Obat Bebas',
            'description' => 'Obat bebas untuk penjualan umum.',
        ]);
        $group = $this->support(MedicineGroup::class, 'GOL-BEBAS', [
            'name' => 'Bebas',
            'requires_prescription' => false,
            'description' => 'Golongan obat bebas.',
        ]);
        $dosageForm = $this->support(DosageForm::class, 'BNT-TAB', [
            'name' => 'Tablet',
            'description' => 'Bentuk sediaan tablet.',
        ]);
        $unit = $this->support(MedicineUnit::class, 'SAT-STRIP', [
            'name' => 'Strip',
            'symbol' => 'strip',
            'description' => 'Satuan strip.',
        ]);
        $manufacturer = $this->support(MedicineManufacturer::class, 'PRD-GENERIK', [
            'name' => 'Produsen Generik',
            'phone' => '021-000004',
            'email' => 'produsen@apotek.test',
            'address' => 'Alamat produsen belum diatur',
            'description' => 'Produsen contoh untuk master obat.',
        ]);

        $medicine = Medicine::withTrashed()->firstOrNew([
            'barcode' => '899000000001',
        ]);

        $medicine->fill([
            'name' => 'Paracetamol 500 mg',
            'generic_name' => 'Paracetamol',
            'medicine_category_id' => $category->id,
            'medicine_group_id' => $group->id,
            'dosage_form_id' => $dosageForm->id,
            'medicine_unit_id' => $unit->id,
            'medicine_manufacturer_id' => $manufacturer->id,
            'purchase_price' => 8000,
            'selling_price' => 10000,
            'margin_percent' => 25,
            'tax_percent' => 0,
            'tax_class' => 'taxable',
            'rack' => 'A1',
            'minimum_stock' => 10,
            'status' => MedicineStatus::Active,
            'notes' => 'Obat contoh untuk master awal.',
        ])->save();

        if ($medicine->trashed()) {
            $medicine->restore();
        }
    }

    /**
     * @param  class-string  $model
     * @param  array<string, mixed>  $attributes
     */
    private function support(string $model, string $code, array $attributes)
    {
        $record = $model::withTrashed()->firstOrNew([
            'code' => $code,
        ]);

        $record->fill(array_merge($attributes, [
            'status' => MedicineStatus::Active,
        ]))->save();

        if ($record->trashed()) {
            $record->restore();
        }

        return $record;
    }
}
