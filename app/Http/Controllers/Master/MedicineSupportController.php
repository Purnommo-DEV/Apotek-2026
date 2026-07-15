<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Http\Requests\Medicine\StoreMedicineSupportRequest;
use App\Http\Requests\Medicine\UpdateMedicineSupportRequest;
use App\Models\Medicine;
use App\Services\Master\MedicineSupportService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Yajra\DataTables\Facades\DataTables;

class MedicineSupportController extends Controller
{
    public function datatable(string $type, Request $request, MedicineSupportService $medicineSupportService): JsonResponse
    {
        Gate::authorize('viewAny', Medicine::class);

        return DataTables::eloquent($medicineSupportService->query(
            $type,
            $request->string('status')->toString()
        ))
            ->addColumn('status_label', fn (Model $model): string => $model->status->label())
            ->addColumn('can_edit', fn (): bool => $request->user()->hasPermission('medicines.edit'))
            ->addColumn('can_delete', fn (): bool => $request->user()->hasPermission('medicines.delete'))
            ->toJson();
    }

    public function options(string $type, MedicineSupportService $medicineSupportService): JsonResponse
    {
        Gate::authorize('viewAny', Medicine::class);

        return response()->json([
            'data' => $medicineSupportService->options($type),
        ]);
    }

    public function store(
        string $type,
        StoreMedicineSupportRequest $request,
        MedicineSupportService $medicineSupportService
    ): JsonResponse {
        $model = $medicineSupportService->create($type, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Master pendukung berhasil ditambahkan.',
            'data' => $this->payload($model),
        ], 201);
    }

    public function show(string $type, int $id, MedicineSupportService $medicineSupportService): JsonResponse
    {
        Gate::authorize('viewAny', Medicine::class);

        return response()->json([
            'data' => $this->payload($medicineSupportService->find($type, $id)),
        ]);
    }

    public function update(
        string $type,
        int $id,
        UpdateMedicineSupportRequest $request,
        MedicineSupportService $medicineSupportService
    ): JsonResponse {
        $model = $medicineSupportService->update($type, $id, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Master pendukung berhasil diperbarui.',
            'data' => $this->payload($model),
        ]);
    }

    public function destroy(string $type, int $id, MedicineSupportService $medicineSupportService): JsonResponse
    {
        Gate::authorize('permission', 'medicines.delete');

        $medicineSupportService->delete($type, $id, request()->user());

        return response()->json([
            'message' => 'Master pendukung berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Model $model): array
    {
        return array_merge($model->toArray(), [
            'status' => $model->status->value,
            'status_label' => $model->status->label(),
        ]);
    }
}
