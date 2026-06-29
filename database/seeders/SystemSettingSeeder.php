<?php

namespace Database\Seeders;

use App\Services\System\SystemSettingService;
use Illuminate\Database\Seeder;

class SystemSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(SystemSettingService $systemSettingService): void
    {
        $systemSettingService->seedDefaults();
    }
}
