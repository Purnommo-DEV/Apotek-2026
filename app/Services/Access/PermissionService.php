<?php

namespace App\Services\Access;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PermissionService
{
    /**
     * @return Builder<Permission>
     */
    public function query(?string $module = null, ?string $type = null): Builder
    {
        return Permission::query()
            ->when($module !== null && $module !== '', fn (Builder $query) => $query->where('module', 'like', "%{$module}%"))
            ->when($type === 'System', fn (Builder $query) => $query->where('is_system', true))
            ->when($type === 'Custom', fn (Builder $query) => $query->where('is_system', false))
            ->withCount('roles')
            ->orderBy('module')
            ->orderBy('action');
    }

    /**
     * @return Collection<string, Collection<int, Permission>>
     */
    public function grouped(): Collection
    {
        return Permission::query()
            ->orderBy('module')
            ->orderBy('action')
            ->get()
            ->groupBy('module');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Permission
    {
        return Permission::query()->create([
            'module' => $data['module'],
            'action' => $data['action'],
            'name' => $this->buildName($data['module'], $data['action']),
            'display_name' => $data['display_name'],
            'description' => $data['description'] ?? null,
            'is_system' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Permission $permission, array $data): Permission
    {
        $module = $permission->is_system ? $permission->module : $data['module'];
        $action = $permission->is_system ? $permission->action : $data['action'];

        $permission->fill([
            'module' => $module,
            'action' => $action,
            'name' => $this->buildName($module, $action),
            'display_name' => $data['display_name'],
            'description' => $data['description'] ?? null,
        ])->save();

        return $permission;
    }

    public function delete(Permission $permission): void
    {
        if ($permission->is_system) {
            throw ValidationException::withMessages([
                'permission' => 'Permission sistem tidak dapat dihapus.',
            ]);
        }

        if ($permission->roles()->exists()) {
            throw ValidationException::withMessages([
                'permission' => 'Permission masih digunakan oleh role.',
            ]);
        }

        DB::transaction(function () use ($permission): void {
            $permission->roles()->detach();
            $permission->delete();
        });
    }

    private function buildName(string $module, string $action): string
    {
        return "{$module}.{$action}";
    }
}
