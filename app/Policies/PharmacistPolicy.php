<?php

namespace App\Policies;

use App\Models\Pharmacist;
use App\Models\User;

class PharmacistPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('pharmacists.view');
    }

    public function view(User $user, Pharmacist $pharmacist): bool
    {
        return $user->hasPermission('pharmacists.view') && $pharmacist->isAccessibleTo($user);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('pharmacists.create');
    }

    public function update(User $user, Pharmacist $pharmacist): bool
    {
        return $user->hasPermission('pharmacists.edit') && $pharmacist->isAccessibleTo($user);
    }

    public function delete(User $user, Pharmacist $pharmacist): bool
    {
        return $user->hasPermission('pharmacists.delete') && $pharmacist->isAccessibleTo($user);
    }
}
