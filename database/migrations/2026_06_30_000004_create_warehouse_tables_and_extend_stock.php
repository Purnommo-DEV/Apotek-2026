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
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('code', 100)->unique();
            $table->string('name');
            $table->string('type', 30)->index();
            $table->string('status', 30)->default('active')->index();
            $table->boolean('is_default')->default(false)->index();
            $table->text('address')->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'type', 'status']);
        });

        Schema::create('warehouse_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false)->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'warehouse_id']);
        });

        Schema::table('medicine_stocks', function (Blueprint $table) {
            $table->dropUnique('medicine_stocks_unique_batch');
            $table->foreignId('warehouse_id')->nullable()->after('branch_id')->constrained('warehouses')->nullOnDelete();
            $table->unique(['branch_id', 'warehouse_id', 'medicine_id', 'batch_number', 'expired_at'], 'medicine_stocks_unique_warehouse_batch');
            $table->index(['warehouse_id', 'medicine_id', 'expired_at']);
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('branch_id')->constrained('warehouses')->nullOnDelete();
            $table->index(['warehouse_id', 'medicine_id', 'movement_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['warehouse_id', 'medicine_id', 'movement_at']);
            $table->dropConstrainedForeignId('warehouse_id');
        });

        Schema::table('medicine_stocks', function (Blueprint $table) {
            $table->dropIndex(['warehouse_id', 'medicine_id', 'expired_at']);
            $table->dropUnique('medicine_stocks_unique_warehouse_batch');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->unique(['branch_id', 'medicine_id', 'batch_number', 'expired_at'], 'medicine_stocks_unique_batch');
        });

        Schema::dropIfExists('warehouse_mappings');
        Schema::dropIfExists('warehouses');
    }
};
