<?php

namespace Database\Factories;

use App\Enums\MedicineStatus;
use App\Enums\TaxClass;
use App\Models\DosageForm;
use App\Models\Medicine;
use App\Models\MedicineCategory;
use App\Models\MedicineGroup;
use App\Models\MedicineManufacturer;
use App\Models\MedicineUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Medicine>
 */
class MedicineFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'barcode' => fake()->unique()->ean13(),
            'name' => fake()->unique()->words(3, true),
            'generic_name' => fake()->words(2, true),
            'medicine_category_id' => MedicineCategory::factory(),
            'medicine_group_id' => MedicineGroup::factory(),
            'dosage_form_id' => DosageForm::factory(),
            'medicine_unit_id' => MedicineUnit::factory(),
            'medicine_manufacturer_id' => MedicineManufacturer::factory(),
            'purchase_price' => 10000,
            'selling_price' => 12500,
            'margin_percent' => 25,
            'margin_mode' => 'auto',
            'tax_percent' => 0,
            'tax_class' => TaxClass::Taxable->value,
            'rack' => strtoupper(fake()->bothify('R##')),
            'minimum_stock' => 10,
            'status' => MedicineStatus::Active,
            'notes' => null,
        ];
    }
}
