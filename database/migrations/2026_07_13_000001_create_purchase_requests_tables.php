<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('converted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('converted_purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->string('request_number', 100)->unique();
            $table->date('request_date')->index();
            $table->string('priority', 20)->default('normal')->index();
            $table->date('estimated_needed_date')->nullable()->index();
            $table->string('status', 40)->default('draft')->index();
            $table->unsignedInteger('product_count')->default(0);
            $table->decimal('total_quantity', 15, 2)->default(0);
            $table->decimal('estimated_value', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'status', 'request_date'], 'purchase_requests_branch_status_date_index');
            $table->index(['warehouse_id', 'status'], 'purchase_requests_warehouse_status_index');
            $table->index(['requested_by', 'request_date'], 'purchase_requests_requester_date_index');
        });

        Schema::create('purchase_request_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained('purchase_requests')->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('medicine_units')->nullOnDelete();
            $table->decimal('requested_quantity', 15, 2);
            $table->decimal('last_purchase_price_snapshot', 15, 2)->default(0);
            $table->decimal('estimated_value', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['purchase_request_id', 'medicine_id'], 'purchase_request_items_unique_product');
            $table->index(['medicine_id', 'purchase_request_id']);
        });

        Schema::create('purchase_request_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained('purchase_requests')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_request_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained('purchase_requests')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->index();
            $table->text('notes')->nullable();
            $table->timestamp('changed_at')->index();
            $table->timestamps();

            $table->index(['purchase_request_id', 'changed_at'], 'purchase_request_histories_request_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_request_status_histories');
        Schema::dropIfExists('purchase_request_attachments');
        Schema::dropIfExists('purchase_request_items');
        Schema::dropIfExists('purchase_requests');
    }
};
