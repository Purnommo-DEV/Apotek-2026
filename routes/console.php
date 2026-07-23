<?php

use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\System\DatabaseBackupService;
use App\Services\System\SalesAuditReconciliationService;
use App\Services\System\SystemSettingService;
use App\Support\Audit\EnterpriseActor;
use App\Support\Audit\EnterpriseActorContext;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Console\Command\Command;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('audit:sales-reconcile {--commit} {--limit=}', function (): int {
    $limit = $this->option('limit');
    $result = app(SalesAuditReconciliationService::class)->reconcile(
        (bool) $this->option('commit'),
        filled($limit) ? (int) $limit : null
    );

    $this->table(
        ['Metric', 'Value'],
        collect($result)
            ->except(['failures', 'business_fingerprint_before', 'business_fingerprint_after'])
            ->map(fn ($value, string $key): array => [
                $key,
                is_bool($value) ? ($value ? 'true' : 'false') : (string) $value,
            ])
            ->values()
            ->all()
    );

    if ($result['failures'] !== []) {
        $this->error(json_encode(
            $result['failures'],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));
    }

    return $result['status'] === 'PASS' ? Command::SUCCESS : Command::FAILURE;
})->purpose('Validate or transparently reconcile historical Sales transactions without audit records');

Artisan::command('system:backup-create', function (): int {
    $backup = app(EnterpriseActorContext::class)->run(
        EnterpriseActor::automation(
            'COMMAND:system:backup-create',
            'Scheduled or operator-triggered verified system backup'
        ),
        fn () => app(DatabaseBackupService::class)->createSystemBackup('Backup otomatis production readiness.')
    );

    $this->info("Backup {$backup->file_name} dibuat dengan status {$backup->status}.");

    return $backup->status === 'completed' ? Command::SUCCESS : Command::FAILURE;
})->purpose('Create a verified database backup for production operations');

Artisan::command('system:backup-prune {--days= : Override retention days}', function (): int {
    $settings = app(SystemSettingService::class)->values();
    $retentionDays = (int) ($this->option('days') ?: ($settings['backup_retention_days'] ?? config('production.backup.retention_days', 30)));
    $deleted = app(EnterpriseActorContext::class)->run(
        EnterpriseActor::automation(
            'COMMAND:system:backup-prune',
            'Scheduled or operator-triggered backup retention'
        ),
        fn (): int => app(DatabaseBackupService::class)->prune($retentionDays)
    );

    $this->info("Backup lama yang dihapus: {$deleted}.");

    return Command::SUCCESS;
})->purpose('Delete database backup files older than the configured retention period');

Artisan::command('system:backup-restore {path}', function (): int {
    $path = realpath((string) $this->argument('path'));
    if (! is_string($path) || ! is_file($path)) {
        $this->error('Path recovery set tidak ditemukan.');

        return Command::FAILURE;
    }

    app(EnterpriseActorContext::class)->run(
        EnterpriseActor::automation(
            'COMMAND:system:backup-restore',
            'Operator-triggered verified recovery-set restore'
        ),
        fn () => app(DatabaseBackupService::class)->restoreFromPath($path)
    );
    $this->info('Recovery set berhasil dipulihkan dan direkonsiliasi.');

    return Command::SUCCESS;
})->purpose('Restore a recovery set from a server-side path without HTTP upload limits');

Artisan::command('system:recovery-reconcile', function (): int {
    $result = app(EnterpriseActorContext::class)->run(
        EnterpriseActor::automation(
            'COMMAND:system:recovery-reconcile',
            'Scheduled recovery and attachment journal reconciliation'
        ),
        fn (): ?array => app(DatabaseBackupService::class)->reconcileRecoveryState()
    );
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

    $relocation = app(EnterpriseActorContext::class)->run(
        EnterpriseActor::automation(
            'COMMAND:security:private-attachments',
            'Operator-triggered sensitive attachment relocation'
        ),
        function () use ($files): array {
            $moved = 0;
            $lifecycle = app(AttachmentLifecycleService::class);
            foreach ($files as $path) {
                if (! $lifecycle->relocateVerified('public', 'local', $path)) {
                    return ['success' => false, 'moved' => $moved, 'failed_path' => $path];
                }
                $moved++;
            }

            return ['success' => true, 'moved' => $moved, 'failed_path' => null];
        }
    );

    if (! $relocation['success']) {
        $this->error("Gagal merelokasi {$relocation['failed_path']} secara terverifikasi.");

        return Command::FAILURE;
    }

    $moved = $relocation['moved'];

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
