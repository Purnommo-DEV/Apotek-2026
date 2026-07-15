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
        return $user->hasPermission('examinations.view')
            && $user->canAccessBranch($examination->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('examinations.create');
    }

    public function update(User $user, MedicalExamination $examination): bool
    {
        return $user->hasPermission('examinations.edit')
            && $user->canAccessBranch($examination->branch_id);
    }

    public function delete(User $user, MedicalExamination $examination): bool
    {
        return $user->hasPermission('examinations.delete')
            && $user->canAccessBranch($examination->branch_id);
    }
}
