<?php

namespace App\Policies;

use App\Models\ReturnReason;
use App\Models\User;

class ReturnReasonPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('return-reasons.view');
    }

    public function view(User $user, ReturnReason $returnReason): bool
    {
        return $user->hasPermission('return-reasons.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('return-reasons.create');
    }

    public function update(User $user, ReturnReason $returnReason): bool
    {
        return $user->hasPermission('return-reasons.edit');
    }

    public function delete(User $user, ReturnReason $returnReason): bool
    {
        return $user->hasPermission('return-reasons.delete');
    }
}
