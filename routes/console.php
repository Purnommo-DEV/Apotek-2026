<?php

use App\Services\System\DatabaseBackupService;
use App\Services\System\SystemSettingService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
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
