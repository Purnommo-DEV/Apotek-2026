<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('sales.view');
    }

    public function view(User $user, Sale $sale): bool
    {
        return $user->hasPermission('sales.view')
            && $user->canAccessBranch($sale->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('sales.create');
    }

    public function delete(User $user, Sale $sale): bool
    {
        return $user->hasPermission('sales.delete')
            && $user->canAccessBranch($sale->branch_id);
    }
}
