<?php

namespace App\Services\Master;

use App\Enums\UserStatus;
use App\Models\LoginHistory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserService
{
    /**
     * @return Builder<User>
     */
    public function query(User $actor, ?string $status = null, ?string $roleId = null, ?string $branchId = null): Builder
    {
        return User::query()
            ->with(['roles:id,name,display_name', 'branches:id,code,name'])
            ->withCount(['roles', 'branches'])
            ->when(! $actor->canAccessAllBranches(), function (Builder $query) use ($actor): void {
                $query->where(function (Builder $nested) use ($actor): void {
                    $nested->whereKey($actor->id)
                        ->orWhereHas('branches', fn (Builder $branches): Builder => $branches
                            ->whereIn('branches.id', $actor->accessibleBranchIds()));
                });
            })
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($roleId !== null && $roleId !== '', fn (Builder $query) => $query->whereHas(
                'roles',
                fn (Builder $relation) => $relation->where('roles.id', $roleId)
            ))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->whereHas(
                'branches',
                fn (Builder $relation) => $relation->where('branches.id', $branchId)
            ))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): User
    {
        $this->authorizePermission($actor, 'users.create');
        $this->assertAssignmentsAuthorized($data, $actor);

        return DB::transaction(function () use ($data): User {
            $password = $data['password'] ?? Str::password(12);

            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $password,
                'status' => $data['status'],
                'force_password_change' => $data['force_password_change'] ?? true,
                'password_changed_at' => now(),
            ]);

            $this->syncAssignments($user, $data);

            return $user->load(['roles', 'branches']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data, User $actor): User
    {
        $this->authorizePermission($actor, 'users.edit');
        $this->authorizeTarget($actor, $user);
        $this->assertAssignmentsAuthorized($data, $actor);

        return DB::transaction(function () use ($user, $data): User {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
                'status' => $data['status'],
                'force_password_change' => $data['force_password_change'] ?? false,
            ])->save();

            $this->syncAssignments($user, $data);

            return $user->load(['roles', 'branches']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function resetPassword(User $user, array $data, User $actor): void
    {
        $this->authorizePermission($actor, 'users.edit');
        $this->authorizeTarget($actor, $user);

        $user->forceFill([
            'password' => $data['password'],
            'force_password_change' => $data['force_password_change'] ?? true,
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();
    }

    public function setStatus(User $user, UserStatus $status, User $actor): User
    {
        $this->authorizePermission($actor, 'users.edit');
        $this->authorizeTarget($actor, $user);

        $user->forceFill([
            'status' => $status,
        ])->save();

        return $user;
    }

    public function delete(User $user, User $actor): void
    {
        $this->authorizePermission($actor, 'users.delete');
        $this->authorizeTarget($actor, $user);

        if ($user->is($actor)) {
            throw ValidationException::withMessages([
                'user' => 'Anda tidak dapat menghapus akun yang sedang digunakan.',
            ]);
        }

        DB::transaction(function () use ($user): void {
            $user->roles()->detach();
            $user->branches()->detach();
            $user->delete();
        });
    }

    /**
     * @return Builder<LoginHistory>
     */
    public function loginHistoryQuery(User $user): Builder
    {
        return $user->loginHistories()
            ->latest('logged_in_at')
            ->latest('id')
            ->getQuery();
    }

    /** @return Collection<int, Role> */
    public function assignableRoles(User $actor): Collection
    {
        $roles = Role::query()->with('permissions:id,name')->orderBy('display_name')->get();

        if ($actor->canAccessAllBranches()) {
            return $roles;
        }

        return $roles
            ->reject(fn (Role $role): bool => in_array($role->name, ['super-admin', 'admin-pusat', 'owner'], true))
            ->filter(fn (Role $role): bool => $role->permissions->every(
                fn ($permission): bool => $actor->hasPermission($permission->name)
            ))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncAssignments(User $user, array $data): void
    {
        $user->roles()->sync($data['role_ids'] ?? []);

        $primaryBranchId = isset($data['primary_branch_id']) ? (int) $data['primary_branch_id'] : null;
        $branchSync = collect($data['branch_ids'] ?? [])
            ->map(fn (int|string $branchId): int => (int) $branchId)
            ->unique()
            ->mapWithKeys(fn (int $branchId): array => [
                $branchId => [
                    'is_primary' => $primaryBranchId !== null && $primaryBranchId === $branchId,
                    'status' => 'active',
                ],
            ])
            ->all();

        $user->branches()->sync($branchSync);
    }

    /** @param array<string, mixed> $data */
    private function assertAssignmentsAuthorized(array $data, User $actor): void
    {
        if ($actor->canAccessAllBranches()) {
            return;
        }

        $branchIds = collect($data['branch_ids'] ?? [])->map(fn ($id): int => (int) $id)->unique()->values();

        if ($branchIds->isEmpty() || $branchIds->contains(fn (int $branchId): bool => ! $actor->canAccessBranch($branchId))) {
            throw new AuthorizationException('Assignment cabang user tidak diizinkan.');
        }

        $allowedRoleIds = $this->assignableRoles($actor)->pluck('id')->map(fn ($id): int => (int) $id);
        $requestedRoleIds = collect($data['role_ids'] ?? [])->map(fn ($id): int => (int) $id)->unique();

        if ($requestedRoleIds->diff($allowedRoleIds)->isNotEmpty()) {
            throw new AuthorizationException('Assignment role user tidak diizinkan.');
        }
    }

    private function authorizeTarget(User $actor, User $target): void
    {
        if (! $actor->canAccessUser($target)) {
            throw new AuthorizationException('User berada di luar cakupan akses.');
        }
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola user.');
        }
    }
}
