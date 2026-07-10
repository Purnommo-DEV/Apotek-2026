<?php

namespace Database\Factories;

use App\Models\ProcurementLetter;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProcurementLetter>
 */
class ProcurementLetterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->bothify('PO-???'));

        return [
            'code' => $code,
            'name' => 'Surat '.fake()->words(2, true),
            'letter_category' => 'regular',
            'description' => fake()->sentence(),
            'is_active' => true,
            'template_document' => null,
            'document_number_type' => 'purchase-letter-'.Str::slug($code),
            'number_prefix' => $code,
            'number_format' => '{prefix}-{date}-{number}',
            'number_reset_period' => 'daily',
            'number_length' => 6,
            'include_date' => true,
            'date_format' => 'Ymd',
            'notes' => null,
        ];
    }
}
