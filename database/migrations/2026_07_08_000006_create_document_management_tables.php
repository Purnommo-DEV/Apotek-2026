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
        Schema::create('document_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('name', 160);
            $table->string('source_module', 80)->index();
            $table->string('print_type', 120)->nullable()->unique();
            $table->string('default_template', 80)->nullable();
            $table->unsignedSmallInteger('retention_days')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('document_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_type_id')->constrained('document_types')->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('name', 160);
            $table->string('template_key', 100)->nullable();
            $table->string('paper_size', 50)->nullable();
            $table->boolean('is_default')->default(false)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['document_type_id', 'key']);
        });

        Schema::create('document_registries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_type_id')->nullable()->constrained('document_types')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->string('document_number', 160)->index();
            $table->string('document_type', 120)->index();
            $table->string('source_module', 80)->index();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_key', 160)->nullable();
            $table->string('source_number', 160)->nullable()->index();
            $table->unsignedSmallInteger('version')->default(1);
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('generated_at')->nullable()->index();
            $table->timestamp('published_at')->nullable();
            $table->unsignedInteger('print_count')->default(0);
            $table->timestamp('last_printed_at')->nullable();
            $table->string('status', 40)->default('generated')->index();
            $table->string('storage_disk', 40)->default('local');
            $table->string('storage_path')->nullable();
            $table->char('content_hash', 64)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['source_type', 'source_id']);
            $table->index(['document_type', 'source_number']);
            $table->index(['document_type', 'status']);
            $table->unique(['document_type', 'source_type', 'source_id', 'source_key', 'version'], 'doc_registry_source_version_unique');
        });

        Schema::create('document_print_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_registry_id')->constrained('document_registries')->cascadeOnDelete();
            $table->foreignId('printed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('printed_at')->useCurrent()->index();
            $table->string('action', 60)->default('print')->index();
            $table->string('status', 60)->default('attempt')->index();
            $table->string('printer', 120)->nullable();
            $table->string('template', 120)->nullable();
            $table->unsignedSmallInteger('copy_count')->default(1);
            $table->string('message')->nullable();
            $table->text('error')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['document_registry_id', 'printed_at'], 'doc_print_history_registry_printed_index');
        });

        Schema::create('document_signatures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 160);
            $table->string('role_label', 120)->nullable();
            $table->string('signature_path')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_signatures');
        Schema::dropIfExists('document_print_histories');
        Schema::dropIfExists('document_registries');
        Schema::dropIfExists('document_templates');
        Schema::dropIfExists('document_types');
    }
};
