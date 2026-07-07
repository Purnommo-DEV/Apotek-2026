<?php

namespace Database\Factories;

use App\Models\MembershipLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MembershipLevel>
 */
class MembershipLevelFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('MBR-##')),
            'name' => fake()->randomElement(['Silver', 'Gold', 'Platinum']).' '.fake()->unique()->numberBetween(1, 999),
            'min_points' => fake()->numberBetween(0, 5000),
            'discount_percent' => fake()->randomFloat(2, 0, 10),
            'is_default' => false,
            'is_active' => true,
            'notes' => null,
        ];
    }
}
