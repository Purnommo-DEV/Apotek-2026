<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batch_lifecycle_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medicine_stock_id')->constrained('medicine_stocks')->restrictOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('stock_identity', 64);
            $table->char('snapshot_uid', 64)->unique();
            $table->unsignedInteger('sequence');
            $table->string('state', 40)->index();
            $table->string('health', 40)->index();
            $table->string('event_key', 160)->unique();
            $table->string('event_type', 80)->index();
            $table->string('module', 80)->index();
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_number', 120)->nullable()->index();
            $table->text('reason')->nullable();
            $table->json('payload');
            $table->char('integrity_hash', 64)->unique();
            $table->timestamp('occurred_at')->index();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['medicine_stock_id', 'sequence'], 'batch_lifecycle_stock_sequence_unique');
            $table->index(
                ['medicine_stock_id', 'occurred_at'],
                'batch_lifecycle_stock_occurred_index'
            );
            $table->index(
                ['reference_type', 'reference_id'],
                'batch_lifecycle_reference_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_lifecycle_snapshots');
    }
};
