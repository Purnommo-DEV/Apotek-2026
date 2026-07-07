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
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('medicine_category_id')->nullable()->constrained('medicine_categories')->nullOnDelete();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('buy_medicine_id')->nullable()->constrained('medicines')->nullOnDelete();
            $table->foreignId('get_medicine_id')->nullable()->constrained('medicines')->nullOnDelete();
            $table->string('code', 100)->unique();
            $table->string('name');
            $table->string('type', 30)->index();
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('minimum_purchase', 15, 2)->default(0);
            $table->unsignedInteger('buy_quantity')->default(0);
            $table->unsignedInteger('get_quantity')->default(0);
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->index();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'starts_at', 'ends_at']);
            $table->index(['medicine_category_id', 'type']);
            $table->index(['supplier_id', 'type']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('promotion_id')->nullable()->after('prescription_id')->constrained('promotions')->nullOnDelete();
            $table->decimal('promo_discount_amount', 15, 2)->default(0)->after('discount_total');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn('promo_discount_amount');
        });

        Schema::dropIfExists('promotions');
    }
};
