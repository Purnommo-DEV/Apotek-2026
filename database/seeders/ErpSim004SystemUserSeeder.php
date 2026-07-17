<?php

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class ErpSim004SystemUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('ERP-SIM-004 bootstrap hanya boleh dijalankan di environment local.');
        }

        $name = trim((string) env('ERP_SIM_ADMIN_NAME', 'ERP Simulation Administrator'));
        $email = strtolower(trim((string) env('ERP_SIM_ADMIN_EMAIL', 'admin.simulasi@apotek.local')));
        $password = (string) env('ERP_SIM_ADMIN_PASSWORD');

        if ($name === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($password) < 12) {
            throw new RuntimeException('ERP_SIM_ADMIN_NAME, ERP_SIM_ADMIN_EMAIL, dan ERP_SIM_ADMIN_PASSWORD minimal 12 karakter wajib tersedia.');
        }

        $user = User::query()->updateOrCreate([
            'email' => $email,
        ], [
            'name' => $name,
            'password' => Hash::make($password),
            'status' => UserStatus::Active->value,
            'force_password_change' => false,
            'password_changed_at' => now(),
        ]);

        $user->roles()->sync([
            Role::query()->where('name', 'super-admin')->firstOrFail()->id,
        ]);
    }
}
