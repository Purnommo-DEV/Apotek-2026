<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_orders', 'credit_note_amount')) {
                $table->decimal('credit_note_amount', 15, 2)->default(0)->after('bank_amount');
            }

            if (! Schema::hasColumn('purchase_orders', 'credit_note_usage')) {
                $table->json('credit_note_usage')->nullable()->after('credit_note_amount');
            }
        });

        Schema::create('credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('return_order_id')->constrained('return_orders')->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('credit_note_number', 120)->unique();
            $table->string('supplier_invoice_number', 120)->nullable()->index();
            $table->string('invoice_reference', 160)->nullable()->index();
            $table->date('issued_date')->index();
            $table->date('effective_date')->index();
            $table->date('expired_at')->nullable()->index();
            $table->decimal('initial_amount', 15, 2)->default(0);
            $table->string('status', 40)->default('active')->index();
            $table->timestamp('registered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->text('notes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('return_order_id');
            $table->index(['supplier_id', 'status']);
            $table->index(['branch_id', 'issued_date']);
        });

        Schema::create('credit_note_ledgers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('credit_note_id')->constrained('credit_notes')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->foreignId('return_order_id')->nullable()->constrained('return_orders')->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('financial_record_id')->nullable()->constrained('financial_records')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->nullableMorphs('reference');
            $table->string('entry_type', 40)->index();
            $table->dateTime('entry_date')->index();
            $table->decimal('credit_amount', 15, 2)->default(0);
            $table->decimal('debit_amount', 15, 2)->default(0);
            $table->decimal('balance_after', 15, 2)->default(0);
            $table->string('reference_number', 160)->nullable()->index();
            $table->text('notes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'entry_date']);
            $table->index(['credit_note_id', 'entry_date']);
            $table->index(['entry_type', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_note_ledgers');
        Schema::dropIfExists('credit_notes');

        Schema::table('purchase_orders', function (Blueprint $table): void {
            foreach (['credit_note_usage', 'credit_note_amount'] as $column) {
                if (Schema::hasColumn('purchase_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
