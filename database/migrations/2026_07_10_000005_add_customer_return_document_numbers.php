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
            if (! Schema::hasColumn('return_orders', 'customer_return_note_number')) {
                $table->string('customer_return_note_number', 100)->nullable()->after('return_note_number')->index();
            }

            if (! Schema::hasColumn('return_orders', 'exchange_settlement_note_number')) {
                $table->string('exchange_settlement_note_number', 100)->nullable()->after('customer_return_note_number')->index();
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
                'exchange_settlement_note_number',
                'customer_return_note_number',
            ] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
