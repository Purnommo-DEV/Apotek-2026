<?php

namespace App\Policies;

use App\Models\Doctor;
use App\Models\User;

class DoctorPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('doctors.view');
    }

    public function view(User $user, Doctor $doctor): bool
    {
        return $user->hasPermission('doctors.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('doctors.create');
    }

    public function update(User $user, Doctor $doctor): bool
    {
        return $user->hasPermission('doctors.edit');
    }

    public function delete(User $user, Doctor $doctor): bool
    {
        return $user->hasPermission('doctors.delete');
    }
}
