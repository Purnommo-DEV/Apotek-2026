<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regulatory_legal_sources', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 100);
            $table->string('version', 50);
            $table->string('title');
            $table->string('authority', 160);
            $table->string('reference_number', 160)->nullable();
            $table->date('effective_from')->index();
            $table->date('effective_until')->nullable()->index();
            $table->string('status', 30)->default('draft')->index();
            $table->text('source_url')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->char('content_hash', 64)->index();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'reg_legal_created_fk')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users', 'id', 'reg_legal_approved_fk')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['code', 'version'], 'reg_legal_source_code_version_unique');
        });

        Schema::create('regulatory_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_source_id')->nullable()->constrained('regulatory_legal_sources', 'id', 'reg_cat_legal_fk')->nullOnDelete();
            $table->string('code', 100);
            $table->string('version', 50);
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->string('exclusivity_group', 100)->nullable()->index();
            $table->boolean('is_controlled')->default(false)->index();
            $table->date('effective_from')->index();
            $table->date('effective_until')->nullable()->index();
            $table->string('status', 30)->default('draft')->index();
            $table->string('legal_reference')->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->char('definition_hash', 64)->index();
            $table->timestamps();

            $table->unique(['code', 'version'], 'reg_category_code_version_unique');
            $table->index(['code', 'status', 'effective_from'], 'reg_category_effective_index');
        });

        Schema::create('regulatory_product_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medicine_id')->nullable()->constrained('medicines')->nullOnDelete();
            $table->foreignId('legal_source_id')->nullable()->constrained('regulatory_legal_sources', 'id', 'reg_profile_legal_fk')->nullOnDelete();
            $table->string('version', 50);
            $table->string('legal_product_family', 120);
            $table->string('registration_number', 160)->nullable();
            $table->string('registration_holder')->nullable();
            $table->json('active_ingredients')->nullable();
            $table->string('dosage_form')->nullable();
            $table->string('strength')->nullable();
            $table->string('strength_unit', 60)->nullable();
            $table->string('package_content')->nullable();
            $table->date('effective_from')->index();
            $table->date('effective_until')->nullable()->index();
            $table->string('status', 30)->default('draft')->index();
            $table->string('evidence_reference')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'reg_profile_verified_fk')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->char('profile_hash', 64)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['medicine_id', 'version'], 'reg_product_profile_version_unique');
            $table->index(['medicine_id', 'status', 'effective_from'], 'reg_product_profile_effective_index');
        });

        Schema::create('regulatory_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medicine_id')->nullable()->constrained('medicines')->nullOnDelete();
            $table->foreignId('regulatory_category_id')->constrained('regulatory_categories', 'id', 'reg_assign_category_fk')->restrictOnDelete();
            $table->foreignId('expected_document_type_id')->nullable()->constrained('document_types', 'id', 'reg_assign_doc_type_fk')->nullOnDelete();
            $table->foreignId('legal_source_id')->nullable()->constrained('regulatory_legal_sources', 'id', 'reg_assign_legal_fk')->nullOnDelete();
            $table->string('version', 50);
            $table->date('effective_from')->index();
            $table->date('effective_until')->nullable()->index();
            $table->string('status', 30)->default('draft')->index();
            $table->string('evidence_reference')->nullable();
            $table->string('regulatory_identity', 180)->nullable()->index();
            $table->integer('priority')->default(100);
            $table->string('exclusivity_group', 100)->nullable()->index();
            $table->json('facts')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'reg_assign_verified_fk')->nullOnDelete();
            $table->timestamp('verified_at')->nullable()->index();
            $table->char('assignment_hash', 64)->index();
            $table->timestamps();

            $table->unique(
                ['medicine_id', 'regulatory_category_id', 'version'],
                'reg_assignment_product_category_version_unique'
            );
            $table->index(
                ['medicine_id', 'status', 'effective_from', 'effective_until'],
                'reg_assignment_effective_index'
            );
        });

        Schema::create('regulatory_supplier_qualifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->foreignId('regulatory_category_id')->constrained('regulatory_categories', 'id', 'reg_supplier_category_fk')->restrictOnDelete();
            $table->foreignId('legal_source_id')->nullable()->constrained('regulatory_legal_sources', 'id', 'reg_supplier_legal_fk')->nullOnDelete();
            $table->string('version', 50);
            $table->date('effective_from')->index();
            $table->date('effective_until')->nullable()->index();
            $table->string('status', 30)->default('draft')->index();
            $table->string('license_number', 160)->nullable();
            $table->string('evidence_reference')->nullable();
            $table->json('qualification_scope')->nullable();
            $table->json('document_profile')->nullable();
            $table->string('mixed_po_policy', 40)->default('allow');
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'reg_supplier_verified_fk')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->char('qualification_hash', 64)->index();
            $table->timestamps();

            $table->unique(
                ['supplier_id', 'regulatory_category_id', 'version'],
                'reg_supplier_category_version_unique'
            );
            $table->index(
                ['supplier_id', 'status', 'effective_from', 'effective_until'],
                'reg_supplier_qualification_effective_index'
            );
        });

        Schema::create('regulatory_facility_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('legal_source_id')->nullable()->constrained('regulatory_legal_sources', 'id', 'reg_facility_legal_fk')->nullOnDelete();
            $table->string('version', 50);
            $table->string('legal_name');
            $table->string('license_number', 160)->nullable();
            $table->text('legal_address');
            $table->string('city', 120);
            $table->string('phone', 60)->nullable();
            $table->string('email')->nullable();
            $table->date('effective_from')->index();
            $table->date('effective_until')->nullable()->index();
            $table->string('status', 30)->default('draft')->index();
            $table->string('evidence_reference')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'reg_facility_verified_fk')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->char('profile_hash', 64)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'version'], 'reg_facility_profile_version_unique');
            $table->index(['branch_id', 'status', 'effective_from'], 'reg_facility_profile_effective_index');
        });

        Schema::create('regulatory_authority_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pharmacist_id')->nullable()->constrained('pharmacists', 'id', 'reg_authority_pharmacist_fk')->nullOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'reg_authority_branch_fk')->nullOnDelete();
            $table->foreignId('legal_source_id')->nullable()->constrained('regulatory_legal_sources', 'id', 'reg_authority_legal_fk')->nullOnDelete();
            $table->string('version', 50);
            $table->string('authority_role', 100)->index();
            $table->string('license_number', 160);
            $table->date('effective_from')->index();
            $table->date('effective_until')->nullable()->index();
            $table->string('status', 30)->default('draft')->index();
            $table->string('evidence_reference')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users', 'id', 'reg_authority_verified_fk')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->char('authority_hash', 64)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['pharmacist_id', 'branch_id', 'authority_role', 'version'],
                'reg_authority_assignment_version_unique'
            );
            $table->index(
                ['branch_id', 'authority_role', 'status', 'effective_from'],
                'reg_authority_effective_index'
            );
        });

        Schema::create('regulatory_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('rule_code', 120);
            $table->string('version', 50);
            $table->foreignId('regulatory_category_id')->constrained('regulatory_categories', 'id', 'reg_rule_category_fk')->restrictOnDelete();
            $table->foreignId('document_type_id')->nullable()->constrained('document_types', 'id', 'reg_rule_doc_type_fk')->nullOnDelete();
            $table->string('document_type_code', 120);
            $table->foreignId('legal_source_id')->nullable()->constrained('regulatory_legal_sources', 'id', 'reg_rule_legal_fk')->nullOnDelete();
            $table->string('source_intent', 80)->index();
            $table->date('effective_from')->index();
            $table->date('effective_until')->nullable()->index();
            $table->string('status', 30)->default('draft')->index();
            $table->json('predicate');
            $table->string('separation_key', 120)->nullable();
            $table->json('grouping_fields');
            $table->unsignedSmallInteger('max_distinct_products')->nullable();
            $table->json('required_facts')->nullable();
            $table->json('required_authority')->nullable();
            $table->boolean('supplier_qualification_required')->default(false);
            $table->unsignedInteger('retention_days')->nullable();
            $table->integer('priority')->default(100);
            $table->string('exclusivity_group', 100)->nullable()->index();
            $table->string('severity', 30)->default('information');
            $table->string('reason_code', 160);
            $table->string('message_key', 180);
            $table->text('notes')->nullable();
            $table->char('rule_hash', 64)->index();
            $table->foreignId('created_by')->nullable()->constrained('users', 'id', 'reg_rule_created_fk')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users', 'id', 'reg_rule_approved_fk')->nullOnDelete();
            $table->timestamp('approved_at')->nullable()->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['rule_code', 'version'], 'reg_rule_code_version_unique');
            $table->index(
                ['source_intent', 'status', 'effective_from', 'effective_until'],
                'reg_rule_effective_index'
            );
        });

        Schema::create('regulatory_document_packages', function (Blueprint $table): void {
            $table->id();
            $table->string('package_uid', 80)->unique();
            $table->string('schema_version', 20);
            $table->string('canonicalization_version', 20);
            $table->string('mode', 30)->default('shadow')->index();
            $table->string('intent', 80)->index();
            $table->string('source_type', 120)->index();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_number', 160)->nullable()->index();
            $table->string('source_version', 80);
            $table->foreignId('branch_id')->nullable()->constrained('branches', 'id', 'reg_package_branch_fk')->nullOnDelete();
            $table->char('source_snapshot_hash', 64)->index();
            $table->char('rule_set_hash', 64)->index();
            $table->char('resolution_hash', 64)->index();
            $table->char('package_hash', 64)->index();
            $table->char('idempotency_key_hash', 64)->index();
            $table->unsignedSmallInteger('version')->default(1);
            $table->unsignedSmallInteger('revision')->default(1);
            $table->string('status', 30)->default('planned')->index();
            $table->json('source_snapshot');
            $table->json('resolution_plan');
            $table->json('canonical_snapshot')->nullable();
            $table->string('actor_type', 40);
            $table->string('actor_identifier', 180);
            $table->foreignId('actor_user_id')->nullable()->constrained('users', 'id', 'reg_package_actor_fk')->nullOnDelete();
            $table->timestamp('resolved_at')->index();
            $table->timestamp('issued_at')->nullable()->index();
            $table->foreignId('previous_package_id')->nullable()->constrained('regulatory_document_packages', 'id', 'reg_package_previous_fk')->nullOnDelete();
            $table->foreignId('superseded_by_id')->nullable()->constrained('regulatory_document_packages', 'id', 'reg_package_superseded_fk')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['idempotency_key_hash', 'intent', 'mode'],
                'reg_package_idempotency_scope_unique'
            );
            $table->index(['source_type', 'source_id'], 'reg_package_source_index');
        });

        Schema::create('regulatory_document_instances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('regulatory_document_package_id')
                ->constrained('regulatory_document_packages', 'id', 'reg_doc_package_fk')
                ->cascadeOnDelete();
            $table->string('document_uid', 80)->unique();
            $table->foreignId('document_type_id')->nullable()->constrained('document_types', 'id', 'reg_doc_type_fk')->nullOnDelete();
            $table->string('document_type_code', 120)->index();
            $table->foreignId('regulatory_rule_id')->nullable()->constrained('regulatory_rules', 'id', 'reg_doc_rule_fk')->nullOnDelete();
            $table->string('document_number', 180)->nullable()->unique();
            $table->string('grouping_key', 180)->index();
            $table->string('status', 30)->default('planned')->index();
            $table->unsignedSmallInteger('revision')->default(1);
            $table->json('source_line_ids');
            $table->json('rule_references');
            $table->json('canonical_payload');
            $table->char('content_hash', 64)->index();
            $table->foreignId('document_registry_id')->nullable()->constrained('document_registries', 'id', 'reg_doc_registry_fk')->nullOnDelete();
            $table->timestamp('issued_at')->nullable()->index();
            $table->foreignId('previous_document_id')->nullable()->constrained('regulatory_document_instances', 'id', 'reg_doc_previous_fk')->nullOnDelete();
            $table->foreignId('superseded_by_id')->nullable()->constrained('regulatory_document_instances', 'id', 'reg_doc_superseded_fk')->nullOnDelete();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['regulatory_document_package_id', 'grouping_key', 'revision'],
                'reg_document_package_group_revision_unique'
            );
        });

        Schema::create('document_registry_artifacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_registry_id')->constrained('document_registries', 'id', 'reg_artifact_registry_fk')->cascadeOnDelete();
            $table->string('format', 30)->index();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('storage_disk', 40)->default('local');
            $table->string('storage_path')->nullable();
            $table->string('mime_type', 160);
            $table->unsignedBigInteger('file_size')->nullable();
            $table->char('checksum', 64)->index();
            $table->char('content_hash', 64)->index();
            $table->string('template_key', 120)->nullable();
            $table->string('template_version', 50)->nullable();
            $table->char('template_hash', 64)->nullable()->index();
            $table->string('status', 40)->default('staged')->index();
            $table->foreignId('generated_by')->nullable()->constrained('users', 'id', 'reg_artifact_generated_fk')->nullOnDelete();
            $table->timestamp('generated_at')->nullable()->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['document_registry_id', 'format', 'version'],
                'doc_registry_artifact_format_version_unique'
            );
        });

        Schema::create('document_registry_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_registry_id')->constrained('document_registries', 'id', 'reg_activity_registry_fk')->cascadeOnDelete();
            $table->string('action', 60)->index();
            $table->string('status', 40)->default('success')->index();
            $table->string('format', 30)->nullable()->index();
            $table->string('actor_type', 40);
            $table->string('actor_identifier', 180);
            $table->foreignId('actor_user_id')->nullable()->constrained('users', 'id', 'reg_activity_actor_fk')->nullOnDelete();
            $table->timestamp('occurred_at')->index();
            $table->char('artifact_checksum', 64)->nullable();
            $table->string('correlation_id', 120)->nullable()->index();
            $table->string('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('document_registry_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_registry_id')->constrained('document_registries', 'id', 'reg_evidence_registry_fk')->cascadeOnDelete();
            $table->string('evidence_type', 80)->index();
            $table->string('reference_type', 160)->nullable();
            $table->string('reference_id', 160)->nullable();
            $table->char('checksum', 64)->index();
            $table->json('payload');
            $table->string('actor_type', 40);
            $table->string('actor_identifier', 180);
            $table->foreignId('captured_by')->nullable()->constrained('users', 'id', 'reg_evidence_captured_fk')->nullOnDelete();
            $table->timestamp('captured_at')->index();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('regulatory_shadow_comparisons', function (Blueprint $table): void {
            $table->id();
            $table->string('comparison_uid', 80)->unique();
            $table->string('source_type', 120)->index();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_number', 160)->nullable()->index();
            $table->char('source_snapshot_hash', 64)->index();
            $table->char('legacy_fingerprint', 64)->index();
            $table->char('target_fingerprint', 64)->index();
            $table->char('rule_set_hash', 64)->nullable()->index();
            $table->string('status', 30)->index();
            $table->json('legacy_result');
            $table->json('target_result');
            $table->json('differences');
            $table->string('correlation_id', 120)->index();
            $table->string('actor_type', 40);
            $table->string('actor_identifier', 180);
            $table->foreignId('actor_user_id')->nullable()->constrained('users', 'id', 'reg_shadow_actor_fk')->nullOnDelete();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('compared_at')->index();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['source_snapshot_hash', 'legacy_fingerprint', 'target_fingerprint'],
                'reg_shadow_comparison_identity_unique'
            );
        });

        Schema::create('regulatory_operation_metrics', function (Blueprint $table): void {
            $table->id();
            $table->string('operation', 80)->index();
            $table->string('result', 40)->index();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('source_type', 120)->nullable()->index();
            $table->string('source_id', 160)->nullable();
            $table->string('package_uid', 80)->nullable()->index();
            $table->string('document_type_code', 120)->nullable()->index();
            $table->string('error_code', 160)->nullable()->index();
            $table->string('correlation_id', 120)->nullable()->index();
            $table->string('actor_type', 40)->nullable();
            $table->unsignedInteger('document_count')->default(0);
            $table->unsignedInteger('line_count')->default(0);
            $table->timestamp('measured_at')->index();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regulatory_operation_metrics');
        Schema::dropIfExists('regulatory_shadow_comparisons');
        Schema::dropIfExists('document_registry_evidence');
        Schema::dropIfExists('document_registry_activities');
        Schema::dropIfExists('document_registry_artifacts');
        Schema::dropIfExists('regulatory_document_instances');
        Schema::dropIfExists('regulatory_document_packages');
        Schema::dropIfExists('regulatory_rules');
        Schema::dropIfExists('regulatory_authority_assignments');
        Schema::dropIfExists('regulatory_facility_profiles');
        Schema::dropIfExists('regulatory_supplier_qualifications');
        Schema::dropIfExists('regulatory_assignments');
        Schema::dropIfExists('regulatory_product_profiles');
        Schema::dropIfExists('regulatory_categories');
        Schema::dropIfExists('regulatory_legal_sources');
    }
};
