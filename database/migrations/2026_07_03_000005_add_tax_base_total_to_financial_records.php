<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_records', function (Blueprint $table): void {
            $table->decimal('tax_base_total', 19, 4)->default(0)->after('discount_total');
        });
    }

    public function down(): void
    {
        Schema::table('financial_records', function (Blueprint $table): void {
            $table->dropColumn('tax_base_total');
        });
    }
};
