<?php

declare(strict_types=1);

use App\Models\DocumentPlatformDocument;
use App\Services\DocumentPlatform\Application\DocumentPlatformService;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

$payload = json_decode(
    base64_decode((string) ($argv[1] ?? ''), true) ?: '',
    true,
    flags: JSON_THROW_ON_ERROR
);
$startAt = (float) ($payload['start_at'] ?? microtime(true));
while (microtime(true) < $startAt) {
    usleep(1000);
}

config([
    'document_platform.authoritative_enabled' => true,
    'document_platform.lock_store' => 'database',
    'document_platform.issue_lock_wait_seconds' => 30,
]);

try {
    $document = DocumentPlatformDocument::query()->findOrFail(
        (int) $payload['document_id']
    );
    $userId = (int) $payload['user_id'];
    $at = CarbonImmutable::now();
    $context = new RegulatoryOperationContext(
        mode: 'issue',
        intent: 'regulatory-concurrency-issue',
        requestId: 'REQ-'.strtoupper(bin2hex(random_bytes(8))),
        correlationId: (string) $payload['correlation_id'],
        idempotencyKey: (string) $payload['idempotency_key'],
        requestedAt: $at,
        effectiveAt: $at,
        actor: [
            'type' => 'human',
            'identifier' => 'USER:'.$userId,
            'user_id' => $userId,
        ],
        permissions: ['*'],
        scope: ['all_branches' => true]
    );
    $result = app(DocumentPlatformService::class)->issue(
        $document,
        $context,
        ['print_html']
    );

    echo json_encode([
        'success' => true,
        'document_id' => (int) $result['document']->id,
        'document_number' => (string) $result['document']->official_document_number,
        'registry_id' => (int) $result['document']->document_registry_id,
        'artifact_count' => count($result['artifacts']),
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    echo json_encode([
        'success' => false,
        'exception' => $exception::class,
        'message' => $exception->getMessage(),
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit(1);
}
