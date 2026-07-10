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
        Schema::create('report_registries', function (Blueprint $table): void {
            $table->id();
            $table->string('report_key', 120)->unique();
            $table->string('report_name', 160);
            $table->string('report_category', 80)->index();
            $table->string('source_module', 80)->index();
            $table->json('available_filters')->nullable();
            $table->json('export_formats')->nullable();
            $table->string('permission', 120)->index();
            $table->timestamp('last_generated_at')->nullable();
            $table->timestamp('last_exported_at')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('last_exported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('report_registries');
    }
};
