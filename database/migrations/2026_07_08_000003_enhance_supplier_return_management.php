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
        Schema::table('suppliers', function (Blueprint $table): void {
            if (! Schema::hasColumn('suppliers', 'supports_expired_return')) {
                $table->boolean('supports_expired_return')->default(false)->after('default_tax_mode');
            }
        });

        Schema::table('return_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('return_orders', 'goods_receipt_id')) {
                $table->foreignId('goods_receipt_id')
                    ->nullable()
                    ->after('purchase_order_id')
                    ->constrained('goods_receipts')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('return_orders', 'submitted_by')) {
                $table->foreignId('submitted_by')->nullable()->after('approved_by')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('return_orders', 'sent_by')) {
                $table->foreignId('sent_by')->nullable()->after('submitted_by')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('return_orders', 'completed_by')) {
                $table->foreignId('completed_by')->nullable()->after('sent_by')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('return_orders', 'submitted_at')) {
                $table->timestamp('submitted_at')->nullable()->after('approved_at');
            }

            if (! Schema::hasColumn('return_orders', 'sent_at')) {
                $table->timestamp('sent_at')->nullable()->after('submitted_at');
            }

            if (! Schema::hasColumn('return_orders', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('sent_at');
            }

            if (! Schema::hasColumn('return_orders', 'attachments')) {
                $table->json('attachments')->nullable()->after('approval_notes');
            }
        });

        Schema::table('return_order_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('return_order_items', 'goods_receipt_item_id')) {
                $table->foreignId('goods_receipt_item_id')
                    ->nullable()
                    ->after('purchase_order_item_id')
                    ->constrained('goods_receipt_items')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('return_order_items', 'reason_code')) {
                $table->string('reason_code', 60)->nullable()->after('line_total');
            }

            if (! Schema::hasColumn('return_order_items', 'notes')) {
                $table->text('notes')->nullable()->after('reason');
            }

            if (! Schema::hasColumn('return_order_items', 'sent_quantity')) {
                $table->decimal('sent_quantity', 15, 2)->default(0)->after('quantity');
            }

            if (! Schema::hasColumn('return_order_items', 'completed_quantity')) {
                $table->decimal('completed_quantity', 15, 2)->default(0)->after('sent_quantity');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('return_order_items', function (Blueprint $table): void {
            foreach (['completed_quantity', 'sent_quantity', 'notes', 'reason_code'] as $column) {
                if (Schema::hasColumn('return_order_items', $column)) {
                    $table->dropColumn($column);
                }
            }

            if (Schema::hasColumn('return_order_items', 'goods_receipt_item_id')) {
                $table->dropConstrainedForeignId('goods_receipt_item_id');
            }
        });

        Schema::table('return_orders', function (Blueprint $table): void {
            foreach (['attachments', 'completed_at', 'sent_at', 'submitted_at'] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropColumn($column);
                }
            }

            foreach (['completed_by', 'sent_by', 'submitted_by', 'goods_receipt_id'] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            if (Schema::hasColumn('suppliers', 'supports_expired_return')) {
                $table->dropColumn('supports_expired_return');
            }
        });
    }
};
