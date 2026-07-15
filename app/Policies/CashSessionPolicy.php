<?php

namespace App\Policies;

use App\Models\CashSession;
use App\Models\User;

class CashSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('cash.view');
    }

    public function view(User $user, CashSession $cashSession): bool
    {
        return $user->hasPermission('cash.view')
            && $user->canAccessBranch($cashSession->branch_id);
    }

    public function open(User $user): bool
    {
        return $user->hasPermission('cash.create');
    }

    public function close(User $user, CashSession $cashSession): bool
    {
        return $user->hasPermission('cash.edit')
            && $user->canAccessBranch($cashSession->branch_id);
    }

    public function approve(User $user, CashSession $cashSession): bool
    {
        return $user->hasPermission('cash.approve')
            && $user->canAccessBranch($cashSession->branch_id);
    }
}
