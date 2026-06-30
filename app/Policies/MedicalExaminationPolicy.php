<?php

namespace App\Policies;

use App\Models\MedicalExamination;
use App\Models\User;

class MedicalExaminationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('examinations.view');
    }

    public function view(User $user, MedicalExamination $examination): bool
    {
        return $user->hasPermission('examinations.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('examinations.create');
    }

    public function update(User $user, MedicalExamination $examination): bool
    {
        return $user->hasPermission('examinations.edit');
    }

    public function delete(User $user, MedicalExamination $examination): bool
    {
        return $user->hasPermission('examinations.delete');
    }
}
