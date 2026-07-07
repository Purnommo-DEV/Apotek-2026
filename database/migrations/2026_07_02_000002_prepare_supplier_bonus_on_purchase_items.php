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
        Schema::table('purchase_order_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_order_items', 'is_bonus_item')) {
                $table->boolean('is_bonus_item')->default(false)->after('base_received_quantity')->index();
            }

            if (! Schema::hasColumn('purchase_order_items', 'bonus_quantity')) {
                $table->decimal('bonus_quantity', 15, 2)->default(0)->after('is_bonus_item');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table): void {
            if (Schema::hasColumn('purchase_order_items', 'bonus_quantity')) {
                $table->dropColumn('bonus_quantity');
            }

            if (Schema::hasColumn('purchase_order_items', 'is_bonus_item')) {
                $table->dropColumn('is_bonus_item');
            }
        });
    }
};
