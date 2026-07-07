<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('cash_session_id')->nullable()->constrained('cash_sessions')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('record_number', 100)->unique();
            $table->nullableMorphs('reference');
            $table->string('reference_number', 120)->nullable()->index();
            $table->string('transaction_type', 60)->index();
            $table->string('direction', 30)->index();
            $table->string('account_type', 30)->index();
            $table->string('payment_method', 50)->nullable()->index();
            $table->string('payment_status', 30)->index();
            $table->string('status', 30)->default('posted')->index();
            $table->dateTime('transaction_date')->index();
            $table->string('party_type', 40)->nullable()->index();
            $table->unsignedBigInteger('party_id')->nullable()->index();
            $table->string('party_name', 160)->nullable();
            $table->string('expense_category', 60)->nullable()->index();
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('discount_total', 15, 2)->default(0);
            $table->decimal('tax_total', 15, 2)->default(0);
            $table->decimal('grand_total', 15, 2)->default(0);
            $table->decimal('paid_amount', 15, 2)->default(0);
            $table->decimal('outstanding_amount', 15, 2)->default(0);
            $table->decimal('cash_amount', 15, 2)->default(0);
            $table->decimal('bank_amount', 15, 2)->default(0);
            $table->decimal('receivable_amount', 15, 2)->default(0);
            $table->decimal('payable_amount', 15, 2)->default(0);
            $table->decimal('inventory_amount', 15, 2)->default(0);
            $table->string('audit_note', 500)->nullable();
            $table->text('notes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['reference_type', 'reference_id', 'transaction_type'], 'financial_records_reference_unique');
            $table->index(['branch_id', 'transaction_date']);
            $table->index(['transaction_type', 'status']);
            $table->index(['direction', 'account_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_records');
    }
};
