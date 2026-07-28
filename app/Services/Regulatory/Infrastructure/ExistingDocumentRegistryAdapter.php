<?php

namespace App\Services\Regulatory\Infrastructure;

use App\Models\DocumentRegistry;
use App\Models\DocumentRegistryActivity;
use App\Models\DocumentRegistryEvidence;
use App\Models\User;
use App\Services\Master\DocumentRegistryService;
use App\Services\Regulatory\Application\RegulatoryAuthorizationService;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Exceptions\RegulatoryException;
use App\Services\Regulatory\Ports\RegulatoryDocumentRegistryPort;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Illuminate\Database\Eloquent\Model;

final readonly class ExistingDocumentRegistryAdapter implements RegulatoryDocumentRegistryPort
{
    public function __construct(
        private DocumentRegistryService $registryService,
        private RegulatoryAuthorizationService $authorization
    ) {}

    public function register(array $document, RegulatoryOperationContext $context): int
    {
        $this->authorization->authorize(
            $context,
            isset($document['branch_id']) ? (int) $document['branch_id'] : null,
            'regulatory.generate'
        );
        $actor = $this->actor($context);
        $source = $this->source($document);
        $registry = $this->registryService->ensureFromPrintDocument([
            'type' => (string) $document['document_type_code'],
            'type_label' => (string) ($document['title'] ?? $document['document_type_code']),
            'number' => (string) $document['document_number'],
            'title' => (string) ($document['title'] ?? $document['document_type_code']),
            'meta' => [
                'document_uid' => $document['document_uid'] ?? null,
                'package_uid' => $document['package_uid'] ?? null,
                'canonical_content_hash' => $document['content_hash'] ?? null,
            ],
            'items' => is_array($document['canonical_payload']['items'] ?? null)
                ? $document['canonical_payload']['items']
                : [],
            'footer_lines' => [],
            'auditable' => $source,
        ], $actor);

        $this->recordActivity((int) $registry->id, 'registered', 'success', $context, [
            'document_uid' => $document['document_uid'] ?? null,
            'canonical_content_hash' => $document['content_hash'] ?? null,
        ]);

        return (int) $registry->id;
    }

    public function recordActivity(
        int $registryId,
        string $action,
        string $status,
        RegulatoryOperationContext $context,
        array $metadata = []
    ): void {
        $registry = DocumentRegistry::query()->findOrFail($registryId);
        $this->authorization->authorize($context, $registry->branch_id, 'regulatory.view');

        DocumentRegistryActivity::query()->create([
            'document_registry_id' => $registryId,
            'action' => $action,
            'status' => $status,
            'format' => $metadata['format'] ?? null,
            'actor_type' => $context->actorType(),
            'actor_identifier' => $context->actorIdentifier(),
            'actor_user_id' => $context->actorUserId(),
            'occurred_at' => $context->requestedAt,
            'artifact_checksum' => $metadata['artifact_checksum'] ?? null,
            'correlation_id' => $context->correlationId,
            'reason' => $metadata['reason'] ?? null,
            'metadata' => $metadata,
        ]);
    }

    public function recordEvidence(
        int $registryId,
        string $evidenceType,
        array $payload,
        RegulatoryOperationContext $context
    ): void {
        $registry = DocumentRegistry::query()->findOrFail($registryId);
        $this->authorization->authorize($context, $registry->branch_id, 'regulatory.view');

        DocumentRegistryEvidence::query()->firstOrCreate([
            'document_registry_id' => $registryId,
            'evidence_type' => $evidenceType,
            'checksum' => RegulatoryPayloadHasher::hash($payload),
        ], [
            'reference_type' => $payload['reference_type'] ?? null,
            'reference_id' => isset($payload['reference_id'])
                ? (string) $payload['reference_id']
                : null,
            'payload' => $payload,
            'actor_type' => $context->actorType(),
            'actor_identifier' => $context->actorIdentifier(),
            'captured_by' => $context->actorUserId(),
            'captured_at' => $context->requestedAt,
            'metadata' => ['correlation_id' => $context->correlationId],
        ]);
    }

    private function actor(RegulatoryOperationContext $context): User
    {
        $userId = $context->actorUserId();
        if ($userId === null) {
            throw new RegulatoryException(
                'REG.REGISTRY.HUMAN_ACTOR_REQUIRED',
                'Official registry publication requires an accountable human actor.'
            );
        }

        return User::query()->with('roles.permissions')->findOrFail($userId);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function source(array $document): Model
    {
        $sourceType = (string) ($document['source_type'] ?? '');
        if ($sourceType === '' || ! is_subclass_of($sourceType, Model::class)) {
            throw new RegulatoryException(
                'REG.REGISTRY.SOURCE_INVALID',
                'A valid source model is required for registry publication.'
            );
        }

        return $sourceType::query()
            ->withoutGlobalScopes()
            ->findOrFail((int) $document['source_id']);
    }
}
