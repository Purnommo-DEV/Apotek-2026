<?php

namespace App\Policies;

use App\Models\Promotion;
use App\Models\User;

class PromotionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('promotions.view');
    }

    public function view(User $user, Promotion $promotion): bool
    {
        return $user->hasPermission('promotions.view')
            && $user->canAccessBranch($promotion->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('promotions.create');
    }

    public function update(User $user, Promotion $promotion): bool
    {
        return $user->hasPermission('promotions.edit')
            && $user->canAccessBranch($promotion->branch_id);
    }

    public function delete(User $user, Promotion $promotion): bool
    {
        return $user->hasPermission('promotions.delete')
            && $user->canAccessBranch($promotion->branch_id);
    }
}
