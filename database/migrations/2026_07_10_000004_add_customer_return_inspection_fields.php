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
        Schema::table('return_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('return_orders', 'inspected_by')) {
                $table->foreignId('inspected_by')->nullable()->after('owner_approved_by')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('return_orders', 'inventory_posted_by')) {
                $table->foreignId('inventory_posted_by')->nullable()->after('inspected_by')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('return_orders', 'inspection_status')) {
                $table->string('inspection_status', 40)->nullable()->after('status')->index();
            }

            if (! Schema::hasColumn('return_orders', 'inspection_started_at')) {
                $table->timestamp('inspection_started_at')->nullable()->after('owner_approved_at');
            }

            if (! Schema::hasColumn('return_orders', 'inspection_completed_at')) {
                $table->timestamp('inspection_completed_at')->nullable()->after('inspection_started_at');
            }

            if (! Schema::hasColumn('return_orders', 'inventory_posted_at')) {
                $table->timestamp('inventory_posted_at')->nullable()->after('inspection_completed_at');
            }

            if (! Schema::hasColumn('return_orders', 'inspection_snapshot')) {
                $table->json('inspection_snapshot')->nullable()->after('approval_snapshot');
            }

            if (! Schema::hasColumn('return_orders', 'disposition_summary')) {
                $table->json('disposition_summary')->nullable()->after('inspection_snapshot');
            }

            if (! Schema::hasColumn('return_orders', 'inspection_attachments')) {
                $table->json('inspection_attachments')->nullable()->after('disposition_summary');
            }

            if (! Schema::hasColumn('return_orders', 'inspection_notes')) {
                $table->text('inspection_notes')->nullable()->after('inspection_attachments');
            }
        });

        Schema::table('return_order_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('return_order_items', 'inspection_result')) {
                $table->string('inspection_result', 40)->nullable()->after('notes')->index();
            }

            if (! Schema::hasColumn('return_order_items', 'disposition')) {
                $table->string('disposition', 40)->nullable()->after('inspection_result')->index();
            }

            if (! Schema::hasColumn('return_order_items', 'inspection_note')) {
                $table->text('inspection_note')->nullable()->after('disposition');
            }

            if (! Schema::hasColumn('return_order_items', 'disposition_warehouse_id')) {
                $table->foreignId('disposition_warehouse_id')->nullable()->after('inspection_note')->constrained('warehouses')->nullOnDelete();
            }

            if (! Schema::hasColumn('return_order_items', 'inventory_posted_at')) {
                $table->timestamp('inventory_posted_at')->nullable()->after('disposition_warehouse_id');
            }

            if (! Schema::hasColumn('return_order_items', 'inventory_posted_by')) {
                $table->foreignId('inventory_posted_by')->nullable()->after('inventory_posted_at')->constrained('users')->nullOnDelete();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('return_order_items', function (Blueprint $table): void {
            foreach (['inventory_posted_by', 'disposition_warehouse_id'] as $column) {
                if (Schema::hasColumn('return_order_items', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }

            foreach (['inventory_posted_at', 'inspection_note', 'disposition', 'inspection_result'] as $column) {
                if (Schema::hasColumn('return_order_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('return_orders', function (Blueprint $table): void {
            foreach (['inventory_posted_by', 'inspected_by'] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }

            foreach ([
                'inspection_notes',
                'inspection_attachments',
                'disposition_summary',
                'inspection_snapshot',
                'inventory_posted_at',
                'inspection_completed_at',
                'inspection_started_at',
                'inspection_status',
            ] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
