<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\DocumentSignature\StoreDocumentSignatureRequest;
use App\Http\Requests\DocumentSignature\UpdateDocumentSignatureRequest;
use App\Models\DocumentSignature;
use App\Models\User;
use App\Services\Master\DocumentSignatureService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class DocumentSignatureController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', DocumentSignature::class);

        return view('master.document-signatures.index', [
            'users' => User::query()
                ->accessibleTo($request->user())
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
        ]);
    }

    public function datatable(Request $request, DocumentSignatureService $service): JsonResponse
    {
        Gate::authorize('viewAny', DocumentSignature::class);

        return DataTables::eloquent($service->query($request->string('active')->toString(), $request->user()))
            ->addColumn('user_name', fn (DocumentSignature $signature): string => $signature->user?->name ?? '-')
            ->addColumn('active_label', fn (DocumentSignature $signature): string => $signature->is_active ? 'Aktif' : 'Tidak Aktif')
            ->addColumn('valid_from_label', fn (DocumentSignature $signature): string => $this->dateValue($signature->valid_from))
            ->addColumn('valid_until_label', fn (DocumentSignature $signature): string => $this->dateValue($signature->valid_until))
            ->addColumn('signature_url', fn (DocumentSignature $signature): ?string => $this->signatureUrl($signature))
            ->addColumn('can_edit', fn (DocumentSignature $signature): bool => $request->user()?->can('update', $signature) ?? false)
            ->addColumn('can_delete', fn (DocumentSignature $signature): bool => ($request->user()?->can('delete', $signature) ?? false) && $signature->is_active)
            ->toJson();
    }

    public function store(StoreDocumentSignatureRequest $request, DocumentSignatureService $service): JsonResponse
    {
        $signature = $service->create($request->validated(), $request->file('signature_file'), $request->user());

        return response()->json([
            'message' => 'Signature berhasil ditambahkan.',
            'data' => $this->payload($signature),
        ], 201);
    }

    public function show(DocumentSignature $documentSignature): JsonResponse
    {
        Gate::authorize('view', $documentSignature);

        return response()->json([
            'data' => $this->payload($documentSignature->load('user')),
        ]);
    }

    public function update(UpdateDocumentSignatureRequest $request, DocumentSignature $documentSignature, DocumentSignatureService $service): JsonResponse
    {
        $signature = $service->update($documentSignature, $request->validated(), $request->file('signature_file'), $request->user());

        return response()->json([
            'message' => 'Signature berhasil diperbarui.',
            'data' => $this->payload($signature),
        ]);
    }

    public function destroy(Request $request, DocumentSignature $documentSignature, DocumentSignatureService $service): JsonResponse
    {
        Gate::authorize('delete', $documentSignature);

        $service->deactivate($documentSignature, $request->user());

        return response()->json([
            'message' => 'Signature berhasil dinonaktifkan.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(DocumentSignature $signature): array
    {
        return [
            'id' => $signature->id,
            'user_id' => $signature->user_id,
            'user_name' => $signature->user?->name,
            'name' => $signature->name,
            'role_label' => $signature->role_label,
            'signature_path' => $signature->signature_path,
            'signature_url' => $this->signatureUrl($signature),
            'is_active' => (bool) $signature->is_active,
            'valid_from' => $signature->valid_from?->toDateString(),
            'valid_until' => $signature->valid_until?->toDateString(),
            'notes' => $signature->notes,
        ];
    }

    private function signatureUrl(DocumentSignature $signature): ?string
    {
        if (! $signature->signature_path) {
            return null;
        }

        return Storage::disk('public')->url($signature->signature_path);
    }

    private function dateValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return date_id($value);
        }

        return '-';
    }
}
