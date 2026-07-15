<?php

namespace App\Http\Controllers\Printing;

use App\Enums\ReturnOrderType;
use App\Http\Controllers\Controller;
use App\Models\DocumentRegistry;
use App\Models\ReturnOrder;
use App\Services\Master\AuditTrailService;
use App\Services\Master\DocumentRegistryService;
use App\Services\Master\DocumentTemplateService;
use App\Services\Master\ReturnOrderService;
use App\Services\Printing\ReceiptService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PrintController extends Controller
{
    public function config(ReceiptService $receiptService): JsonResponse
    {
        return response()->json([
            'data' => $receiptService->clientConfig(),
        ]);
    }

    public function status(Request $request, ReceiptService $receiptService): JsonResponse
    {
        return response()->json([
            'data' => $receiptService->printerStatus($request->query('printer')),
        ]);
    }

    public function preview(Request $request, ReceiptService $receiptService, DocumentRegistryService $documentRegistryService, string $type, string $id): View
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);
        $registry = $this->registerDocument($request, $receiptService, $documentRegistryService, $document);
        $this->auditCustomerReturnDocument($request, 'return.customer_document_previewed', 'previewed', $document, $registry, 'Customer Return Previewed.');

        return view('prints.preview', [
            'document' => $document,
            'printConfig' => $receiptService->clientConfig(),
            'templates' => $receiptService->templates(),
            'printers' => $receiptService->printerDrivers(),
            'autoPrint' => $request->boolean('auto_print'),
        ]);
    }

    public function html(Request $request, ReceiptService $receiptService, DocumentRegistryService $documentRegistryService, string $type, string $id): View
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);
        $this->registerDocument($request, $receiptService, $documentRegistryService, $document);

        return view('prints.receipt', [
            'document' => $document,
        ]);
    }

    public function pdf(Request $request, ReceiptService $receiptService, DocumentRegistryService $documentRegistryService, string $type, string $id): Response
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);
        $fileName = str($document['number'] ?? 'print')
            ->replaceMatches('/[^A-Za-z0-9\-_]+/', '-')
            ->trim('-')
            ->append('.pdf')
            ->toString();
        $pdf = $receiptService->pdf($document);
        $registry = $this->registerDocument($request, $receiptService, $documentRegistryService, $document, $pdf);
        $this->auditCustomerReturnDocument($request, 'return.customer_document_exported_pdf', 'exported_pdf', $document, $registry, 'Customer Return Exported PDF.');

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$fileName.'"',
        ]);
    }

    public function excel(
        Request $request,
        ReceiptService $receiptService,
        DocumentRegistryService $documentRegistryService,
        DocumentTemplateService $documentTemplateService,
        string $type,
        string $id
    ): Response {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);
        $excel = $documentTemplateService->excelFromPrintDocument($document);
        $registry = $this->registerDocument($request, $receiptService, $documentRegistryService, $document);

        $documentRegistryService->recordPrintActivity($registry, $request->user(), [
            ...$this->printOptions($request),
            'action' => 'export_excel',
            'status' => 'success',
            'template' => $excel['template']->template_key,
            'message' => 'Dokumen Excel dibuat dari template aktif.',
            'meta' => [
                'document_template_id' => $excel['template']->id,
                'document_template_version' => $excel['template']->version,
                'source_file' => $excel['template']->original_filename,
                'mapping_applied' => $excel['filled'],
            ],
        ]);
        $this->auditCustomerReturnDocument($request, 'return.customer_document_exported_excel', 'exported_excel', $document, $registry, 'Customer Return Exported Excel.');

        return response($excel['contents'], 200, [
            'Content-Type' => $excel['mime_type'],
            'Content-Disposition' => 'attachment; filename="'.$excel['filename'].'"',
        ]);
    }

    public function reprint(Request $request, ReceiptService $receiptService, DocumentRegistryService $documentRegistryService, string $type, string $id): JsonResponse
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);
        $registry = $this->registerDocument($request, $receiptService, $documentRegistryService, $document);

        $document = $receiptService->recordReprint($type, $id, $request->user(), $this->printOptions($request));
        $documentRegistryService->recordPrintActivity($registry, $request->user(), [
            ...$this->printOptions($request),
            'action' => 'reprint',
            'status' => 'reprint',
            'message' => 'Cetak ulang dicatat.',
        ]);
        $this->auditCustomerReturnDocument($request, 'return.customer_document_reprinted', 'reprinted', $document, $registry, 'Customer Return Reprinted.');

        return response()->json([
            'message' => 'Cetak ulang dicatat pada audit trail.',
            'data' => [
                'number' => $document['number'],
                'preview_url' => $document['actions']['preview_url'],
                'pdf_url' => $document['actions']['pdf_url'],
                'copy_count' => $document['copy_count'],
            ],
        ]);
    }

    public function activity(Request $request, ReceiptService $receiptService, DocumentRegistryService $documentRegistryService, string $type, string $id): JsonResponse
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);
        $registry = $this->registerDocument($request, $receiptService, $documentRegistryService, $document);

        $document = $receiptService->recordPrintActivity($type, $id, $request->user(), [
            ...$this->printOptions($request),
            'status' => $request->string('status')->toString() ?: 'attempt',
            'message' => $request->input('message'),
            'error' => $request->input('error'),
        ]);
        $documentRegistryService->recordPrintActivity($registry, $request->user(), [
            ...$this->printOptions($request),
            'action' => 'print',
            'status' => $request->string('status')->toString() ?: 'attempt',
            'message' => $request->input('message'),
            'error' => $request->input('error'),
        ]);

        if (in_array($request->string('status')->toString(), ['success', 'sent'], true)) {
            $this->auditCustomerReturnDocument($request, 'return.customer_document_printed', 'printed', $document, $registry, 'Customer Return Printed.');
        }

        return response()->json([
            'message' => 'Aktivitas print dicatat.',
            'data' => [
                'number' => $document['number'],
                'copy_count' => $document['copy_count'],
            ],
        ]);
    }

    public function network(Request $request, ReceiptService $receiptService, DocumentRegistryService $documentRegistryService, string $type, string $id): JsonResponse
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);
        $registry = $this->registerDocument($request, $receiptService, $documentRegistryService, $document);

        $result = $receiptService->networkPrint($type, $id, $request->user(), $this->printOptions($request));
        $documentRegistryService->recordPrintActivity($registry, $request->user(), [
            ...$this->printOptions($request),
            'action' => 'network_print',
            'printer' => 'network',
            'status' => $result['ok'] ? 'success' : 'failed',
            'message' => $result['message'] ?? null,
            'error' => $result['ok'] ? null : ($result['message'] ?? null),
        ]);

        if ($result['ok']) {
            $this->auditCustomerReturnDocument($request, 'return.customer_document_printed', 'printed', $document, $registry, 'Customer Return Printed.');
        }

        return response()->json([
            'message' => $result['message'],
            'data' => $result,
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function authorizeDocument(array $document): void
    {
        $auditable = $document['auditable'] ?? null;

        if ($auditable instanceof Model && Gate::getPolicyFor($auditable) !== null) {
            Gate::authorize('view', $auditable);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function printOptions(Request $request): array
    {
        return $request->only(['template', 'paper_size', 'printer', 'copy_count']);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function registerDocument(
        Request $request,
        ReceiptService $receiptService,
        DocumentRegistryService $documentRegistryService,
        array $document,
        ?string $pdf = null
    ): DocumentRegistry {
        $auditable = $document['auditable'] ?? null;
        if ($auditable instanceof ReturnOrder) {
            app(ReturnOrderService::class)->validateCustomerReturnDocumentGeneration(
                $auditable,
                $request->user(),
                (string) ($document['type'] ?? '')
            );
        }

        $registry = $documentRegistryService->ensureFromPrintDocument($document, $request->user(), $this->printOptions($request));

        if (! $registry->storageExists()) {
            $documentRegistryService->storePdf($registry, $pdf ?? $receiptService->pdf($document), $request->user());
        }

        $registry = $registry->refresh();
        $this->auditCustomerReturnDocument($request, 'return.customer_document_generated', 'generated', $document, $registry, 'Customer Return Document Generated.');

        return $registry;
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $extra
     */
    private function auditCustomerReturnDocument(
        Request $request,
        string $event,
        string $action,
        array $document,
        ?DocumentRegistry $registry,
        string $description,
        array $extra = []
    ): void {
        $returnOrder = $document['auditable'] ?? null;

        if (! $returnOrder instanceof ReturnOrder || $returnOrder->type !== ReturnOrderType::Sale) {
            return;
        }

        if (! in_array((string) ($document['type'] ?? ''), [ReceiptService::CUSTOMER_RETURN_NOTE, ReceiptService::EXCHANGE_SETTLEMENT_NOTE], true)) {
            return;
        }

        app(AuditTrailService::class)->record(
            $event,
            $action,
            $request->user()?->id,
            'returns',
            $returnOrder,
            null,
            [
                'document_number' => $document['number'] ?? null,
                'document_type' => $document['type'] ?? null,
                'registry_id' => $registry?->id,
                'registry_version' => $registry?->version,
                'registry_status' => $registry?->status?->value,
                ...$extra,
            ],
            $description
        );
    }
}
