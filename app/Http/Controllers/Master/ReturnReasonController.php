<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReturnReason\StoreReturnReasonRequest;
use App\Http\Requests\ReturnReason\UpdateReturnReasonRequest;
use App\Models\ReturnReason;
use App\Services\Master\ReturnReasonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class ReturnReasonController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', ReturnReason::class);

        return view('master.return-reasons.index');
    }

    public function datatable(Request $request, ReturnReasonService $service): JsonResponse
    {
        Gate::authorize('viewAny', ReturnReason::class);

        return DataTables::eloquent($service->query($request->string('active')->toString()))
            ->addColumn('active_label', fn (ReturnReason $reason): string => $reason->is_active ? 'Aktif' : 'Tidak Aktif')
            ->addColumn('can_edit', fn (ReturnReason $reason): bool => $request->user()?->can('update', $reason) ?? false)
            ->addColumn('can_delete', fn (ReturnReason $reason): bool => ($request->user()?->can('delete', $reason) ?? false) && $reason->is_active)
            ->toJson();
    }

    public function store(StoreReturnReasonRequest $request, ReturnReasonService $service): JsonResponse
    {
        $reason = $service->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Alasan retur berhasil ditambahkan.',
            'data' => $this->payload($reason),
        ], 201);
    }

    public function show(ReturnReason $returnReason): JsonResponse
    {
        Gate::authorize('view', $returnReason);

        return response()->json([
            'data' => $this->payload($returnReason),
        ]);
    }

    public function update(UpdateReturnReasonRequest $request, ReturnReason $returnReason, ReturnReasonService $service): JsonResponse
    {
        $reason = $service->update($returnReason, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Alasan retur berhasil diperbarui.',
            'data' => $this->payload($reason),
        ]);
    }

    public function destroy(Request $request, ReturnReason $returnReason, ReturnReasonService $service): JsonResponse
    {
        Gate::authorize('delete', $returnReason);

        $service->deactivate($returnReason, $request->user());

        return response()->json([
            'message' => 'Alasan retur berhasil dinonaktifkan.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ReturnReason $reason): array
    {
        return [
            'id' => $reason->id,
            'code' => $reason->code,
            'name' => $reason->name,
            'description' => $reason->description,
            'is_active' => (bool) $reason->is_active,
            'sort_order' => $reason->sort_order,
        ];
    }
}
