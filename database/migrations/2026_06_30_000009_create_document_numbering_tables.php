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
        Schema::create('document_number_settings', function (Blueprint $table) {
            $table->id();
            $table->string('type', 100)->unique();
            $table->string('label')->nullable();
            $table->string('prefix', 50)->nullable();
            $table->string('suffix', 50)->nullable();
            $table->string('separator', 10)->default('-');
            $table->unsignedSmallInteger('number_length')->default(6);
            $table->unsignedBigInteger('start_number')->default(1);
            $table->string('reset_period', 20)->default('daily')->index();
            $table->boolean('include_date')->default(true);
            $table->string('date_format', 30)->default('Ymd');
            $table->boolean('auto_generate')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('document_number_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('type', 100);
            $table->string('period_key', 30)->default('default');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['type', 'period_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_number_sequences');
        Schema::dropIfExists('document_number_settings');
    }
};
