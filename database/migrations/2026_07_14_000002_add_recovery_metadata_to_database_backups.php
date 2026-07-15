<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('database_backups', 'recovery_set_id')) {
            Schema::table('database_backups', function (Blueprint $table): void {
                $table->uuid('recovery_set_id')->nullable()->after('notes');
            });
        }
        if (! Schema::hasIndex('database_backups', 'database_backups_recovery_set_id_unique')) {
            Schema::table('database_backups', function (Blueprint $table): void {
                $table->unique('recovery_set_id');
            });
        }

        if (! Schema::hasColumn('database_backups', 'checksum')) {
            Schema::table('database_backups', function (Blueprint $table): void {
                $table->char('checksum', 64)->nullable()->after('recovery_set_id');
            });
        }
        if (! Schema::hasIndex('database_backups', 'database_backups_checksum_index')) {
            Schema::table('database_backups', function (Blueprint $table): void {
                $table->index('checksum');
            });
        }

        if (! Schema::hasColumn('database_backups', 'manifest_version')) {
            Schema::table('database_backups', function (Blueprint $table): void {
                $table->unsignedSmallInteger('manifest_version')->nullable()->after('checksum');
            });
        }
        if (! Schema::hasColumn('database_backups', 'recovery_metadata')) {
            Schema::table('database_backups', function (Blueprint $table): void {
                $table->json('recovery_metadata')->nullable()->after('manifest_version');
            });
        }
        if (! Schema::hasColumn('database_backups', 'verified_at')) {
            Schema::table('database_backups', function (Blueprint $table): void {
                $table->timestamp('verified_at')->nullable()->after('recovery_metadata');
            });
        }

        if (! Schema::hasTable('database_recovery_operations')) {
            Schema::create('database_recovery_operations', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->unsignedBigInteger('initiated_by')->nullable()->index();
                $table->uuid('recovery_set_id')->index();
                $table->string('status', 30)->index();
                $table->string('journal_path', 1024);
                $table->json('metadata')->nullable();
                $table->text('failure_reason')->nullable();
                $table->timestamp('started_at');
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('database_recovery_operations');

        if (Schema::hasIndex('database_backups', 'database_backups_recovery_set_id_unique')) {
            Schema::table('database_backups', function (Blueprint $table): void {
                $table->dropUnique('database_backups_recovery_set_id_unique');
            });
        }
        if (Schema::hasIndex('database_backups', 'database_backups_checksum_index')) {
            Schema::table('database_backups', function (Blueprint $table): void {
                $table->dropIndex('database_backups_checksum_index');
            });
        }

        foreach (['verified_at', 'recovery_metadata', 'manifest_version', 'checksum', 'recovery_set_id'] as $column) {
            if (Schema::hasColumn('database_backups', $column)) {
                Schema::table('database_backups', function (Blueprint $table) use ($column): void {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
