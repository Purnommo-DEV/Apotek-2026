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
        Schema::create('medicine_stocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->string('batch_number', 100);
            $table->date('expired_at');
            $table->date('received_at')->nullable();
            $table->decimal('quantity', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'medicine_id', 'batch_number', 'expired_at'], 'medicine_stocks_unique_batch');
            $table->index(['branch_id', 'medicine_id', 'expired_at']);
            $table->index(['branch_id', 'medicine_id', 'received_at']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->foreignId('medicine_stock_id')->nullable()->constrained('medicine_stocks')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('movement_type', 50)->index();
            $table->string('reference_number', 100)->nullable()->index();
            $table->string('batch_number', 100);
            $table->date('expired_at');
            $table->decimal('quantity_before', 15, 2)->default(0);
            $table->decimal('quantity_change', 15, 2)->default(0);
            $table->decimal('quantity_after', 15, 2)->default(0);
            $table->timestamp('movement_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'medicine_id', 'movement_at']);
        });

        Schema::create('stock_opnames', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('opname_number', 100)->unique();
            $table->date('opname_date');
            $table->string('status', 30)->default('completed')->index();
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'opname_date']);
        });

        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_opname_id')->constrained('stock_opnames')->cascadeOnDelete();
            $table->foreignId('medicine_stock_id')->nullable()->constrained('medicine_stocks')->nullOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->string('batch_number', 100);
            $table->date('expired_at');
            $table->decimal('system_quantity', 15, 2)->default(0);
            $table->decimal('counted_quantity', 15, 2)->default(0);
            $table->decimal('difference_quantity', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['medicine_id', 'batch_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_opname_items');
        Schema::dropIfExists('stock_opnames');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('medicine_stocks');
    }
};
