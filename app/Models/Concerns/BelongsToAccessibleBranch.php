<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait BelongsToAccessibleBranch
{
    public static function bootBelongsToAccessibleBranch(): void
    {
        static::addGlobalScope('accessible_branch', function (Builder $builder): void {
            $user = Auth::user();

            if (! $user instanceof User) {
                return;
            }

            $builder->accessibleTo($user);
        });

        static::saving(function (Model $model): void {
            $user = Auth::user();

            if ($user instanceof User && ! $user->canAccessBranch($model->getAttribute('branch_id'))) {
                throw new AuthorizationException('Resource berada di luar cabang yang dapat diakses.');
            }
        });
    }

    public function scopeAccessibleTo(Builder $builder, User $user): Builder
    {
        if ($user->canAccessAllBranches()) {
            return $builder;
        }

        $branchIds = $user->accessibleBranchIds();

        if ($branchIds === []) {
            return $builder->whereRaw('1 = 0');
        }

        return $builder->whereIn($builder->getModel()->qualifyColumn('branch_id'), $branchIds);
    }

    public function isAccessibleTo(User $user): bool
    {
        return $user->canAccessBranch($this->getAttribute('branch_id'));
    }
}
