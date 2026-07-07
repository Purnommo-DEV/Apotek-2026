<?php

namespace App\Policies;

use App\Models\PatientMembership;
use App\Models\User;

class PatientMembershipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('memberships.view');
    }

    public function view(User $user, PatientMembership $patientMembership): bool
    {
        return $user->hasPermission('memberships.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('memberships.create');
    }

    public function update(User $user, PatientMembership $patientMembership): bool
    {
        return $user->hasPermission('memberships.edit');
    }

    public function delete(User $user, PatientMembership $patientMembership): bool
    {
        return $user->hasPermission('memberships.delete');
    }
}
