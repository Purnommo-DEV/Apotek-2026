<?php

namespace App\Http\Controllers\Printing;

use App\Http\Controllers\Controller;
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

    public function preview(Request $request, ReceiptService $receiptService, string $type, string $id): View
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);

        return view('prints.preview', [
            'document' => $document,
            'printConfig' => $receiptService->clientConfig(),
            'templates' => $receiptService->templates(),
            'printers' => $receiptService->printerDrivers(),
            'autoPrint' => $request->boolean('auto_print'),
        ]);
    }

    public function html(Request $request, ReceiptService $receiptService, string $type, string $id): View
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);

        return view('prints.receipt', [
            'document' => $document,
        ]);
    }

    public function pdf(Request $request, ReceiptService $receiptService, string $type, string $id): Response
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);
        $fileName = str($document['number'] ?? 'print')
            ->replaceMatches('/[^A-Za-z0-9\-_]+/', '-')
            ->trim('-')
            ->append('.pdf')
            ->toString();

        return response($receiptService->pdf($document), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$fileName.'"',
        ]);
    }

    public function reprint(Request $request, ReceiptService $receiptService, string $type, string $id): JsonResponse
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);

        $document = $receiptService->recordReprint($type, $id, $request->user(), $this->printOptions($request));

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

    public function activity(Request $request, ReceiptService $receiptService, string $type, string $id): JsonResponse
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);

        $document = $receiptService->recordPrintActivity($type, $id, $request->user(), [
            ...$this->printOptions($request),
            'status' => $request->string('status')->toString() ?: 'attempt',
            'message' => $request->input('message'),
            'error' => $request->input('error'),
        ]);

        return response()->json([
            'message' => 'Aktivitas print dicatat.',
            'data' => [
                'number' => $document['number'],
                'copy_count' => $document['copy_count'],
            ],
        ]);
    }

    public function network(Request $request, ReceiptService $receiptService, string $type, string $id): JsonResponse
    {
        $document = $receiptService->document($type, $id, $this->printOptions($request));
        $this->authorizeDocument($document);

        $result = $receiptService->networkPrint($type, $id, $request->user(), $this->printOptions($request));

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
}
