<?php

namespace App\Http\Controllers\Access;

use App\Http\Controllers\Controller;
use App\Http\Requests\Permission\StorePermissionRequest;
use App\Http\Requests\Permission\UpdatePermissionRequest;
use App\Models\Permission;
use App\Services\Access\PermissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PermissionController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Permission::class);

        return view('access.permissions.index');
    }

    public function datatable(Request $request, PermissionService $permissionService): JsonResponse
    {
        Gate::authorize('viewAny', Permission::class);

        return DataTables::eloquent($permissionService->query(
            $request->string('module')->toString(),
            $request->string('type')->toString()
        ))
            ->addColumn('roles_count', fn (Permission $permission): int => (int) $permission->roles_count)
            ->addColumn('is_system_label', fn (Permission $permission): string => $permission->is_system ? 'System' : 'Custom')
            ->addColumn('can_edit', fn (Permission $permission): bool => $request->user()->can('update', $permission))
            ->addColumn('can_delete', fn (Permission $permission): bool => $request->user()->can('delete', $permission))
            ->toJson();
    }

    public function store(StorePermissionRequest $request, PermissionService $permissionService): JsonResponse
    {
        $permission = $permissionService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Permission berhasil ditambahkan.',
            'data' => $this->payload($permission),
        ], 201);
    }

    public function show(Permission $permission): JsonResponse
    {
        Gate::authorize('view', $permission);

        return response()->json([
            'data' => $this->payload($permission),
        ]);
    }

    public function update(
        UpdatePermissionRequest $request,
        Permission $permission,
        PermissionService $permissionService
    ): JsonResponse {
        $permission = $permissionService->update($permission, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Permission berhasil diperbarui.',
            'data' => $this->payload($permission),
        ]);
    }

    public function destroy(Permission $permission, PermissionService $permissionService): JsonResponse
    {
        Gate::authorize('delete', $permission);

        $permissionService->delete($permission, request()->user());

        return response()->json([
            'message' => 'Permission berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Permission $permission): array
    {
        return [
            'id' => $permission->id,
            'module' => $permission->module,
            'action' => $permission->action,
            'name' => $permission->name,
            'display_name' => $permission->display_name,
            'description' => $permission->description,
            'is_system' => $permission->is_system,
        ];
    }
}
