<?php

namespace App\Services\System;

use App\Models\DatabaseBackup;
use App\Models\User;
use App\Services\Foundation\AttachmentLifecycleService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;
use ZipArchive;

class DatabaseBackupService
{
    private const MANIFEST_VERSION = 2;

    private const MANIFEST_PATH = 'manifest.json';

    private const WORK_ROOT = 'framework/recovery';

    private const BACKUP_PUBLICATION_JOURNAL_ROOT = '.recovery/backup-publications';

    private const RECOVERY_LOCK = 'system:database-recovery';

    private const RECOVERY_LOCK_SECONDS = 21600;

    private const DATABASE_STREAM_CHUNK_SIZE = 100;

    private const LARGE_PAYLOAD_STREAM_CHUNK_SIZE = 25;

    private const DATABASE_RESTORE_CHUNK_SIZE = 250;

    private const DATABASE_RESTORE_CHUNK_BYTES = 8 * 1024 * 1024;

    /**
     * Runtime/control-plane tables are deliberately outside a recovery point.
     *
     * @var list<string>
     */
    private array $excludedTables = [
        'cache',
        'cache_locks',
        'database_backups',
        'database_recovery_operations',
        'failed_jobs',
        'job_batches',
        'jobs',
        'migrations',
        'password_reset_tokens',
        'sessions',
    ];

    /** @var array<string, string|null> */
    private array $identityColumnCache = [];

    private bool $identityMetadataFreshnessConfigured = false;

    public function create(User $user, ?string $notes = null): DatabaseBackup
    {
        if (! $user->hasPermission('settings.export')) {
            throw new AuthorizationException('User tidak memiliki izin untuk membuat backup database.');
        }

        return $this->createBackup($user, $notes);
    }

    public function createSystemBackup(?string $notes = null): DatabaseBackup
    {
        return $this->createBackup(null, $notes ?? 'Backup otomatis dari scheduler.');
    }

    public function restore(UploadedFile $file, User $actor): void
    {
        if (! $actor->hasPermission('settings.import')) {
            throw new AuthorizationException('User tidak memiliki izin untuk memulihkan backup database.');
        }

        if (! $file->isValid() || ! is_string($file->getRealPath())) {
            throw ValidationException::withMessages([
                'backup_file' => 'File recovery set tidak valid.',
            ]);
        }

        $this->restoreFromPath($file->getRealPath(), $actor, $file->getClientOriginalName());
    }

    public function restoreFromPath(string $sourcePath, ?User $actor = null, ?string $originalName = null): void
    {
        if ($actor !== null && ! $actor->hasPermission('settings.import')) {
            throw new AuthorizationException('User tidak memiliki izin untuk memulihkan backup database.');
        }

        if (! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw ValidationException::withMessages([
                'backup_file' => 'File recovery set tidak dapat dibaca.',
            ]);
        }
        $this->assertRecoveryControlSchema('backup_file');

        $lock = Cache::store('recovery')->lock(self::RECOVERY_LOCK, self::RECOVERY_LOCK_SECONDS);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'backup_file' => 'Proses backup atau restore lain masih berjalan.',
            ]);
        }

        try {
            $attachmentLifecycle = app(AttachmentLifecycleService::class);
            $attachmentLifecycle->withRecoveryPointConsistency(function () use (
                $sourcePath,
                $actor,
                $originalName,
                $attachmentLifecycle
            ): void {
                $this->recoverInterruptedRestores(true, true);

                if (! $this->isZipFile($sourcePath)) {
                    $this->restoreLegacyBackup($sourcePath, $actor, $originalName ?? basename($sourcePath));

                    return;
                }

                $this->restoreRecoverySet($sourcePath, $actor, $attachmentLifecycle);
            }, 'backup_file');
        } catch (ValidationException|AuthorizationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::error('Recovery set restore failed.', [
                'exception' => $exception,
                'source' => $originalName ?? basename($sourcePath),
            ]);

            throw ValidationException::withMessages([
                'backup_file' => 'Restore gagal secara terkontrol. Data aktif telah dipertahankan atau dikembalikan ke kondisi awal.',
            ]);
        } finally {
            $lock->release();
        }
    }

    public function verify(DatabaseBackup $backup): bool
    {
        if (! Storage::disk($backup->disk)->exists($backup->path)) {
            return false;
        }

        try {
            $path = Storage::disk($backup->disk)->path($backup->path);
            if ((int) $backup->manifest_version === self::MANIFEST_VERSION) {
                $checksum = hash_file('sha256', $path);
                if (! is_string($checksum) || ! is_string($backup->checksum) || ! hash_equals($backup->checksum, $checksum)) {
                    return false;
                }

                $inspection = $this->inspectRecoverySet($path);
                $manifest = $inspection['manifest'];
                if (! hash_equals((string) $backup->recovery_set_id, (string) $manifest['recovery_set_id'])) {
                    return false;
                }

                $backup->forceFill(['verified_at' => now()])->save();

                return true;
            }

            return $this->verifyLegacyBackup($path, $backup);
        } catch (Throwable $exception) {
            Log::warning('Backup verification failed.', [
                'backup_id' => $backup->id,
                'exception' => $exception,
            ]);

            return false;
        }
    }

    public function prune(int $retentionDays): int
    {
        $threshold = now()->subDays(max(1, $retentionDays));
        $deleted = 0;

        DatabaseBackup::query()
            ->where('created_at', '<', $threshold)
            ->orderBy('id')
            ->chunkById(100, function (Collection $backups) use (&$deleted): void {
                $backups->each(function (DatabaseBackup $backup) use (&$deleted): void {
                    $disk = Storage::disk($backup->disk);
                    if ($disk->exists($backup->path) && ! $disk->delete($backup->path)) {
                        Log::warning('Backup prune deferred because the archive could not be deleted.', [
                            'backup_id' => $backup->id,
                            'path' => $backup->path,
                        ]);

                        return;
                    }

                    $backup->delete();
                    $deleted++;
                });
            });

        return $deleted;
    }

    public function recoverInterruptedRestores(
        bool $lockAlreadyHeld = false,
        bool $recoveryPointLockAlreadyHeld = false
    ): int {
        $lock = null;
        if (! $lockAlreadyHeld) {
            $lock = Cache::store('recovery')->lock(self::RECOVERY_LOCK, self::RECOVERY_LOCK_SECONDS);
            if (! $lock->get()) {
                return 0;
            }
        }

        try {
            if (! $recoveryPointLockAlreadyHeld) {
                return app(AttachmentLifecycleService::class)->withRecoveryPointConsistency(
                    fn (): int => $this->recoverInterruptedRestores(true, true),
                    'backup_file'
                );
            }

            $recovered = $this->reconcileBackupPublications();
            if (! Schema::hasTable('database_recovery_operations')) {
                return $recovered + $this->cleanupOrphanedRecoveryWorkDirectories();
            }

            $operations = DB::table('database_recovery_operations')
                ->whereIn('status', ['initializing', 'prepared', 'data_committed', 'identity_pending', 'committed', 'recovery_required'])
                ->where('updated_at', '<=', now()->subMinutes(5))
                ->orderBy('started_at')
                ->get();

            foreach ($operations as $operation) {
                $journalPath = (string) $operation->journal_path;
                if (! is_file($journalPath)) {
                    if ($operation->status === 'initializing') {
                        $this->deleteRecoveryWorkDirectory(dirname($journalPath));
                        DB::table('database_recovery_operations')
                            ->where('id', $operation->id)
                            ->update([
                                'status' => 'rolled_back',
                                'failure_reason' => null,
                                'completed_at' => now(),
                                'updated_at' => now(),
                            ]);
                        $this->deactivateRecoveryMaintenance($operation->id);
                        $recovered++;

                        continue;
                    }

                    $completed = $operation->status === 'committed';
                    DB::table('database_recovery_operations')
                        ->where('id', $operation->id)
                        ->update([
                            'status' => $completed ? 'completed' : 'manual_review',
                            'failure_reason' => $completed ? null : 'Restore journal tidak ditemukan.',
                            'completed_at' => now(),
                            'updated_at' => now(),
                        ]);
                    if ($completed) {
                        $this->deactivateRecoveryMaintenance($operation->id);
                    }

                    continue;
                }

                try {
                    $plan = $this->readJournal($journalPath);
                    if ($operation->status === 'committed') {
                        $this->deleteRecoveryWorkDirectory(dirname($journalPath));
                        DB::table('database_recovery_operations')->where('id', $operation->id)->update([
                            'status' => 'completed',
                            'failure_reason' => null,
                            'completed_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $this->deactivateRecoveryMaintenance($operation->id);
                        $recovered++;

                        continue;
                    }

                    if (in_array($operation->status, ['data_committed', 'identity_pending'], true)) {
                        $this->applyIdentitySequences($plan['identity_sequences'] ?? []);
                        $this->validateIdentitySequences($plan['identity_sequences'] ?? []);
                        $this->deleteRecoveryWorkDirectory(dirname($journalPath));
                        DB::table('database_recovery_operations')->where('id', $operation->id)->update([
                            'status' => 'completed',
                            'failure_reason' => null,
                            'completed_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $this->deactivateRecoveryMaintenance($operation->id);
                        $recovered++;

                        continue;
                    }

                    $this->rollbackStoragePlan($plan);
                    $this->deleteRecoveryWorkDirectory(dirname($journalPath));
                    DB::table('database_recovery_operations')->where('id', $operation->id)->update([
                        'status' => 'rolled_back',
                        'failure_reason' => null,
                        'completed_at' => now(),
                        'updated_at' => now(),
                    ]);
                    $this->deactivateRecoveryMaintenance($operation->id);
                    $recovered++;
                } catch (Throwable $exception) {
                    Log::critical('Interrupted recovery operation memerlukan rekonsiliasi lanjutan.', [
                        'operation_id' => $operation->id,
                        'exception' => $exception,
                    ]);
                    $postCommit = in_array($operation->status, ['data_committed', 'identity_pending'], true);
                    DB::table('database_recovery_operations')->where('id', $operation->id)->update([
                        'status' => $operation->status === 'committed'
                            ? 'committed'
                            : ($postCommit ? 'identity_pending' : 'recovery_required'),
                        'failure_reason' => Str::limit($exception->getMessage(), 2000),
                        'completed_at' => null,
                        'updated_at' => now(),
                    ]);
                }
            }

            return $recovered + $this->cleanupOrphanedRecoveryWorkDirectories();
        } finally {
            if ($lock !== null) {
                $lock->release();
            }
        }
    }

    /** @return array{database: int, attachments: array<string, int>}|null */
    public function reconcileRecoveryState(): ?array
    {
        $lock = Cache::store('recovery')->lock(self::RECOVERY_LOCK, self::RECOVERY_LOCK_SECONDS);
        if (! $lock->get()) {
            return null;
        }

        try {
            $attachmentLifecycle = app(AttachmentLifecycleService::class);

            try {
                return $attachmentLifecycle->withRecoveryPointConsistency(fn (): array => [
                    'database' => $this->recoverInterruptedRestores(true, true),
                    'attachments' => $attachmentLifecycle->reconcile(true),
                ], 'backup');
            } catch (ValidationException) {
                return null;
            }
        } finally {
            $lock->release();
        }
    }

    private function assertRecoveryControlSchema(string $errorKey): void
    {
        $requiredBackupColumns = [
            'recovery_set_id',
            'checksum',
            'manifest_version',
            'recovery_metadata',
            'verified_at',
        ];
        $ready = Schema::hasTable('database_backups')
            && Schema::hasTable('database_recovery_operations');
        foreach ($requiredBackupColumns as $column) {
            $ready = $ready && Schema::hasColumn('database_backups', $column);
        }

        if (! $ready) {
            throw ValidationException::withMessages([
                $errorKey => 'Schema recovery belum siap. Jalankan seluruh migration sebelum backup atau restore.',
            ]);
        }
    }

    private function createBackup(?User $user, ?string $notes = null): DatabaseBackup
    {
        $this->assertRecoveryControlSchema('backup');
        $lock = Cache::store('recovery')->lock(self::RECOVERY_LOCK, self::RECOVERY_LOCK_SECONDS);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'backup' => 'Proses backup atau restore lain masih berjalan.',
            ]);
        }

        try {
            $attachmentLifecycle = app(AttachmentLifecycleService::class);

            return $attachmentLifecycle->withRecoveryPointConsistency(function () use (
                $user,
                $notes,
                $attachmentLifecycle
            ): DatabaseBackup {
                $this->recoverInterruptedRestores(true, true);

                return $this->createRecoverySet($user, $notes, $attachmentLifecycle);
            }, 'backup');
        } finally {
            $lock->release();
        }
    }

    private function createRecoverySet(
        ?User $user,
        ?string $notes,
        AttachmentLifecycleService $attachmentLifecycle
    ): DatabaseBackup {
        $attachmentReconciliation = $attachmentLifecycle->reconcile(true);
        if (($attachmentReconciliation['pending'] ?? 0) > 0) {
            throw ValidationException::withMessages([
                'backup' => 'Recovery Point belum dapat dibentuk karena rekonsiliasi attachment belum selesai.',
            ]);
        }

        $recoverySetId = (string) Str::uuid();
        $workDirectory = $this->makeWorkDirectory('backup-'.$recoverySetId);
        $publishedPath = null;
        $publicationJournalPath = null;

        try {
            $database = $this->exportDatabaseSnapshot($workDirectory);
            $storage = $this->collectStorageFiles($workDirectory);
            $manifestCore = [
                'version' => self::MANIFEST_VERSION,
                'recovery_set_id' => $recoverySetId,
                'created_at' => now()->toISOString(),
                'application' => [
                    'name' => (string) config('app.name'),
                    'environment' => app()->environment(),
                ],
                'database' => [
                    'connection' => (string) config('database.default'),
                    'driver' => DB::connection()->getDriverName(),
                    'snapshot' => $database['snapshot'],
                    'schema_fingerprint' => $database['schema_fingerprint'],
                    'tables' => array_map(fn (array $entry): array => $this->withoutInternalFields($entry), $database['tables']),
                ],
                'storage' => [
                    'disks' => $this->storageDisks(),
                    'files' => array_map(fn (array $entry): array => $this->withoutInternalFields($entry), $storage),
                ],
                'recovery' => [
                    'format' => 'zip+ndjson+gzip',
                    'database_encoding' => 'utf-8-json-lines',
                    'storage_scope' => 'configured-private-and-public-disks',
                    'requires_application_key' => true,
                ],
            ];
            $manifest = $this->signManifest($manifestCore);
            $archivePath = $workDirectory.DIRECTORY_SEPARATOR.'recovery-set.zip';
            $this->buildArchive($archivePath, $manifest, $database['tables'], $storage);

            $archiveChecksum = hash_file('sha256', $archivePath);
            $archiveSize = filesize($archivePath);
            if (! is_string($archiveChecksum) || ! is_int($archiveSize)) {
                throw new RuntimeException('Checksum recovery set tidak dapat dihitung.');
            }

            $fileName = 'recovery-set-'.$recoverySetId.'.zip';
            $publishedPath = 'backups/'.$fileName;
            $completedAt = now();
            $backupAttributes = [
                'created_by' => $user?->id,
                'disk' => 'local',
                'file_name' => $fileName,
                'path' => $publishedPath,
                'size' => $archiveSize,
                'status' => 'completed',
                'notes' => trim(($notes ?? 'Manual backup dari System Setting.').' Checksum SHA256: '.$archiveChecksum),
                'recovery_set_id' => $recoverySetId,
                'checksum' => $archiveChecksum,
                'manifest_version' => self::MANIFEST_VERSION,
                'recovery_metadata' => [
                    'database_tables' => count($database['tables']),
                    'storage_files' => count($storage),
                    'schema_fingerprint' => $database['schema_fingerprint'],
                    'manifest_digest' => $manifest['integrity']['manifest_sha256'],
                ],
                'verified_at' => $completedAt,
                'completed_at' => $completedAt,
            ];
            $publicationJournalPath = $this->backupPublicationJournalPath($recoverySetId);
            $this->writeBackupPublicationJournal($publicationJournalPath, [
                'version' => 1,
                'state' => 'prepared',
                'created_at' => $completedAt->toISOString(),
                'backup' => $backupAttributes,
            ]);
            $this->publishArchive($archivePath, $publishedPath);
            $this->writeBackupPublicationJournal($publicationJournalPath, [
                'version' => 1,
                'state' => 'published',
                'created_at' => $completedAt->toISOString(),
                'backup' => $backupAttributes,
            ]);

            $publishedAbsolutePath = Storage::disk('local')->path($publishedPath);
            $inspection = $this->inspectRecoverySet($publishedAbsolutePath);
            if (! hash_equals($recoverySetId, (string) $inspection['manifest']['recovery_set_id'])) {
                throw new RuntimeException('Recovery set yang dipublikasikan tidak identik dengan manifest.');
            }

            $backup = DatabaseBackup::query()->create($backupAttributes);
            if (! $this->deleteBackupPublicationJournal($publicationJournalPath)) {
                Log::warning('Metadata backup tersimpan, tetapi publication journal menunggu rekonsiliasi.', [
                    'recovery_set_id' => $recoverySetId,
                    'journal_path' => $publicationJournalPath,
                ]);
            }
            $publicationJournalPath = null;

            return $backup;
        } catch (ValidationException|AuthorizationException $exception) {
            $this->cleanupFailedBackupPublication($publishedPath, $publicationJournalPath);

            throw $exception;
        } catch (Throwable $exception) {
            $this->cleanupFailedBackupPublication($publishedPath, $publicationJournalPath);

            Log::error('Recovery set creation failed.', ['exception' => $exception]);

            throw ValidationException::withMessages([
                'backup' => 'Recovery set gagal dibuat secara terkontrol. Tidak ada recovery point parsial yang dipublikasikan.',
            ]);
        } finally {
            if (is_dir($workDirectory) && ! File::deleteDirectory($workDirectory)) {
                Log::warning('Direktori staging backup belum dapat dibersihkan.', [
                    'directory' => $workDirectory,
                ]);
            }
        }
    }

    /**
     * @return array{snapshot: array<string, mixed>, schema_fingerprint: string, tables: list<array<string, mixed>>}
     */
    private function exportDatabaseSnapshot(string $workDirectory): array
    {
        $tables = $this->tableNames();
        $schemas = $this->schemaDescriptors($tables);
        $identityColumns = $this->identityColumns($tables);
        $databaseDirectory = $workDirectory.DIRECTORY_SEPARATOR.'database';
        File::ensureDirectoryExists($databaseDirectory);

        $connection = DB::connection();
        $ownsSnapshot = $connection->transactionLevel() === 0;
        $pdo = $connection->getPdo();
        $driver = $connection->getDriverName();
        $snapshotMode = 'existing-transaction';

        if ($ownsSnapshot) {
            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
                $snapshotMode = 'repeatable-read-consistent-snapshot';
            } else {
                $pdo->beginTransaction();
                $snapshotMode = 'database-transaction-snapshot';
            }
        }

        try {
            return $this->withUnbufferedMysqlQueries(function () use (
                $tables,
                $schemas,
                $identityColumns,
                $databaseDirectory,
                $ownsSnapshot,
                $pdo,
                $snapshotMode,
                $driver
            ): array {
                $entries = [];
                foreach ($tables as $table) {
                    $archivePath = 'database/'.$table.'.ndjson.gz';
                    $targetPath = $databaseDirectory.DIRECTORY_SEPARATOR.$table.'.ndjson.gz';
                    $handle = gzopen($targetPath, 'wb6');
                    if ($handle === false) {
                        throw new RuntimeException("File snapshot tabel {$table} tidak dapat dibuat.");
                    }

                    $rowCount = 0;
                    $identityColumn = $identityColumns[$table] ?? null;
                    $identityMaximum = '0';
                    $contentHash = hash_init('sha256');
                    $rowFingerprint = $this->newRowFingerprint();
                    try {
                        foreach ($this->databaseRows(
                            $table,
                            $schemas[$table],
                            $identityColumn
                        ) as $row) {
                            if (is_string($identityColumn)) {
                                $identityValue = (string) ($row->{$identityColumn} ?? '0');
                                if (! ctype_digit($identityValue)) {
                                    throw new RuntimeException("Identity tabel {$table} bukan bilangan bulat positif.");
                                }
                                $identityMaximum = $this->greaterUnsignedDecimal($identityMaximum, $identityValue);
                            }
                            $line = json_encode(
                                $this->normalizeRow((array) $row),
                                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                            )."\n";
                            if (gzwrite($handle, $line) === false) {
                                throw new RuntimeException("Snapshot tabel {$table} tidak dapat ditulis.");
                            }
                            hash_update($contentHash, $line);
                            $this->updateRowFingerprint($rowFingerprint, $line);
                            $rowCount++;
                        }
                    } finally {
                        gzclose($handle);
                    }

                    $compressedHash = hash_file('sha256', $targetPath);
                    $compressedSize = filesize($targetPath);
                    if (! is_string($compressedHash) || ! is_int($compressedSize)) {
                        throw new RuntimeException("Snapshot tabel {$table} tidak dapat diverifikasi.");
                    }

                    $entries[] = [
                        'name' => $table,
                        'archive_path' => $archivePath,
                        'row_count' => $rowCount,
                        'compressed_size' => $compressedSize,
                        'sha256' => $compressedHash,
                        'content_sha256' => hash_final($contentHash),
                        'row_fingerprint' => $this->finalizeRowFingerprint($rowFingerprint),
                        'identity' => is_string($identityColumn) ? [
                            'column' => $identityColumn,
                            'next_value' => $this->incrementUnsignedDecimal($identityMaximum),
                        ] : null,
                        'schema' => $schemas[$table],
                        '_source_path' => $targetPath,
                    ];
                }

                if ($ownsSnapshot && $pdo->inTransaction()) {
                    $pdo->commit();
                }

                return [
                    'snapshot' => [
                        'mode' => $snapshotMode,
                        'isolation' => in_array($driver, ['mysql', 'mariadb'], true) ? 'REPEATABLE READ' : 'transactional',
                        'captured_at' => now()->toISOString(),
                    ],
                    'schema_fingerprint' => hash('sha256', $this->canonicalJson($schemas)),
                    'tables' => $entries,
                ];
            });
        } catch (Throwable $exception) {
            if ($ownsSnapshot && $pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $exception;
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectStorageFiles(string $workDirectory): array
    {
        $entries = [];
        foreach ($this->storageDisks() as $diskName) {
            $disk = Storage::disk($diskName);
            $paths = $disk->allFiles();
            sort($paths, SORT_STRING);

            foreach ($paths as $path) {
                $path = $this->normalizeRelativePath($path);
                if ($this->excludedStoragePath($diskName, $path)) {
                    continue;
                }

                $sourcePath = null;
                if (config("filesystems.disks.{$diskName}.driver") === 'local') {
                    $sourcePath = $disk->path($path);
                } else {
                    $sourcePath = $workDirectory.DIRECTORY_SEPARATOR.'remote-storage'.DIRECTORY_SEPARATOR.$diskName.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
                    File::ensureDirectoryExists(dirname($sourcePath));
                    $source = $disk->readStream($path);
                    if (! is_resource($source)) {
                        throw new RuntimeException("File {$diskName}:{$path} tidak dapat dibaca.");
                    }
                    try {
                        $target = fopen($sourcePath, 'wb');
                        if (! is_resource($target)) {
                            throw new RuntimeException("Staging file {$diskName}:{$path} tidak dapat dibuat.");
                        }
                        try {
                            if (stream_copy_to_stream($source, $target) === false) {
                                throw new RuntimeException("File {$diskName}:{$path} tidak dapat di-stage.");
                            }
                        } finally {
                            fclose($target);
                        }
                    } finally {
                        fclose($source);
                    }
                }

                $hash = hash_file('sha256', $sourcePath);
                $size = filesize($sourcePath);
                if (! is_string($hash) || ! is_int($size)) {
                    throw new RuntimeException("File {$diskName}:{$path} tidak dapat diverifikasi.");
                }

                $entries[] = [
                    'disk' => $diskName,
                    'path' => $path,
                    'archive_path' => 'storage/'.$diskName.'/'.$path,
                    'size' => $size,
                    'sha256' => $hash,
                    '_source_path' => $sourcePath,
                ];
            }
        }

        return $entries;
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  list<array<string, mixed>>  $databaseEntries
     * @param  list<array<string, mixed>>  $storageEntries
     */
    private function buildArchive(string $archivePath, array $manifest, array $databaseEntries, array $storageEntries): void
    {
        $zip = new ZipArchive;
        if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Archive recovery set tidak dapat dibuat.');
        }

        try {
            foreach ($databaseEntries as $entry) {
                if (! $zip->addFile($entry['_source_path'], $entry['archive_path'])) {
                    throw new RuntimeException("Snapshot {$entry['name']} tidak dapat dimasukkan ke recovery set.");
                }
                $zip->setCompressionName($entry['archive_path'], ZipArchive::CM_STORE);
            }

            foreach ($storageEntries as $entry) {
                if (! $zip->addFile($entry['_source_path'], $entry['archive_path'])) {
                    throw new RuntimeException("File {$entry['disk']}:{$entry['path']} tidak dapat dimasukkan ke recovery set.");
                }
                $zip->setCompressionName($entry['archive_path'], ZipArchive::CM_DEFLATE);
            }

            $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            if (! $zip->addFromString(self::MANIFEST_PATH, $manifestJson)) {
                throw new RuntimeException('Manifest tidak dapat dimasukkan ke recovery set.');
            }
            $zip->setCompressionName(self::MANIFEST_PATH, ZipArchive::CM_DEFLATE);
        } finally {
            if (! $zip->close()) {
                throw new RuntimeException('Archive recovery set tidak dapat diselesaikan.');
            }
        }
    }

    private function publishArchive(string $sourcePath, string $targetPath): void
    {
        $disk = Storage::disk('local');
        if ($disk->exists($targetPath)) {
            throw new RuntimeException('Path recovery set sudah digunakan dan tidak boleh ditimpa.');
        }

        $stream = fopen($sourcePath, 'rb');
        if (! is_resource($stream)) {
            throw new RuntimeException('Archive recovery set tidak dapat dibaca untuk publikasi.');
        }

        try {
            if (! $disk->writeStream($targetPath, $stream) || ! $disk->exists($targetPath)) {
                throw new RuntimeException('Archive recovery set tidak dapat dipublikasikan.');
            }
        } finally {
            fclose($stream);
        }

        $sourceHash = hash_file('sha256', $sourcePath);
        $targetHash = hash_file('sha256', $disk->path($targetPath));
        if (! is_string($sourceHash) || ! is_string($targetHash) || ! hash_equals($sourceHash, $targetHash)) {
            $disk->delete($targetPath);
            throw new RuntimeException('Archive recovery set berubah saat dipublikasikan.');
        }
    }

    private function backupPublicationJournalPath(string $recoverySetId): string
    {
        return self::BACKUP_PUBLICATION_JOURNAL_ROOT.'/'.$recoverySetId.'.json';
    }

    /** @param array<string, mixed> $journal */
    private function writeBackupPublicationJournal(string $path, array $journal): void
    {
        $disk = Storage::disk('local');
        $absolutePath = $disk->path($path);
        File::ensureDirectoryExists(dirname($absolutePath));
        $temporaryPath = $absolutePath.'.tmp';
        $json = json_encode($journal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if (file_put_contents($temporaryPath, $json, LOCK_EX) === false || ! @rename($temporaryPath, $absolutePath)) {
            @unlink($temporaryPath);
            throw new RuntimeException('Publication journal recovery set tidak dapat ditulis.');
        }
    }

    private function deleteBackupPublicationJournal(string $path): bool
    {
        $disk = Storage::disk('local');

        return ! $disk->exists($path) || $disk->delete($path);
    }

    private function cleanupFailedBackupPublication(?string $publishedPath, ?string $journalPath): void
    {
        $disk = Storage::disk('local');
        $archiveRemoved = $publishedPath === null
            || ! $disk->exists($publishedPath)
            || $disk->delete($publishedPath);

        if ($archiveRemoved && $journalPath !== null) {
            $this->deleteBackupPublicationJournal($journalPath);

            return;
        }

        if (! $archiveRemoved) {
            Log::critical('Archive backup parsial dipertahankan bersama publication journal untuk rekonsiliasi.', [
                'path' => $publishedPath,
                'journal_path' => $journalPath,
            ]);
        }
    }

    private function reconcileBackupPublications(): int
    {
        $disk = Storage::disk('local');
        $journalPaths = $disk->allFiles(self::BACKUP_PUBLICATION_JOURNAL_ROOT);
        sort($journalPaths, SORT_STRING);
        $recovered = 0;

        foreach ($journalPaths as $journalPath) {
            try {
                $journal = json_decode($disk->get($journalPath), true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                throw new RuntimeException("Publication journal {$journalPath} rusak dan memerlukan review manual.");
            }

            $attributes = is_array($journal) ? ($journal['backup'] ?? null) : null;
            if (! is_array($journal)
                || ($journal['version'] ?? null) !== 1
                || ! in_array($journal['state'] ?? null, ['prepared', 'published'], true)
                || ! is_array($attributes)) {
                throw new RuntimeException("Publication journal {$journalPath} tidak valid.");
            }
            $this->validateBackupPublicationAttributes($attributes, $journalPath);

            $archivePath = (string) $attributes['path'];
            $record = DatabaseBackup::query()
                ->where('recovery_set_id', $attributes['recovery_set_id'])
                ->first();

            if (! $disk->exists($archivePath)) {
                if ($record instanceof DatabaseBackup) {
                    throw new RuntimeException("Metadata backup {$attributes['recovery_set_id']} tidak memiliki archive.");
                }
                if (! $this->deleteBackupPublicationJournal($journalPath)) {
                    throw new RuntimeException("Publication journal {$journalPath} tidak dapat dibersihkan.");
                }
                $recovered++;

                continue;
            }

            $inspection = $this->inspectRecoverySet($disk->path($archivePath));
            $manifest = $inspection['manifest'];
            $expectedRecoveryMetadata = [
                'database_tables' => count($manifest['database']['tables']),
                'storage_files' => count($manifest['storage']['files']),
                'schema_fingerprint' => $manifest['database']['schema_fingerprint'],
                'manifest_digest' => $manifest['integrity']['manifest_sha256'],
            ];
            if (! hash_equals((string) $attributes['recovery_set_id'], (string) $inspection['manifest']['recovery_set_id'])
                || ! hash_equals((string) $attributes['checksum'], (string) $inspection['archive_checksum'])
                || (int) $attributes['size'] !== $disk->size($archivePath)
                || (int) $attributes['manifest_version'] !== (int) $manifest['version']
                || $this->canonicalJson($attributes['recovery_metadata']) !== $this->canonicalJson($expectedRecoveryMetadata)
                || ! str_contains((string) $attributes['notes'], (string) $attributes['checksum'])) {
                throw new RuntimeException("Archive publication {$attributes['recovery_set_id']} tidak sesuai journal.");
            }

            if ($record instanceof DatabaseBackup) {
                if (! hash_equals((string) $record->path, $archivePath)
                    || ! hash_equals((string) $record->checksum, (string) $attributes['checksum'])
                    || (int) $record->size !== (int) $attributes['size']
                    || (int) $record->manifest_version !== (int) $attributes['manifest_version']
                    || $this->canonicalJson($record->recovery_metadata) !== $this->canonicalJson($expectedRecoveryMetadata)) {
                    throw new RuntimeException("Metadata backup {$attributes['recovery_set_id']} tidak konsisten dengan publication journal.");
                }
            } else {
                $createdBy = $attributes['created_by'];
                if (is_int($createdBy) && ! User::query()->whereKey($createdBy)->exists()) {
                    $attributes['created_by'] = null;
                }
                DatabaseBackup::query()->create($attributes);
            }

            if (! $this->deleteBackupPublicationJournal($journalPath)) {
                throw new RuntimeException("Publication journal {$journalPath} tidak dapat dibersihkan.");
            }
            $recovered++;
        }

        return $recovered;
    }

    /** @param array<string, mixed> $attributes */
    private function validateBackupPublicationAttributes(array $attributes, string $journalPath): void
    {
        $requiredStrings = ['disk', 'file_name', 'path', 'status', 'notes', 'recovery_set_id', 'checksum'];
        foreach ($requiredStrings as $key) {
            if (! is_string($attributes[$key] ?? null) || $attributes[$key] === '') {
                throw new RuntimeException("Metadata {$key} pada publication journal {$journalPath} tidak valid.");
            }
        }

        $expectedPath = 'backups/recovery-set-'.$attributes['recovery_set_id'].'.zip';
        if ($attributes['disk'] !== 'local'
            || $attributes['status'] !== 'completed'
            || ! Str::isUuid($attributes['recovery_set_id'])
            || $attributes['path'] !== $expectedPath
            || $attributes['file_name'] !== basename($expectedPath)
            || ! $this->isSha256($attributes['checksum'])
            || ! is_int($attributes['size'] ?? null)
            || $attributes['size'] < 0
            || ($attributes['manifest_version'] ?? null) !== self::MANIFEST_VERSION
            || ! is_array($attributes['recovery_metadata'] ?? null)
            || ! (is_int($attributes['created_by'] ?? null) || ($attributes['created_by'] ?? null) === null)) {
            throw new RuntimeException("Publication journal {$journalPath} tidak konsisten.");
        }
    }

    /**
     * @return array{manifest: array<string, mixed>, archive_checksum: string}
     */
    private function inspectRecoverySet(string $archivePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($archivePath, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
            throw ValidationException::withMessages(['backup_file' => 'Recovery set bukan archive ZIP yang valid.']);
        }

        try {
            $manifestJson = $zip->getFromName(self::MANIFEST_PATH);
            if (! is_string($manifestJson)) {
                throw ValidationException::withMessages(['backup_file' => 'Manifest recovery set tidak ditemukan.']);
            }

            try {
                $manifest = json_decode($manifestJson, true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                throw ValidationException::withMessages(['backup_file' => 'Manifest recovery set bukan JSON yang valid.']);
            }

            $this->verifyManifest($manifest);
            $expectedEntries = [self::MANIFEST_PATH => true];
            foreach ($manifest['database']['tables'] as $entry) {
                $expectedEntries[$this->validatedArchivePath($entry['archive_path'])] = true;
            }
            foreach ($manifest['storage']['files'] as $entry) {
                $expectedEntries[$this->validatedArchivePath($entry['archive_path'])] = true;
            }

            $actualEntries = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = $zip->getNameIndex($index);
                if (! is_string($name)) {
                    throw ValidationException::withMessages(['backup_file' => 'Recovery set memiliki entry yang tidak valid.']);
                }
                $name = $this->validatedArchivePath($name);
                if (isset($actualEntries[$name]) || ! isset($expectedEntries[$name])) {
                    throw ValidationException::withMessages(['backup_file' => 'Recovery set memiliki entry duplikat atau tidak terdaftar pada manifest.']);
                }
                $actualEntries[$name] = true;
            }

            if (count($actualEntries) !== count($expectedEntries)) {
                throw ValidationException::withMessages(['backup_file' => 'Recovery set tidak lengkap.']);
            }

            foreach ($manifest['database']['tables'] as $entry) {
                $this->verifyZipEntry($zip, $entry['archive_path'], (int) $entry['compressed_size'], (string) $entry['sha256']);
            }
            foreach ($manifest['storage']['files'] as $entry) {
                $this->verifyZipEntry($zip, $entry['archive_path'], (int) $entry['size'], (string) $entry['sha256']);
            }
        } finally {
            $zip->close();
        }

        $archiveChecksum = hash_file('sha256', $archivePath);
        if (! is_string($archiveChecksum)) {
            throw ValidationException::withMessages(['backup_file' => 'Checksum archive tidak dapat dihitung.']);
        }

        return ['manifest' => $manifest, 'archive_checksum' => $archiveChecksum];
    }

    /** @param array<string, mixed> $manifest */
    private function verifyManifest(array $manifest): void
    {
        if (($manifest['version'] ?? null) !== self::MANIFEST_VERSION
            || ! is_string($manifest['recovery_set_id'] ?? null)
            || ! Str::isUuid($manifest['recovery_set_id'])
            || ! is_array($manifest['database'] ?? null)
            || ! is_array($manifest['database']['tables'] ?? null)
            || ! is_string($manifest['database']['schema_fingerprint'] ?? null)
            || ! is_array($manifest['storage'] ?? null)
            || ! is_array($manifest['storage']['disks'] ?? null)
            || ! is_array($manifest['storage']['files'] ?? null)
            || ! is_array($manifest['integrity'] ?? null)) {
            throw ValidationException::withMessages(['backup_file' => 'Struktur manifest recovery set tidak valid.']);
        }

        $tableNames = [];
        foreach ($manifest['database']['tables'] as $entry) {
            if (! is_array($entry)
                || ! is_string($entry['name'] ?? null)
                || isset($tableNames[$entry['name']])
                || ! is_string($entry['archive_path'] ?? null)
                || ! is_int($entry['row_count'] ?? null)
                || $entry['row_count'] < 0
                || ! is_int($entry['compressed_size'] ?? null)
                || $entry['compressed_size'] < 0
                || ! $this->isSha256($entry['sha256'] ?? null)
                || ! $this->isSha256($entry['content_sha256'] ?? null)
                || ! $this->isSha256($entry['row_fingerprint'] ?? null)
                || ! is_array($entry['schema'] ?? null)
                || ! is_array($entry['schema']['columns'] ?? null)
                || ! is_array($entry['schema']['indexes'] ?? null)
                || ! is_array($entry['schema']['foreign_keys'] ?? null)) {
                throw ValidationException::withMessages(['backup_file' => 'Metadata tabel pada manifest recovery set tidak valid.']);
            }

            $identity = $entry['identity'] ?? null;
            if ($identity !== null
                && (! is_array($identity)
                    || ! is_string($identity['column'] ?? null)
                    || ! in_array($identity['column'], array_column($entry['schema']['columns'], 'name'), true)
                    || ! is_string($identity['next_value'] ?? null)
                    || ! ctype_digit($identity['next_value'])
                    || $this->compareUnsignedDecimal($identity['next_value'], '1') < 0)) {
                throw ValidationException::withMessages(['backup_file' => 'Metadata identity pada manifest recovery set tidak valid.']);
            }
            $tableNames[$entry['name']] = true;
        }

        $diskNames = [];
        foreach ($manifest['storage']['disks'] ?? [] as $diskName) {
            if (! is_string($diskName) || $diskName === '' || isset($diskNames[$diskName])) {
                throw ValidationException::withMessages(['backup_file' => 'Metadata disk pada manifest recovery set tidak valid.']);
            }
            $diskNames[$diskName] = true;
        }
        $storagePaths = [];
        foreach ($manifest['storage']['files'] as $entry) {
            $key = is_array($entry) ? ($entry['disk'] ?? '').'|'.($entry['path'] ?? '') : '';
            if (! is_array($entry)
                || ! is_string($entry['disk'] ?? null)
                || ! isset($diskNames[$entry['disk']])
                || ! is_string($entry['path'] ?? null)
                || ! is_string($entry['archive_path'] ?? null)
                || isset($storagePaths[$key])
                || ! is_int($entry['size'] ?? null)
                || $entry['size'] < 0
                || ! $this->isSha256($entry['sha256'] ?? null)) {
                throw ValidationException::withMessages(['backup_file' => 'Metadata storage pada manifest recovery set tidak valid.']);
            }
            $storagePaths[$key] = true;
        }

        $integrity = $manifest['integrity'];
        if (($integrity['algorithm'] ?? null) !== 'HMAC-SHA256'
            || ! is_string($integrity['manifest_sha256'] ?? null)
            || ! is_string($integrity['signature'] ?? null)
            || ! is_string($integrity['key_id'] ?? null)) {
            throw ValidationException::withMessages(['backup_file' => 'Metadata authenticity manifest tidak valid.']);
        }

        unset($manifest['integrity']);
        $canonical = $this->canonicalJson($manifest);
        $digest = hash('sha256', $canonical);
        $signature = hash_hmac('sha256', $canonical, $this->signingKey());
        $keyId = substr(hash('sha256', $this->signingKey()), 0, 16);

        if (! hash_equals($integrity['manifest_sha256'], $digest)
            || ! hash_equals($integrity['signature'], $signature)
            || ! hash_equals($integrity['key_id'], $keyId)) {
            throw ValidationException::withMessages(['backup_file' => 'Recovery set telah dimodifikasi atau ditandatangani dengan key yang tidak dikenal.']);
        }
    }

    private function isSha256(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/', $value) === 1;
    }

    private function verifyZipEntry(ZipArchive $zip, string $entryPath, int $expectedSize, string $expectedHash): void
    {
        $stream = $zip->getStream($entryPath);
        if (! is_resource($stream)) {
            throw ValidationException::withMessages(['backup_file' => "Entry {$entryPath} tidak dapat dibaca."]);
        }

        $hash = hash_init('sha256');
        $size = 0;
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                if ($chunk === false) {
                    throw ValidationException::withMessages(['backup_file' => "Entry {$entryPath} gagal dibaca."]);
                }
                $size += strlen($chunk);
                hash_update($hash, $chunk);
            }
        } finally {
            fclose($stream);
        }

        if ($size !== $expectedSize || ! hash_equals($expectedHash, hash_final($hash))) {
            throw ValidationException::withMessages(['backup_file' => "Checksum entry {$entryPath} tidak valid."]);
        }
    }

    private function waitForActiveDatabaseTransactions(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        $waitSeconds = max(1, (int) config('production.backup.active_transaction_wait_seconds', 30));
        $pollMilliseconds = max(25, (int) config('production.backup.active_transaction_poll_milliseconds', 100));
        $quietMilliseconds = max($pollMilliseconds, (int) config('production.backup.active_transaction_quiet_milliseconds', 500));
        $deadline = microtime(true) + $waitSeconds;
        $quietSince = null;

        do {
            try {
                $row = DB::selectOne(<<<'SQL'
                    SELECT COUNT(*) AS active_transactions
                    FROM information_schema.innodb_trx AS trx
                    INNER JOIN information_schema.processlist AS process
                        ON process.ID = trx.trx_mysql_thread_id
                    WHERE trx.trx_mysql_thread_id != CONNECTION_ID()
                        AND process.DB = DATABASE()
                    SQL);
            } catch (Throwable $exception) {
                throw ValidationException::withMessages([
                    'backup_file' => 'Transaksi aktif tidak dapat diaudit. Restore dibatalkan sebelum mutasi data.',
                ]);
            }

            $activeTransactions = (int) ($row->active_transactions ?? 0);
            if ($activeTransactions === 0) {
                $quietSince ??= microtime(true);
                if ((microtime(true) - $quietSince) * 1000 >= $quietMilliseconds) {
                    return;
                }
            } else {
                $quietSince = null;
            }

            usleep($pollMilliseconds * 1000);
        } while (microtime(true) < $deadline);

        throw ValidationException::withMessages([
            'backup_file' => 'Masih terdapat transaksi aktif saat maintenance. Restore dibatalkan sebelum mutasi data.',
        ]);
    }

    private function deactivateRecoveryMaintenance(string $operationId): void
    {
        $maintenance = app(MaintenanceMode::class);
        if (! $maintenance->active()) {
            return;
        }

        try {
            if (($maintenance->data()['recovery_operation_id'] ?? null) === $operationId) {
                $maintenance->deactivate();
            }
        } catch (Throwable $exception) {
            Log::warning('Maintenance recovery belum dapat dinonaktifkan setelah rekonsiliasi.', [
                'operation_id' => $operationId,
                'exception' => $exception,
            ]);
        }
    }

    private function restoreRecoverySet(
        string $sourcePath,
        ?User $actor,
        AttachmentLifecycleService $attachmentLifecycle
    ): void {
        $operationId = (string) Str::uuid();
        $workDirectory = $this->makeWorkDirectory('restore-'.$operationId);
        $archivePath = $workDirectory.DIRECTORY_SEPARATOR.'recovery-set.zip';
        $journalPath = $workDirectory.DIRECTORY_SEPARATOR.'restore-journal.json';
        $maintenance = app(MaintenanceMode::class);
        $maintenanceActivated = false;
        $operationCreated = false;
        $restoreCommitted = false;
        $identitySynchronized = false;
        $keepMaintenanceActive = false;

        try {
            $this->copyFileStreamed($sourcePath, $archivePath);
            $inspection = $this->inspectRecoverySet($archivePath);
            $manifest = $inspection['manifest'];
            $this->assertSchemaCompatibility($manifest);
            $this->assertRestoreCapacity($manifest, $workDirectory);
            $extracted = $this->extractRecoverySet($archivePath, $manifest, $workDirectory);
            $identitySequences = $this->dryRunDatabase($manifest, $extracted['database']);

            if (Schema::hasTable('database_recovery_operations')) {
                DB::table('database_recovery_operations')->insert([
                    'id' => $operationId,
                    'initiated_by' => $actor?->id,
                    'recovery_set_id' => $manifest['recovery_set_id'],
                    'status' => 'initializing',
                    'journal_path' => $journalPath,
                    'metadata' => json_encode([
                        'archive_checksum' => $inspection['archive_checksum'],
                        'manifest_digest' => $manifest['integrity']['manifest_sha256'],
                    ], JSON_THROW_ON_ERROR),
                    'started_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $operationCreated = true;
            }

            if (! $maintenance->active()) {
                $maintenance->activate([
                    'time' => time(),
                    'retry' => 60,
                    'refresh' => 15,
                    'message' => 'Pemulihan sistem sedang berlangsung.',
                    'recovery_operation_id' => $operationId,
                ]);
                $maintenanceActivated = true;
            }

            $this->waitForActiveDatabaseTransactions();
            $plan = $this->prepareStoragePlan(
                $manifest,
                $extracted['storage'],
                $identitySequences,
                $workDirectory,
                $journalPath
            );

            if ($operationCreated) {
                DB::table('database_recovery_operations')->where('id', $operationId)->update([
                    'status' => 'prepared',
                    'updated_at' => now(),
                ]);
            }

            Schema::disableForeignKeyConstraints();
            try {
                DB::transaction(function () use ($manifest, $extracted, $plan, $operationId, $operationCreated): void {
                    $this->restoreDatabaseTables($manifest, $extracted['database']);
                    $this->validateRestoredDatabase($manifest);
                    $this->swapStorage($plan);
                    $this->validateRestoredStorage($manifest);

                    if ($operationCreated) {
                        DB::table('database_recovery_operations')->where('id', $operationId)->update([
                            'status' => 'data_committed',
                            'updated_at' => now(),
                        ]);
                    }
                }, 1);
            } finally {
                Schema::enableForeignKeyConstraints();
            }
            $restoreCommitted = true;
            $this->applyIdentitySequences($identitySequences);
            $this->validateIdentitySequences($identitySequences);
            $identitySynchronized = true;

            if ($operationCreated) {
                DB::table('database_recovery_operations')->where('id', $operationId)->update([
                    'status' => 'committed',
                    'failure_reason' => null,
                    'updated_at' => now(),
                ]);
            }

            try {
                Log::notice('Recovery set restored successfully.', [
                    'operation_id' => $operationId,
                    'recovery_set_id' => $manifest['recovery_set_id'],
                    'actor_id' => $actor?->id,
                    'database_tables' => count($manifest['database']['tables']),
                    'storage_files' => count($manifest['storage']['files']),
                ]);

                $attachmentLifecycle->reconcile(true);
                $this->deleteRecoveryWorkDirectory($workDirectory);

                if ($operationCreated) {
                    DB::table('database_recovery_operations')->where('id', $operationId)->update([
                        'status' => 'completed',
                        'completed_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            } catch (Throwable $housekeepingException) {
                Log::warning('Recovery set committed; housekeeping will be reconciled later.', [
                    'operation_id' => $operationId,
                    'exception' => $housekeepingException,
                ]);
            }
        } catch (Throwable $exception) {
            if ($restoreCommitted) {
                if (! $identitySynchronized) {
                    $keepMaintenanceActive = $maintenanceActivated;
                    if ($operationCreated && Schema::hasTable('database_recovery_operations')) {
                        try {
                            DB::table('database_recovery_operations')->where('id', $operationId)->update([
                                'status' => 'identity_pending',
                                'failure_reason' => Str::limit($exception->getMessage(), 2000),
                                'completed_at' => null,
                                'updated_at' => now(),
                            ]);
                        } catch (Throwable $operationException) {
                            Log::critical('Status identity recovery tidak dapat diperbarui.', [
                                'operation_id' => $operationId,
                                'exception' => $operationException,
                            ]);
                        }
                    }

                    Log::critical('Data recovery telah committed, tetapi identity sequence belum konsisten.', [
                        'operation_id' => $operationId,
                        'exception' => $exception,
                    ]);

                    throw ValidationException::withMessages([
                        'backup_file' => 'Data telah dipulihkan, tetapi sinkronisasi identity memerlukan rekonsiliasi. Maintenance dipertahankan.',
                    ]);
                }

                Log::warning('Recovery set telah committed meskipun finalisasi respons gagal.', [
                    'operation_id' => $operationId,
                    'exception' => $exception,
                ]);

                return;
            }

            $rollbackFailure = null;
            if (is_file($journalPath)) {
                try {
                    $this->rollbackStoragePlan(isset($plan) ? $plan : $this->readJournal($journalPath));
                    $this->deleteRecoveryWorkDirectory($workDirectory);
                } catch (Throwable $rollbackException) {
                    $rollbackFailure = $rollbackException;
                    Log::critical('Rollback storage recovery set memerlukan tindak lanjut.', [
                        'operation_id' => $operationId,
                        'exception' => $rollbackException,
                    ]);
                }
            } else {
                if (is_dir($workDirectory) && ! File::deleteDirectory($workDirectory)) {
                    Log::warning('Direktori staging restore gagal belum dapat dibersihkan.', [
                        'directory' => $workDirectory,
                    ]);
                }
            }

            if ($operationCreated && Schema::hasTable('database_recovery_operations')) {
                try {
                    DB::table('database_recovery_operations')->where('id', $operationId)->update([
                        'status' => $rollbackFailure === null ? 'rolled_back' : 'recovery_required',
                        'failure_reason' => Str::limit(
                            $rollbackFailure === null
                                ? $exception->getMessage()
                                : $exception->getMessage().' | Rollback: '.$rollbackFailure->getMessage(),
                            2000
                        ),
                        'completed_at' => $rollbackFailure === null ? now() : null,
                        'updated_at' => now(),
                    ]);
                } catch (Throwable $operationException) {
                    Log::critical('Status operasi recovery tidak dapat diperbarui.', [
                        'operation_id' => $operationId,
                        'exception' => $operationException,
                    ]);
                }
            }

            if ($rollbackFailure !== null) {
                throw ValidationException::withMessages([
                    'backup_file' => 'Restore dihentikan dan rollback storage memerlukan tindak lanjut operator. Data journal pemulihan dipertahankan.',
                ]);
            }

            throw $exception;
        } finally {
            if ($maintenanceActivated && ! $keepMaintenanceActive) {
                $maintenance->deactivate();
            }
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return array{database: array<string, string>, storage: array<string, string>}
     */
    private function extractRecoverySet(string $archivePath, array $manifest, string $workDirectory): array
    {
        $zip = new ZipArchive;
        if ($zip->open($archivePath, ZipArchive::RDONLY) !== true) {
            throw ValidationException::withMessages(['backup_file' => 'Recovery set tidak dapat dibuka untuk restore.']);
        }

        $database = [];
        $storage = [];
        try {
            foreach ($manifest['database']['tables'] as $entry) {
                $target = $workDirectory.DIRECTORY_SEPARATOR.'extracted'.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $entry['archive_path']);
                $this->extractZipEntry($zip, $entry['archive_path'], $target, (int) $entry['compressed_size'], (string) $entry['sha256']);
                $database[$entry['name']] = $target;
            }

            foreach ($manifest['storage']['files'] as $entry) {
                $target = $workDirectory.DIRECTORY_SEPARATOR.'extracted'.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $entry['archive_path']);
                $this->extractZipEntry($zip, $entry['archive_path'], $target, (int) $entry['size'], (string) $entry['sha256']);
                $storage[$entry['disk'].'|'.$entry['path']] = $target;
            }
        } finally {
            $zip->close();
        }

        return ['database' => $database, 'storage' => $storage];
    }

    private function extractZipEntry(ZipArchive $zip, string $entryPath, string $targetPath, int $expectedSize, string $expectedHash): void
    {
        File::ensureDirectoryExists(dirname($targetPath));
        $source = $zip->getStream($entryPath);
        $target = fopen($targetPath, 'wb');
        if (! is_resource($source) || ! is_resource($target)) {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($target)) {
                fclose($target);
            }
            throw ValidationException::withMessages(['backup_file' => "Entry {$entryPath} tidak dapat di-stage."]);
        }

        $hash = hash_init('sha256');
        $size = 0;
        try {
            while (! feof($source)) {
                $chunk = fread($source, 1024 * 1024);
                if ($chunk === false || fwrite($target, $chunk) !== strlen($chunk)) {
                    throw ValidationException::withMessages(['backup_file' => "Entry {$entryPath} gagal diekstrak."]);
                }
                $size += strlen($chunk);
                hash_update($hash, $chunk);
            }
        } finally {
            fclose($source);
            fclose($target);
        }

        if ($size !== $expectedSize || ! hash_equals($expectedHash, hash_final($hash))) {
            throw ValidationException::withMessages(['backup_file' => "Entry {$entryPath} berubah saat ekstraksi."]);
        }
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  array<string, string>  $databaseFiles
     * @return list<array{table: string, column: string, next_value: string}>
     */
    private function dryRunDatabase(array $manifest, array $databaseFiles): array
    {
        $identityColumns = $this->identityColumns(array_column($manifest['database']['tables'], 'name'));
        $identitySequences = [];

        foreach ($manifest['database']['tables'] as $entry) {
            $path = $databaseFiles[$entry['name']] ?? null;
            if (! is_string($path)) {
                throw ValidationException::withMessages(['backup_file' => "Snapshot tabel {$entry['name']} tidak ditemukan."]);
            }

            $expectedColumns = array_map(fn (array $column): string => $column['name'], $entry['schema']['columns']);
            sort($expectedColumns, SORT_STRING);
            $identityColumn = $identityColumns[$entry['name']] ?? null;
            $manifestIdentity = $entry['identity'] ?? null;
            if (array_key_exists('identity', $entry)) {
                $manifestColumn = is_array($manifestIdentity) ? ($manifestIdentity['column'] ?? null) : null;
                if ($manifestColumn !== $identityColumn) {
                    throw ValidationException::withMessages([
                        'backup_file' => "Identity tabel {$entry['name']} tidak kompatibel dengan schema aktif.",
                    ]);
                }
            }

            $identityMaximum = '0';
            $rows = 0;
            $handle = gzopen($path, 'rb');
            if ($handle === false) {
                throw ValidationException::withMessages(['backup_file' => "Snapshot tabel {$entry['name']} tidak dapat dibaca."]);
            }

            try {
                while (! gzeof($handle)) {
                    $line = gzgets($handle);
                    if ($line === false) {
                        break;
                    }
                    if (trim($line) === '') {
                        continue;
                    }
                    try {
                        $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                    } catch (Throwable) {
                        throw ValidationException::withMessages(['backup_file' => "Snapshot tabel {$entry['name']} memiliki row JSON yang rusak."]);
                    }
                    if (! is_array($row)) {
                        throw ValidationException::withMessages(['backup_file' => "Snapshot tabel {$entry['name']} memiliki row yang tidak valid."]);
                    }
                    $columns = array_keys($row);
                    sort($columns, SORT_STRING);
                    if ($columns !== $expectedColumns) {
                        throw ValidationException::withMessages(['backup_file' => "Kolom snapshot tabel {$entry['name']} tidak sesuai manifest."]);
                    }
                    if (is_string($identityColumn)) {
                        $identityValue = (string) ($row[$identityColumn] ?? '0');
                        if (! ctype_digit($identityValue)) {
                            throw ValidationException::withMessages([
                                'backup_file' => "Identity snapshot tabel {$entry['name']} tidak valid.",
                            ]);
                        }
                        $identityMaximum = $this->greaterUnsignedDecimal($identityMaximum, $identityValue);
                    }
                    $rows++;
                }
            } finally {
                gzclose($handle);
            }

            if ($rows !== (int) $entry['row_count']) {
                throw ValidationException::withMessages(['backup_file' => "Jumlah row tabel {$entry['name']} tidak sesuai manifest."]);
            }

            if (is_string($identityColumn)) {
                $nextValue = $this->incrementUnsignedDecimal($identityMaximum);
                if (is_array($manifestIdentity)
                    && $this->compareUnsignedDecimal((string) $manifestIdentity['next_value'], $nextValue) !== 0) {
                    throw ValidationException::withMessages([
                        'backup_file' => "Identity snapshot tabel {$entry['name']} tidak sesuai data aktual.",
                    ]);
                }
                $identitySequences[] = [
                    'table' => (string) $entry['name'],
                    'column' => $identityColumn,
                    'next_value' => $nextValue,
                ];
            }
        }

        return $identitySequences;
    }

    /** @param array<string, mixed> $manifest @param array<string, string> $databaseFiles */
    private function restoreDatabaseTables(array $manifest, array $databaseFiles): void
    {
        $entries = $this->restoreEntriesInDependencyOrder($manifest['database']['tables']);
        foreach (array_reverse($entries) as $entry) {
            DB::table($entry['name'])->delete();
        }

        foreach ($entries as $entry) {
            $table = $entry['name'];
            $handle = gzopen($databaseFiles[$table], 'rb');
            if ($handle === false) {
                throw new RuntimeException("Snapshot tabel {$table} tidak dapat dibaca saat restore.");
            }

            $chunk = [];
            $chunkBytes = 0;
            try {
                while (! gzeof($handle)) {
                    $line = gzgets($handle);
                    if ($line === false) {
                        break;
                    }
                    if (trim($line) === '') {
                        continue;
                    }

                    $lineBytes = strlen($line);
                    if ($chunk !== [] && (
                        count($chunk) >= self::DATABASE_RESTORE_CHUNK_SIZE
                        || $chunkBytes + $lineBytes > self::DATABASE_RESTORE_CHUNK_BYTES
                    )) {
                        DB::table($table)->insert($chunk);
                        $chunk = [];
                        $chunkBytes = 0;
                    }

                    $chunk[] = $this->denormalizeRow(json_decode($line, true, 512, JSON_THROW_ON_ERROR));
                    $chunkBytes += $lineBytes;
                    if (
                        count($chunk) >= self::DATABASE_RESTORE_CHUNK_SIZE
                        || $chunkBytes >= self::DATABASE_RESTORE_CHUNK_BYTES
                    ) {
                        DB::table($table)->insert($chunk);
                        $chunk = [];
                        $chunkBytes = 0;
                    }
                }
                if ($chunk !== []) {
                    DB::table($table)->insert($chunk);
                }
            } finally {
                gzclose($handle);
            }

            if (DB::table($table)->count() !== (int) $entry['row_count']) {
                throw new RuntimeException("Rekonsiliasi jumlah row tabel {$table} gagal.");
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    private function restoreEntriesInDependencyOrder(array $entries): array
    {
        $byName = [];
        $dependencies = [];
        foreach ($entries as $entry) {
            $table = (string) $entry['name'];
            $byName[$table] = $entry;
            $dependencies[$table] = [];
        }

        foreach ($entries as $entry) {
            $table = (string) $entry['name'];
            foreach ($entry['schema']['foreign_keys'] ?? [] as $foreignKey) {
                $parent = $foreignKey['foreign_table'] ?? null;
                if (is_string($parent) && $parent !== $table && isset($byName[$parent])) {
                    $dependencies[$table][$parent] = true;
                }
            }
        }

        $ordered = [];
        while ($byName !== []) {
            $ready = array_keys(array_filter(
                $dependencies,
                fn (array $parents, string $table): bool => isset($byName[$table])
                    && array_filter(array_keys($parents), fn (string $parent): bool => isset($byName[$parent])) === [],
                ARRAY_FILTER_USE_BOTH
            ));
            sort($ready, SORT_STRING);

            if ($ready === []) {
                $ready = array_keys($byName);
                sort($ready, SORT_STRING);
            }

            foreach ($ready as $table) {
                $ordered[] = $byName[$table];
                unset($byName[$table]);
            }
        }

        return $ordered;
    }

    /** @param array<string, mixed> $manifest */
    private function validateRestoredDatabase(array $manifest): void
    {
        $this->withUnbufferedMysqlQueries(function () use ($manifest): void {
            foreach ($manifest['database']['tables'] as $entry) {
                $rows = 0;
                $rowFingerprint = $this->newRowFingerprint();
                $identityColumn = is_array($entry['identity'] ?? null)
                    ? ($entry['identity']['column'] ?? null)
                    : null;
                foreach ($this->databaseRows(
                    (string) $entry['name'],
                    (array) $entry['schema'],
                    is_string($identityColumn) ? $identityColumn : null
                ) as $row) {
                    $line = json_encode(
                        $this->normalizeRow((array) $row),
                        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                    )."\n";
                    $this->updateRowFingerprint($rowFingerprint, $line);
                    $rows++;
                }

                $actualFingerprint = $this->finalizeRowFingerprint($rowFingerprint);
                if ($rows !== (int) $entry['row_count'] || ! hash_equals((string) $entry['row_fingerprint'], $actualFingerprint)) {
                    throw new RuntimeException("Validasi post-restore tabel {$entry['name']} gagal.");
                }
            }
        });
    }

    /** @param array<string, mixed> $schema @return list<string> */
    private function databaseOrderColumns(array $schema): array
    {
        foreach ([true, false] as $primaryPass) {
            foreach ($schema['indexes'] as $index) {
                if (($index['primary'] ?? false) !== $primaryPass
                    || ($primaryPass === false && ! ($index['unique'] ?? false))) {
                    continue;
                }
                $columns = array_values(array_filter(
                    $index['columns'] ?? [],
                    fn (mixed $column): bool => is_string($column) && $column !== ''
                ));
                if ($columns !== []) {
                    return $columns;
                }
            }
        }

        return array_values(array_filter(
            array_column($schema['columns'] ?? [], 'name'),
            fn (mixed $column): bool => is_string($column) && $column !== ''
        ));
    }

    /** @param array<string, mixed> $schema */
    private function databaseRows(
        string $table,
        array $schema,
        ?string $identityColumn
    ): LazyCollection {
        $query = DB::table($table)->useWritePdo();
        $chunkSize = $table === 'batch_lifecycle_snapshots'
            ? self::LARGE_PAYLOAD_STREAM_CHUNK_SIZE
            : self::DATABASE_STREAM_CHUNK_SIZE;

        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            foreach ($this->databaseOrderColumns($schema) as $orderColumn) {
                $query->orderBy($orderColumn);
            }

            return $query->cursor();
        }

        if (is_string($identityColumn) && $identityColumn !== '') {
            return $query->lazyById($chunkSize, $identityColumn, $identityColumn);
        }

        foreach ($this->databaseOrderColumns($schema) as $orderColumn) {
            $query->orderBy($orderColumn);
        }

        return $query->lazy($chunkSize);
    }

    private function withUnbufferedMysqlQueries(callable $callback): mixed
    {
        $connection = DB::connection();
        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $callback();
        }

        $pdo = $connection->getPdo();
        $previous = $pdo->getAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);

        try {
            return $callback();
        } finally {
            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $previous);
        }
    }

    /** @return array{xor: string, sum: string, count: int} */
    private function newRowFingerprint(): array
    {
        return [
            'xor' => str_repeat("\0", 32),
            'sum' => str_repeat("\0", 32),
            'count' => 0,
        ];
    }

    /** @param array{xor: string, sum: string, count: int} $fingerprint */
    private function updateRowFingerprint(array &$fingerprint, string $line): void
    {
        $digest = hash('sha256', $line, true);
        $fingerprint['xor'] = $fingerprint['xor'] ^ $digest;
        $carry = 0;
        for ($index = 31; $index >= 0; $index--) {
            $total = ord($fingerprint['sum'][$index]) + ord($digest[$index]) + $carry;
            $fingerprint['sum'][$index] = chr($total & 0xFF);
            $carry = $total >> 8;
        }
        $fingerprint['count']++;
    }

    /** @param array{xor: string, sum: string, count: int} $fingerprint */
    private function finalizeRowFingerprint(array $fingerprint): string
    {
        return hash('sha256', $fingerprint['xor'].$fingerprint['sum'].':'.$fingerprint['count']);
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  array<string, string>  $storageFiles
     * @param  list<array{table: string, column: string, next_value: string}>  $identitySequences
     * @return array<string, mixed>
     */
    private function prepareStoragePlan(
        array $manifest,
        array $storageFiles,
        array $identitySequences,
        string $workDirectory,
        string $journalPath
    ): array {
        $plan = [
            'version' => 1,
            'created_at' => now()->toISOString(),
            'work_directory' => $workDirectory,
            'identity_sequences' => $identitySequences,
            'disks' => [],
        ];

        foreach ($manifest['storage']['disks'] as $diskName) {
            if (config("filesystems.disks.{$diskName}.driver") !== 'local') {
                throw ValidationException::withMessages(['backup_file' => "Restore atomic untuk disk {$diskName} memerlukan local filesystem driver."]);
            }

            $disk = Storage::disk($diskName);
            $current = [];
            $paths = $disk->allFiles();
            sort($paths, SORT_STRING);
            foreach ($paths as $path) {
                $path = $this->normalizeRelativePath($path);
                if ($this->excludedStoragePath($diskName, $path)) {
                    continue;
                }
                $current[] = [
                    'path' => $path,
                    'source' => $disk->path($path),
                    'rollback' => $workDirectory.DIRECTORY_SEPARATOR.'rollback-storage'.DIRECTORY_SEPARATOR.$diskName.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path),
                ];
            }

            $incoming = [];
            foreach ($manifest['storage']['files'] as $entry) {
                if ($entry['disk'] !== $diskName) {
                    continue;
                }
                $key = $diskName.'|'.$entry['path'];
                $existing = collect($current)->firstWhere('path', $entry['path']);
                $incoming[] = [
                    'path' => $entry['path'],
                    'staged' => $storageFiles[$key],
                    'destination' => $disk->path($entry['path']),
                    'existed' => $existing !== null,
                    'rollback' => $existing['rollback'] ?? null,
                    'sha256' => $entry['sha256'],
                    'size' => $entry['size'],
                ];
            }

            $plan['disks'][$diskName] = ['current' => $current, 'incoming' => $incoming];
        }

        $this->writeJournal($journalPath, $plan);

        return $plan;
    }

    /** @param array<string, mixed> $plan */
    private function swapStorage(array $plan): void
    {
        foreach ($plan['disks'] as $diskPlan) {
            foreach ($diskPlan['current'] as $file) {
                if (! is_file($file['source'])) {
                    throw new RuntimeException("File aktif {$file['path']} berubah saat restore berlangsung.");
                }
                File::ensureDirectoryExists(dirname($file['rollback']));
                $this->moveFile($file['source'], $file['rollback']);
            }

            foreach ($diskPlan['incoming'] as $file) {
                File::ensureDirectoryExists(dirname($file['destination']));
                $this->moveFile($file['staged'], $file['destination']);
                $hash = hash_file('sha256', $file['destination']);
                $size = filesize($file['destination']);
                if (! is_string($hash) || ! is_int($size) || $size !== (int) $file['size'] || ! hash_equals($file['sha256'], $hash)) {
                    throw new RuntimeException("File restore {$file['path']} gagal diverifikasi setelah publish.");
                }
            }
        }
    }

    /** @param array<string, mixed> $plan */
    private function rollbackStoragePlan(array $plan): void
    {
        foreach (array_reverse($plan['disks'], true) as $diskPlan) {
            foreach (array_reverse($diskPlan['incoming']) as $file) {
                $published = ! is_file($file['staged'])
                    || ! ($file['existed'] ?? true)
                    || (is_string($file['rollback'] ?? null) && is_file($file['rollback']));

                if ($published && is_file($file['destination']) && ! @unlink($file['destination'])) {
                    throw new RuntimeException("File restore {$file['path']} tidak dapat dibatalkan.");
                }
            }

            foreach (array_reverse($diskPlan['current']) as $file) {
                if (! is_file($file['rollback'])) {
                    continue;
                }
                File::ensureDirectoryExists(dirname($file['source']));
                $this->moveFile($file['rollback'], $file['source']);
            }
        }
    }

    /** @param array<string, mixed> $manifest */
    private function validateRestoredStorage(array $manifest): void
    {
        foreach ($manifest['storage']['disks'] as $diskName) {
            $disk = Storage::disk($diskName);
            $expected = collect($manifest['storage']['files'])
                ->where('disk', $diskName)
                ->pluck('path')
                ->sort()
                ->values()
                ->all();
            $actual = collect($disk->allFiles())
                ->map(fn (string $path): string => $this->normalizeRelativePath($path))
                ->reject(fn (string $path): bool => $this->excludedStoragePath($diskName, $path))
                ->sort()
                ->values()
                ->all();

            if ($actual !== $expected) {
                throw new RuntimeException("Daftar file post-restore disk {$diskName} tidak sesuai manifest.");
            }

            foreach ($manifest['storage']['files'] as $entry) {
                if ($entry['disk'] !== $diskName) {
                    continue;
                }
                $path = $disk->path($entry['path']);
                $hash = hash_file('sha256', $path);
                $size = filesize($path);
                if (! is_string($hash) || ! is_int($size)
                    || $size !== (int) $entry['size']
                    || ! hash_equals((string) $entry['sha256'], $hash)) {
                    throw new RuntimeException("Validasi post-restore file {$diskName}:{$entry['path']} gagal.");
                }
            }
        }
    }

    /** @param array<string, mixed> $manifest */
    private function assertSchemaCompatibility(array $manifest): void
    {
        $tables = $this->tableNames();
        $schemas = $this->schemaDescriptors($tables);
        $fingerprint = hash('sha256', $this->canonicalJson($schemas));
        if (! hash_equals((string) $manifest['database']['schema_fingerprint'], $fingerprint)) {
            throw ValidationException::withMessages([
                'backup_file' => 'Schema database tidak kompatibel dengan recovery set. Jalankan restore pada versi aplikasi dan migration yang sama.',
            ]);
        }
    }

    /** @param array<string, mixed> $manifest */
    private function assertRestoreCapacity(array $manifest, string $workDirectory): void
    {
        $required = 0;
        foreach ($manifest['database']['tables'] as $entry) {
            $required += (int) $entry['compressed_size'];
        }
        foreach ($manifest['storage']['files'] as $entry) {
            $required += (int) $entry['size'];
        }

        $free = disk_free_space($workDirectory);
        $reserve = 16 * 1024 * 1024;
        if (is_float($free) && $free < $required + $reserve) {
            throw ValidationException::withMessages([
                'backup_file' => 'Kapasitas staging tidak mencukupi untuk restore yang aman.',
            ]);
        }
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, array<string, mixed>>
     */
    private function schemaDescriptors(array $tables): array
    {
        $schemas = [];
        foreach ($tables as $table) {
            $rawColumns = Schema::getColumns($table);
            $identityColumns = array_values(array_filter(
                $rawColumns,
                static fn (array $column): bool => (bool) ($column['auto_increment'] ?? false)
            ));
            if (count($identityColumns) > 1) {
                throw new RuntimeException("Tabel {$table} memiliki lebih dari satu identity column.");
            }
            $this->identityColumnCache[$table] = $identityColumns === []
                ? null
                : (string) $identityColumns[0]['name'];

            $columns = array_map(static fn (array $column): array => [
                'name' => (string) $column['name'],
                'type' => (string) ($column['type_name'] ?? $column['type'] ?? ''),
                'nullable' => (bool) ($column['nullable'] ?? false),
            ], $rawColumns);

            $indexes = array_map(static fn (array $index): array => [
                'name' => (string) $index['name'],
                'columns' => array_values($index['columns'] ?? []),
                'unique' => (bool) ($index['unique'] ?? false),
                'primary' => (bool) ($index['primary'] ?? false),
            ], Schema::getIndexes($table));
            usort($indexes, static fn (array $left, array $right): int => strcmp($left['name'], $right['name']));

            $foreignKeys = array_map(static fn (array $foreignKey): array => [
                'name' => (string) $foreignKey['name'],
                'columns' => array_values($foreignKey['columns'] ?? []),
                'foreign_table' => (string) $foreignKey['foreign_table'],
                'foreign_columns' => array_values($foreignKey['foreign_columns'] ?? []),
                'on_update' => (string) ($foreignKey['on_update'] ?? ''),
                'on_delete' => (string) ($foreignKey['on_delete'] ?? ''),
            ], Schema::getForeignKeys($table));
            usort($foreignKeys, static fn (array $left, array $right): int => strcmp($left['name'], $right['name']));

            $schemas[$table] = [
                'columns' => array_values($columns),
                'indexes' => array_values($indexes),
                'foreign_keys' => array_values($foreignKeys),
            ];
        }

        ksort($schemas, SORT_STRING);

        return $schemas;
    }

    /** @param list<string> $tables @return array<string, string> */
    private function identityColumns(array $tables): array
    {
        $identities = [];
        foreach ($tables as $table) {
            if (array_key_exists($table, $this->identityColumnCache)) {
                if (is_string($this->identityColumnCache[$table])) {
                    $identities[$table] = $this->identityColumnCache[$table];
                }

                continue;
            }

            $columns = array_values(array_filter(
                Schema::getColumns($table),
                static fn (array $column): bool => (bool) ($column['auto_increment'] ?? false)
            ));
            if (count($columns) > 1) {
                throw new RuntimeException("Tabel {$table} memiliki lebih dari satu identity column.");
            }
            $this->identityColumnCache[$table] = $columns === [] ? null : (string) $columns[0]['name'];
            if (is_string($this->identityColumnCache[$table])) {
                $identities[$table] = $this->identityColumnCache[$table];
            }
        }

        return $identities;
    }

    /** @param list<array{table: string, column: string, next_value: string}> $sequences */
    private function applyIdentitySequences(array $sequences): void
    {
        $driver = DB::connection()->getDriverName();
        foreach ($sequences as $sequence) {
            if (! is_array($sequence) || ! is_string($sequence['table'] ?? null)) {
                throw new RuntimeException('Identity plan restore tidak valid.');
            }
        }
        $expectedColumns = $this->identityColumns(array_column($sequences, 'table'));

        foreach ($sequences as $sequence) {
            $this->validateIdentitySequenceEntry($sequence, $expectedColumns);
            $current = $this->currentIdentityNextValue($sequence['table']);
            if ($this->compareUnsignedDecimal($current, $sequence['next_value']) === 0) {
                continue;
            }

            if (in_array($driver, ['mysql', 'mariadb'], true)) {
                $table = DB::connection()->getQueryGrammar()->wrapTable($sequence['table']);
                DB::statement("ALTER TABLE {$table} AUTO_INCREMENT = {$sequence['next_value']}");
                if ($this->compareUnsignedDecimal(
                    $this->currentIdentityNextValue($sequence['table']),
                    $sequence['next_value']
                ) !== 0) {
                    DB::statement("ALTER TABLE {$table} FORCE, AUTO_INCREMENT = {$sequence['next_value']}");
                }

                continue;
            }

            if ($driver === 'sqlite') {
                DB::table('sqlite_sequence')->where('name', $sequence['table'])->delete();
                $value = $this->decrementUnsignedDecimal($sequence['next_value']);
                if ($value !== '0') {
                    DB::table('sqlite_sequence')->insert([
                        'name' => $sequence['table'],
                        'seq' => $value,
                    ]);
                }

                continue;
            }

            throw new RuntimeException("Sinkronisasi identity belum mendukung driver {$driver}.");
        }
    }

    /** @param list<array{table: string, column: string, next_value: string}> $sequences */
    private function validateIdentitySequences(array $sequences): void
    {
        foreach ($sequences as $sequence) {
            if (! is_array($sequence) || ! is_string($sequence['table'] ?? null)) {
                throw new RuntimeException('Identity plan restore tidak valid.');
            }
        }
        $expectedColumns = $this->identityColumns(array_column($sequences, 'table'));

        foreach ($sequences as $sequence) {
            $this->validateIdentitySequenceEntry($sequence, $expectedColumns);
            $maximum = DB::table($sequence['table'])->max($sequence['column']);
            $expected = $this->incrementUnsignedDecimal($maximum === null ? '0' : (string) $maximum);
            $actual = $this->currentIdentityNextValue($sequence['table']);
            if ($this->compareUnsignedDecimal($expected, $sequence['next_value']) !== 0
                || $this->compareUnsignedDecimal($actual, $sequence['next_value']) !== 0) {
                throw new RuntimeException(
                    "Identity sequence tabel {$sequence['table']} tidak sinkron: plan {$sequence['next_value']}, data {$expected}, database {$actual}."
                );
            }
        }
    }

    /**
     * @param  array{table: string, column: string, next_value: string}  $sequence
     * @param  array<string, string>  $expectedColumns
     */
    private function validateIdentitySequenceEntry(array $sequence, array $expectedColumns): void
    {
        if (! is_string($sequence['table'] ?? null)
            || ! is_string($sequence['column'] ?? null)
            || ! is_string($sequence['next_value'] ?? null)
            || ! isset($expectedColumns[$sequence['table']])
            || $expectedColumns[$sequence['table']] !== $sequence['column']
            || ! ctype_digit($sequence['next_value'])
            || $this->compareUnsignedDecimal($sequence['next_value'], '1') < 0) {
            throw new RuntimeException("Identity plan tabel {$sequence['table']} tidak valid.");
        }
    }

    private function currentIdentityNextValue(string $table): string
    {
        $driver = DB::connection()->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if ($driver === 'mysql' && ! $this->identityMetadataFreshnessConfigured) {
                DB::statement('SET SESSION information_schema_stats_expiry = 0');
                $this->identityMetadataFreshnessConfigured = true;
            }
            $row = DB::selectOne(
                'SELECT AUTO_INCREMENT AS next_value FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            );
            if (! is_object($row)) {
                throw new RuntimeException("Metadata identity tabel {$table} tidak ditemukan.");
            }

            $value = $row->next_value ?? 1;

            return (string) $value;
        }

        if ($driver === 'sqlite') {
            $value = DB::table('sqlite_sequence')->where('name', $table)->value('seq');

            return $this->incrementUnsignedDecimal($value === null ? '0' : (string) $value);
        }

        throw new RuntimeException("Metadata identity belum mendukung driver {$driver}.");
    }

    private function compareUnsignedDecimal(string $left, string $right): int
    {
        $left = ltrim($left, '0');
        $right = ltrim($right, '0');
        $left = $left === '' ? '0' : $left;
        $right = $right === '' ? '0' : $right;

        return strlen($left) <=> strlen($right) ?: strcmp($left, $right);
    }

    private function greaterUnsignedDecimal(string $left, string $right): string
    {
        return $this->compareUnsignedDecimal($left, $right) >= 0 ? $left : $right;
    }

    private function incrementUnsignedDecimal(string $value): string
    {
        if (! ctype_digit($value)) {
            throw new RuntimeException('Nilai identity bukan unsigned decimal yang valid.');
        }

        $digits = str_split(ltrim($value, '0') ?: '0');
        $carry = 1;
        for ($index = count($digits) - 1; $index >= 0 && $carry === 1; $index--) {
            $next = ((int) $digits[$index]) + $carry;
            $digits[$index] = (string) ($next % 10);
            $carry = intdiv($next, 10);
        }
        if ($carry === 1) {
            array_unshift($digits, '1');
        }

        return implode('', $digits);
    }

    private function decrementUnsignedDecimal(string $value): string
    {
        if (! ctype_digit($value) || $this->compareUnsignedDecimal($value, '1') < 0) {
            throw new RuntimeException('Nilai identity tidak dapat dikurangi.');
        }

        $digits = str_split(ltrim($value, '0') ?: '0');
        for ($index = count($digits) - 1; $index >= 0; $index--) {
            if ($digits[$index] !== '0') {
                $digits[$index] = (string) (((int) $digits[$index]) - 1);
                break;
            }
            $digits[$index] = '9';
        }

        return ltrim(implode('', $digits), '0') ?: '0';
    }

    /** @return list<string> */
    private function tableNames(): array
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            $tables = collect(DB::select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%'"))
                ->pluck('name')
                ->all();
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $tables = collect(DB::select('SHOW TABLES'))
                ->map(fn (object $row): string => array_values((array) $row)[0])
                ->all();
        } else {
            throw ValidationException::withMessages(['backup' => "Recovery set belum mendukung driver {$driver}."]);
        }

        $tables = array_values(array_filter($tables, fn (string $table): bool => ! in_array($table, $this->excludedTables, true)));
        sort($tables, SORT_STRING);

        return $tables;
    }

    /** @return list<string> */
    private function storageDisks(): array
    {
        $disks = array_values(array_unique(array_filter(
            config('production.backup.storage_disks', ['local', 'public']),
            fn (mixed $disk): bool => is_string($disk) && $disk !== ''
        )));
        if ($disks === []) {
            throw ValidationException::withMessages(['backup' => 'Minimal satu storage disk harus masuk recovery set.']);
        }

        foreach ($disks as $disk) {
            if (config("filesystems.disks.{$disk}") === null) {
                throw ValidationException::withMessages(['backup' => "Storage disk {$disk} tidak terdaftar."]);
            }
        }

        return $disks;
    }

    /** @param array<string, mixed> $core @return array<string, mixed> */
    private function signManifest(array $core): array
    {
        $canonical = $this->canonicalJson($core);
        $key = $this->signingKey();
        $core['integrity'] = [
            'algorithm' => 'HMAC-SHA256',
            'manifest_sha256' => hash('sha256', $canonical),
            'signature' => hash_hmac('sha256', $canonical, $key),
            'key_id' => substr(hash('sha256', $key), 0, 16),
        ];

        return $core;
    }

    private function signingKey(): string
    {
        $configured = config('production.backup.signing_key');
        $key = is_string($configured) && trim($configured) !== '' ? trim($configured) : (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if (! is_string($decoded)) {
                throw new RuntimeException('Backup signing key base64 tidak valid.');
            }
            $key = $decoded;
        }

        if (strlen($key) < 32) {
            throw new RuntimeException('Backup signing key minimal 32 byte.');
        }

        return $key;
    }

    private function canonicalJson(mixed $value): string
    {
        return json_encode(
            $this->canonicalize($value),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function normalizeRow(array $row): array
    {
        foreach ($row as $column => $value) {
            if (is_string($value) && ! mb_check_encoding($value, 'UTF-8')) {
                $row[$column] = ['__recovery_binary_base64' => base64_encode($value)];
            }
        }

        return $row;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function denormalizeRow(array $row): array
    {
        foreach ($row as $column => $value) {
            if (is_array($value) && array_keys($value) === ['__recovery_binary_base64']) {
                $decoded = base64_decode((string) $value['__recovery_binary_base64'], true);
                if (! is_string($decoded)) {
                    throw new RuntimeException("Nilai binary kolom {$column} tidak valid.");
                }
                $row[$column] = $decoded;
            }
        }

        return $row;
    }

    /** @param array<string, mixed> $entry @return array<string, mixed> */
    private function withoutInternalFields(array $entry): array
    {
        return array_filter($entry, static fn (string $key): bool => ! str_starts_with($key, '_'), ARRAY_FILTER_USE_KEY);
    }

    private function normalizeRelativePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, "\0")) {
            throw new RuntimeException('Storage path tidak valid.');
        }
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new RuntimeException('Storage path traversal ditolak.');
            }
        }

        return $path;
    }

    private function validatedArchivePath(string $path): string
    {
        return $this->normalizeRelativePath($path);
    }

    private function excludedStoragePath(string $disk, string $path): bool
    {
        if ($path === 'health' || str_starts_with($path, 'health/')
            || $path === '.recovery' || str_starts_with($path, '.recovery/')) {
            return true;
        }

        return $disk === 'local' && (str_starts_with($path, 'backups/') || $path === 'backups');
    }

    private function makeWorkDirectory(string $name): string
    {
        $directory = storage_path(self::WORK_ROOT.DIRECTORY_SEPARATOR.$name);
        File::ensureDirectoryExists($directory);

        return $directory;
    }

    private function cleanupOrphanedRecoveryWorkDirectories(): int
    {
        $root = storage_path(self::WORK_ROOT);
        if (! is_dir($root)) {
            return 0;
        }

        $preserved = [];
        if (Schema::hasTable('database_recovery_operations')) {
            $journalPaths = DB::table('database_recovery_operations')
                ->whereNotIn('status', ['completed', 'rolled_back'])
                ->pluck('journal_path');
            foreach ($journalPaths as $journalPath) {
                if (is_string($journalPath) && $journalPath !== '') {
                    $preserved[$this->normalizeAbsolutePath(dirname($journalPath))] = true;
                }
            }
        }

        $deleted = 0;
        foreach (File::directories($root) as $directory) {
            if (isset($preserved[$this->normalizeAbsolutePath($directory)])) {
                continue;
            }
            if (! File::deleteDirectory($directory)) {
                throw new RuntimeException("Direktori recovery orphan {$directory} tidak dapat dibersihkan.");
            }
            $deleted++;
        }

        return $deleted;
    }

    private function normalizeAbsolutePath(string $path): string
    {
        return strtolower(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, rtrim($path, '/\\')));
    }

    private function deleteRecoveryWorkDirectory(string $directory): void
    {
        $root = $this->normalizeAbsolutePath(storage_path(self::WORK_ROOT));
        $normalizedRoot = $root.DIRECTORY_SEPARATOR;
        $normalizedDirectory = $this->normalizeAbsolutePath($directory);
        if ($normalizedDirectory === $root
            || ! str_starts_with($normalizedDirectory.DIRECTORY_SEPARATOR, $normalizedRoot)) {
            throw new RuntimeException('Direktori kerja recovery berada di luar recovery root.');
        }
        if (is_dir($directory) && ! File::deleteDirectory($directory)) {
            throw new RuntimeException("Direktori kerja recovery {$directory} belum dapat dibersihkan.");
        }
    }

    private function copyFileStreamed(string $sourcePath, string $targetPath): void
    {
        File::ensureDirectoryExists(dirname($targetPath));
        $source = fopen($sourcePath, 'rb');
        $target = fopen($targetPath, 'xb');
        if (! is_resource($source) || ! is_resource($target)) {
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($target)) {
                fclose($target);
            }
            throw new RuntimeException('File recovery set tidak dapat di-stage.');
        }
        try {
            if (stream_copy_to_stream($source, $target) === false) {
                throw new RuntimeException('File recovery set gagal disalin ke staging.');
            }
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    private function moveFile(string $source, string $destination): void
    {
        if (@rename($source, $destination)) {
            return;
        }

        $this->copyFileStreamed($source, $destination);
        if (! @unlink($source)) {
            @unlink($destination);
            throw new RuntimeException("File {$source} tidak dapat dipindahkan secara aman.");
        }
    }

    /** @param array<string, mixed> $plan */
    private function writeJournal(string $path, array $plan): void
    {
        File::ensureDirectoryExists(dirname($path));
        $temporary = $path.'.tmp';
        $json = json_encode($plan, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($temporary, $json, LOCK_EX) === false || ! @rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException('Restore journal tidak dapat ditulis.');
        }
    }

    /** @return array<string, mixed> */
    private function readJournal(string $path): array
    {
        try {
            $plan = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new RuntimeException('Restore journal rusak dan memerlukan review manual.');
        }
        if (! is_array($plan)
            || ($plan['version'] ?? null) !== 1
            || ! is_array($plan['disks'] ?? null)
            || ! is_array($plan['identity_sequences'] ?? [])) {
            throw new RuntimeException('Restore journal tidak valid.');
        }
        foreach ($plan['identity_sequences'] ?? [] as $sequence) {
            if (! is_array($sequence)) {
                throw new RuntimeException('Restore journal memiliki identity plan yang tidak valid.');
            }
        }

        return $plan;
    }

    private function isZipFile(string $path): bool
    {
        $handle = fopen($path, 'rb');
        if (! is_resource($handle)) {
            return false;
        }
        try {
            $signature = fread($handle, 4);
        } finally {
            fclose($handle);
        }

        return in_array($signature, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true);
    }

    private function restoreLegacyBackup(string $path, ?User $actor, string $originalName): void
    {
        $record = DatabaseBackup::query()->where('file_name', $originalName)->latest('id')->first();
        if (! $record instanceof DatabaseBackup || ! $this->verifyLegacyBackup($path, $record)) {
            throw ValidationException::withMessages([
                'backup_file' => 'Backup format lama hanya dapat dipulihkan jika checksum record original masih tersedia.',
            ]);
        }

        try {
            $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw ValidationException::withMessages(['backup_file' => 'Backup JSON lama tidak valid.']);
        }
        if (! $this->verifyLegacyPayload($payload)) {
            throw ValidationException::withMessages(['backup_file' => 'Backup JSON lama tidak valid.']);
        }

        $operationId = (string) Str::uuid();
        $recoverySetId = (string) Str::uuid();
        $workDirectory = $this->makeWorkDirectory('restore-'.$operationId);
        $journalPath = $workDirectory.DIRECTORY_SEPARATOR.'restore-journal.json';
        $maintenance = app(MaintenanceMode::class);
        $maintenanceActivated = false;
        $operationCreated = false;
        $restoreCommitted = false;
        $identitySynchronized = false;
        $keepMaintenanceActive = false;

        try {
            $identitySequences = $this->legacyIdentitySequences($payload['tables']);
            if (Schema::hasTable('database_recovery_operations')) {
                DB::table('database_recovery_operations')->insert([
                    'id' => $operationId,
                    'initiated_by' => $actor?->id,
                    'recovery_set_id' => $recoverySetId,
                    'status' => 'initializing',
                    'journal_path' => $journalPath,
                    'metadata' => json_encode([
                        'legacy_backup_id' => $record->id,
                        'legacy_file_name' => $originalName,
                    ], JSON_THROW_ON_ERROR),
                    'started_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $operationCreated = true;
            }

            $this->writeJournal($journalPath, [
                'version' => 1,
                'created_at' => now()->toISOString(),
                'work_directory' => $workDirectory,
                'identity_sequences' => $identitySequences,
                'disks' => [],
            ]);
            if ($operationCreated) {
                DB::table('database_recovery_operations')->where('id', $operationId)->update([
                    'status' => 'prepared',
                    'updated_at' => now(),
                ]);
            }

            if (! $maintenance->active()) {
                $maintenance->activate([
                    'time' => time(),
                    'retry' => 60,
                    'refresh' => 15,
                    'message' => 'Pemulihan sistem sedang berlangsung.',
                    'recovery_operation_id' => $operationId,
                ]);
                $maintenanceActivated = true;
            }

            $this->waitForActiveDatabaseTransactions();
            Schema::disableForeignKeyConstraints();
            try {
                DB::transaction(function () use ($payload, $operationCreated, $operationId): void {
                    foreach ($payload['tables'] as $table => $rows) {
                        if (! is_string($table) || in_array($table, $this->excludedTables, true) || ! Schema::hasTable($table)) {
                            continue;
                        }
                        DB::table($table)->delete();
                        foreach (array_chunk($rows, 250) as $chunk) {
                            if ($chunk !== []) {
                                DB::table($table)->insert(array_map(fn (mixed $row): array => (array) $row, $chunk));
                            }
                        }
                    }

                    if ($operationCreated) {
                        DB::table('database_recovery_operations')->where('id', $operationId)->update([
                            'status' => 'data_committed',
                            'updated_at' => now(),
                        ]);
                    }
                });
            } finally {
                Schema::enableForeignKeyConstraints();
            }
            $restoreCommitted = true;

            $this->applyIdentitySequences($identitySequences);
            $this->validateIdentitySequences($identitySequences);
            $identitySynchronized = true;

            if ($operationCreated) {
                DB::table('database_recovery_operations')->where('id', $operationId)->update([
                    'status' => 'committed',
                    'failure_reason' => null,
                    'updated_at' => now(),
                ]);
            }

            $this->deleteRecoveryWorkDirectory($workDirectory);
            if ($operationCreated) {
                DB::table('database_recovery_operations')->where('id', $operationId)->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } catch (Throwable $exception) {
            if ($restoreCommitted) {
                if (! $identitySynchronized) {
                    $keepMaintenanceActive = $maintenanceActivated;
                    if ($operationCreated && Schema::hasTable('database_recovery_operations')) {
                        DB::table('database_recovery_operations')->where('id', $operationId)->update([
                            'status' => 'identity_pending',
                            'failure_reason' => Str::limit($exception->getMessage(), 2000),
                            'completed_at' => null,
                            'updated_at' => now(),
                        ]);
                    }

                    throw ValidationException::withMessages([
                        'backup_file' => 'Data backup lama telah dipulihkan, tetapi sinkronisasi identity memerlukan rekonsiliasi. Maintenance dipertahankan.',
                    ]);
                }

                Log::warning('Backup lama telah committed meskipun finalisasi housekeeping tertunda.', [
                    'operation_id' => $operationId,
                    'exception' => $exception,
                ]);

                return;
            }

            if (is_dir($workDirectory) && ! File::deleteDirectory($workDirectory)) {
                Log::warning('Direktori staging restore backup lama belum dapat dibersihkan.', [
                    'directory' => $workDirectory,
                ]);
            }
            if ($operationCreated && Schema::hasTable('database_recovery_operations')) {
                DB::table('database_recovery_operations')->where('id', $operationId)->update([
                    'status' => 'rolled_back',
                    'failure_reason' => Str::limit($exception->getMessage(), 2000),
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            throw $exception;
        } finally {
            if ($maintenanceActivated && ! $keepMaintenanceActive) {
                $maintenance->deactivate();
            }
        }

        Log::warning('Legacy database-only backup restored.', [
            'backup_id' => $record->id,
            'actor_id' => $actor?->id,
        ]);
    }

    /**
     * @param  array<string, list<mixed>>  $tables
     * @return list<array{table: string, column: string, next_value: string}>
     */
    private function legacyIdentitySequences(array $tables): array
    {
        $tableNames = array_values(array_filter(
            array_keys($tables),
            fn (mixed $table): bool => is_string($table)
                && ! in_array($table, $this->excludedTables, true)
                && Schema::hasTable($table)
        ));
        $identityColumns = $this->identityColumns($tableNames);
        $sequences = [];

        foreach ($identityColumns as $table => $column) {
            $maximum = '0';
            foreach ($tables[$table] as $row) {
                $values = (array) $row;
                $value = (string) ($values[$column] ?? '0');
                if (! ctype_digit($value)) {
                    throw ValidationException::withMessages([
                        'backup_file' => "Identity backup lama pada tabel {$table} tidak valid.",
                    ]);
                }
                $maximum = $this->greaterUnsignedDecimal($maximum, $value);
            }
            $sequences[] = [
                'table' => $table,
                'column' => $column,
                'next_value' => $this->incrementUnsignedDecimal($maximum),
            ];
        }

        return $sequences;
    }

    private function verifyLegacyBackup(string $path, DatabaseBackup $backup): bool
    {
        if (! preg_match('/Checksum SHA256:\s*([a-f0-9]{64})/i', (string) $backup->notes, $matches)) {
            return false;
        }
        $checksum = hash_file('sha256', $path);
        if (! is_string($checksum) || ! hash_equals(strtolower($matches[1]), strtolower($checksum))) {
            return false;
        }

        try {
            $payload = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return false;
        }

        return $this->verifyLegacyPayload($payload);
    }

    private function verifyLegacyPayload(mixed $payload): bool
    {
        if (! is_array($payload) || ($payload['version'] ?? null) !== 1
            || ! is_string($payload['created_at'] ?? null)
            || ! is_string($payload['connection'] ?? null)
            || ! is_array($payload['tables'] ?? null)) {
            return false;
        }
        foreach ($payload['tables'] as $table => $rows) {
            if (! is_string($table) || ! is_array($rows)) {
                return false;
            }
        }

        return true;
    }
}
