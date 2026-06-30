<?php

namespace Database\Factories;

use App\Enums\MedicalRecordAttachmentCategory;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\MedicalRecordAttachment>
 */
class MedicalRecordAttachmentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_id' => Patient::factory(),
            'uploaded_by' => User::factory(),
            'title' => fake()->sentence(3),
            'category' => fake()->randomElement(MedicalRecordAttachmentCategory::cases()),
            'file_path' => 'medical-records/sample.pdf',
            'file_name' => 'sample.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 1024,
            'notes' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }
}
