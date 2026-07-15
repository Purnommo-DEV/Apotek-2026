<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->unique()->constrained('goods_receipts')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('invoice_number', 120)->unique();
            $table->date('invoice_date')->index();
            $table->date('due_date')->index();
            $table->string('status', 40)->default('draft')->index();
            $table->string('payment_status', 40)->default('unpaid')->index();
            $table->string('matching_status', 40)->default('pending')->index();
            $table->json('matching_warnings')->nullable();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('other_cost', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->decimal('credit_note_amount', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('outstanding_amount', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('awaiting_payment_at')->nullable();
            $table->timestamp('partially_paid_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'status', 'invoice_date'], 'supplier_invoices_branch_status_date_index');
            $table->index(['supplier_id', 'payment_status', 'due_date'], 'supplier_invoices_supplier_payment_due_index');
            $table->index(['purchase_order_id', 'status'], 'supplier_invoices_purchase_status_index');
        });

        Schema::create('supplier_invoice_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices')->cascadeOnDelete();
            $table->foreignId('goods_receipt_item_id')->constrained('goods_receipt_items')->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->restrictOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('medicine_units')->nullOnDelete();
            $table->string('product_name_snapshot', 200);
            $table->string('sku_snapshot', 120)->nullable();
            $table->string('unit_snapshot', 60)->nullable();
            $table->decimal('ordered_quantity', 15, 2)->default(0);
            $table->decimal('received_quantity', 15, 2)->default(0);
            $table->decimal('invoice_quantity', 15, 2)->default(0);
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->decimal('discount_percent', 8, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('tax_percent', 8, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->string('matching_status', 40)->default('pending')->index();
            $table->json('matching_warnings')->nullable();
            $table->timestamps();

            $table->unique(['supplier_invoice_id', 'goods_receipt_item_id'], 'supplier_invoice_items_receipt_item_unique');
            $table->index(['purchase_order_item_id', 'supplier_invoice_id'], 'supplier_invoice_items_purchase_item_index');
        });

        Schema::create('supplier_invoice_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->char('content_hash', 64)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('supplier_invoice_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->index();
            $table->text('notes')->nullable();
            $table->timestamp('changed_at')->index();
            $table->timestamps();

            $table->index(['supplier_invoice_id', 'changed_at'], 'supplier_invoice_histories_invoice_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_invoice_status_histories');
        Schema::dropIfExists('supplier_invoice_attachments');
        Schema::dropIfExists('supplier_invoice_items');
        Schema::dropIfExists('supplier_invoices');
    }
};
