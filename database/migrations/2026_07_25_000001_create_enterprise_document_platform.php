<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_platform_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_type_id')
                ->nullable()
                ->constrained('document_types', 'id', 'dpt_type_fk')
                ->nullOnDelete();
            $table->string('template_code', 140);
            $table->string('template_name', 180);
            $table->string('template_version', 50);
            $table->string('template_type', 40)->default('builtin');
            $table->string('status', 30)->default('draft')->index();
            $table->boolean('active')->default(false)->index();
            $table->date('effective_from')->index();
            $table->date('effective_until')->nullable()->index();
            $table->json('branch_scope')->nullable();
            $table->json('distributor_scope')->nullable();
            $table->json('regulatory_scope')->nullable();
            $table->string('layout_version', 50);
            $table->json('supported_formats');
            $table->string('paper_size', 30)->default('A4');
            $table->string('orientation', 20)->default('portrait');
            $table->json('layout_profile')->nullable();
            $table->string('existing_template_key', 120)->nullable();
            $table->foreignId('existing_template_id')
                ->nullable()
                ->constrained('document_templates', 'id', 'dpt_existing_tpl_fk')
                ->nullOnDelete();
            $table->json('mapping')->nullable();
            $table->char('template_hash', 64)->index();
            $table->text('provenance')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users', 'id', 'dpt_created_fk')
                ->nullOnDelete();
            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users', 'id', 'dpt_approved_fk')
                ->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['template_code', 'template_version'], 'dpt_code_version_unique');
            $table->index(
                ['document_type_id', 'status', 'active', 'effective_from'],
                'dpt_resolution_index'
            );
        });

        Schema::create('document_platform_documents', function (Blueprint $table): void {
            $table->id();
            $table->string('document_uid', 100)->unique();
            $table->foreignId('regulatory_document_instance_id')
                ->nullable()
                ->constrained('regulatory_document_instances', 'id', 'dpd_reg_doc_fk')
                ->nullOnDelete();
            $table->foreignId('regulatory_document_package_id')
                ->nullable()
                ->constrained('regulatory_document_packages', 'id', 'dpd_reg_pkg_fk')
                ->nullOnDelete();
            $table->foreignId('document_type_id')
                ->nullable()
                ->constrained('document_types', 'id', 'dpd_type_fk')
                ->nullOnDelete();
            $table->string('document_type_code', 120)->index();
            $table->string('source_type', 160)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_number', 160)->nullable()->index();
            $table->foreignId('branch_id')
                ->nullable()
                ->constrained('branches', 'id', 'dpd_branch_fk')
                ->nullOnDelete();
            $table->foreignId('supplier_id')
                ->nullable()
                ->constrained('suppliers', 'id', 'dpd_supplier_fk')
                ->nullOnDelete();
            $table->string('status', 30)->default('draft')->index();
            $table->unsignedSmallInteger('revision')->default(1);
            $table->string('official_document_number', 180)->nullable()->unique();
            $table->char('source_snapshot_hash', 64)->index();
            $table->char('canonical_document_hash', 64)->index();
            $table->json('snapshot_payload');
            $table->json('document_payload');
            $table->json('template_pins')->nullable();
            $table->foreignId('document_registry_id')
                ->nullable()
                ->constrained('document_registries', 'id', 'dpd_registry_fk')
                ->nullOnDelete();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users', 'id', 'dpd_created_fk')
                ->nullOnDelete();
            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users', 'id', 'dpd_reviewed_fk')
                ->nullOnDelete();
            $table->foreignId('approved_by')
                ->nullable()
                ->constrained('users', 'id', 'dpd_approved_fk')
                ->nullOnDelete();
            $table->foreignId('issued_by')
                ->nullable()
                ->constrained('users', 'id', 'dpd_issued_fk')
                ->nullOnDelete();
            $table->timestamp('previewed_at')->nullable()->index();
            $table->timestamp('generated_at')->nullable()->index();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('issued_at')->nullable()->index();
            $table->timestamp('archived_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->text('approval_reason')->nullable();
            $table->text('issue_reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['regulatory_document_instance_id', 'revision'],
                'dpd_reg_doc_revision_unique'
            );
            $table->index(['source_type', 'source_id'], 'dpd_source_index');
            $table->index(['document_type_code', 'status'], 'dpd_type_status_index');
        });

        Schema::create('document_platform_artifacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_platform_document_id')
                ->constrained('document_platform_documents', 'id', 'dpa_document_fk')
                ->cascadeOnDelete();
            $table->string('format', 30)->index();
            $table->unsignedSmallInteger('version')->default(1);
            $table->boolean('is_preview')->default(true)->index();
            $table->string('storage_disk', 40)->default('local');
            $table->string('storage_path');
            $table->string('mime_type', 160);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->char('checksum', 64)->index();
            $table->char('content_hash', 64)->index();
            $table->string('template_code', 140);
            $table->string('template_version', 50);
            $table->char('template_hash', 64)->index();
            $table->string('status', 40)->default('published')->index();
            $table->foreignId('generated_by')
                ->nullable()
                ->constrained('users', 'id', 'dpa_generated_fk')
                ->nullOnDelete();
            $table->timestamp('generated_at')->index();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->unsignedInteger('page_count')->nullable();
            $table->unsignedInteger('sheet_count')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['document_platform_document_id', 'format', 'version', 'is_preview'],
                'dpa_document_format_version_preview_unique'
            );
        });

        Schema::create('document_platform_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_platform_document_id')
                ->constrained('document_platform_documents', 'id', 'dpe_document_fk')
                ->cascadeOnDelete();
            $table->string('action', 70)->index();
            $table->string('status', 40)->default('success')->index();
            $table->string('format', 30)->nullable()->index();
            $table->string('actor_type', 40);
            $table->string('actor_identifier', 180);
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users', 'id', 'dpe_actor_fk')
                ->nullOnDelete();
            $table->timestamp('occurred_at')->index();
            $table->string('correlation_id', 120)->nullable()->index();
            $table->string('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('document_platform_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('batch_uid', 100)->unique();
            $table->string('operation', 60)->index();
            $table->string('status', 30)->default('queued')->index();
            $table->unsignedInteger('total_count')->default(0);
            $table->unsignedInteger('success_count')->default(0);
            $table->unsignedInteger('failure_count')->default(0);
            $table->string('storage_disk', 40)->nullable();
            $table->string('zip_path')->nullable();
            $table->unsignedBigInteger('zip_size')->nullable();
            $table->char('zip_checksum', 64)->nullable()->index();
            $table->foreignId('actor_user_id')
                ->nullable()
                ->constrained('users', 'id', 'dpb_actor_fk')
                ->nullOnDelete();
            $table->string('actor_type', 40);
            $table->string('actor_identifier', 180);
            $table->string('correlation_id', 120)->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('document_platform_batch_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_platform_batch_id')
                ->constrained('document_platform_batches', 'id', 'dpbi_batch_fk')
                ->cascadeOnDelete();
            $table->foreignId('document_platform_document_id')
                ->nullable()
                ->constrained('document_platform_documents', 'id', 'dpbi_document_fk')
                ->nullOnDelete();
            $table->string('document_uid', 100);
            $table->string('status', 30)->default('queued')->index();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->text('error')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['document_platform_batch_id', 'document_uid'],
                'dpbi_batch_document_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_platform_batch_items');
        Schema::dropIfExists('document_platform_batches');
        Schema::dropIfExists('document_platform_activities');
        Schema::dropIfExists('document_platform_artifacts');
        Schema::dropIfExists('document_platform_documents');
        Schema::dropIfExists('document_platform_templates');
    }
};
