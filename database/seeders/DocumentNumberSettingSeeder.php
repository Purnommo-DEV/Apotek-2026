<?php

namespace Database\Seeders;

use App\Services\Foundation\DocumentNumberService;
use Illuminate\Database\Seeder;

class DocumentNumberSettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        app(DocumentNumberService::class)->ensureDefaults();
    }
}
