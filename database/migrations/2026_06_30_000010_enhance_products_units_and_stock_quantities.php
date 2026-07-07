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
        Schema::table('medicine_units', function (Blueprint $table) {
            if (! Schema::hasColumn('medicine_units', 'is_smallest')) {
                $table->boolean('is_smallest')->default(false)->after('symbol');
            }

            if (! Schema::hasColumn('medicine_units', 'sort_order')) {
                $table->unsignedSmallInteger('sort_order')->default(0)->after('is_smallest');
            }
        });

        Schema::table('medicines', function (Blueprint $table) {
            if (! Schema::hasColumn('medicines', 'code')) {
                $table->string('code', 50)->nullable()->unique()->after('id');
            }

            if (! Schema::hasColumn('medicines', 'product_type')) {
                $table->string('product_type', 50)->default('medicine')->index()->after('barcode');
            }

            if (! Schema::hasColumn('medicines', 'internal_barcode')) {
                $table->string('internal_barcode', 100)->nullable()->unique()->after('barcode');
            }

            if (! Schema::hasColumn('medicines', 'manufacturer_barcode')) {
                $table->string('manufacturer_barcode', 100)->nullable()->index()->after('internal_barcode');
            }

            if (! Schema::hasColumn('medicines', 'brand')) {
                $table->string('brand', 150)->nullable()->index()->after('generic_name');
            }

            if (! Schema::hasColumn('medicines', 'sub_category')) {
                $table->string('sub_category', 150)->nullable()->index()->after('brand');
            }

            if (! Schema::hasColumn('medicines', 'base_unit_id')) {
                $table->foreignId('base_unit_id')->nullable()->after('medicine_unit_id')->constrained('medicine_units')->nullOnDelete();
            }

            if (! Schema::hasColumn('medicines', 'purchase_unit_id')) {
                $table->foreignId('purchase_unit_id')->nullable()->after('base_unit_id')->constrained('medicine_units')->nullOnDelete();
            }

            if (! Schema::hasColumn('medicines', 'selling_unit_id')) {
                $table->foreignId('selling_unit_id')->nullable()->after('purchase_unit_id')->constrained('medicine_units')->nullOnDelete();
            }

            if (! Schema::hasColumn('medicines', 'allow_fraction_sale')) {
                $table->boolean('allow_fraction_sale')->default(true)->after('selling_unit_id');
            }
        });

        DB::table('medicines')
            ->whereNull('internal_barcode')
            ->whereNotNull('barcode')
            ->update(['internal_barcode' => DB::raw('barcode')]);

        DB::table('medicines')
            ->whereNull('base_unit_id')
            ->update(['base_unit_id' => DB::raw('medicine_unit_id')]);

        DB::table('medicines')
            ->whereNull('selling_unit_id')
            ->update(['selling_unit_id' => DB::raw('medicine_unit_id')]);

        DB::table('medicines')
            ->whereNull('purchase_unit_id')
            ->update(['purchase_unit_id' => DB::raw('medicine_unit_id')]);

        Schema::create('medicine_unit_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('medicine_units')->cascadeOnDelete();
            $table->foreignId('base_unit_id')->nullable()->constrained('medicine_units')->nullOnDelete();
            $table->decimal('conversion_factor', 18, 6)->default(1);
            $table->boolean('is_base')->default(false);
            $table->boolean('is_purchase_unit')->default(false);
            $table->boolean('is_selling_unit')->default(false);
            $table->string('status', 30)->default('active')->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['medicine_id', 'unit_id']);
            $table->index(['medicine_id', 'status']);
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('purchase_order_items', 'unit_id')) {
                $table->foreignId('unit_id')->nullable()->after('medicine_id')->constrained('medicine_units')->nullOnDelete();
            }

            if (! Schema::hasColumn('purchase_order_items', 'conversion_factor')) {
                $table->decimal('conversion_factor', 18, 6)->default(1)->after('received_quantity');
            }

            if (! Schema::hasColumn('purchase_order_items', 'base_quantity')) {
                $table->decimal('base_quantity', 15, 2)->nullable()->after('conversion_factor');
            }

            if (! Schema::hasColumn('purchase_order_items', 'base_received_quantity')) {
                $table->decimal('base_received_quantity', 15, 2)->nullable()->after('base_quantity');
            }
        });

        Schema::table('sale_items', function (Blueprint $table) {
            if (! Schema::hasColumn('sale_items', 'unit_id')) {
                $table->foreignId('unit_id')->nullable()->after('medicine_id')->constrained('medicine_units')->nullOnDelete();
            }

            if (! Schema::hasColumn('sale_items', 'conversion_factor')) {
                $table->decimal('conversion_factor', 18, 6)->default(1)->after('quantity');
            }

            if (! Schema::hasColumn('sale_items', 'base_quantity')) {
                $table->decimal('base_quantity', 15, 2)->nullable()->after('conversion_factor');
            }
        });

        Schema::table('return_order_items', function (Blueprint $table) {
            if (! Schema::hasColumn('return_order_items', 'unit_id')) {
                $table->foreignId('unit_id')->nullable()->after('medicine_id')->constrained('medicine_units')->nullOnDelete();
            }

            if (! Schema::hasColumn('return_order_items', 'conversion_factor')) {
                $table->decimal('conversion_factor', 18, 6)->default(1)->after('quantity');
            }

            if (! Schema::hasColumn('return_order_items', 'base_quantity')) {
                $table->decimal('base_quantity', 15, 2)->nullable()->after('conversion_factor');
            }
        });

        Schema::table('warehouse_transfer_items', function (Blueprint $table) {
            if (! Schema::hasColumn('warehouse_transfer_items', 'unit_id')) {
                $table->foreignId('unit_id')->nullable()->after('medicine_id')->constrained('medicine_units')->nullOnDelete();
            }

            if (! Schema::hasColumn('warehouse_transfer_items', 'conversion_factor')) {
                $table->decimal('conversion_factor', 18, 6)->default(1)->after('received_quantity');
            }

            if (! Schema::hasColumn('warehouse_transfer_items', 'base_requested_quantity')) {
                $table->decimal('base_requested_quantity', 15, 2)->nullable()->after('conversion_factor');
            }

            if (! Schema::hasColumn('warehouse_transfer_items', 'base_shipped_quantity')) {
                $table->decimal('base_shipped_quantity', 15, 2)->nullable()->after('base_requested_quantity');
            }

            if (! Schema::hasColumn('warehouse_transfer_items', 'base_received_quantity')) {
                $table->decimal('base_received_quantity', 15, 2)->nullable()->after('base_shipped_quantity');
            }
        });

        Schema::table('stock_movements', function (Blueprint $table) {
            if (! Schema::hasColumn('stock_movements', 'unit_id')) {
                $table->foreignId('unit_id')->nullable()->after('medicine_id')->constrained('medicine_units')->nullOnDelete();
            }

            if (! Schema::hasColumn('stock_movements', 'unit_quantity')) {
                $table->decimal('unit_quantity', 15, 2)->nullable()->after('quantity_change');
            }

            if (! Schema::hasColumn('stock_movements', 'conversion_factor')) {
                $table->decimal('conversion_factor', 18, 6)->default(1)->after('unit_quantity');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            if (Schema::hasColumn('stock_movements', 'unit_id')) {
                $table->dropConstrainedForeignId('unit_id');
            }
            if (Schema::hasColumn('stock_movements', 'unit_quantity')) {
                $table->dropColumn('unit_quantity');
            }
            if (Schema::hasColumn('stock_movements', 'conversion_factor')) {
                $table->dropColumn('conversion_factor');
            }
        });

        Schema::table('warehouse_transfer_items', function (Blueprint $table) {
            foreach (['base_received_quantity', 'base_shipped_quantity', 'base_requested_quantity', 'conversion_factor'] as $column) {
                if (Schema::hasColumn('warehouse_transfer_items', $column)) {
                    $table->dropColumn($column);
                }
            }
            if (Schema::hasColumn('warehouse_transfer_items', 'unit_id')) {
                $table->dropConstrainedForeignId('unit_id');
            }
        });

        Schema::table('return_order_items', function (Blueprint $table) {
            foreach (['base_quantity', 'conversion_factor'] as $column) {
                if (Schema::hasColumn('return_order_items', $column)) {
                    $table->dropColumn($column);
                }
            }
            if (Schema::hasColumn('return_order_items', 'unit_id')) {
                $table->dropConstrainedForeignId('unit_id');
            }
        });

        Schema::table('sale_items', function (Blueprint $table) {
            foreach (['base_quantity', 'conversion_factor'] as $column) {
                if (Schema::hasColumn('sale_items', $column)) {
                    $table->dropColumn($column);
                }
            }
            if (Schema::hasColumn('sale_items', 'unit_id')) {
                $table->dropConstrainedForeignId('unit_id');
            }
        });

        Schema::table('purchase_order_items', function (Blueprint $table) {
            foreach (['base_received_quantity', 'base_quantity', 'conversion_factor'] as $column) {
                if (Schema::hasColumn('purchase_order_items', $column)) {
                    $table->dropColumn($column);
                }
            }
            if (Schema::hasColumn('purchase_order_items', 'unit_id')) {
                $table->dropConstrainedForeignId('unit_id');
            }
        });

        Schema::dropIfExists('medicine_unit_conversions');

        Schema::table('medicines', function (Blueprint $table) {
            foreach ([
                'allow_fraction_sale',
                'sub_category',
                'brand',
                'manufacturer_barcode',
                'internal_barcode',
                'product_type',
                'code',
            ] as $column) {
                if (Schema::hasColumn('medicines', $column)) {
                    $table->dropColumn($column);
                }
            }

            foreach (['selling_unit_id', 'purchase_unit_id', 'base_unit_id'] as $column) {
                if (Schema::hasColumn('medicines', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }
        });

        Schema::table('medicine_units', function (Blueprint $table) {
            foreach (['sort_order', 'is_smallest'] as $column) {
                if (Schema::hasColumn('medicine_units', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
