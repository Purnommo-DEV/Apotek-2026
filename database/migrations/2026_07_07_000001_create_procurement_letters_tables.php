<?php

use App\Enums\ProductType;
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
        Schema::create('procurement_letters', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 160);
            $table->string('letter_category', 100)->index();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->longText('template_document')->nullable();
            $table->string('document_number_type', 100)->unique();
            $table->string('number_prefix', 50);
            $table->string('number_format', 160)->default('{prefix}-{date}-{number}');
            $table->string('number_reset_period', 20)->default('daily');
            $table->unsignedSmallInteger('number_length')->default(6);
            $table->boolean('include_date')->default(true);
            $table->string('date_format', 30)->default('Ymd');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('procurement_letter_product_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('procurement_letter_id')->constrained('procurement_letters')->cascadeOnDelete();
            $table->string('product_type', 50)->index();
            $table->boolean('is_default')->default(false)->index();
            $table->timestamps();

            $table->unique(['procurement_letter_id', 'product_type'], 'proc_letter_product_type_unique');
            $table->index(['product_type', 'is_default'], 'proc_letter_product_default_index');
        });

        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_orders', 'procurement_letter_id')) {
                $table->foreignId('procurement_letter_id')
                    ->nullable()
                    ->after('supplier_id')
                    ->constrained('procurement_letters')
                    ->nullOnDelete();
            }
        });

        $now = now();
        $defaultLetterId = DB::table('procurement_letters')->insertGetId([
            'code' => 'PO-REG',
            'name' => 'Surat Pemesanan Reguler',
            'letter_category' => 'regular',
            'description' => 'Default procurement letter untuk menjaga kompatibilitas pembelian existing.',
            'is_active' => true,
            'template_document' => null,
            'document_number_type' => 'purchase',
            'number_prefix' => 'PO',
            'number_format' => '{prefix}-{date}-{number}',
            'number_reset_period' => 'daily',
            'number_length' => 6,
            'include_date' => true,
            'date_format' => 'Ymd',
            'notes' => 'Default system letter. Dapat disesuaikan melalui Master Procurement Letter.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach (ProductType::cases() as $type) {
            DB::table('procurement_letter_product_types')->insert([
                'procurement_letter_id' => $defaultLetterId,
                'product_type' => $type->value,
                'is_default' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (Schema::hasColumn('purchase_orders', 'procurement_letter_id')) {
                $table->dropConstrainedForeignId('procurement_letter_id');
            }
        });

        Schema::dropIfExists('procurement_letter_product_types');
        Schema::dropIfExists('procurement_letters');
    }
};
