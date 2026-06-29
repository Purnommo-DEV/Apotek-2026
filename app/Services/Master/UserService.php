<?php

namespace App\Services\Master;

use App\Enums\UserStatus;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UserService
{
    /**
     * @return Builder<User>
     */
    public function query(?string $status = null, ?string $roleId = null, ?string $branchId = null): Builder
    {
        return User::query()
            ->with(['roles:id,name,display_name', 'branches:id,code,name'])
            ->withCount(['roles', 'branches'])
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
    public function create(array $data): User
    {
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
    public function update(User $user, array $data): User
    {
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
    public function resetPassword(User $user, array $data): void
    {
        $user->forceFill([
            'password' => $data['password'],
            'force_password_change' => $data['force_password_change'] ?? true,
            'password_changed_at' => now(),
            'remember_token' => Str::random(60),
        ])->save();
    }

    public function setStatus(User $user, UserStatus $status): User
    {
        $user->forceFill([
            'status' => $status,
        ])->save();

        return $user;
    }

    public function delete(User $user, User $actor): void
    {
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
}
