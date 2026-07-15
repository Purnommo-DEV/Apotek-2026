<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

trait BelongsToAccessibleBranchThroughOptional
{
    public static function bootBelongsToAccessibleBranchThroughOptional(): void
    {
        static::addGlobalScope('accessible_branch_through_optional', function (Builder $builder): void {
            $user = Auth::user();

            if ($user instanceof User) {
                $builder->accessibleTo($user);
            }
        });

        static::saving(function (Model $model): void {
            $user = Auth::user();

            if ($user instanceof User && ! $model->isAccessibleTo($user)) {
                throw new AuthorizationException('Resource berada di luar cabang yang dapat diakses.');
            }
        });
    }

    public function scopeAccessibleTo(Builder $builder, User $user): Builder
    {
        if ($user->canAccessAllBranches()) {
            return $builder;
        }

        $foreignKey = static::ACCESSIBLE_BRANCH_FOREIGN_KEY;

        return $builder->where(function (Builder $query) use ($foreignKey, $user): void {
            $query->whereNull($query->getModel()->qualifyColumn($foreignKey))
                ->orWhereHas(
                    $query->getModel()->accessibleBranchRelation(),
                    fn (Builder $parent): Builder => $parent->accessibleTo($user)
                );
        });
    }

    public function isAccessibleTo(User $user): bool
    {
        if ($user->canAccessAllBranches()) {
            return true;
        }

        $foreignKey = static::ACCESSIBLE_BRANCH_FOREIGN_KEY;
        if ($this->getAttribute($foreignKey) === null) {
            return true;
        }

        $relation = $this->accessibleBranchRelation();
        $parent = $this->{$relation}()->first();

        return $parent !== null
            && method_exists($parent, 'isAccessibleTo')
            && $parent->isAccessibleTo($user);
    }

    protected function accessibleBranchRelation(): string
    {
        return static::ACCESSIBLE_BRANCH_RELATION;
    }
}
