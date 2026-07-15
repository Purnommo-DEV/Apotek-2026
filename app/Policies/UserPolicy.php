<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('users.view');
    }

    public function view(User $user, User $targetUser): bool
    {
        return $user->hasPermission('users.view') && $user->canAccessUser($targetUser);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('users.create');
    }

    public function update(User $user, User $targetUser): bool
    {
        return $user->hasPermission('users.edit') && $user->canAccessUser($targetUser);
    }

    public function resetPassword(User $user, User $targetUser): bool
    {
        return $user->hasPermission('users.edit') && $user->canAccessUser($targetUser);
    }

    public function setStatus(User $user, User $targetUser): bool
    {
        return $user->hasPermission('users.edit')
            && ! $user->is($targetUser)
            && $user->canAccessUser($targetUser);
    }

    public function delete(User $user, User $targetUser): bool
    {
        return $user->hasPermission('users.delete')
            && ! $user->is($targetUser)
            && $user->canAccessUser($targetUser);
    }
}
