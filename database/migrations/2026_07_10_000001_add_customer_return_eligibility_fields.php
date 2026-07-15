<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('return_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('return_orders', 'customer_return_checklist')) {
                $table->json('customer_return_checklist')->nullable()->after('document_notes');
            }

            if (! Schema::hasColumn('return_orders', 'customer_return_eligibility')) {
                $table->json('customer_return_eligibility')->nullable()->after('customer_return_checklist');
            }

            if (! Schema::hasColumn('return_orders', 'eligibility_checked_at')) {
                $table->timestamp('eligibility_checked_at')->nullable()->after('customer_return_eligibility');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('return_orders', function (Blueprint $table): void {
            foreach ([
                'eligibility_checked_at',
                'customer_return_eligibility',
                'customer_return_checklist',
            ] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
