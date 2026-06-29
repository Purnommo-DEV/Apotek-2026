<?php

namespace Database\Factories;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $module = fake()->unique()->word();
        $action = fake()->randomElement(['view', 'create', 'edit', 'delete', 'approve', 'export', 'import', 'report']);

        return [
            'module' => $module,
            'action' => $action,
            'name' => "{$module}.{$action}",
            'display_name' => str($module)->title().' '.str($action)->title(),
            'description' => fake()->sentence(),
            'is_system' => false,
        ];
    }
}
