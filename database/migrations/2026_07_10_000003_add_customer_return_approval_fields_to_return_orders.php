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
        Schema::table('return_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('return_orders', 'pharmacist_approved_by')) {
                $table->foreignId('pharmacist_approved_by')
                    ->nullable()
                    ->after('approved_by')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('return_orders', 'owner_approved_by')) {
                $table->foreignId('owner_approved_by')
                    ->nullable()
                    ->after('pharmacist_approved_by')
                    ->constrained('users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('return_orders', 'pharmacist_approved_at')) {
                $table->timestamp('pharmacist_approved_at')->nullable()->after('approved_at');
            }

            if (! Schema::hasColumn('return_orders', 'owner_approved_at')) {
                $table->timestamp('owner_approved_at')->nullable()->after('pharmacist_approved_at');
            }

            if (! Schema::hasColumn('return_orders', 'approval_snapshot')) {
                $table->json('approval_snapshot')->nullable()->after('settlement_snapshot');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('return_orders', function (Blueprint $table): void {
            foreach (['approval_snapshot', 'owner_approved_at', 'pharmacist_approved_at'] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropColumn($column);
                }
            }

            foreach (['owner_approved_by', 'pharmacist_approved_by'] as $column) {
                if (Schema::hasColumn('return_orders', $column)) {
                    $table->dropConstrainedForeignId($column);
                }
            }
        });
    }
};
