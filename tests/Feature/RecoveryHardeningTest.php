<?php

namespace Tests\Feature;

use App\Models\DatabaseBackup;
use App\Models\SystemSetting;
use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\System\DatabaseBackupService;
use Database\Seeders\SystemSettingSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Filesystem\FilesystemAdapter as LaravelFilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\Filesystem;
use RuntimeException;
use Tests\Support\FaultInjectingFilesystemAdapter;
use Tests\TestCase;
use ZipArchive;

class RecoveryHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_large_database_tables_are_exported_with_bounded_queries(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $payload = json_encode(['evidence' => str_repeat('x', 8192)], JSON_THROW_ON_ERROR);
        collect(range(1, 251))
            ->map(fn (int $index): array => [
                'event' => 'backup.streaming',
                'module' => 'recovery',
                'action' => 'fingerprint',
                'description' => "Streaming row {$index}",
                'after' => $payload,
                'created_at' => now(),
            ])
            ->chunk(50)
            ->each(fn ($rows) => DB::table('audit_logs')->insert($rows->all()));
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (preg_match('/^select\b.*\bfrom\s+["`]?audit_logs["`]?\b/i', $query->sql)) {
                $queries[] = $query->sql;
            }
        });

        $backup = app(DatabaseBackupService::class)
            ->createSystemBackup('Bounded database stream regression.');

        $this->assertTrue(app(DatabaseBackupService::class)->verify($backup));
        $this->assertGreaterThanOrEqual(3, count($queries));
        $this->assertTrue(collect($queries)->every(
            fn (string $sql): bool => str_contains(strtolower($sql), 'limit')
        ));
        $this->assertTrue(collect($queries)->every(
            fn (string $sql): bool => ! str_contains(strtolower($sql), 'offset')
        ));
    }

    public function test_restore_batches_large_database_rows_by_serialized_bytes(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $payload = json_encode(['evidence' => str_repeat('x', 3 * 1024 * 1024)], JSON_THROW_ON_ERROR);
        foreach (range(1, 4) as $index) {
            DB::table('audit_logs')->insert([
                'event' => 'backup.large-restore',
                'module' => 'recovery',
                'action' => 'restore',
                'description' => "Large restore row {$index}",
                'after' => $payload,
                'created_at' => now(),
            ]);
        }

        $service = app(DatabaseBackupService::class);
        $backup = $service->createSystemBackup('Byte-bounded database restore regression.');
        $archivePath = Storage::disk('local')->path($backup->path);

        DB::table('audit_logs')->delete();
        DB::table('audit_logs')->insert([
            'event' => 'backup.large-restore-mutated',
            'module' => 'recovery',
            'action' => 'restore',
            'description' => 'State created after recovery point.',
            'created_at' => now(),
        ]);
        $insertBindingBytes = [];
        DB::listen(function (QueryExecuted $query) use (&$insertBindingBytes): void {
            if (! preg_match('/^insert\s+into\s+["`]?audit_logs["`]?/i', $query->sql)) {
                return;
            }

            $insertBindingBytes[] = array_sum(array_map(
                fn (mixed $binding): int => is_string($binding) ? strlen($binding) : 0,
                $query->bindings
            ));
        });

        $service->restoreFromPath($archivePath);

        $this->assertSame(4, DB::table('audit_logs')->where('event', 'backup.large-restore')->count());
        $this->assertDatabaseMissing('audit_logs', ['event' => 'backup.large-restore-mutated']);
        $this->assertNotEmpty($insertBindingBytes);
        $this->assertLessThanOrEqual(8 * 1024 * 1024, max($insertBindingBytes));
    }

    public function test_recovery_sets_created_in_the_same_second_are_unique_authenticated_and_immutable(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('public')->put('documents/reference.txt', 'reference-v1');
        Storage::disk('public')->put('health/transient-probe.txt', 'ok');
        $service = app(DatabaseBackupService::class);

        Date::setTestNow('2026-07-14 10:15:30');
        try {
            $first = $service->createSystemBackup('First immutable recovery point.');
            $second = $service->createSystemBackup('Second immutable recovery point.');
        } finally {
            Date::setTestNow();
        }

        $this->assertNotSame($first->recovery_set_id, $second->recovery_set_id);
        $this->assertNotSame($first->path, $second->path);
        Storage::disk('local')->assertExists($first->path);
        Storage::disk('local')->assertExists($second->path);
        $this->assertTrue($service->verify($first->fresh()));
        $this->assertTrue($service->verify($second->fresh()));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($first->path), ZipArchive::RDONLY) === true);
        try {
            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        } finally {
            $zip->close();
        }

        $this->assertSame(2, $manifest['version']);
        $this->assertSame('HMAC-SHA256', $manifest['integrity']['algorithm']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $manifest['integrity']['signature']);
        $this->assertContains('storage/public/documents/reference.txt', array_column($manifest['storage']['files'], 'archive_path'));
        $this->assertNotContains('storage/public/health/transient-probe.txt', array_column($manifest['storage']['files'], 'archive_path'));
    }

    public function test_attachment_mutation_holds_the_recovery_point_gate_until_publish_or_discard(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        $setting = SystemSetting::query()->where('key', 'logo')->firstOrFail();
        $lifecycle = app(AttachmentLifecycleService::class);

        $pending = $lifecycle->stageContents('published-logo', 'branding/published-logo.txt', 'public', 'logo');
        $this->assertRecoveryPointGateUnavailable();
        $setting->forceFill(['value' => $pending['temporary_path']])->save();
        $pending = $lifecycle->bind($pending, $setting, 'value');

        $this->assertSame(1, $lifecycle->reconcile(true)['published']);
        $this->assertRecoveryPointGateAvailable();

        $discarded = $lifecycle->stageContents('discarded-logo', 'branding/discarded-logo.txt', 'public', 'logo');
        $this->assertRecoveryPointGateUnavailable();
        $lifecycle->discardAll([$discarded]);
        $this->assertRecoveryPointGateAvailable();
    }

    public function test_attachment_delete_holds_the_recovery_point_gate_until_commit(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        $setting = SystemSetting::query()->where('key', 'logo')->firstOrFail();
        $lifecycle = app(AttachmentLifecycleService::class);

        $pending = $lifecycle->stageContents('deletable-logo', 'branding/deletable-logo.txt', 'public', 'logo');
        $setting->forceFill(['value' => $pending['temporary_path']])->save();
        $pending = $lifecycle->bind($pending, $setting, 'value');
        $this->assertSame(1, $lifecycle->reconcile(true)['published']);
        $setting->refresh();

        $deletion = $lifecycle->prepareDeletion($setting, 'value', 'public', $pending['final_path']);
        $this->assertRecoveryPointGateUnavailable();
        $setting->forceFill(['value' => null])->save();

        $this->assertSame(1, $lifecycle->reconcile(true)['deleted']);
        Storage::disk('public')->assertMissing($pending['final_path']);
        $this->assertRecoveryPointGateAvailable();
    }

    public function test_publish_cleanup_failure_keeps_the_committed_final_attachment_until_reconciliation(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $adapter = $this->registerFaultDisk('fault-publish-cleanup');
        $this->seed(SystemSettingSeeder::class);
        $setting = SystemSetting::query()->where('key', 'logo')->firstOrFail();
        $lifecycle = app(AttachmentLifecycleService::class);

        $pending = $lifecycle->stageContents(
            'committed-final-content',
            'branding/committed-final.txt',
            'fault-publish-cleanup',
            'logo'
        );
        $setting->forceFill(['value' => $pending['temporary_path']])->save();
        $pending = $lifecycle->bind($pending, $setting, 'value');
        $adapter->failOn('delete', 'Pending cleanup denied.');

        $failed = $lifecycle->reconcile(true);

        $this->assertSame(0, $failed['published']);
        $this->assertSame(1, $failed['pending']);
        $this->assertSame($pending['final_path'], $setting->fresh()->value);
        $this->assertTrue(Storage::disk('fault-publish-cleanup')->exists($pending['final_path']));
        $this->assertTrue(Storage::disk('fault-publish-cleanup')->exists($pending['temporary_path']));

        try {
            app(DatabaseBackupService::class)->createSystemBackup('Blocked by pending final cleanup.');
            $this->fail('Backup seharusnya berhenti sampai pending attachment dibersihkan.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('rekonsiliasi attachment belum selesai', $exception->errors()['backup'][0]);
        }

        $adapter->failOn(null);
        $reconciled = $lifecycle->reconcile(true);
        $this->assertSame(1, $reconciled['published']);
        $this->assertSame(0, $reconciled['pending']);
        $this->assertTrue(Storage::disk('fault-publish-cleanup')->exists($pending['final_path']));
        $this->assertFalse(Storage::disk('fault-publish-cleanup')->exists($pending['temporary_path']));
        $this->assertSame([], Storage::disk('local')->allFiles('.recovery/attachment-journals'));
        $this->assertRecoveryPointGateAvailable();
    }

    public function test_journal_cleanup_failure_keeps_the_recovery_point_pending_until_reconciled(): void
    {
        $adapter = $this->registerFaultDisk('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        $setting = SystemSetting::query()->where('key', 'logo')->firstOrFail();
        $lifecycle = app(AttachmentLifecycleService::class);

        $pending = $lifecycle->stageContents(
            'journal-cleanup-content',
            'branding/journal-cleanup.txt',
            'public',
            'logo'
        );
        $setting->forceFill(['value' => $pending['temporary_path']])->save();
        $pending = $lifecycle->bind($pending, $setting, 'value');
        $adapter->failOn('delete', 'Journal cleanup denied.');

        $failed = $lifecycle->reconcile(true);

        $this->assertSame(0, $failed['published']);
        $this->assertSame(1, $failed['pending']);
        $this->assertSame($pending['final_path'], $setting->fresh()->value);
        Storage::disk('public')->assertExists($pending['final_path']);
        Storage::disk('public')->assertMissing($pending['temporary_path']);
        $this->assertCount(1, Storage::disk('local')->allFiles('.recovery/attachment-journals'));

        try {
            app(DatabaseBackupService::class)->createSystemBackup('Blocked by pending journal cleanup.');
            $this->fail('Backup seharusnya berhenti sampai journal attachment dibersihkan.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('rekonsiliasi attachment belum selesai', $exception->errors()['backup'][0]);
        }

        $adapter->failOn(null);
        $reconciled = $lifecycle->reconcile(true);
        $this->assertSame(1, $reconciled['published']);
        $this->assertSame(0, $reconciled['pending']);
        Storage::disk('public')->assertExists($pending['final_path']);
        $this->assertSame([], Storage::disk('local')->allFiles('.recovery/attachment-journals'));
        $this->assertRecoveryPointGateAvailable();
    }

    public function test_relocation_cleanup_failure_remains_journaled_and_blocks_backup_until_reconciled(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $adapter = $this->registerFaultDisk('fault-relocate-source');
        $path = 'legacy/verified-document.txt';
        Storage::disk('fault-relocate-source')->put($path, 'verified-relocation-content');
        $adapter->failOn('delete', 'Source cleanup denied.');
        $lifecycle = app(AttachmentLifecycleService::class);

        $this->assertFalse($lifecycle->relocateVerified('fault-relocate-source', 'local', $path));
        $this->assertTrue(Storage::disk('fault-relocate-source')->exists($path));
        $this->assertSame('verified-relocation-content', Storage::disk('local')->get($path));
        $this->assertCount(1, Storage::disk('local')->allFiles('.recovery/attachment-journals'));

        try {
            app(DatabaseBackupService::class)->createSystemBackup('Blocked by pending relocation.');
            $this->fail('Backup seharusnya berhenti sampai relokasi selesai.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('rekonsiliasi attachment belum selesai', $exception->errors()['backup'][0]);
        }

        $adapter->failOn(null);
        $reconciled = $lifecycle->reconcile(true);
        $this->assertSame(1, $reconciled['relocated']);
        $this->assertSame(0, $reconciled['pending']);
        $this->assertFalse(Storage::disk('fault-relocate-source')->exists($path));
        $this->assertSame('verified-relocation-content', Storage::disk('local')->get($path));
        $this->assertSame([], Storage::disk('local')->allFiles('.recovery/attachment-journals'));
        $this->assertRecoveryPointGateAvailable();
    }

    public function test_backup_and_attachment_mutation_share_the_recovery_point_gate(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config([
            'production.backup.recovery_point_lock_wait_seconds' => 1,
            'production.backup.attachment_lock_wait_seconds' => 1,
        ]);
        $gate = Cache::store('recovery')->lock(AttachmentLifecycleService::RECOVERY_POINT_LOCK, 60);
        $this->assertTrue($gate->get());

        try {
            try {
                app(DatabaseBackupService::class)->createSystemBackup('Blocked by attachment mutation.');
                $this->fail('Backup seharusnya menunggu atau menolak mutation attachment aktif.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('perubahan attachment', $exception->errors()['backup'][0]);
            }

            try {
                app(AttachmentLifecycleService::class)->stageContents(
                    'blocked-content',
                    'branding/blocked.txt',
                    'public',
                    'logo'
                );
                $this->fail('Mutation attachment seharusnya ditolak saat Recovery Point aktif.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('backup atau restore', $exception->errors()['logo'][0]);
            }
        } finally {
            $gate->release();
        }

        $this->assertDatabaseCount('database_backups', 0);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles('.recovery/attachment-journals'));
    }

    public function test_backup_stops_when_attachment_reconciliation_remains_pending(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('.recovery/attachment-journals/corrupt.json', '{');

        try {
            app(DatabaseBackupService::class)->createSystemBackup('Pending attachment guardrail.');
            $this->fail('Backup seharusnya berhenti ketika journal attachment belum dapat direkonsiliasi.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'rekonsiliasi attachment belum selesai',
                (string) $exception->errors()['backup'][0]
            );
        }

        $this->assertDatabaseCount('database_backups', 0);
        $this->assertSame([], Storage::disk('local')->files('backups'));
        Storage::disk('local')->assertExists('.recovery/attachment-journals/corrupt.json');
    }

    public function test_tampered_manifest_is_rejected_before_database_or_storage_mutation(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        Storage::disk('public')->put('documents/state.txt', 'backup-state');
        $service = app(DatabaseBackupService::class);
        $backup = $service->createSystemBackup('Tamper rejection rehearsal.');

        SystemSetting::query()->where('key', 'company_name')->update(['value' => 'Live State']);
        Storage::disk('public')->put('documents/state.txt', 'live-state');
        $tamperedPath = tempnam(sys_get_temp_dir(), 'tampered-recovery-');
        $this->assertIsString($tamperedPath);
        $this->assertTrue(copy(Storage::disk('local')->path($backup->path), $tamperedPath));

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($tamperedPath) === true);
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $manifest['created_at'] = now()->addDay()->toISOString();
        $this->assertTrue($zip->addFromString(
            'manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        ));
        $zip->close();

        try {
            $service->restoreFromPath($tamperedPath);
            $this->fail('Recovery set yang dimodifikasi seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dimodifikasi', $exception->errors()['backup_file'][0]);
        } finally {
            @unlink($tamperedPath);
        }

        $this->assertDatabaseHas('system_settings', ['key' => 'company_name', 'value' => 'Live State']);
        $this->assertSame('live-state', Storage::disk('public')->get('documents/state.txt'));
    }

    public function test_restore_recovers_database_private_and_public_storage_as_one_recovery_point(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        $setting = SystemSetting::query()->where('key', 'company_name')->firstOrFail();
        $originalValue = $setting->value;
        Storage::disk('local')->put('private/contracts/order.txt', 'private-v1');
        Storage::disk('public')->put('documents/catalog.txt', 'public-v1');

        $service = app(DatabaseBackupService::class);
        $backup = $service->createSystemBackup('Database and storage recovery rehearsal.');
        $archivePath = Storage::disk('local')->path($backup->path);

        $setting->forceFill(['value' => 'Mutated State'])->save();
        Storage::disk('local')->put('private/contracts/order.txt', 'private-v2');
        Storage::disk('local')->put('private/contracts/newer.txt', 'remove-me');
        Storage::disk('public')->put('documents/catalog.txt', 'public-v2');
        Storage::disk('public')->put('documents/newer.txt', 'remove-me');

        $service->restoreFromPath($archivePath);

        $this->assertDatabaseHas('system_settings', ['key' => 'company_name', 'value' => $originalValue]);
        $this->assertSame('private-v1', Storage::disk('local')->get('private/contracts/order.txt'));
        $this->assertSame('public-v1', Storage::disk('public')->get('documents/catalog.txt'));
        Storage::disk('local')->assertMissing('private/contracts/newer.txt');
        Storage::disk('public')->assertMissing('documents/newer.txt');
        Storage::disk('local')->assertExists($backup->path);
        $this->assertDatabaseHas('database_backups', [
            'id' => $backup->id,
            'recovery_set_id' => $backup->recovery_set_id,
            'status' => 'completed',
        ]);
    }

    public function test_restore_synchronizes_identity_sequence_with_restored_rows(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        $snapshotMaximum = (int) DB::table('system_settings')->max('id');

        $service = app(DatabaseBackupService::class);
        $backup = $service->createSystemBackup('Identity synchronization rehearsal.');
        $archivePath = Storage::disk('local')->path($backup->path);

        foreach (range(1, 3) as $index) {
            DB::table('system_settings')->insert([
                'group' => 'recovery-test',
                'key' => 'identity-after-snapshot-'.$index,
                'label' => 'Identity '.$index,
                'type' => 'text',
                'value' => (string) $index,
                'sort_order' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $service->restoreFromPath($archivePath);

        $nextId = DB::table('system_settings')->insertGetId([
            'group' => 'recovery-test',
            'key' => 'identity-after-restore',
            'label' => 'Identity after restore',
            'type' => 'text',
            'value' => 'verified',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertSame($snapshotMaximum + 1, $nextId);
    }

    public function test_published_archive_without_metadata_is_adopted_from_the_durable_journal(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $service = app(DatabaseBackupService::class);
        $backup = $service->createSystemBackup('Publication journal crash rehearsal.');
        $journalPath = '.recovery/backup-publications/'.$backup->recovery_set_id.'.json';
        $attributes = [
            'created_by' => null,
            'disk' => $backup->disk,
            'file_name' => $backup->file_name,
            'path' => $backup->path,
            'size' => $backup->size,
            'status' => $backup->status,
            'notes' => $backup->notes,
            'recovery_set_id' => $backup->recovery_set_id,
            'checksum' => $backup->checksum,
            'manifest_version' => $backup->manifest_version,
            'recovery_metadata' => $backup->recovery_metadata,
            'verified_at' => $backup->verified_at?->toISOString(),
            'completed_at' => $backup->completed_at?->toISOString(),
        ];
        $backup->delete();
        Storage::disk('local')->put($journalPath, json_encode([
            'version' => 1,
            'state' => 'published',
            'created_at' => now()->toISOString(),
            'backup' => $attributes,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $this->assertSame(1, $service->recoverInterruptedRestores());

        $recovered = DatabaseBackup::query()->where('recovery_set_id', $attributes['recovery_set_id'])->firstOrFail();
        Storage::disk('local')->assertMissing($journalPath);
        Storage::disk('local')->assertExists($recovered->path);
        $this->assertTrue($service->verify($recovered));
    }

    public function test_recovery_set_larger_than_fifty_megabytes_restores_without_an_application_limit(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        config(['production.backup.storage_disks' => ['public']]);
        $largePath = Storage::disk('public')->path('datasets/large-random.bin');
        File::ensureDirectoryExists(dirname($largePath));
        $stream = fopen($largePath, 'wb');
        $this->assertIsResource($stream);
        $hash = hash_init('sha256');
        try {
            for ($chunk = 0; $chunk < 52; $chunk++) {
                $bytes = random_bytes(1024 * 1024);
                $this->assertSame(strlen($bytes), fwrite($stream, $bytes));
                hash_update($hash, $bytes);
            }
        } finally {
            fclose($stream);
        }
        $expectedHash = hash_final($hash);

        $service = app(DatabaseBackupService::class);
        $backup = $service->createSystemBackup('Large recovery set rehearsal.');
        $archivePath = Storage::disk('local')->path($backup->path);
        $this->assertGreaterThan(50 * 1024 * 1024, filesize($archivePath));

        Storage::disk('public')->delete('datasets/large-random.bin');
        $service->restoreFromPath($archivePath);

        Storage::disk('public')->assertExists('datasets/large-random.bin');
        $this->assertSame(52 * 1024 * 1024, Storage::disk('public')->size('datasets/large-random.bin'));
        $this->assertSame($expectedHash, hash_file('sha256', Storage::disk('public')->path('datasets/large-random.bin')));
    }

    public function test_attachment_staging_can_be_discarded_after_a_database_rollback(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        $setting = SystemSetting::query()->where('key', 'logo')->firstOrFail();
        $originalValue = $setting->value;
        $lifecycle = app(AttachmentLifecycleService::class);
        $pendingFiles = [];

        try {
            DB::transaction(function () use ($lifecycle, $setting, &$pendingFiles): void {
                $pending = $lifecycle->stage(
                    UploadedFile::fake()->createWithContent('logo.txt', 'new-logo'),
                    'branding',
                    'public',
                    'logo'
                );
                $setting->forceFill(['value' => $pending['temporary_path']])->save();
                $pendingFiles[] = $lifecycle->bind($pending, $setting, 'value');

                throw new RuntimeException('Simulated database failure.');
            });
        } catch (RuntimeException) {
            $lifecycle->discardAll($pendingFiles);
        }

        $this->assertDatabaseHas('system_settings', ['key' => 'logo', 'value' => $originalValue]);
        $this->assertSame([], Storage::disk('public')->allFiles('.recovery/pending-attachments'));
        $this->assertSame([], Storage::disk('local')->allFiles('.recovery/attachment-journals'));
    }

    public function test_attachment_storage_outage_returns_a_controlled_validation_error(): void
    {
        Storage::fake('local');
        $blockedRoot = tempnam(sys_get_temp_dir(), 'blocked-storage-');
        $this->assertIsString($blockedRoot);
        config(['filesystems.disks.recovery-failing' => ['driver' => 'local', 'root' => $blockedRoot]]);

        try {
            app(AttachmentLifecycleService::class)->stage(
                UploadedFile::fake()->createWithContent('proof.txt', 'proof'),
                'proofs',
                'recovery-failing',
                'attachment'
            );
            $this->fail('Storage outage seharusnya menghasilkan validation error terkontrol.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('storage sedang bermasalah', $exception->errors()['attachment'][0]);
        } finally {
            @unlink($blockedRoot);
        }

        $this->assertSame([], Storage::disk('local')->allFiles('.recovery/attachment-journals'));
    }

    public function test_disk_full_and_permission_denied_writes_return_controlled_errors_without_journals(): void
    {
        Storage::fake('local');

        foreach (['Disk full.' => 'fault-disk-full', 'Permission denied.' => 'fault-permission'] as $reason => $disk) {
            $adapter = $this->registerFaultDisk($disk);
            $adapter->failOn('write', $reason);

            try {
                app(AttachmentLifecycleService::class)->stage(
                    UploadedFile::fake()->createWithContent('proof.txt', 'proof'),
                    'proofs',
                    $disk,
                    'attachment'
                );
                $this->fail("{$reason} seharusnya menjadi validation error terkontrol.");
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('storage sedang bermasalah', $exception->errors()['attachment'][0]);
            }
        }

        $this->assertSame([], Storage::disk('local')->allFiles('.recovery/attachment-journals'));
    }

    public function test_temporary_read_failure_keeps_the_journal_and_reconciliation_finishes_publish(): void
    {
        Storage::fake('local');
        $this->seed(SystemSettingSeeder::class);
        $setting = SystemSetting::query()->where('key', 'logo')->firstOrFail();
        $lifecycle = app(AttachmentLifecycleService::class);
        $adapter = $this->registerFaultDisk('fault-read');
        $pending = $lifecycle->stage(
            UploadedFile::fake()->createWithContent('logo.txt', 'recoverable-logo'),
            'branding',
            'fault-read',
            'logo'
        );
        $setting->forceFill(['value' => $pending['temporary_path']])->save();
        $pending = $lifecycle->bind($pending, $setting, 'value');

        $adapter->failOn('read', 'Temporary read outage.');
        $failedPublish = $lifecycle->reconcile();
        $this->assertSame(0, $failedPublish['published']);
        $this->assertSame(1, $failedPublish['pending']);
        Storage::disk('local')->assertExists($pending['journal_path']);
        $this->assertDatabaseHas('system_settings', ['key' => 'logo', 'value' => $pending['temporary_path']]);

        $adapter->failOn(null);
        $result = $lifecycle->reconcile();

        $this->assertSame(1, $result['published']);
        Storage::disk('fault-read')->assertExists($pending['final_path']);
        Storage::disk('fault-read')->assertMissing($pending['temporary_path']);
        Storage::disk('local')->assertMissing($pending['journal_path']);
        $this->assertDatabaseHas('system_settings', ['key' => 'logo', 'value' => $pending['final_path']]);
    }

    public function test_temporary_delete_failure_is_deferred_and_reconciled_without_business_error(): void
    {
        Storage::fake('local');
        $this->seed(SystemSettingSeeder::class);
        $setting = SystemSetting::query()->where('key', 'logo')->firstOrFail();
        $lifecycle = app(AttachmentLifecycleService::class);
        $adapter = $this->registerFaultDisk('fault-delete');
        $pending = $lifecycle->stage(
            UploadedFile::fake()->createWithContent('logo.txt', 'deletable-logo'),
            'branding',
            'fault-delete',
            'logo'
        );
        $setting->forceFill(['value' => $pending['temporary_path']])->save();
        $pending = $lifecycle->bind($pending, $setting, 'value');
        $this->assertSame(1, $lifecycle->reconcile()['published']);
        $setting->refresh();
        $deletion = $lifecycle->prepareDeletion($setting, 'value', 'fault-delete', $pending['final_path']);
        $setting->forceFill(['value' => null])->save();

        Date::setTestNow(now()->addMinutes(6));
        try {
            $adapter->failOn('delete', 'Temporary delete outage.');
            $failedDeletion = $lifecycle->reconcile();
            $this->assertSame(0, $failedDeletion['deleted']);
            $this->assertSame(1, $failedDeletion['pending']);
            Storage::disk('fault-delete')->assertExists($pending['final_path']);
            Storage::disk('local')->assertExists($deletion['journal_path']);

            $adapter->failOn(null);
            $result = $lifecycle->reconcile();
        } finally {
            Date::setTestNow();
        }

        $this->assertSame(1, $result['deleted']);
        Storage::disk('fault-delete')->assertMissing($pending['final_path']);
        Storage::disk('local')->assertMissing($deletion['journal_path']);
        $this->assertDatabaseHas('system_settings', ['key' => 'logo', 'value' => null]);
    }

    public function test_backup_and_scheduled_reconciliation_are_serialized_by_the_recovery_lock(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $lock = Cache::store('recovery')->lock('system:database-recovery', 60);
        $this->assertTrue($lock->get());

        try {
            try {
                app(DatabaseBackupService::class)->createSystemBackup('Blocked concurrent backup.');
                $this->fail('Backup bersamaan seharusnya ditolak oleh recovery lock.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('masih berjalan', $exception->errors()['backup'][0]);
            }

            $this->artisan('system:recovery-reconcile')
                ->expectsOutput('Rekonsiliasi ditunda karena backup atau restore sedang berjalan.')
                ->assertExitCode(0);
        } finally {
            $lock->release();
        }
    }

    public function test_reconciliation_discards_a_bound_pending_file_after_database_rollback(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        $setting = SystemSetting::query()->where('key', 'logo')->firstOrFail();
        $originalValue = $setting->value;
        $lifecycle = app(AttachmentLifecycleService::class);
        $pending = $lifecycle->stage(
            UploadedFile::fake()->createWithContent('rolled-back.txt', 'rolled-back-content'),
            'branding',
            'public',
            'logo'
        );
        $setting->forceFill(['value' => $pending['temporary_path']])->save();
        $pending = $lifecycle->bind($pending, $setting, 'value');

        $setting->forceFill(['value' => $originalValue])->save();
        $result = $lifecycle->reconcile();

        $this->assertSame(1, $result['published']);
        Storage::disk('public')->assertMissing($pending['temporary_path']);
        Storage::disk('public')->assertMissing($pending['final_path']);
        Storage::disk('local')->assertMissing($pending['journal_path']);
        $this->assertDatabaseHas('system_settings', ['key' => 'logo', 'value' => $originalValue]);
    }

    public function test_interrupted_pre_commit_restore_rolls_storage_back_from_the_durable_journal(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $operationId = (string) Str::uuid();
        $recoverySetId = (string) Str::uuid();
        $workDirectory = storage_path('framework/recovery/test-'.$operationId);
        $destination = Storage::disk('public')->path('documents/crash.txt');
        $rollback = $workDirectory.DIRECTORY_SEPARATOR.'rollback-storage'.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'documents'.DIRECTORY_SEPARATOR.'crash.txt';
        $staged = $workDirectory.DIRECTORY_SEPARATOR.'extracted-storage'.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'documents'.DIRECTORY_SEPARATOR.'crash.txt';
        $journalPath = $workDirectory.DIRECTORY_SEPARATOR.'restore-journal.json';
        Storage::disk('public')->put('documents/crash.txt', 'restored-but-not-committed');
        File::ensureDirectoryExists(dirname($rollback));
        File::put($rollback, 'original-active-state');
        $this->writeRestoreJournal($journalPath, $workDirectory, $destination, $rollback, $staged);
        $this->insertRecoveryOperation($operationId, $recoverySetId, 'prepared', $journalPath);

        $this->assertGreaterThanOrEqual(1, app(DatabaseBackupService::class)->recoverInterruptedRestores());

        $this->assertSame('original-active-state', Storage::disk('public')->get('documents/crash.txt'));
        $this->assertDirectoryDoesNotExist($workDirectory);
        $this->assertDatabaseHas('database_recovery_operations', ['id' => $operationId, 'status' => 'rolled_back']);
    }

    public function test_reconciliation_closes_initializing_operation_and_orphan_work_directory(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $operationId = (string) Str::uuid();
        $recoverySetId = (string) Str::uuid();
        $workDirectory = storage_path('framework/recovery/restore-'.$operationId);
        $journalPath = $workDirectory.DIRECTORY_SEPARATOR.'restore-journal.json';
        $orphanDirectory = storage_path('framework/recovery/backup-orphan-'.Str::uuid());
        File::ensureDirectoryExists($workDirectory);
        File::ensureDirectoryExists($orphanDirectory);
        File::put($workDirectory.DIRECTORY_SEPARATOR.'staged.zip', 'partial-restore');
        File::put($orphanDirectory.DIRECTORY_SEPARATOR.'snapshot.gz', 'partial-backup');
        $this->insertRecoveryOperation($operationId, $recoverySetId, 'initializing', $journalPath);

        $this->assertGreaterThanOrEqual(2, app(DatabaseBackupService::class)->recoverInterruptedRestores());

        $this->assertDirectoryDoesNotExist($workDirectory);
        $this->assertDirectoryDoesNotExist($orphanDirectory);
        $this->assertDatabaseHas('database_recovery_operations', ['id' => $operationId, 'status' => 'rolled_back']);
    }

    public function test_interrupted_post_commit_restore_keeps_committed_storage_and_cleans_the_journal(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $operationId = (string) Str::uuid();
        $recoverySetId = (string) Str::uuid();
        $workDirectory = storage_path('framework/recovery/test-'.$operationId);
        $destination = Storage::disk('public')->path('documents/crash.txt');
        $rollback = $workDirectory.DIRECTORY_SEPARATOR.'rollback-storage'.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'documents'.DIRECTORY_SEPARATOR.'crash.txt';
        $staged = $workDirectory.DIRECTORY_SEPARATOR.'extracted-storage'.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'documents'.DIRECTORY_SEPARATOR.'crash.txt';
        $journalPath = $workDirectory.DIRECTORY_SEPARATOR.'restore-journal.json';
        Storage::disk('public')->put('documents/crash.txt', 'committed-recovery-state');
        File::ensureDirectoryExists(dirname($rollback));
        File::put($rollback, 'state-before-restore');
        $this->writeRestoreJournal($journalPath, $workDirectory, $destination, $rollback, $staged);
        $this->insertRecoveryOperation($operationId, $recoverySetId, 'committed', $journalPath);

        $this->assertGreaterThanOrEqual(1, app(DatabaseBackupService::class)->recoverInterruptedRestores());

        $this->assertSame('committed-recovery-state', Storage::disk('public')->get('documents/crash.txt'));
        $this->assertDirectoryDoesNotExist($workDirectory);
        $this->assertDatabaseHas('database_recovery_operations', ['id' => $operationId, 'status' => 'completed']);
    }

    public function test_interrupted_post_commit_restore_reconciles_identity_before_completion(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->seed(SystemSettingSeeder::class);
        $expectedId = ((int) DB::table('system_settings')->max('id')) + 1;
        $temporaryId = DB::table('system_settings')->insertGetId([
            'group' => 'recovery-test',
            'key' => 'identity-crash-window',
            'label' => 'Identity crash window',
            'type' => 'text',
            'value' => 'temporary',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('system_settings')->where('id', $temporaryId)->delete();

        $operationId = (string) Str::uuid();
        $recoverySetId = (string) Str::uuid();
        $workDirectory = storage_path('framework/recovery/test-'.$operationId);
        $journalPath = $workDirectory.DIRECTORY_SEPARATOR.'restore-journal.json';
        File::ensureDirectoryExists($workDirectory);
        File::put($journalPath, json_encode([
            'version' => 1,
            'work_directory' => $workDirectory,
            'identity_sequences' => [[
                'table' => 'system_settings',
                'column' => 'id',
                'next_value' => (string) $expectedId,
            ]],
            'disks' => [],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->insertRecoveryOperation($operationId, $recoverySetId, 'data_committed', $journalPath);

        $this->assertGreaterThanOrEqual(1, app(DatabaseBackupService::class)->recoverInterruptedRestores());

        $nextId = DB::table('system_settings')->insertGetId([
            'group' => 'recovery-test',
            'key' => 'identity-after-crash-reconcile',
            'label' => 'Identity after crash reconcile',
            'type' => 'text',
            'value' => 'verified',
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->assertSame($expectedId, $nextId);
        $this->assertDatabaseHas('database_recovery_operations', ['id' => $operationId, 'status' => 'completed']);
        $this->assertDirectoryDoesNotExist($workDirectory);
    }

    private function writeRestoreJournal(
        string $journalPath,
        string $workDirectory,
        string $destination,
        string $rollback,
        string $staged
    ): void {
        File::ensureDirectoryExists(dirname($journalPath));
        File::put($journalPath, json_encode([
            'version' => 1,
            'work_directory' => $workDirectory,
            'disks' => [
                'public' => [
                    'current' => [[
                        'path' => 'documents/crash.txt',
                        'source' => $destination,
                        'rollback' => $rollback,
                    ]],
                    'incoming' => [[
                        'path' => 'documents/crash.txt',
                        'staged' => $staged,
                        'destination' => $destination,
                        'existed' => true,
                        'rollback' => $rollback,
                        'sha256' => hash('sha256', 'committed-recovery-state'),
                        'size' => strlen('committed-recovery-state'),
                    ]],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function insertRecoveryOperation(string $operationId, string $recoverySetId, string $status, string $journalPath): void
    {
        DB::table('database_recovery_operations')->insert([
            'id' => $operationId,
            'initiated_by' => null,
            'recovery_set_id' => $recoverySetId,
            'status' => $status,
            'journal_path' => $journalPath,
            'metadata' => null,
            'failure_reason' => null,
            'started_at' => now()->subMinutes(10),
            'completed_at' => null,
            'created_at' => now()->subMinutes(10),
            'updated_at' => now()->subMinutes(10),
        ]);
    }

    private function registerFaultDisk(string $name): FaultInjectingFilesystemAdapter
    {
        $baseName = $name.'-base';
        Storage::fake($baseName);
        $adapter = new FaultInjectingFilesystemAdapter(Storage::disk($baseName)->getAdapter());
        Storage::set($name, new LaravelFilesystemAdapter(new Filesystem($adapter), $adapter));

        return $adapter;
    }

    private function assertRecoveryPointGateUnavailable(): void
    {
        $contender = Cache::store('recovery')->lock(AttachmentLifecycleService::RECOVERY_POINT_LOCK, 60);
        $this->assertFalse($contender->get());
    }

    private function assertRecoveryPointGateAvailable(): void
    {
        $contender = Cache::store('recovery')->lock(AttachmentLifecycleService::RECOVERY_POINT_LOCK, 60);
        $this->assertTrue($contender->get());
        $contender->release();
    }
}
