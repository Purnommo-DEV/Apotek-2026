<?php

use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\System\DatabaseBackupService;
use App\Services\System\SystemSettingService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Command\Command;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('system:backup-create', function (): int {
    $backup = app(DatabaseBackupService::class)->createSystemBackup('Backup otomatis production readiness.');

    $this->info("Backup {$backup->file_name} dibuat dengan status {$backup->status}.");

    return $backup->status === 'completed' ? Command::SUCCESS : Command::FAILURE;
})->purpose('Create a verified database backup for production operations');

Artisan::command('system:backup-prune {--days= : Override retention days}', function (): int {
    $settings = app(SystemSettingService::class)->values();
    $retentionDays = (int) ($this->option('days') ?: ($settings['backup_retention_days'] ?? config('production.backup.retention_days', 30)));
    $deleted = app(DatabaseBackupService::class)->prune($retentionDays);

    $this->info("Backup lama yang dihapus: {$deleted}.");

    return Command::SUCCESS;
})->purpose('Delete database backup files older than the configured retention period');

Artisan::command('system:backup-restore {path}', function (): int {
    $path = realpath((string) $this->argument('path'));
    if (! is_string($path) || ! is_file($path)) {
        $this->error('Path recovery set tidak ditemukan.');

        return Command::FAILURE;
    }

    app(DatabaseBackupService::class)->restoreFromPath($path);
    $this->info('Recovery set berhasil dipulihkan dan direkonsiliasi.');

    return Command::SUCCESS;
})->purpose('Restore a recovery set from a server-side path without HTTP upload limits');

Artisan::command('system:recovery-reconcile', function (): int {
    $result = app(DatabaseBackupService::class)->reconcileRecoveryState();
    if ($result === null) {
        $this->info('Rekonsiliasi ditunda karena backup atau restore sedang berjalan.');

        return Command::SUCCESS;
    }

    $attachments = $result['attachments'];
    $this->info('Restore journal direkonsiliasi: '.$result['database'].'.');
    $this->info('Attachment publish: '.$attachments['published'].', delete: '.$attachments['deleted'].', pending: '.$attachments['pending'].'.');

    return Command::SUCCESS;
})->purpose('Reconcile interrupted restore and attachment lifecycle journals');

Artisan::command('security:private-attachments {--dry-run}', function (): int {
    $prefixes = [
        'medical-records',
        'purchase-receipts',
        'supplier-returns',
        'customer-return-inspections',
    ];
    $files = collect($prefixes)
        ->flatMap(fn (string $prefix): array => Storage::disk('public')->allFiles($prefix))
        ->unique()
        ->values();

    if ($this->option('dry-run')) {
        $this->info("Lampiran publik yang akan direlokasi: {$files->count()}.");

        return Command::SUCCESS;
    }

    $moved = 0;
    $lifecycle = app(AttachmentLifecycleService::class);
    foreach ($files as $path) {
        if (! $lifecycle->relocateVerified('public', 'local', $path)) {
            $this->error("Gagal merelokasi {$path} secara terverifikasi.");

            return Command::FAILURE;
        }
        $moved++;
    }

    $this->info("Lampiran sensitif yang direlokasi ke storage privat: {$moved}.");

    return Command::SUCCESS;
})->purpose('Move sensitive legacy attachments from public to private storage');

if (config('production.backup.schedule_enabled', true)) {
    Schedule::command('system:backup-create')
        ->dailyAt(config('production.backup.schedule_time', '01:00'))
        ->withoutOverlapping()
        ->onOneServer();

    Schedule::command('system:backup-prune')
        ->dailyAt(config('production.backup.prune_time', '02:15'))
        ->withoutOverlapping()
        ->onOneServer();

}

Schedule::command('system:recovery-reconcile')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();
