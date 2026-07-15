<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicateStockIdentity = DB::table('medicine_stocks')
            ->selectRaw('1 AS duplicate')
            ->groupByRaw('branch_id, COALESCE(warehouse_id, 0), medicine_id, UPPER(TRIM(batch_number)), DATE(expired_at)')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateStockIdentity !== null) {
            throw new RuntimeException('Duplikasi identitas stok harus diselesaikan sebelum migration concurrency dijalankan.');
        }

        $duplicatePriceHistory = DB::table('product_price_histories')
            ->select('purchase_order_item_id')
            ->whereNotNull('purchase_order_item_id')
            ->groupBy('purchase_order_item_id')
            ->havingRaw('COUNT(*) > 1')
            ->value('purchase_order_item_id');

        if ($duplicatePriceHistory !== null) {
            throw new RuntimeException('Duplikasi histori harga purchase item harus diselesaikan sebelum migration concurrency dijalankan.');
        }

        if (! Schema::hasTable('transaction_idempotencies')) {
            Schema::create('transaction_idempotencies', function (Blueprint $table): void {
                $table->id();
                $table->string('scope', 80);
                $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
                $table->string('idempotency_key', 100);
                $table->char('request_hash', 64);
                $table->string('status', 20)->default('processing');
                $table->string('result_type')->nullable();
                $table->unsignedBigInteger('result_id')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->unique(['scope', 'actor_id', 'idempotency_key'], 'transaction_idempotencies_command_unique');
                $table->index(['result_type', 'result_id'], 'transaction_idempotencies_result_index');
            });
        }

        if (! Schema::hasColumn('purchase_requests', 'lock_version')) {
            Schema::table('purchase_requests', function (Blueprint $table): void {
                $table->unsignedInteger('lock_version')->default(0)->after('status');
            });
        }

        if (! Schema::hasColumn('medicine_stocks', 'stock_identity')) {
            Schema::table('medicine_stocks', function (Blueprint $table): void {
                $table->char('stock_identity', 64)->nullable()->after('medicine_id');
            });
        }

        DB::table('medicine_stocks')
            ->select(['id', 'branch_id', 'warehouse_id', 'medicine_id', 'batch_number', 'expired_at'])
            ->orderBy('id')
            ->chunkById(500, function ($stocks): void {
                foreach ($stocks as $stock) {
                    DB::table('medicine_stocks')
                        ->where('id', $stock->id)
                        ->update(['stock_identity' => $this->stockIdentity(
                            (int) $stock->branch_id,
                            $stock->warehouse_id !== null ? (int) $stock->warehouse_id : null,
                            (int) $stock->medicine_id,
                            (string) $stock->batch_number,
                            (string) $stock->expired_at
                        )]);
                }
            });

        if (! Schema::hasIndex('medicine_stocks', 'medicine_stocks_identity_unique')) {
            Schema::table('medicine_stocks', function (Blueprint $table): void {
                $table->unique('stock_identity', 'medicine_stocks_identity_unique');
            });
        }

        if (! Schema::hasIndex('product_price_histories', 'product_price_histories_purchase_item_unique')) {
            Schema::table('product_price_histories', function (Blueprint $table): void {
                $table->unique('purchase_order_item_id', 'product_price_histories_purchase_item_unique');
            });
        }

        if (Schema::hasIndex('product_price_histories', 'product_price_histories_purchase_item_index')) {
            Schema::table('product_price_histories', function (Blueprint $table): void {
                $table->dropIndex('product_price_histories_purchase_item_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('product_price_histories')
            && ! Schema::hasIndex('product_price_histories', 'product_price_histories_purchase_item_index')) {
            Schema::table('product_price_histories', function (Blueprint $table): void {
                $table->index('purchase_order_item_id', 'product_price_histories_purchase_item_index');
            });
        }

        if (Schema::hasTable('product_price_histories')
            && Schema::hasIndex('product_price_histories', 'product_price_histories_purchase_item_unique')) {
            Schema::table('product_price_histories', function (Blueprint $table): void {
                $table->dropUnique('product_price_histories_purchase_item_unique');
            });
        }

        if (Schema::hasTable('medicine_stocks') && Schema::hasIndex('medicine_stocks', 'medicine_stocks_identity_unique')) {
            Schema::table('medicine_stocks', function (Blueprint $table): void {
                $table->dropUnique('medicine_stocks_identity_unique');
            });
        }
        if (Schema::hasTable('medicine_stocks') && Schema::hasColumn('medicine_stocks', 'stock_identity')) {
            Schema::table('medicine_stocks', function (Blueprint $table): void {
                $table->dropColumn('stock_identity');
            });
        }

        if (Schema::hasTable('purchase_requests') && Schema::hasColumn('purchase_requests', 'lock_version')) {
            Schema::table('purchase_requests', function (Blueprint $table): void {
                $table->dropColumn('lock_version');
            });
        }

        Schema::dropIfExists('transaction_idempotencies');
    }

    private function stockIdentity(int $branchId, ?int $warehouseId, int $medicineId, string $batchNumber, string $expiredAt): string
    {
        return hash('sha256', implode('|', [
            $branchId,
            $warehouseId ?? 0,
            $medicineId,
            mb_strtoupper(trim($batchNumber)),
            substr($expiredAt, 0, 10),
        ]));
    }
};
