<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Seeder;

class AuditTrailSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $user = User::query()->where('email', 'superadmin@apotek.test')->first();

        AuditLog::query()->firstOrCreate([
            'event' => 'system.seed',
            'action' => 'seed',
            'module' => 'system',
        ], [
            'user_id' => $user?->id,
            'description' => 'Audit trail siap digunakan.',
            'after' => ['status' => 'ready'],
            'created_at' => now(),
        ]);
    }
}
