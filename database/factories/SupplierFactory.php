<?php

namespace Database\Factories;

use App\Enums\SupplierStatus;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('SUP-###')),
            'name' => fake()->company(),
            'pic_name' => fake()->name(),
            'phone' => fake()->phoneNumber(),
            'email' => fake()->unique()->companyEmail(),
            'address' => fake()->address(),
            'city' => fake()->city(),
            'province' => fake()->state(),
            'postal_code' => fake()->postcode(),
            'tax_number' => fake()->numerify('##.###.###.#-###.###'),
            'is_pkp' => false,
            'default_tax_mode' => null,
            'supports_expired_return' => false,
            'return_expired_allowed' => false,
            'minimal_remaining_ed_days' => 0,
            'return_window_days' => 0,
            'maximum_return_days' => 0,
            'required_return_documents' => [],
            'special_return_note' => null,
            'payment_term_days' => fake()->randomElement([0, 7, 14, 30]),
            'status' => SupplierStatus::Active,
            'notes' => null,
        ];
    }
}
