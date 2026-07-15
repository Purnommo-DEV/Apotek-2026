<?php

namespace App\Services\Access;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoleService
{
    /**
     * @return Builder<Role>
     */
    public function query(?string $type = null): Builder
    {
        return Role::query()
            ->when($type === 'System', fn (Builder $query) => $query->where('is_system', true))
            ->when($type === 'Custom', fn (Builder $query) => $query->where('is_system', false))
            ->withCount(['permissions', 'users'])
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Role
    {
        $this->authorizeMutation($actor, 'roles.create');

        return DB::transaction(function () use ($data): Role {
            $role = Role::query()->create([
                'name' => $data['name'],
                'display_name' => $data['display_name'],
                'description' => $data['description'] ?? null,
                'is_system' => false,
            ]);

            $role->permissions()->sync($data['permission_ids'] ?? []);

            return $role->load('permissions');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Role $role, array $data, User $actor): Role
    {
        $this->authorizeMutation($actor, 'roles.edit');

        return DB::transaction(function () use ($role, $data): Role {
            $role->fill([
                'name' => $role->is_system ? $role->name : $data['name'],
                'display_name' => $data['display_name'],
                'description' => $data['description'] ?? null,
            ])->save();

            $role->permissions()->sync($data['permission_ids'] ?? []);

            return $role->load('permissions');
        });
    }

    public function delete(Role $role, User $actor): void
    {
        $this->authorizeMutation($actor, 'roles.delete');

        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => 'Role sistem tidak dapat dihapus.',
            ]);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'Role masih digunakan oleh user.',
            ]);
        }

        DB::transaction(function () use ($role): void {
            $role->permissions()->detach();
            $role->delete();
        });
    }

    private function authorizeMutation(User $actor, string $permission): void
    {
        if (! $actor->canAccessAllBranches() || ! $actor->hasPermission($permission)) {
            throw new AuthorizationException('Pengelolaan role hanya diizinkan untuk pengelola pusat.');
        }
    }
}
