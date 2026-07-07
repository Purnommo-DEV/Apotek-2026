<?php

namespace App\Policies;

use App\Models\LoyaltyPointTransaction;
use App\Models\User;

class LoyaltyPointTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('loyalty-points.view');
    }

    public function view(User $user, LoyaltyPointTransaction $loyaltyPointTransaction): bool
    {
        return $user->hasPermission('loyalty-points.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('loyalty-points.create');
    }

    public function update(User $user, LoyaltyPointTransaction $loyaltyPointTransaction): bool
    {
        return $user->hasPermission('loyalty-points.edit');
    }

    public function delete(User $user, LoyaltyPointTransaction $loyaltyPointTransaction): bool
    {
        return $user->hasPermission('loyalty-points.delete');
    }
}
