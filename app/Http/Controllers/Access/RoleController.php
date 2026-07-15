<?php

namespace App\Http\Controllers\Access;

use App\Http\Controllers\Controller;
use App\Http\Requests\Role\StoreRoleRequest;
use App\Http\Requests\Role\UpdateRoleRequest;
use App\Models\Role;
use App\Services\Access\PermissionService;
use App\Services\Access\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class RoleController extends Controller
{
    public function index(PermissionService $permissionService): View
    {
        Gate::authorize('viewAny', Role::class);

        return view('access.roles.index', [
            'groupedPermissions' => $permissionService->grouped(),
        ]);
    }

    public function datatable(Request $request, RoleService $roleService): JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        return DataTables::eloquent($roleService->query($request->string('type')->toString()))
            ->addColumn('permissions_count', fn (Role $role): int => (int) $role->permissions_count)
            ->addColumn('users_count', fn (Role $role): int => (int) $role->users_count)
            ->addColumn('is_system_label', fn (Role $role): string => $role->is_system ? 'System' : 'Custom')
            ->addColumn('can_edit', fn (Role $role): bool => $request->user()->can('update', $role))
            ->addColumn('can_delete', fn (Role $role): bool => $request->user()->can('delete', $role))
            ->toJson();
    }

    public function store(StoreRoleRequest $request, RoleService $roleService): JsonResponse
    {
        $role = $roleService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Role berhasil ditambahkan.',
            'data' => $this->payload($role),
        ], 201);
    }

    public function show(Role $role): JsonResponse
    {
        Gate::authorize('view', $role);

        return response()->json([
            'data' => $this->payload($role->load('permissions')),
        ]);
    }

    public function update(UpdateRoleRequest $request, Role $role, RoleService $roleService): JsonResponse
    {
        $role = $roleService->update($role, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Role berhasil diperbarui.',
            'data' => $this->payload($role),
        ]);
    }

    public function destroy(Role $role, RoleService $roleService): JsonResponse
    {
        Gate::authorize('delete', $role);

        $roleService->delete($role, request()->user());

        return response()->json([
            'message' => 'Role berhasil dihapus.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'display_name' => $role->display_name,
            'description' => $role->description,
            'is_system' => $role->is_system,
            'permission_ids' => $role->permissions->pluck('id')->values()->all(),
            'permissions' => $role->permissions
                ->map(fn ($permission): array => [
                    'id' => $permission->id,
                    'name' => $permission->name,
                    'display_name' => $permission->display_name,
                    'module' => $permission->module,
                    'action' => $permission->action,
                ])
                ->values()
                ->all(),
        ];
    }
}
