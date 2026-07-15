<?php

namespace App\Http\Controllers\Master;

use App\Enums\DocumentRegistryStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\DocumentPrintHistory;
use App\Models\DocumentRegistry;
use App\Services\Master\DocumentRegistryService;
use App\Services\Master\ReportService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class DocumentRegistryController extends Controller
{
    public function index(DocumentRegistryService $service): View
    {
        Gate::authorize('viewAny', DocumentRegistry::class);

        return view('master.documents.index', [
            'statuses' => DocumentRegistryStatus::cases(),
            'documentTypes' => $service->documentTypes(),
            'modules' => DocumentRegistry::query()->select('source_module')->distinct()->orderBy('source_module')->pluck('source_module'),
            'branches' => Branch::query()->accessibleTo(request()->user())->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function datatable(Request $request, DocumentRegistryService $service, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', DocumentRegistry::class);
        $reportService->markGenerated('documents.registry', $request->user());

        $filters = $request->only(['document_type', 'source_module', 'status', 'branch_id', 'from', 'to']);
        $filters['search'] = $request->input('search.value', $request->input('search'));

        return DataTables::eloquent($service->query($filters))
            ->addColumn('document_type_name', fn (DocumentRegistry $registry): string => $registry->documentType?->name ?? $registry->document_type)
            ->addColumn('branch_name', fn (DocumentRegistry $registry): string => $registry->branch?->name ?? '-')
            ->addColumn('generated_by_name', fn (DocumentRegistry $registry): string => $registry->generatedBy?->name ?? 'System')
            ->addColumn('generated_at_label', fn (DocumentRegistry $registry): string => $this->dateTimeValue($registry->generated_at))
            ->addColumn('published_at_label', fn (DocumentRegistry $registry): string => $this->dateTimeValue($registry->published_at))
            ->addColumn('status_label', fn (DocumentRegistry $registry): string => $registry->status->label())
            ->addColumn('storage_label', fn (DocumentRegistry $registry): string => $registry->storageExists() ? 'Tersedia' : 'Belum Tersedia')
            ->addColumn('download_url', fn (DocumentRegistry $registry): string => route('documents.download', $registry))
            ->addColumn('can_archive', fn (DocumentRegistry $registry): bool => $request->user()->can('delete', $registry) && $registry->status !== DocumentRegistryStatus::Archived)
            ->toJson();
    }

    public function printHistoryDatatable(Request $request, DocumentRegistryService $service): JsonResponse
    {
        Gate::authorize('viewAny', DocumentRegistry::class);

        return DataTables::eloquent($service->printHistoryQuery($request->only(['document_registry_id', 'status', 'printer', 'from', 'to'])))
            ->addColumn('document_number', fn (DocumentPrintHistory $history): string => $history->documentRegistry?->document_number ?? '-')
            ->addColumn('document_type', fn (DocumentPrintHistory $history): string => $history->documentRegistry?->document_type ?? '-')
            ->addColumn('version', fn (DocumentPrintHistory $history): string => 'v'.($history->documentRegistry?->version ?? '-'))
            ->addColumn('printed_by_name', fn (DocumentPrintHistory $history): string => $history->printedBy?->name ?? 'System')
            ->addColumn('printed_at_label', fn (DocumentPrintHistory $history): string => $this->dateTimeValue($history->printed_at))
            ->toJson();
    }

    public function dashboard(Request $request, DocumentRegistryService $service, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', DocumentRegistry::class);
        $reportService->markGenerated('documents.registry', $request->user());

        return response()->json([
            'data' => $service->dashboard($request->string('branch_id')->toString()),
        ]);
    }

    public function show(DocumentRegistry $documentRegistry, DocumentRegistryService $service): JsonResponse
    {
        Gate::authorize('view', $documentRegistry);

        $documentRegistry->load(['documentType', 'branch', 'generatedBy', 'printHistories.printedBy']);

        return response()->json([
            'data' => array_merge($service->payload($documentRegistry), [
                'print_histories' => $documentRegistry->printHistories
                    ->sortByDesc('printed_at')
                    ->take(20)
                    ->map(fn (DocumentPrintHistory $history): array => [
                        'printed_at' => $this->dateTimeValue($history->printed_at),
                        'printed_by_name' => $history->printedBy?->name ?? 'System',
                        'status' => $history->status,
                        'printer' => $history->printer,
                        'copy_count' => $history->copy_count,
                        'message' => $history->message,
                        'error' => $history->error,
                    ])
                    ->values()
                    ->all(),
            ]),
        ]);
    }

    public function download(DocumentRegistry $documentRegistry): StreamedResponse
    {
        Gate::authorize('view', $documentRegistry);

        abort_unless($documentRegistry->storageExists(), 404, 'File dokumen belum tersedia di storage.');

        return Storage::disk($documentRegistry->storage_disk ?: 'local')
            ->download($documentRegistry->storage_path, $documentRegistry->fileName());
    }

    public function archive(Request $request, DocumentRegistry $documentRegistry, DocumentRegistryService $service): JsonResponse
    {
        Gate::authorize('delete', $documentRegistry);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $documentRegistry = $service->archive($documentRegistry, $request->user(), $validated['reason'] ?? null);

        return response()->json([
            'message' => 'Dokumen berhasil diarsipkan.',
            'data' => $service->payload($documentRegistry),
        ]);
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }
}
