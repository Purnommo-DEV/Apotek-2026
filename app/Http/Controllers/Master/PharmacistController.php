<?php

namespace App\Http\Controllers\Master;

use App\Enums\PharmacistStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pharmacist\StorePharmacistRequest;
use App\Http\Requests\Pharmacist\UpdatePharmacistRequest;
use App\Models\Pharmacist;
use App\Models\PharmacistDocument;
use App\Models\PharmacistSipHistory;
use App\Models\User;
use App\Services\Master\PharmacistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class PharmacistController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Pharmacist::class);

        return view('master.pharmacists.index', [
            'statuses' => PharmacistStatus::cases(),
            'users' => User::query()->accessibleTo(request()->user())
                ->where('status', UserStatus::Active)
                ->whereHas('roles', fn ($query) => $query->where('name', 'apoteker'))
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
        ]);
    }

    public function datatable(Request $request, PharmacistService $pharmacistService): JsonResponse
    {
        Gate::authorize('viewAny', Pharmacist::class);

        return DataTables::eloquent($pharmacistService->query(
            $request->string('status')->toString(),
            $request->string('sip_number')->toString()
        ))
            ->addColumn('status_label', fn (Pharmacist $pharmacist): string => $pharmacist->status->label())
            ->addColumn('user_name', fn (Pharmacist $pharmacist): string => $pharmacist->user?->name ?? '-')
            ->addColumn('sip_history_count', fn (Pharmacist $pharmacist): int => (int) $pharmacist->sip_histories_count)
            ->addColumn('document_count', fn (Pharmacist $pharmacist): int => (int) $pharmacist->documents_count)
            ->addColumn('can_edit', fn (Pharmacist $pharmacist): bool => $request->user()->can('update', $pharmacist))
            ->addColumn('can_delete', fn (Pharmacist $pharmacist): bool => $request->user()->can('delete', $pharmacist))
            ->toJson();
    }

    public function store(StorePharmacistRequest $request, PharmacistService $pharmacistService): JsonResponse
    {
        $pharmacist = $pharmacistService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Apoteker berhasil ditambahkan.',
            'data' => $this->payload($pharmacist),
        ], 201);
    }

    public function show(Pharmacist $pharmacist): JsonResponse
    {
        Gate::authorize('view', $pharmacist);

        return response()->json([
            'data' => $this->payload($pharmacist->load(['user', 'sipHistories', 'documents.uploader'])),
        ]);
    }

    public function update(
        UpdatePharmacistRequest $request,
        Pharmacist $pharmacist,
        PharmacistService $pharmacistService
    ): JsonResponse {
        $pharmacist = $pharmacistService->update($pharmacist, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Apoteker berhasil diperbarui.',
            'data' => $this->payload($pharmacist),
        ]);
    }

    public function destroy(Pharmacist $pharmacist, PharmacistService $pharmacistService): JsonResponse
    {
        Gate::authorize('delete', $pharmacist);

        $pharmacistService->delete($pharmacist, request()->user());

        return response()->json([
            'message' => 'Apoteker berhasil dihapus.',
        ]);
    }

    public function downloadDocument(string $pharmacist, string $document): StreamedResponse
    {
        $pharmacist = Pharmacist::withoutGlobalScope('accessible_pharmacist')->findOrFail($pharmacist);
        Gate::authorize('view', $pharmacist);
        $document = PharmacistDocument::withoutGlobalScope('accessible_branch_through')->findOrFail($document);

        abort_unless($document->pharmacist_id === $pharmacist->id, 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Pharmacist $pharmacist): array
    {
        return [
            'id' => $pharmacist->id,
            'user_id' => $pharmacist->user_id,
            'code' => $pharmacist->code,
            'name' => $pharmacist->name,
            'sip_number' => $pharmacist->sip_number,
            'str_number' => $pharmacist->str_number,
            'phone' => $pharmacist->phone,
            'email' => $pharmacist->email,
            'address' => $pharmacist->address,
            'status' => $pharmacist->status->value,
            'status_label' => $pharmacist->status->label(),
            'notes' => $pharmacist->notes,
            'user' => $pharmacist->user ? [
                'id' => $pharmacist->user->id,
                'name' => $pharmacist->user->name,
                'email' => $pharmacist->user->email,
            ] : null,
            'sip_histories' => $pharmacist->sipHistories
                ->sortByDesc('issued_at')
                ->map(fn (PharmacistSipHistory $history): array => [
                    'id' => $history->id,
                    'sip_number' => $history->sip_number,
                    'issued_at' => $history->issued_at?->format('Y-m-d'),
                    'expired_at' => $history->expired_at?->format('Y-m-d'),
                    'is_active' => $history->is_active,
                    'notes' => $history->notes,
                ])
                ->values()
                ->all(),
            'documents' => $pharmacist->documents
                ->sortByDesc('id')
                ->map(fn (PharmacistDocument $document): array => [
                    'id' => $document->id,
                    'document_type' => $document->document_type,
                    'original_name' => $document->original_name,
                    'size' => $document->size,
                    'uploaded_by' => $document->uploader?->name,
                    'created_at' => $document->created_at?->format('d/m/Y H:i'),
                    'download_url' => route('pharmacists.documents.download', [$pharmacist, $document]),
                ])
                ->values()
                ->all(),
        ];
    }
}
