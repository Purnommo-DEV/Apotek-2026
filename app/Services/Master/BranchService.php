<?php

namespace App\Services\Master;

use App\Models\Branch;
use App\Models\User;
use App\Services\Foundation\CodeGeneratorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class BranchService
{
    public function __construct(private readonly CodeGeneratorService $codeGenerator) {}

    /**
     * @return Builder<Branch>
     */
    public function query(?string $status = null, ?string $city = null, ?User $actor = null): Builder
    {
        return Branch::query()
            ->withCount('users')
            ->when($actor instanceof User && ! $actor->canAccessAllBranches(), fn (Builder $query): Builder => $query
                ->whereIn('id', $actor->accessibleBranchIds()))
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($city !== null && $city !== '', fn (Builder $query) => $query->where('city', 'like', "%{$city}%"))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Branch
    {
        if (! $actor->canAccessAllBranches() || ! $actor->hasPermission('branches.create')) {
            throw new AuthorizationException('Pembuatan cabang hanya diizinkan untuk pengelola pusat.');
        }

        return DB::transaction(function () use ($data): Branch {
            $branch = Branch::query()->create($this->branchAttributes($data));

            $this->syncOperatingHours($branch, $data['operating_hours']);
            $this->syncUsers($branch, $data['user_ids'] ?? [], $data['primary_user_id'] ?? null);

            return $branch->load(['operatingHours', 'users']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Branch $branch, array $data, User $actor): Branch
    {
        $actor->authorizeBranch($branch->id);

        if (! $actor->hasPermission('branches.edit')) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengubah cabang.');
        }

        return DB::transaction(function () use ($branch, $data): Branch {
            $branch->fill($this->branchAttributes($data, $branch))->save();

            $this->syncOperatingHours($branch, $data['operating_hours']);
            $this->syncUsers($branch, $data['user_ids'] ?? [], $data['primary_user_id'] ?? null);

            return $branch->load(['operatingHours', 'users']);
        });
    }

    public function delete(Branch $branch, User $actor): void
    {
        $actor->authorizeBranch($branch->id);

        if (! $actor->hasPermission('branches.delete')) {
            throw new AuthorizationException('User tidak memiliki izin untuk menghapus cabang.');
        }

        DB::transaction(function () use ($branch): void {
            $branch->users()->detach();
            $branch->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function branchAttributes(array $data, ?Branch $branch = null): array
    {
        return [
            'code' => $this->codeGenerator->resolve('branch', $data['code'] ?? null, 'branches', 'code', $branch?->id),
            'name' => $data['name'],
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'province' => $data['province'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'status' => $data['status'],
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $operatingHours
     */
    private function syncOperatingHours(Branch $branch, array $operatingHours): void
    {
        foreach ($operatingHours as $hour) {
            $isClosed = filter_var($hour['is_closed'] ?? false, FILTER_VALIDATE_BOOLEAN);

            $branch->operatingHours()->updateOrCreate([
                'day_of_week' => (int) $hour['day_of_week'],
            ], [
                'open_time' => $isClosed ? null : $hour['open_time'],
                'close_time' => $isClosed ? null : $hour['close_time'],
                'is_closed' => $isClosed,
            ]);
        }
    }

    /**
     * @param  array<int, int|string>  $userIds
     */
    private function syncUsers(Branch $branch, array $userIds, int|string|null $primaryUserId): void
    {
        $primaryUserId = $primaryUserId !== null ? (int) $primaryUserId : null;

        $syncData = collect($userIds)
            ->map(fn (int|string $userId): int => (int) $userId)
            ->unique()
            ->mapWithKeys(fn (int $userId): array => [
                $userId => [
                    'is_primary' => $primaryUserId !== null && $primaryUserId === $userId,
                    'status' => 'active',
                ],
            ])
            ->all();

        $branch->users()->sync($syncData);
    }
}
