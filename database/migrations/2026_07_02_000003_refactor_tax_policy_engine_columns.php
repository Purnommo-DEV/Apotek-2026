<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('medicines', function (Blueprint $table): void {
            if (! Schema::hasColumn('medicines', 'tax_class')) {
                $table->string('tax_class', 30)->default('taxable')->after('tax_percent')->index();
            }
        });

        if (Schema::hasColumn('medicines', 'tax_class')) {
            DB::table('medicines')
                ->where('tax_percent', '<=', 0)
                ->update(['tax_class' => 'non_taxable']);

            DB::table('medicines')
                ->where('tax_percent', '>', 0)
                ->update(['tax_class' => 'taxable']);
        }

        Schema::table('suppliers', function (Blueprint $table): void {
            if (! Schema::hasColumn('suppliers', 'default_tax_mode')) {
                $table->string('default_tax_mode', 20)->nullable()->after('is_pkp')->index();
            }
        });

        Schema::table('purchase_order_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_order_items', 'tax_base')) {
                $table->decimal('tax_base', 15, 2)->default(0)->after('discount_amount');
            }

            if (! Schema::hasColumn('purchase_order_items', 'tax_mode')) {
                $table->string('tax_mode', 20)->default('exclude')->after('tax_percent')->index();
            }
        });

        if (Schema::hasColumn('purchase_order_items', 'tax_base')) {
            DB::table('purchase_order_items')->update([
                'tax_base' => DB::raw('ROUND((quantity * unit_price) - discount_amount, 2)'),
            ]);
        }

        Schema::table('sale_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('sale_items', 'tax_base')) {
                $table->decimal('tax_base', 15, 2)->default(0)->after('discount_amount');
            }

            if (! Schema::hasColumn('sale_items', 'tax_mode')) {
                $table->string('tax_mode', 20)->default('exclude')->after('tax_percent')->index();
            }
        });

        if (Schema::hasColumn('sale_items', 'tax_base')) {
            DB::table('sale_items')->update([
                'tax_base' => DB::raw('ROUND((quantity * unit_price) - discount_amount, 2)'),
            ]);
        }

        Schema::table('return_order_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('return_order_items', 'discount_amount')) {
                $table->decimal('discount_amount', 15, 2)->default(0)->after('unit_price');
            }

            if (! Schema::hasColumn('return_order_items', 'tax_base')) {
                $table->decimal('tax_base', 15, 2)->default(0)->after('discount_amount');
            }

            if (! Schema::hasColumn('return_order_items', 'tax_percent')) {
                $table->decimal('tax_percent', 8, 2)->default(0)->after('tax_base');
            }

            if (! Schema::hasColumn('return_order_items', 'tax_mode')) {
                $table->string('tax_mode', 20)->default('none')->after('tax_percent')->index();
            }

            if (! Schema::hasColumn('return_order_items', 'tax_amount')) {
                $table->decimal('tax_amount', 15, 2)->default(0)->after('tax_mode');
            }
        });

        if (Schema::hasColumn('return_order_items', 'tax_base')) {
            DB::table('return_order_items')->update([
                'tax_base' => DB::raw('line_total'),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('return_order_items', function (Blueprint $table): void {
            foreach (['tax_amount', 'tax_mode', 'tax_percent', 'tax_base', 'discount_amount'] as $column) {
                if (Schema::hasColumn('return_order_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('sale_items', function (Blueprint $table): void {
            foreach (['tax_mode', 'tax_base'] as $column) {
                if (Schema::hasColumn('sale_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('purchase_order_items', function (Blueprint $table): void {
            foreach (['tax_mode', 'tax_base'] as $column) {
                if (Schema::hasColumn('purchase_order_items', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            if (Schema::hasColumn('suppliers', 'default_tax_mode')) {
                $table->dropColumn('default_tax_mode');
            }
        });

        Schema::table('medicines', function (Blueprint $table): void {
            if (Schema::hasColumn('medicines', 'tax_class')) {
                $table->dropColumn('tax_class');
            }
        });
    }
};
