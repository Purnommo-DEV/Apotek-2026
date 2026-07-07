<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table): void {
            if (! Schema::hasColumn('medicines', 'margin_mode')) {
                $table->string('margin_mode', 20)->default('override')->after('margin_percent');
            }
        });
    }

    public function down(): void
    {
        Schema::table('medicines', function (Blueprint $table): void {
            if (Schema::hasColumn('medicines', 'margin_mode')) {
                $table->dropColumn('margin_mode');
            }
        });
    }
};
