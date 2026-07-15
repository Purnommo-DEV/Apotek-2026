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
            if (! Schema::hasColumn('return_orders', 'return_amount')) {
                $table->decimal('return_amount', 15, 2)->default(0)->after('subtotal');
            }

            if (! Schema::hasColumn('return_orders', 'exchange_amount')) {
                $table->decimal('exchange_amount', 15, 2)->default(0)->after('return_amount');
            }

            if (! Schema::hasColumn('return_orders', 'difference_amount')) {
                $table->decimal('difference_amount', 15, 2)->default(0)->after('exchange_amount');
            }

            if (! Schema::hasColumn('return_orders', 'difference_type')) {
                $table->string('difference_type', 40)->nullable()->after('difference_amount');
            }

            if (! Schema::hasColumn('return_orders', 'settlement_status')) {
                $table->string('settlement_status', 60)->nullable()->after('difference_type')->index();
            }

            if (! Schema::hasColumn('return_orders', 'settled_at')) {
                $table->timestamp('settled_at')->nullable()->after('settlement_status');
            }

            if (! Schema::hasColumn('return_orders', 'settlement_notes')) {
                $table->text('settlement_notes')->nullable()->after('settled_at');
            }

            if (! Schema::hasColumn('return_orders', 'settlement_snapshot')) {
                $table->json('settlement_snapshot')->nullable()->after('settlement_notes');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('return_orders', function (Blueprint $table): void {
            if (Schema::hasColumn('return_orders', 'settlement_status')) {
                $table->dropIndex(['settlement_status']);
            }

            foreach ([
                'settlement_snapshot',
                'settlement_notes',
                'settled_at',
                'settlement_status',
                'difference_type',
                'difference_amount',
                'exchange_amount',
                'return_amount',
            ] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
