<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opening_stocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('medicine_units')->nullOnDelete();
            $table->foreignId('medicine_stock_id')->nullable()->constrained('medicine_stocks')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('opening_number', 100)->unique();
            $table->date('opening_date')->index();
            $table->string('source', 50)->index();
            $table->string('batch_number', 100);
            $table->date('expired_at');
            $table->decimal('quantity', 15, 2);
            $table->decimal('conversion_factor', 15, 6)->default(1);
            $table->decimal('base_quantity', 15, 2);
            $table->decimal('acquisition_cost', 15, 2)->default(0);
            $table->decimal('inventory_value', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'warehouse_id', 'medicine_id']);
            $table->index(['medicine_id', 'opening_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_stocks');
    }
};
