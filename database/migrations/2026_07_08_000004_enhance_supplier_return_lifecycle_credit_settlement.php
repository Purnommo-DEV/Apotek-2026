<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('suppliers', function (Blueprint $table): void {
            if (! Schema::hasColumn('suppliers', 'return_expired_allowed')) {
                $table->boolean('return_expired_allowed')->default(false)->after('supports_expired_return');
            }

            if (! Schema::hasColumn('suppliers', 'minimal_remaining_ed_days')) {
                $table->unsignedInteger('minimal_remaining_ed_days')->default(0)->after('return_expired_allowed');
            }

            if (! Schema::hasColumn('suppliers', 'return_window_days')) {
                $table->unsignedInteger('return_window_days')->default(0)->after('minimal_remaining_ed_days');
            }

            if (! Schema::hasColumn('suppliers', 'maximum_return_days')) {
                $table->unsignedInteger('maximum_return_days')->default(0)->after('return_window_days');
            }

            if (! Schema::hasColumn('suppliers', 'required_return_documents')) {
                $table->json('required_return_documents')->nullable()->after('maximum_return_days');
            }

            if (! Schema::hasColumn('suppliers', 'special_return_note')) {
                $table->text('special_return_note')->nullable()->after('required_return_documents');
            }
        });

        Schema::table('return_orders', function (Blueprint $table): void {
            foreach ([
                'pickup_by',
                'supplier_received_by',
                'credit_note_created_by',
            ] as $column) {
                if (! Schema::hasColumn('return_orders', $column)) {
                    $table->foreignId($column)->nullable()->constrained('users')->nullOnDelete();
                }
            }

            if (! Schema::hasColumn('return_orders', 'supplier_invoice_number')) {
                $table->string('supplier_invoice_number', 120)->nullable()->after('return_number')->index();
            }

            if (! Schema::hasColumn('return_orders', 'return_note_number')) {
                $table->string('return_note_number', 120)->nullable()->after('supplier_invoice_number')->index();
            }

            if (! Schema::hasColumn('return_orders', 'pickup_method')) {
                $table->string('pickup_method', 40)->nullable()->after('approval_notes')->index();
            }

            if (! Schema::hasColumn('return_orders', 'courier_name')) {
                $table->string('courier_name', 120)->nullable()->after('pickup_method');
            }

            if (! Schema::hasColumn('return_orders', 'tracking_number')) {
                $table->string('tracking_number', 120)->nullable()->after('courier_name')->index();
            }

            if (! Schema::hasColumn('return_orders', 'pickup_date')) {
                $table->date('pickup_date')->nullable()->after('tracking_number');
            }

            if (! Schema::hasColumn('return_orders', 'shipping_date')) {
                $table->date('shipping_date')->nullable()->after('pickup_date');
            }

            if (! Schema::hasColumn('return_orders', 'delivered_date')) {
                $table->date('delivered_date')->nullable()->after('shipping_date');
            }

            if (! Schema::hasColumn('return_orders', 'supplier_received_at')) {
                $table->timestamp('supplier_received_at')->nullable()->after('completed_at');
            }

            if (! Schema::hasColumn('return_orders', 'waiting_credit_note_at')) {
                $table->timestamp('waiting_credit_note_at')->nullable()->after('supplier_received_at');
            }

            if (! Schema::hasColumn('return_orders', 'credit_note_created_at')) {
                $table->timestamp('credit_note_created_at')->nullable()->after('waiting_credit_note_at');
            }

            if (! Schema::hasColumn('return_orders', 'credit_note_number')) {
                $table->string('credit_note_number', 120)->nullable()->after('credit_note_created_at')->index();
            }

            if (! Schema::hasColumn('return_orders', 'credit_note_date')) {
                $table->date('credit_note_date')->nullable()->after('credit_note_number');
            }

            if (! Schema::hasColumn('return_orders', 'credit_note_reference')) {
                $table->string('credit_note_reference', 160)->nullable()->after('credit_note_date');
            }

            if (! Schema::hasColumn('return_orders', 'credit_note_amount')) {
                $table->decimal('credit_note_amount', 15, 2)->default(0)->after('credit_note_reference');
            }

            if (! Schema::hasColumn('return_orders', 'outstanding_credit_amount')) {
                $table->decimal('outstanding_credit_amount', 15, 2)->default(0)->after('credit_note_amount');
            }

            if (! Schema::hasColumn('return_orders', 'credit_balance_amount')) {
                $table->decimal('credit_balance_amount', 15, 2)->default(0)->after('outstanding_credit_amount');
            }

            if (! Schema::hasColumn('return_orders', 'credit_settlement_status')) {
                $table->string('credit_settlement_status', 40)->nullable()->after('credit_balance_amount')->index();
            }

            if (! Schema::hasColumn('return_orders', 'policy_warnings')) {
                $table->json('policy_warnings')->nullable()->after('attachments');
            }

            if (! Schema::hasColumn('return_orders', 'supporting_documents')) {
                $table->json('supporting_documents')->nullable()->after('policy_warnings');
            }

            if (! Schema::hasColumn('return_orders', 'shipping_history')) {
                $table->json('shipping_history')->nullable()->after('supporting_documents');
            }

            if (! Schema::hasColumn('return_orders', 'document_notes')) {
                $table->text('document_notes')->nullable()->after('shipping_history');
            }
        });
    }

    public function down(): void
    {
        Schema::table('return_orders', function (Blueprint $table): void {
            foreach ([
                'document_notes',
                'shipping_history',
                'supporting_documents',
                'policy_warnings',
                'credit_settlement_status',
                'credit_balance_amount',
                'outstanding_credit_amount',
                'credit_note_amount',
                'credit_note_reference',
                'credit_note_date',
                'credit_note_number',
                'credit_note_created_at',
                'waiting_credit_note_at',
                'supplier_received_at',
                'delivered_date',
                'shipping_date',
                'pickup_date',
                'tracking_number',
                'courier_name',
                'pickup_method',
                'return_note_number',
                'supplier_invoice_number',
            ] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropColumn($column);
                }
            }

            foreach (['credit_note_created_by', 'supplier_received_by', 'pickup_by'] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            foreach ([
                'special_return_note',
                'required_return_documents',
                'maximum_return_days',
                'return_window_days',
                'minimal_remaining_ed_days',
                'return_expired_allowed',
            ] as $column) {
                if (Schema::hasColumn('suppliers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
