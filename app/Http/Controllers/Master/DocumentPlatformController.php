<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\DocumentPlatformBatch;
use App\Models\DocumentPlatformDocument;
use App\Models\PurchaseOrder;
use App\Services\DocumentPlatform\Application\DocumentPlatformBatchService;
use App\Services\DocumentPlatform\Application\DocumentPlatformService;
use App\Services\DocumentPlatform\Infrastructure\OperationalPurchaseOrderDocumentAdapter;
use App\Services\Regulatory\Application\RegulatoryOperationContextFactory;
use App\Services\Regulatory\Contracts\CanonicalRegulatorySnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentPlatformController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DocumentPlatformDocument::query()
            ->with(['documentType', 'branch', 'supplier'])
            ->latest('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('document_type_code')) {
            $query->where('document_type_code', $request->string('document_type_code')->toString());
        }
        if ($request->filled('branch_id')) {
            $query->where('branch_id', (int) $request->input('branch_id'));
        }

        return response()->json([
            'data' => $query
                ->paginate(min(100, max(1, (int) $request->input('per_page', 25))))
                ->withQueryString(),
        ]);
    }

    public function preparePurchaseOrder(
        Request $request,
        PurchaseOrder $purchaseOrder,
        OperationalPurchaseOrderDocumentAdapter $adapter,
        RegulatoryOperationContextFactory $contexts,
        DocumentPlatformService $platform
    ): JsonResponse {
        $validated = $request->validate([
            'formats' => ['nullable', 'array', 'min:1'],
            'formats.*' => ['string', 'in:pdf,xlsx,print_html'],
        ]);
        $context = $contexts->make(
            mode: 'preview',
            intent: OperationalPurchaseOrderDocumentAdapter::INTENT,
            idempotencyKey: 'document-platform-preview:po:'.$purchaseOrder->id,
            scope: ['branch_ids' => [$purchaseOrder->branch_id]],
            options: ['persist' => false]
        );
        $planning = $adapter->plan($purchaseOrder, $context);

        $documents = [];
        foreach ($planning->snapshot->documents as $snapshotDocument) {
            $uid = (string) ($snapshotDocument['document_uid'] ?? '');
            if ($uid === '') {
                continue;
            }
            $platformDocument = $platform->prepare(
                $this->canonicalSnapshotForExistingDocument($planning->snapshot, $uid),
                $uid,
                $context
            );
            $platformDocument = $platform->ensureOperationalDocumentNumber($platformDocument, $context);
            $preview = $platform->preview($platformDocument, $context, $validated['formats'] ?? null);
            $documents[] = [
                'document' => $platform->payload($preview['document']),
                'artifacts' => array_map(
                    static fn ($artifact): array => [
                        'id' => $artifact->id,
                        'format' => $artifact->format->value,
                        'preview' => true,
                        'checksum' => $artifact->checksum,
                        'content_hash' => $artifact->content_hash,
                        'download_url' => route('document-platform.download', [
                            'documentPlatformDocument' => $artifact->document_platform_document_id,
                            'format' => $artifact->format->value,
                        ]),
                    ],
                    array_values($preview['artifacts'])
                ),
            ];
        }

        return response()->json([
            'data' => [
                'purchase_order_id' => $purchaseOrder->id,
                'resolution' => $planning->resolution,
                'documents' => $documents,
            ],
        ]);
    }

    public function generatePurchaseOrder(
        Request $request,
        PurchaseOrder $purchaseOrder,
        OperationalPurchaseOrderDocumentAdapter $adapter,
        RegulatoryOperationContextFactory $contexts,
        DocumentPlatformService $platform
    ): JsonResponse {
        $validated = $request->validate([
            'formats' => ['nullable', 'array', 'min:1'],
            'formats.*' => ['string', 'in:pdf,xlsx,print_html'],
        ]);
        $context = $contexts->make(
            mode: 'generate',
            intent: OperationalPurchaseOrderDocumentAdapter::INTENT,
            idempotencyKey: 'document-platform-generate:po:'.$purchaseOrder->id,
            scope: ['branch_ids' => [$purchaseOrder->branch_id]],
            options: ['persist' => true]
        );
        $planning = $adapter->plan($purchaseOrder, $context);
        $documents = [];
        foreach ($planning->snapshot->documents as $snapshotDocument) {
            $uid = (string) ($snapshotDocument['document_uid'] ?? '');
            if ($uid === '') {
                continue;
            }
            $platformDocument = $platform->prepare(
                $this->canonicalSnapshotForExistingDocument($planning->snapshot, $uid),
                $uid,
                $context
            );
            $generated = $platform->generate($platformDocument, $context, $validated['formats'] ?? null);
            $documents[] = [
                'document' => $platform->payload($generated['document']),
                'artifacts' => array_values(array_map(
                    static fn ($artifact): array => [
                        'id' => $artifact->id,
                        'format' => $artifact->format->value,
                        'preview' => false,
                        'checksum' => $artifact->checksum,
                        'content_hash' => $artifact->content_hash,
                    ],
                    $generated['artifacts']
                )),
            ];
        }

        return response()->json(['data' => ['documents' => $documents]]);
    }

    public function preview(
        Request $request,
        DocumentPlatformDocument $documentPlatformDocument,
        DocumentPlatformService $platform,
        RegulatoryOperationContextFactory $contexts
    ): JsonResponse|Response {
        $validated = $request->validate([
            'formats' => ['nullable', 'array', 'min:1'],
            'formats.*' => ['string', 'in:pdf,xlsx,print_html'],
            'format' => ['nullable', 'string', 'in:print_html'],
        ]);
        $context = $contexts->make(
            mode: 'preview',
            intent: 'document_platform.preview',
            idempotencyKey: 'document-platform-preview:'.$documentPlatformDocument->document_uid
        );
        $formats = isset($validated['format'])
            ? [$validated['format']]
            : ($validated['formats'] ?? null);
        $result = $platform->preview($documentPlatformDocument, $context, $formats);

        if (($validated['format'] ?? null) === 'print_html') {
            $artifact = $result['artifacts']['print_html'];
            $contents = Storage::disk($artifact->storage_disk ?: 'local')->get($artifact->storage_path);

            return response($contents, 200, [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Content-Disposition' => 'inline',
                'X-Document-Checksum' => $artifact->checksum,
            ]);
        }

        return response()->json([
            'data' => [
                'document' => $platform->payload($result['document']),
                'artifacts' => $this->artifactPayload($result['artifacts'], true),
            ],
        ]);
    }

    public function submitForReview(
        Request $request,
        DocumentPlatformDocument $documentPlatformDocument,
        DocumentPlatformService $platform,
        RegulatoryOperationContextFactory $contexts
    ): JsonResponse {
        $context = $contexts->make(
            mode: 'generate',
            intent: 'document_platform.submit_review',
            idempotencyKey: 'document-platform-review:'.$documentPlatformDocument->document_uid
        );
        $document = $platform->submitForReview(
            $documentPlatformDocument,
            $context,
            $request->string('reason')->toString() ?: null
        );

        return response()->json(['data' => $platform->payload($document)]);
    }

    public function approve(
        Request $request,
        DocumentPlatformDocument $documentPlatformDocument,
        DocumentPlatformService $platform,
        RegulatoryOperationContextFactory $contexts
    ): JsonResponse {
        $context = $contexts->make(
            mode: 'issue',
            intent: 'document_platform.approve',
            idempotencyKey: 'document-platform-approve:'.$documentPlatformDocument->document_uid
        );
        $document = $platform->approve(
            $documentPlatformDocument,
            $context,
            $request->string('reason')->toString() ?: null
        );

        return response()->json(['data' => $platform->payload($document)]);
    }

    public function issue(
        Request $request,
        DocumentPlatformDocument $documentPlatformDocument,
        DocumentPlatformService $platform,
        RegulatoryOperationContextFactory $contexts
    ): JsonResponse {
        $validated = $request->validate([
            'formats' => ['nullable', 'array', 'min:1'],
            'formats.*' => ['string', 'in:pdf,xlsx,print_html'],
        ]);
        $context = $contexts->make(
            mode: 'issue',
            intent: 'document_platform.issue',
            idempotencyKey: 'document-platform-issue:'.$documentPlatformDocument->document_uid
        );
        $result = $platform->issue(
            $documentPlatformDocument,
            $context,
            $validated['formats'] ?? null,
            $request->string('reason')->toString() ?: null
        );

        return response()->json([
            'data' => [
                'document' => $platform->payload($result['document']),
                'signature' => $result['signature'],
                'artifacts' => $this->artifactPayload($result['artifacts'], false),
            ],
        ]);
    }

    public function archive(
        Request $request,
        DocumentPlatformDocument $documentPlatformDocument,
        DocumentPlatformService $platform,
        RegulatoryOperationContextFactory $contexts
    ): JsonResponse {
        $context = $contexts->make(
            mode: 'issue',
            intent: 'document_platform.archive',
            idempotencyKey: 'document-platform-archive:'.$documentPlatformDocument->document_uid
        );
        $document = $platform->archive(
            $documentPlatformDocument,
            $context,
            $request->string('reason')->toString() ?: null
        );

        return response()->json(['data' => $platform->payload($document)]);
    }

    public function download(
        DocumentPlatformDocument $documentPlatformDocument,
        string $format,
        DocumentPlatformService $platform,
        RegulatoryOperationContextFactory $contexts
    ): Response {
        abort_unless(in_array($format, ['pdf', 'xlsx', 'print_html'], true), 404);
        $context = $contexts->make(
            mode: 'generate',
            intent: 'document_platform.download',
            idempotencyKey: 'document-platform-download:'.$documentPlatformDocument->document_uid.':'.$format
        );
        $download = $platform->download($documentPlatformDocument, $format, $context);

        return response($download['contents'], 200, [
            'Content-Type' => $download['mime_type'],
            'Content-Disposition' => 'attachment; filename="'.$download['filename'].'"',
            'Content-Length' => (string) strlen($download['contents']),
            'X-Document-Checksum' => $download['artifact']->checksum,
        ]);
    }

    public function print(
        Request $request,
        DocumentPlatformDocument $documentPlatformDocument,
        DocumentPlatformService $platform,
        RegulatoryOperationContextFactory $contexts
    ): Response {
        $context = $contexts->make(
            mode: 'generate',
            intent: 'document_platform.print',
            idempotencyKey: 'document-platform-print:'.$documentPlatformDocument->document_uid
        );
        $download = $platform->download(
            $documentPlatformDocument,
            'print_html',
            $context
        );
        $platform->recordPrintRequest(
            $documentPlatformDocument,
            $context,
            max(1, (int) $request->input('copies', 1)),
            $request->boolean('reprint')
        );

        return response($download['contents'], 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'X-Document-Checksum' => $download['artifact']->checksum,
        ]);
    }

    public function bulkGenerate(
        Request $request,
        DocumentPlatformBatchService $batches,
        RegulatoryOperationContextFactory $contexts
    ): JsonResponse {
        $validated = $request->validate([
            'document_ids' => ['required', 'array', 'min:1', 'max:100'],
            'document_ids.*' => ['integer', 'distinct'],
            'formats' => ['nullable', 'array', 'min:1'],
            'formats.*' => ['string', 'in:pdf,xlsx,print_html'],
            'preview' => ['sometimes', 'boolean'],
        ]);
        $documents = DocumentPlatformDocument::query()
            ->whereIn('id', $validated['document_ids'])
            ->get();
        abort_if($documents->count() !== count($validated['document_ids']), 404, 'Dokumen tidak ditemukan.');
        $context = $contexts->make(
            mode: ($validated['preview'] ?? false) ? 'preview' : 'generate',
            intent: 'document_platform.bulk_generate',
            idempotencyKey: 'document-platform-bulk:'.sha1(implode(',', $validated['document_ids']))
        );
        $result = $batches->generate(
            $documents,
            $context,
            $validated['formats'] ?? null,
            (bool) ($validated['preview'] ?? false)
        );

        return response()->json(['data' => $result->toArray()]);
    }

    public function bulkDownload(
        DocumentPlatformBatch $documentPlatformBatch,
        RegulatoryOperationContextFactory $contexts
    ): StreamedResponse {
        $context = $contexts->make(
            mode: 'generate',
            intent: 'document_platform.bulk_download',
            idempotencyKey: 'document-platform-bulk-download:'.$documentPlatformBatch->batch_uid
        );
        abort_unless(
            $context->allows((string) config('document_platform.permissions.download')),
            403
        );
        $documentIds = $documentPlatformBatch->items()
            ->whereNotNull('document_platform_document_id')
            ->pluck('document_platform_document_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values();
        $accessibleDocumentCount = DocumentPlatformDocument::query()
            ->whereKey($documentIds->all())
            ->count();
        abort_unless(
            $documentIds->isNotEmpty()
                && $accessibleDocumentCount === $documentIds->count(),
            403,
            'Arsip bulk memuat dokumen di luar cakupan cabang actor.'
        );
        abort_unless($documentPlatformBatch->storageExists(), 404, 'Arsip bulk belum tersedia.');

        return Storage::disk($documentPlatformBatch->storage_disk ?: 'local')
            ->download(
                $documentPlatformBatch->zip_path,
                $documentPlatformBatch->batch_uid.'.zip'
            );
    }

    /** @param array<string, mixed> $artifacts */
    private function artifactPayload(array $artifacts, bool $preview): array
    {
        return array_values(array_map(
            static fn ($artifact): array => [
                'id' => $artifact->id,
                'format' => $artifact->format->value,
                'version' => $artifact->version,
                'preview' => $preview,
                'checksum' => $artifact->checksum,
                'content_hash' => $artifact->content_hash,
                'filename' => $artifact->fileName(),
            ],
            $artifacts
        ));
    }

    private function canonicalSnapshotForExistingDocument(
        CanonicalRegulatorySnapshot $current,
        string $documentUid
    ): CanonicalRegulatorySnapshot {
        $existing = DocumentPlatformDocument::query()
            ->where('document_uid', $documentUid)
            ->first();
        if (! $existing instanceof DocumentPlatformDocument) {
            return $current;
        }

        $stored = CanonicalRegulatorySnapshot::fromArray((array) $existing->snapshot_payload);
        $currentSource = $current->sourceLineage;
        $storedSource = $stored->sourceLineage;
        $sameSourceVersion = ($currentSource['source_type'] ?? null) === ($storedSource['source_type'] ?? null)
            && (string) ($currentSource['source_id'] ?? '') === (string) ($storedSource['source_id'] ?? '')
            && ($currentSource['source_version'] ?? null) === ($storedSource['source_version'] ?? null);

        return $sameSourceVersion ? $stored : $current;
    }
}
