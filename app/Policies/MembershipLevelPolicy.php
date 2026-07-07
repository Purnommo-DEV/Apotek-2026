<?php

namespace App\Policies;

use App\Models\MembershipLevel;
use App\Models\User;

class MembershipLevelPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('memberships.view');
    }

    public function view(User $user, MembershipLevel $membershipLevel): bool
    {
        return $user->hasPermission('memberships.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('memberships.create');
    }

    public function update(User $user, MembershipLevel $membershipLevel): bool
    {
        return $user->hasPermission('memberships.edit');
    }

    public function delete(User $user, MembershipLevel $membershipLevel): bool
    {
        return $user->hasPermission('memberships.delete');
    }
}
