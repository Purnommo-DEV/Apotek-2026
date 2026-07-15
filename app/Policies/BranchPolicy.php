<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('branches.view');
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->hasPermission('branches.view') && $user->canAccessBranch($branch->id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('branches.create') && $user->canAccessAllBranches();
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->hasPermission('branches.edit')
            && $user->canAccessAllBranches()
            && $user->canAccessBranch($branch->id);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $user->hasPermission('branches.delete')
            && $user->canAccessAllBranches()
            && $user->canAccessBranch($branch->id);
    }
}
