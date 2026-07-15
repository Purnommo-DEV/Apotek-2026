<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait BelongsToAccessibleBranchThrough
{
    public static function bootBelongsToAccessibleBranchThrough(): void
    {
        static::addGlobalScope('accessible_branch_through', function (Builder $builder): void {
            $user = Auth::user();

            if ($user instanceof User) {
                $builder->accessibleTo($user);
            }
        });

        static::saving(function (Model $model): void {
            $user = Auth::user();

            if (! $user instanceof User) {
                return;
            }

            $relation = $model->accessibleBranchRelation();
            $parent = $model->{$relation}()->first();

            if ($parent === null || ! method_exists($parent, 'isAccessibleTo') || ! $parent->isAccessibleTo($user)) {
                throw new AuthorizationException('Resource berada di luar cabang yang dapat diakses.');
            }
        });
    }

    public function scopeAccessibleTo(Builder $builder, User $user): Builder
    {
        if ($user->canAccessAllBranches()) {
            return $builder;
        }

        return $builder->whereHas(
            $builder->getModel()->accessibleBranchRelation(),
            fn (Builder $query): Builder => $query->accessibleTo($user)
        );
    }

    protected function accessibleBranchRelation(): string
    {
        return static::ACCESSIBLE_BRANCH_RELATION;
    }
}
