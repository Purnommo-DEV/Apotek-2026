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
            if (! Schema::hasColumn('suppliers', 'is_pkp')) {
                $table->boolean('is_pkp')->default(false);
            }

            if (! Schema::hasColumn('suppliers', 'lead_time_days')) {
                $table->unsignedSmallInteger('lead_time_days')->default(0);
            }

            if (! Schema::hasColumn('suppliers', 'is_favorite')) {
                $table->boolean('is_favorite')->default(false)->index();
            }

            if (! Schema::hasColumn('suppliers', 'priority_score')) {
                $table->unsignedSmallInteger('priority_score')->default(100)->index();
            }
        });

        Schema::table('medicines', function (Blueprint $table): void {
            if (! Schema::hasColumn('medicines', 'classification')) {
                $table->string('classification', 60)->default('produk_lainnya')->index();
            }

            if (! Schema::hasColumn('medicines', 'photo_path')) {
                $table->string('photo_path')->nullable();
            }

            if (! Schema::hasColumn('medicines', 'description')) {
                $table->text('description')->nullable();
            }

            if (! Schema::hasColumn('medicines', 'maximum_stock')) {
                $table->unsignedInteger('maximum_stock')->nullable();
            }

            if (! Schema::hasColumn('medicines', 'uses_batch')) {
                $table->boolean('uses_batch')->default(true);
            }

            if (! Schema::hasColumn('medicines', 'uses_expiry')) {
                $table->boolean('uses_expiry')->default(true);
            }

            if (! Schema::hasColumn('medicines', 'requires_prescription')) {
                $table->boolean('requires_prescription')->default(false)->index();
            }
        });

        Schema::create('customer_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 120);
            $table->decimal('default_discount_percent', 5, 2)->default(0);
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_suppliers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->decimal('last_purchase_price', 15, 2)->nullable();
            $table->decimal('average_purchase_price', 15, 2)->nullable();
            $table->decimal('lowest_purchase_price', 15, 2)->nullable();
            $table->date('last_purchase_date')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->default(0);
            $table->boolean('is_favorite')->default(false)->index();
            $table->unsignedSmallInteger('priority_score')->default(100)->index();
            $table->string('status', 30)->default('active')->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['medicine_id', 'supplier_id']);
            $table->index(['supplier_id', 'status']);
            $table->index(['medicine_id', 'status', 'priority_score']);
        });

        Schema::create('product_price_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders')->nullOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('old_purchase_price', 15, 2)->nullable();
            $table->decimal('new_purchase_price', 15, 2);
            $table->decimal('recommended_selling_price', 15, 2)->nullable();
            $table->date('effective_date')->index();
            $table->text('change_notes')->nullable();
            $table->timestamps();

            $table->index(['medicine_id', 'effective_date']);
            $table->index(['supplier_id', 'effective_date']);
        });

        Schema::create('product_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->foreignId('customer_type_id')->constrained('customer_types')->cascadeOnDelete();
            $table->decimal('price', 15, 2)->nullable();
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['medicine_id', 'customer_type_id']);
            $table->index(['customer_type_id', 'is_active']);
        });

        Schema::table('sales', function (Blueprint $table): void {
            if (! Schema::hasColumn('sales', 'customer_type_id')) {
                $table->foreignId('customer_type_id')->nullable()->after('patient_id')->constrained('customer_types')->nullOnDelete();
            }
        });

        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->foreignId('medicine_id')->constrained('medicines')->cascadeOnDelete();
            $table->foreignId('medicine_stock_id')->nullable()->constrained('medicine_stocks')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_key', 120)->nullable()->index();
            $table->decimal('reserved_quantity', 15, 2);
            $table->string('status', 30)->default('reserved')->index();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();

            $table->index(['branch_id', 'medicine_id', 'status']);
            $table->index(['medicine_stock_id', 'status']);
        });

        Schema::create('approval_matrices', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 80)->unique();
            $table->string('name', 150);
            $table->string('module', 80)->index();
            $table->string('action', 80)->index();
            $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('permission_name', 120)->nullable()->index();
            $table->string('method', 40)->default('user_session');
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['module', 'action', 'is_active']);
        });

        Schema::create('approval_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('approval_matrix_id')->nullable()->constrained('approval_matrices')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('module', 80)->index();
            $table->string('action', 80)->index();
            $table->nullableMorphs('approvable');
            $table->string('status', 30)->default('pending')->index();
            $table->json('payload')->nullable();
            $table->text('reason')->nullable();
            $table->text('approval_notes')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['module', 'action', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('approval_requests');
        Schema::dropIfExists('approval_matrices');
        Schema::dropIfExists('stock_reservations');

        Schema::table('sales', function (Blueprint $table): void {
            if (Schema::hasColumn('sales', 'customer_type_id')) {
                $table->dropConstrainedForeignId('customer_type_id');
            }
        });

        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('product_price_histories');
        Schema::dropIfExists('product_suppliers');
        Schema::dropIfExists('customer_types');

        Schema::table('medicines', function (Blueprint $table): void {
            foreach ([
                'requires_prescription',
                'uses_expiry',
                'uses_batch',
                'maximum_stock',
                'description',
                'photo_path',
                'classification',
            ] as $column) {
                if (Schema::hasColumn('medicines', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('suppliers', function (Blueprint $table): void {
            foreach (['priority_score', 'is_favorite', 'lead_time_days', 'is_pkp'] as $column) {
                if (Schema::hasColumn('suppliers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
