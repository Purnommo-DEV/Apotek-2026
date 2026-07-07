<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_orders', 'supplier_invoice_number')) {
                $table->string('supplier_invoice_number', 120)->nullable()->after('purchase_number')->unique();
            }

            if (! Schema::hasColumn('purchase_orders', 'delivery_note_number')) {
                $table->string('delivery_note_number', 120)->nullable()->after('supplier_invoice_number')->index();
            }

            if (! Schema::hasColumn('purchase_orders', 'invoice_date')) {
                $table->date('invoice_date')->nullable()->after('purchase_date')->index();
            }

            if (! Schema::hasColumn('purchase_orders', 'received_date')) {
                $table->date('received_date')->nullable()->after('invoice_date')->index();
            }

            if (! Schema::hasColumn('purchase_orders', 'due_date')) {
                $table->date('due_date')->nullable()->after('received_date')->index();
            }

            if (! Schema::hasColumn('purchase_orders', 'salesman_name')) {
                $table->string('salesman_name', 160)->nullable()->after('due_date');
            }

            if (! Schema::hasColumn('purchase_orders', 'cash_amount')) {
                $table->decimal('cash_amount', 15, 2)->default(0)->after('paid_amount');
            }

            if (! Schema::hasColumn('purchase_orders', 'bank_amount')) {
                $table->decimal('bank_amount', 15, 2)->default(0)->after('cash_amount');
            }

            if (! Schema::hasColumn('purchase_orders', 'admin_fee')) {
                $table->decimal('admin_fee', 15, 2)->default(0)->after('payment_reference_number');
            }

            if (! Schema::hasColumn('purchase_orders', 'shipping_cost')) {
                $table->decimal('shipping_cost', 15, 2)->default(0)->after('admin_fee');
            }
        });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            foreach ([
                'shipping_cost',
                'admin_fee',
                'bank_amount',
                'cash_amount',
                'salesman_name',
                'due_date',
                'received_date',
                'invoice_date',
                'delivery_note_number',
                'supplier_invoice_number',
            ] as $column) {
                if (Schema::hasColumn('purchase_orders', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
