<?php

namespace App\Policies;

use App\Models\ReturnOrder;
use App\Models\User;

class ReturnOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('returns.view');
    }

    public function view(User $user, ReturnOrder $returnOrder): bool
    {
        return $user->hasPermission('returns.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('returns.create');
    }

    public function update(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->isPending() && $user->hasPermission('returns.edit');
    }

    public function approve(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->isPending() && $user->hasPermission('returns.approve');
    }

    public function delete(User $user, ReturnOrder $returnOrder): bool
    {
        return $returnOrder->isPending() && $user->hasPermission('returns.delete');
    }
}
