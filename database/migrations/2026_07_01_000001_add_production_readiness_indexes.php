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
        Schema::table('sales', function (Blueprint $table): void {
            $table->index(['status', 'sale_date'], 'sales_status_sale_date_index');
            $table->index(['branch_id', 'status', 'sale_date'], 'sales_branch_status_sale_date_index');
        });

        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->index(['status', 'purchase_date'], 'purchases_status_purchase_date_index');
            $table->index(['branch_id', 'status', 'purchase_date'], 'purchases_branch_status_date_index');
        });

        Schema::table('medicine_stocks', function (Blueprint $table): void {
            $table->index(['branch_id', 'expired_at', 'quantity'], 'stocks_branch_expired_quantity_index');
            $table->index(['branch_id', 'quantity'], 'stocks_branch_quantity_index');
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->index(['branch_id', 'movement_type', 'movement_at'], 'movements_branch_type_date_index');
            $table->index(['medicine_id', 'movement_at'], 'movements_medicine_date_index');
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->index(['event', 'created_at'], 'audit_logs_event_created_index');
            $table->index(['module', 'created_at'], 'audit_logs_module_created_index');
            $table->index(['action', 'created_at'], 'audit_logs_action_created_index');
        });

        Schema::table('login_histories', function (Blueprint $table): void {
            $table->index(['status', 'logged_in_at'], 'login_histories_status_logged_in_index');
            $table->index(['email', 'logged_in_at'], 'login_histories_email_logged_in_index');
        });

        Schema::table('database_backups', function (Blueprint $table): void {
            $table->index('created_at', 'database_backups_created_at_index');
            $table->index(['status', 'completed_at'], 'database_backups_status_completed_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('database_backups', function (Blueprint $table): void {
            $table->dropIndex('database_backups_created_at_index');
            $table->dropIndex('database_backups_status_completed_index');
        });

        Schema::table('login_histories', function (Blueprint $table): void {
            $table->dropIndex('login_histories_status_logged_in_index');
            $table->dropIndex('login_histories_email_logged_in_index');
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropIndex('audit_logs_event_created_index');
            $table->dropIndex('audit_logs_module_created_index');
            $table->dropIndex('audit_logs_action_created_index');
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropIndex('movements_branch_type_date_index');
            $table->dropIndex('movements_medicine_date_index');
        });

        Schema::table('medicine_stocks', function (Blueprint $table): void {
            $table->dropIndex('stocks_branch_expired_quantity_index');
            $table->dropIndex('stocks_branch_quantity_index');
        });

        Schema::table('purchase_orders', function (Blueprint $table): void {
            $table->dropIndex('purchases_status_purchase_date_index');
            $table->dropIndex('purchases_branch_status_date_index');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropIndex('sales_status_sale_date_index');
            $table->dropIndex('sales_branch_status_sale_date_index');
        });
    }
};
