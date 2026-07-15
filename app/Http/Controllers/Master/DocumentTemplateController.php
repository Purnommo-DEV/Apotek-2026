<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\DocumentTemplate;
use App\Models\DocumentType;
use App\Services\Master\DocumentTemplateService;
use DateTimeInterface;
use Dompdf\Dompdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class DocumentTemplateController extends Controller
{
    public function index(DocumentTemplateService $service): View
    {
        Gate::authorize('viewAny', DocumentTemplate::class);
        $service->ensureDefaultTypes();

        return view('master.document-templates.index', [
            'documentTypes' => DocumentType::query()->orderBy('name')->get(['id', 'code', 'name', 'source_module', 'default_template']),
            'categories' => ['procurement' => 'Procurement', 'returns' => 'Returns', 'finance' => 'Finance', 'reporting' => 'Reporting'],
        ]);
    }

    public function datatable(Request $request, DocumentTemplateService $service): JsonResponse
    {
        Gate::authorize('viewAny', DocumentTemplate::class);
        $filters = $request->only(['document_type_id', 'category', 'active']);
        $filters['search'] = $request->input('search.value', $request->input('search'));

        return DataTables::eloquent($service->query($filters))
            ->addColumn('document_type_name', fn (DocumentTemplate $template): string => $template->documentType?->name ?? '-')
            ->addColumn('version_label', fn (DocumentTemplate $template): string => 'v'.$template->version)
            ->addColumn('status_label', fn (DocumentTemplate $template): string => $template->is_active ? 'Aktif' : 'Tidak Aktif')
            ->addColumn('default_label', fn (DocumentTemplate $template): string => $template->is_default ? 'Default' : '-')
            ->addColumn('uploaded_by_name', fn (DocumentTemplate $template): string => $template->uploadedBy?->name ?? 'System')
            ->addColumn('uploaded_at_label', fn (DocumentTemplate $template): string => $this->dateTimeValue($template->uploaded_at))
            ->addColumn('file_size_label', fn (DocumentTemplate $template): string => $service->payload($template)['file_size_label'])
            ->addColumn('storage_label', fn (DocumentTemplate $template): string => $template->storageExists() ? 'Tersedia' : 'Tidak Ada')
            ->addColumn('download_url', fn (DocumentTemplate $template): string => route('document-templates.download', $template))
            ->addColumn('pdf_url', fn (DocumentTemplate $template): string => route('document-templates.pdf', $template))
            ->addColumn('can_edit', fn (DocumentTemplate $template): bool => $request->user()?->can('update', $template) ?? false)
            ->toJson();
    }

    public function store(Request $request, DocumentTemplateService $service): JsonResponse
    {
        Gate::authorize('create', DocumentTemplate::class);

        $validated = $request->validate([
            'document_type_id' => ['required', 'integer', 'exists:document_types,id'],
            'name' => ['required', 'string', 'max:160'],
            'template_key' => ['required', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:80'],
            'paper_size' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'mapping' => ['nullable', 'string', 'max:20000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'file' => ['required', 'file', 'mimes:xls,xlsx', 'max:10240'],
        ]);
        $validated['mapping'] = $this->mapping($validated['mapping'] ?? null);

        $template = $service->upload($validated, $request->file('file'), $request->user());

        return response()->json([
            'message' => 'Template dokumen berhasil diupload.',
            'data' => $service->payload($template),
        ], 201);
    }

    public function show(DocumentTemplate $documentTemplate, DocumentTemplateService $service): JsonResponse
    {
        Gate::authorize('view', $documentTemplate);

        return response()->json(['data' => $service->preview($documentTemplate)]);
    }

    public function update(Request $request, DocumentTemplate $documentTemplate, DocumentTemplateService $service): JsonResponse
    {
        Gate::authorize('update', $documentTemplate);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['nullable', 'string', 'max:80'],
            'paper_size' => ['nullable', 'string', 'max:50'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'mapping' => ['nullable', 'string', 'max:20000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $validated['mapping'] = $this->mapping($validated['mapping'] ?? null);

        $template = $service->update($documentTemplate, $validated, $request->user());

        return response()->json([
            'message' => 'Template dokumen berhasil diperbarui.',
            'data' => $service->payload($template),
        ]);
    }

    public function download(DocumentTemplate $documentTemplate): StreamedResponse
    {
        Gate::authorize('view', $documentTemplate);
        abort_unless($documentTemplate->storageExists(), 404, 'File template tidak tersedia di storage.');

        return Storage::disk($documentTemplate->storage_disk ?: 'local')
            ->download($documentTemplate->storage_path, $documentTemplate->fileName());
    }

    public function pdf(DocumentTemplate $documentTemplate, DocumentTemplateService $service)
    {
        Gate::authorize('view', $documentTemplate);

        $html = view('master.document-templates.pdf', ['template' => $service->preview($documentTemplate)])->render();
        $dompdf = new Dompdf;
        $dompdf->loadHtml($html);
        $dompdf->setPaper('a4', 'portrait');
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="document-template-'.$documentTemplate->id.'.pdf"',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapping(?string $mapping): array
    {
        if ($mapping === null || trim($mapping) === '') {
            return [];
        }

        $decoded = json_decode($mapping, true);
        if (! is_array($decoded)) {
            throw ValidationException::withMessages(['mapping' => 'Mapping harus berupa JSON object yang valid.']);
        }

        return $decoded;
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }
}
