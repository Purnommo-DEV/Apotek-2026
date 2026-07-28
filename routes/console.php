<?php

use App\Services\Foundation\AttachmentLifecycleService;
use App\Services\Regulatory\Application\RegulatorySandboxDatasetService;
use App\Services\Regulatory\Application\RegulatorySandboxSimulationService;
use App\Services\Regulatory\Application\RegulatoryShadowValidationService;
use App\Services\Regulatory\Infrastructure\RegulatorySandboxDatabaseCloner;
use App\Services\System\DatabaseBackupService;
use App\Services\System\SalesAuditReconciliationService;
use App\Services\System\SystemSettingService;
use App\Support\Audit\EnterpriseActor;
use App\Support\Audit\EnterpriseActorContext;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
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

Artisan::command('regulatory:shadow-validate {--commit} {--limit=} {--purchase=}', function (): int {
    $limit = $this->option('limit');
    $purchase = $this->option('purchase');
    $result = app(EnterpriseActorContext::class)->run(
        EnterpriseActor::simulation(
            'SIMULATION:regulatory:shadow-validate',
            'Non-authoritative comparison of current procurement letter and target regulatory resolver',
            ['commit' => (bool) $this->option('commit')]
        ),
        fn (): array => app(RegulatoryShadowValidationService::class)->validate(
            persist: (bool) $this->option('commit'),
            limit: filled($limit) ? (int) $limit : null,
            purchaseOrderId: filled($purchase) ? (int) $purchase : null
        )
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
})->purpose('Compare legacy procurement letters with the non-authoritative regulatory engine');

Artisan::command(
    'regulatory:sandbox-build {--target=} {--purchase-orders=1000}',
    function (): int {
        $cloner = app(RegulatorySandboxDatabaseCloner::class);
        $target = filled($this->option('target')) ? (string) $this->option('target') : null;
        $clone = $cloner->rebuild($target);
        $cloner->switchTo((string) $clone['target_database']);

        app(PermissionSeeder::class)->run();
        app(RoleSeeder::class)->run();
        $dataset = app(RegulatorySandboxDatasetService::class)->install(
            max(1, (int) $this->option('purchase-orders'))
        );

        $this->table(
            ['Metric', 'Value'],
            [
                ['database', $dataset['database']],
                ['source_unchanged', $clone['source_unchanged'] ? 'true' : 'false'],
                ['tables_cloned', (string) $clone['table_count']],
                ['rows_cloned', (string) $clone['row_count']],
                ['purchase_orders', (string) $dataset['purchase_orders_after']],
                ['products', (string) $dataset['coverage']['products']],
                ['product_profiles', (string) $dataset['coverage']['product_profiles']],
                ['product_assignments', (string) $dataset['coverage']['product_assignments']],
                ['suppliers', (string) $dataset['coverage']['suppliers']],
                ['supplier_qualification_rows', (string) $dataset['coverage']['supplier_qualification_rows']],
                ['facilities', (string) $dataset['coverage']['facilities']],
                ['authority_branches', (string) $dataset['coverage']['authority_branches']],
                ['status', (string) $dataset['status']],
            ]
        );
        $this->line(json_encode(
            ['clone' => $clone, 'dataset' => $dataset],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ));

        return $dataset['status'] === 'PASS' && $clone['source_unchanged']
            ? Command::SUCCESS
            : Command::FAILURE;
    }
)->purpose('Build an isolated, explicitly marked ERP-V22-005B regulatory sandbox clone');

Artisan::command('regulatory:sandbox-simulate {--limit=}', function (): int {
    $limit = $this->option('limit');
    $report = app(RegulatorySandboxSimulationService::class)->run(
        function (int $processed, int $total, array $metrics): void {
            $this->line(
                "ERP-V22-005B progress {$processed}/{$total}; documents={$metrics['documents']}; "
                ."duration={$metrics['duration_seconds']}s"
            );
        },
        filled($limit) ? (int) $limit : null
    );
    $this->table(
        ['Metric', 'Value'],
        [
            ['status', (string) $report['status']],
            ['purchase_orders', (string) $report['purchase_orders']],
            ['documents', (string) $report['documents']],
            ['shadow_match', (string) $report['shadow']['match']],
            ['shadow_blocked', (string) $report['shadow']['blocked']],
            ['shadow_mismatch', (string) $report['shadow']['mismatch']],
            ['parity_complete', $report['shadow']['parity_complete'] ? 'true' : 'false'],
            ['duration_seconds', (string) $report['duration_seconds']],
            ['business_data_unchanged', $report['business_data_unchanged'] ? 'true' : 'false'],
        ]
    );
    $this->line(json_encode(
        collect($report)->except([
            'business_fingerprint_before',
            'business_fingerprint_after',
        ])->all(),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ));

    return $report['status'] === 'PASS' ? Command::SUCCESS : Command::FAILURE;
})->purpose('Run full ERP-V22-005B sandbox replay, document lifecycle, stress, and negative validation');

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
