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
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_orders', 'order_method')) {
                $table->string('order_method', 40)->default('sales_visit')->after('salesman_name')->index();
            }
        });

        if (! Schema::hasTable('return_reasons')) {
            Schema::create('return_reasons', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 80)->unique();
                $table->string('name', 160);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        $now = now();
        DB::table('return_reasons')->upsert([
            [
                'code' => 'damaged',
                'name' => 'Barang Rusak',
                'description' => 'Produk diterima dalam kondisi rusak.',
                'is_active' => true,
                'sort_order' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'expired',
                'name' => 'Barang Expired',
                'description' => 'Produk sudah melewati tanggal kedaluwarsa.',
                'is_active' => true,
                'sort_order' => 20,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'near_expired',
                'name' => 'Near Expired',
                'description' => 'Produk mendekati tanggal kedaluwarsa sesuai kebijakan retur supplier.',
                'is_active' => true,
                'sort_order' => 30,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'wrong_delivery',
                'name' => 'Salah Kirim',
                'description' => 'Produk atau batch yang dikirim tidak sesuai dokumen penerimaan.',
                'is_active' => true,
                'sort_order' => 40,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'wrong_order',
                'name' => 'Salah Pesan',
                'description' => 'Produk perlu diretur karena kesalahan proses pemesanan.',
                'is_active' => true,
                'sort_order' => 50,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'wrong_product',
                'name' => 'Salah Produk',
                'description' => 'Produk tidak sesuai kebutuhan atau identitas produk yang dipesan.',
                'is_active' => true,
                'sort_order' => 60,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'wrong_quantity',
                'name' => 'Salah Qty',
                'description' => 'Jumlah barang yang diterima tidak sesuai.',
                'is_active' => true,
                'sort_order' => 70,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'packaging_damaged',
                'name' => 'Kemasan Rusak',
                'description' => 'Kemasan tidak layak jual atau tidak sesuai standar supplier.',
                'is_active' => true,
                'sort_order' => 80,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'manufacturer_recall',
                'name' => 'Recall Pabrik',
                'description' => 'Produk diretur karena instruksi recall dari principal atau pabrik.',
                'is_active' => true,
                'sort_order' => 90,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'production_defect',
                'name' => 'Cacat Produksi',
                'description' => 'Produk memiliki indikasi cacat produksi.',
                'is_active' => true,
                'sort_order' => 100,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'other',
                'name' => 'Lainnya',
                'description' => 'Alasan retur lain yang disetujui operasional.',
                'is_active' => true,
                'sort_order' => 999,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ], ['code'], ['name', 'description', 'is_active', 'sort_order', 'updated_at']);

        Schema::table('supplier_debt_payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('supplier_debt_payments', 'credit_note_usage')) {
                $table->json('credit_note_usage')->nullable()->after('reference_number');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('supplier_debt_payments', function (Blueprint $table): void {
            if (Schema::hasColumn('supplier_debt_payments', 'credit_note_usage')) {
                $table->dropColumn('credit_note_usage');
            }
        });

        Schema::dropIfExists('return_reasons');

        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (Schema::hasColumn('purchase_orders', 'order_method')) {
                $table->dropColumn('order_method');
            }
        });
    }
};
