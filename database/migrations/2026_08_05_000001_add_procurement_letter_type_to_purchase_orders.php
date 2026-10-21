<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('purchase_orders', 'procurement_letter_type')) {
                $table->string('procurement_letter_type', 32)
                    ->nullable()
                    ->after('procurement_letter_id');
            }
        });

        if (! Schema::hasTable('procurement_letters')) {
            return;
        }

        $categories = DB::table('procurement_letters')
            ->pluck('letter_category', 'id');

        DB::table('purchase_orders')
            ->whereNull('procurement_letter_type')
            ->orderBy('id')
            ->chunkById(500, function ($purchaseOrders) use ($categories): void {
                foreach ($purchaseOrders as $purchaseOrder) {
                    $category = Str::of((string) ($categories[$purchaseOrder->procurement_letter_id] ?? 'regular'))
                        ->trim()
                        ->lower()
                        ->replace('_', '-')
                        ->replaceMatches('/\s+/', '-')
                        ->toString();
                    $letterType = match ($category) {
                        'prekursor', 'precursor', 'obat-tertentu', 'oot' => 'precursor',
                        'alkes', 'alat-kesehatan', 'alkes-bmhp' => 'alkes',
                        'bmhp' => 'bmhp',
                        default => 'regular',
                    };

                    DB::table('purchase_orders')
                        ->where('id', $purchaseOrder->id)
                        ->update(['procurement_letter_type' => $letterType]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('purchase_orders', function (Blueprint $table): void {
            if (Schema::hasColumn('purchase_orders', 'procurement_letter_type')) {
                $table->dropColumn('procurement_letter_type');
            }
        });
    }
};
