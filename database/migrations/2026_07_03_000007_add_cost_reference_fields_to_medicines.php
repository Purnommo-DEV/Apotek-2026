<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table): void {
            if (! Schema::hasColumn('medicines', 'manual_cost_reference')) {
                $table->decimal('manual_cost_reference', 15, 2)->nullable()->after('purchase_price');
            }

            if (! Schema::hasColumn('medicines', 'manual_cost_reference_notes')) {
                $table->text('manual_cost_reference_notes')->nullable()->after('manual_cost_reference');
            }
        });
    }

    public function down(): void
    {
        Schema::table('medicines', function (Blueprint $table): void {
            if (Schema::hasColumn('medicines', 'manual_cost_reference_notes')) {
                $table->dropColumn('manual_cost_reference_notes');
            }

            if (Schema::hasColumn('medicines', 'manual_cost_reference')) {
                $table->dropColumn('manual_cost_reference');
            }
        });
    }
};
