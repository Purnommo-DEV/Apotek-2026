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
        Schema::create('goods_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('receipt_number', 100)->unique();
            $table->date('receipt_date')->index();
            $table->string('supplier_invoice_number', 120)->nullable();
            $table->string('delivery_note_number', 120)->nullable();
            $table->json('verification_checklist')->nullable();
            $table->json('attachments')->nullable();
            $table->decimal('total_ordered_qty', 15, 2)->default(0);
            $table->decimal('total_previous_received_qty', 15, 2)->default(0);
            $table->decimal('total_received_qty', 15, 2)->default(0);
            $table->decimal('total_remaining_qty', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['purchase_order_id', 'receipt_date']);
            $table->index(['supplier_id', 'receipt_date']);
        });

        Schema::create('goods_receipt_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained('goods_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->foreignId('medicine_stock_id')->nullable()->constrained('medicine_stocks')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('medicine_units')->nullOnDelete();
            $table->decimal('ordered_quantity', 15, 2)->default(0);
            $table->decimal('previous_received_quantity', 15, 2)->default(0);
            $table->decimal('received_quantity', 15, 2)->default(0);
            $table->decimal('remaining_quantity', 15, 2)->default(0);
            $table->decimal('base_received_quantity', 15, 2)->default(0);
            $table->decimal('conversion_factor', 18, 6)->default(1);
            $table->string('batch_number', 100);
            $table->date('expired_at');
            $table->string('item_condition', 60)->default('good');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['purchase_order_item_id', 'batch_number']);
            $table->index(['medicine_id', 'expired_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipts');
    }
};
