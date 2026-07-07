<?php

namespace Database\Factories;

use App\Enums\PromotionType;
use App\Models\Promotion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Promotion>
 */
class PromotionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => null,
            'medicine_category_id' => null,
            'supplier_id' => null,
            'buy_medicine_id' => null,
            'get_medicine_id' => null,
            'code' => strtoupper(fake()->unique()->bothify('PRM-######')),
            'name' => fake()->words(3, true),
            'type' => PromotionType::Percent,
            'discount_percent' => 5,
            'discount_amount' => 0,
            'minimum_purchase' => 0,
            'buy_quantity' => 0,
            'get_quantity' => 0,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'usage_limit' => null,
            'usage_count' => 0,
            'is_active' => true,
            'notes' => null,
        ];
    }
}
