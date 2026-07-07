<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_orders', 'payment_method')) {
                $table->string('payment_method', 50)->default('credit')->after('grand_total')->index();
            }

            if (! Schema::hasColumn('purchase_orders', 'payment_status')) {
                $table->string('payment_status', 30)->default('unpaid')->after('payment_method')->index();
            }

            if (! Schema::hasColumn('purchase_orders', 'paid_amount')) {
                $table->decimal('paid_amount', 15, 2)->default(0)->after('payment_status');
            }

            if (! Schema::hasColumn('purchase_orders', 'payment_reference_number')) {
                $table->string('payment_reference_number', 100)->nullable()->after('paid_amount')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (Schema::hasColumn('purchase_orders', 'payment_reference_number')) {
                $table->dropColumn('payment_reference_number');
            }

            if (Schema::hasColumn('purchase_orders', 'paid_amount')) {
                $table->dropColumn('paid_amount');
            }

            if (Schema::hasColumn('purchase_orders', 'payment_status')) {
                $table->dropColumn('payment_status');
            }

            if (Schema::hasColumn('purchase_orders', 'payment_method')) {
                $table->dropColumn('payment_method');
            }
        });
    }
};
