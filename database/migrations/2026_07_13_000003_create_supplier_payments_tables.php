<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices')->restrictOnDelete();
            $table->foreignId('supplier_debt_id')->nullable()->constrained('supplier_debts')->nullOnDelete();
            $table->foreignId('supplier_debt_payment_id')->nullable()->unique()->constrained('supplier_debt_payments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_number', 120)->unique();
            $table->date('payment_date')->index();
            $table->decimal('invoice_total', 15, 2)->default(0);
            $table->decimal('credit_note_amount', 15, 2)->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            $table->decimal('outstanding_before', 15, 2)->default(0);
            $table->decimal('outstanding_after', 15, 2)->default(0);
            $table->string('payment_method', 40)->index();
            $table->string('reference_number', 120)->nullable()->index();
            $table->string('status', 40)->default('draft')->index();
            $table->text('notes')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'status', 'payment_date'], 'supplier_payments_branch_status_date_index');
            $table->index(['supplier_id', 'payment_date'], 'supplier_payments_supplier_date_index');
            $table->index(['supplier_invoice_id', 'status'], 'supplier_payments_invoice_status_index');
        });

        Schema::create('supplier_payment_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_payment_id')->constrained('supplier_payments')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->char('content_hash', 64)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('supplier_payment_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_payment_id')->constrained('supplier_payments')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->index();
            $table->text('notes')->nullable();
            $table->timestamp('changed_at')->index();
            $table->timestamps();

            $table->index(['supplier_payment_id', 'changed_at'], 'supplier_payment_histories_payment_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_status_histories');
        Schema::dropIfExists('supplier_payment_attachments');
        Schema::dropIfExists('supplier_payments');
    }
};
