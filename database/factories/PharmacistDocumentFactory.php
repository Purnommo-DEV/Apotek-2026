<?php

namespace Database\Factories;

use App\Models\Pharmacist;
use App\Models\PharmacistDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PharmacistDocument>
 */
class PharmacistDocumentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pharmacist_id' => Pharmacist::factory(),
            'uploaded_by' => null,
            'document_type' => 'legal',
            'file_name' => 'sample.pdf',
            'original_name' => 'sample.pdf',
            'path' => 'pharmacist-documents/sample.pdf',
            'mime_type' => 'application/pdf',
            'size' => 1000,
            'notes' => null,
        ];
    }
}
