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
        Schema::table('document_templates', function (Blueprint $table): void {
            if (! Schema::hasColumn('document_templates', 'category')) {
                $table->string('category', 80)->nullable()->after('paper_size')->index();
            }

            if (! Schema::hasColumn('document_templates', 'version')) {
                $table->unsignedSmallInteger('version')->default(1)->after('category')->index();
            }

            if (! Schema::hasColumn('document_templates', 'storage_disk')) {
                $table->string('storage_disk', 40)->default('local')->after('is_active');
            }

            if (! Schema::hasColumn('document_templates', 'storage_path')) {
                $table->string('storage_path')->nullable()->after('storage_disk');
            }

            if (! Schema::hasColumn('document_templates', 'original_filename')) {
                $table->string('original_filename')->nullable()->after('storage_path');
            }

            if (! Schema::hasColumn('document_templates', 'mime_type')) {
                $table->string('mime_type', 160)->nullable()->after('original_filename');
            }

            if (! Schema::hasColumn('document_templates', 'file_size')) {
                $table->unsignedInteger('file_size')->nullable()->after('mime_type');
            }

            if (! Schema::hasColumn('document_templates', 'uploaded_by')) {
                $table->foreignId('uploaded_by')->nullable()->after('file_size')->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('document_templates', 'uploaded_at')) {
                $table->timestamp('uploaded_at')->nullable()->after('uploaded_by')->index();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('document_templates', function (Blueprint $table): void {
            if (Schema::hasColumn('document_templates', 'uploaded_by')) {
                $table->dropConstrainedForeignId('uploaded_by');
            }

            $columns = [
                'category',
                'version',
                'storage_disk',
                'storage_path',
                'original_filename',
                'mime_type',
                'file_size',
                'uploaded_at',
            ];

            foreach ($columns as $column) {
                if (Schema::hasColumn('document_templates', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
