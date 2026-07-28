<?php

declare(strict_types=1);

use App\Enums\DocumentPlatformStatus;
use App\Models\DocumentPlatformActivity;
use App\Models\DocumentPlatformArtifact;
use App\Models\DocumentPlatformDocument;
use App\Models\DocumentRegistry;
use App\Models\DocumentRegistryActivity;
use App\Models\DocumentRegistryArtifact;
use App\Models\DocumentRegistryEvidence;
use App\Models\DocumentType;
use App\Models\User;
use App\Services\DocumentPlatform\Application\DocumentPlatformService;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use Database\Seeders\DocumentPlatformSeeder;
use Database\Seeders\RegulatoryMasterSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DocumentPlatformFixture;

require dirname(__DIR__, 2).'/vendor/autoload.php';

set_time_limit(0);

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

if (config('database.default') !== 'mysql') {
    throw new RuntimeException('MySQL connection is required for the regulatory concurrency validation.');
}

final class RegulatoryConcurrencyFixture
{
    use DocumentPlatformFixture;

    public function snapshot(
        int $documentTypeId,
        string $documentUid,
        int $authorityUserId
    ): CanonicalRegulatorySnapshot {
        return $this->canonicalDocumentSnapshot(
            documentTypeId: $documentTypeId,
            documentUid: $documentUid,
            authorityUserId: $authorityUserId
        );
    }

    public function context(int $userId, string $intent, string $mode = 'generate'): RegulatoryOperationContext
    {
        return $this->documentOperationContext($userId, $intent, $mode);
    }
}

/**
 * @param  list<array{document_id: int, user_id: int, idempotency_key: string}>  $jobs
 * @return list<array<string, mixed>>
 */
function runRegulatoryIssueWorkers(
    string $workerPath,
    string $databaseName,
    array $jobs,
    string $correlationId
): array {
    $environment = array_map(static fn (mixed $value): string => (string) $value, getenv());
    $environment['APP_ENV'] = 'testing';
    $environment['DB_CONNECTION'] = 'mysql';
    $environment['DB_DATABASE'] = $databaseName;
    $environment['CACHE_STORE'] = 'database';
    $environment['DOCUMENT_PLATFORM_AUTHORITATIVE_ENABLED'] = 'true';
    $environment['DOCUMENT_PLATFORM_LOCK_STORE'] = 'database';
    $environment['DOCUMENT_PLATFORM_ISSUE_LOCK_WAIT_SECONDS'] = '30';
    $environment['SESSION_DRIVER'] = 'array';
    $environment['QUEUE_CONNECTION'] = 'sync';
    $environment['MAIL_MAILER'] = 'array';
    $environment['LOG_CHANNEL'] = 'null';
    $startAt = microtime(true) + 5.0;
    $processes = [];

    foreach ($jobs as $index => $job) {
        $configuration = base64_encode(json_encode([
            ...$job,
            'start_at' => $startAt,
            'correlation_id' => $correlationId,
        ], JSON_THROW_ON_ERROR));
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, $workerPath, $configuration],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            dirname(__DIR__, 2),
            $environment,
            ['bypass_shell' => true]
        );
        if (! is_resource($process)) {
            throw new RuntimeException('Failed to start regulatory worker '.$index.'.');
        }

        fclose($pipes[0]);
        $processes[] = compact('process', 'pipes', 'index');
    }

    $results = [];
    foreach ($processes as $entry) {
        $stdout = stream_get_contents($entry['pipes'][1]);
        $stderr = stream_get_contents($entry['pipes'][2]);
        fclose($entry['pipes'][1]);
        fclose($entry['pipes'][2]);
        $status = proc_get_status($entry['process']);
        $exitCode = proc_close($entry['process']);
        if ($exitCode === -1 && ($status['running'] ?? false) === false) {
            $exitCode = (int) ($status['exitcode'] ?? -1);
        }

        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/', trim((string) $stdout)) ?: [])
        ));
        $decoded = $lines === [] ? null : json_decode((string) end($lines), true);
        if ($exitCode !== 0 || ! is_array($decoded)) {
            $results[] = [
                'success' => false,
                'worker' => $entry['index'],
                'exit_code' => $exitCode,
                'stdout' => trim((string) $stdout),
                'stderr' => trim((string) $stderr),
            ];

            continue;
        }

        $results[] = $decoded;
    }

    return $results;
}

/**
 * @param  list<array<string, mixed>>  $results
 * @return array<string, mixed>
 */
function summarizeRegulatoryWorkers(string $name, array $results, float $durationSeconds): array
{
    $successful = array_values(array_filter(
        $results,
        static fn (array $result): bool => ($result['success'] ?? false) === true
    ));
    $numbers = array_values(array_filter(array_column($successful, 'document_number')));
    $registryIds = array_map('intval', array_values(array_filter(
        array_column($successful, 'registry_id')
    )));

    return [
        'name' => $name,
        'attempts' => count($results),
        'success' => count($successful),
        'failure' => count($results) - count($successful),
        'unique_numbers' => count(array_unique($numbers)),
        'unique_registry_ids' => count(array_unique($registryIds)),
        'duration_seconds' => round($durationSeconds, 3),
        'failures' => array_values(array_filter(
            $results,
            static fn (array $result): bool => ($result['success'] ?? false) !== true
        )),
    ];
}

$databaseName = 'apotek_reg_validation_'.now()->format('Ymd_His').'_'.bin2hex(random_bytes(3));
$runPrefix = 'REGVAL-'.strtoupper(bin2hex(random_bytes(4)));
$workerPath = __DIR__.'/erp_v22_regulatory_worker.php';
$adminPdo = DB::connection('mysql')->getPdo();
$documentUids = [];
$report = [
    'database' => $databaseName,
    'run_prefix' => $runPrefix,
    'started_at' => now()->toISOString(),
    'phases' => [],
    'integrity' => [],
    'failures' => [],
];

try {
    $adminPdo->exec('CREATE DATABASE `'.$databaseName.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => $databaseName,
        'document_platform.authoritative_enabled' => true,
        'document_platform.lock_store' => 'database',
        'document_platform.issue_lock_wait_seconds' => 30,
    ]);
    DB::purge('mysql');
    DB::reconnect('mysql');

    Artisan::call('migrate', ['--force' => true]);
    Artisan::call('db:seed', ['--class' => RegulatoryMasterSeeder::class, '--force' => true]);
    Artisan::call('db:seed', ['--class' => DocumentPlatformSeeder::class, '--force' => true]);

    $creator = User::factory()->create();
    $reviewer = User::factory()->create();
    $approver = User::factory()->create();
    $issuers = User::factory()->count(100)->create()->values();
    $documentTypeId = (int) DocumentType::query()
        ->where('code', 'REGULAR_DRUG_ORDER')
        ->value('id');
    $fixture = new RegulatoryConcurrencyFixture;
    $platform = app(DocumentPlatformService::class);

    $prepareApproved = function (string $uid, int $authorityUserId) use (
        $fixture,
        $platform,
        $documentTypeId,
        $creator,
        $reviewer,
        $approver,
        &$documentUids
    ): DocumentPlatformDocument {
        $documentUids[] = $uid;
        $document = $platform->prepare(
            $fixture->snapshot($documentTypeId, $uid, $authorityUserId),
            $uid,
            $fixture->context((int) $creator->id, 'prepare-'.$uid)
        );
        $generated = $platform->generate(
            $document,
            $fixture->context((int) $creator->id, 'generate-'.$uid),
            ['print_html']
        );
        $reviewed = $platform->submitForReview(
            $generated['document'],
            $fixture->context((int) $reviewer->id, 'review-'.$uid),
            'Regulatory concurrency validation.'
        );

        return $platform->approve(
            $reviewed,
            $fixture->context((int) $approver->id, 'approve-'.$uid, 'issue'),
            'Approved for isolated concurrency validation.'
        );
    };

    foreach ([10, 25, 50, 100] as $size) {
        $uid = $runPrefix.'-REPLAY-'.$size;
        $authorityUserId = (int) $issuers[0]->id;
        $document = $prepareApproved($uid, $authorityUserId);
        $jobs = [];
        foreach (range(0, $size - 1) as $index) {
            $jobs[] = [
                'document_id' => (int) $document->id,
                'user_id' => $authorityUserId,
                'idempotency_key' => $uid.'-WORKER-'.$index,
            ];
        }
        $startedAt = microtime(true);
        $results = runRegulatoryIssueWorkers(
            $workerPath,
            $databaseName,
            $jobs,
            $runPrefix.'-REPLAY-'.$size
        );
        $phase = summarizeRegulatoryWorkers(
            'Same document issue burst '.$size,
            $results,
            microtime(true) - $startedAt
        );
        $document->refresh();
        $phase['registry_rows'] = DocumentRegistry::query()
            ->where('source_key', 'enterprise-document:'.$uid)
            ->count();
        $phase['issued_artifacts'] = DocumentPlatformArtifact::query()
            ->where('document_platform_document_id', $document->id)
            ->where('is_preview', false)
            ->count();
        $phase['registry_artifacts'] = DocumentRegistryArtifact::query()
            ->where('document_registry_id', $document->document_registry_id)
            ->count();
        $phase['registry_issue_activities'] = DocumentRegistryActivity::query()
            ->where('document_registry_id', $document->document_registry_id)
            ->where('action', 'issued')
            ->count();
        $phase['platform_issue_activities'] = DocumentPlatformActivity::query()
            ->where('document_platform_document_id', $document->id)
            ->where('action', 'issued')
            ->count();
        $phase['signature_evidence'] = DocumentRegistryEvidence::query()
            ->where('document_registry_id', $document->document_registry_id)
            ->where('evidence_type', 'signature')
            ->count();
        $report['phases'][] = $phase;

        if ($phase['success'] !== $size
            || $phase['failure'] !== 0
            || $phase['unique_numbers'] !== 1
            || $phase['unique_registry_ids'] !== 1
            || $phase['registry_rows'] !== 1
            || $phase['issued_artifacts'] !== 1
            || $phase['registry_artifacts'] !== 1
            || $phase['registry_issue_activities'] !== 1
            || $phase['platform_issue_activities'] !== 1
            || $phase['signature_evidence'] !== 1
            || $document->status !== DocumentPlatformStatus::Issued) {
            $report['failures'][] = $phase['name'].' failed exact-once integrity.';
        }
    }

    $uniqueDocuments = [];
    foreach (range(1, 100) as $index) {
        $uid = $runPrefix.'-UNIQUE-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT);
        $uniqueDocuments[] = $prepareApproved($uid, (int) $issuers[$index - 1]->id);
    }
    $jobs = [];
    foreach ($uniqueDocuments as $index => $document) {
        $jobs[] = [
            'document_id' => (int) $document->id,
            'user_id' => (int) $issuers[$index]->id,
            'idempotency_key' => $runPrefix.'-UNIQUE-WORKER-'.$index,
        ];
    }
    $startedAt = microtime(true);
    $results = runRegulatoryIssueWorkers(
        $workerPath,
        $databaseName,
        $jobs,
        $runPrefix.'-UNIQUE-100'
    );
    $phase = summarizeRegulatoryWorkers(
        'Distinct document issue burst 100',
        $results,
        microtime(true) - $startedAt
    );
    $documentIds = array_map(
        static fn (DocumentPlatformDocument $document): int => (int) $document->id,
        $uniqueDocuments
    );
    $issuedDocuments = DocumentPlatformDocument::query()
        ->whereIn('id', $documentIds)
        ->where('status', DocumentPlatformStatus::Issued->value)
        ->get();
    $registryIds = $issuedDocuments->pluck('document_registry_id')->filter()->map('intval')->all();
    $phase['issued_documents'] = $issuedDocuments->count();
    $phase['registry_rows'] = DocumentRegistry::query()->whereIn('id', $registryIds)->count();
    $phase['issued_artifacts'] = DocumentPlatformArtifact::query()
        ->whereIn('document_platform_document_id', $documentIds)
        ->where('is_preview', false)
        ->count();
    $phase['registry_artifacts'] = DocumentRegistryArtifact::query()
        ->whereIn('document_registry_id', $registryIds)
        ->count();
    $phase['signature_evidence'] = DocumentRegistryEvidence::query()
        ->whereIn('document_registry_id', $registryIds)
        ->where('evidence_type', 'signature')
        ->count();
    $phase['duplicate_official_numbers'] = DB::query()->fromSub(
        DocumentPlatformDocument::query()
            ->whereIn('id', $documentIds)
            ->select('official_document_number')
            ->groupBy('official_document_number')
            ->havingRaw('COUNT(*) > 1'),
        'duplicate_document_numbers'
    )->count();
    $report['phases'][] = $phase;

    if ($phase['success'] !== 100
        || $phase['failure'] !== 0
        || $phase['unique_numbers'] !== 100
        || $phase['unique_registry_ids'] !== 100
        || $phase['issued_documents'] !== 100
        || $phase['registry_rows'] !== 100
        || $phase['issued_artifacts'] !== 100
        || $phase['registry_artifacts'] !== 100
        || $phase['signature_evidence'] !== 100
        || $phase['duplicate_official_numbers'] !== 0) {
        $report['failures'][] = $phase['name'].' failed unique issuance integrity.';
    }

    $checksumMismatch = 0;
    foreach (DocumentPlatformArtifact::query()
        ->whereIn('document_platform_document_id', $documentIds)
        ->where('is_preview', false)
        ->get() as $artifact) {
        $path = Storage::disk($artifact->storage_disk)->path($artifact->storage_path);
        $checksum = hash_file('sha256', $path);
        if ($checksum === false || ! hash_equals((string) $artifact->checksum, $checksum)) {
            $checksumMismatch++;
        }
    }
    $sourceSnapshotHashMismatch = 0;
    $documentContentHashMismatch = 0;
    $registryContentHashMismatch = 0;
    foreach ($issuedDocuments as $document) {
        $sourceHash = (string) (
            ($document->snapshot_payload ?? [])['source_lineage']['source_hash']
            ?? ''
        );
        $documentHash = (string) (($document->document_payload ?? [])['content_hash'] ?? '');
        if (! hash_equals((string) $document->source_snapshot_hash, $sourceHash)) {
            $sourceSnapshotHashMismatch++;
        }
        if (! hash_equals((string) $document->canonical_document_hash, $documentHash)) {
            $documentContentHashMismatch++;
        }
        $registry = DocumentRegistry::query()->find($document->document_registry_id);
        if (! $registry instanceof DocumentRegistry
            || ! hash_equals((string) $document->canonical_document_hash, (string) $registry->content_hash)) {
            $registryContentHashMismatch++;
        }
    }
    $report['integrity'] = [
        'checksum_mismatch' => $checksumMismatch,
        'source_snapshot_hash_mismatch' => $sourceSnapshotHashMismatch,
        'document_content_hash_mismatch' => $documentContentHashMismatch,
        'registry_content_hash_mismatch' => $registryContentHashMismatch,
        'orphan_platform_artifact' => DocumentPlatformArtifact::query()
            ->whereDoesntHave('document')
            ->count(),
        'orphan_registry_artifact' => DocumentRegistryArtifact::query()
            ->whereDoesntHave('registry')
            ->count(),
        'orphan_registry_evidence' => DocumentRegistryEvidence::query()
            ->whereDoesntHave('registry')
            ->count(),
    ];
    foreach ($report['integrity'] as $check => $count) {
        if ((int) $count !== 0) {
            $report['failures'][] = $check.' returned '.$count.'.';
        }
    }

    $report['completed_at'] = now()->toISOString();
    $report['status'] = $report['failures'] === [] ? 'PASS' : 'FAIL';
} catch (Throwable $exception) {
    $report['status'] = 'FAIL';
    $report['failures'][] = $exception::class.': '.$exception->getMessage();
    $report['trace'] = $exception->getTraceAsString();
} finally {
    try {
        foreach ($documentUids as $uid) {
            Storage::disk('local')->deleteDirectory('document-platform/previews/'.$uid);
            Storage::disk('local')->deleteDirectory('document-platform/issued/'.$uid);
        }
        DB::disconnect('mysql');
        $adminPdo->exec('DROP DATABASE IF EXISTS `'.$databaseName.'`');
        $report['database_dropped'] = true;
    } catch (Throwable $cleanupException) {
        $report['database_dropped'] = false;
        $report['failures'][] = 'Cleanup failed: '.$cleanupException->getMessage();
        $report['status'] = 'FAIL';
    }
}

echo 'ERP_V22_REGULATORY_CONCURRENCY_RESULT='.json_encode(
    $report,
    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
).PHP_EOL;
exit(($report['status'] ?? 'FAIL') === 'PASS' ? 0 : 1);
