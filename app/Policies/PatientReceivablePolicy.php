<?php

namespace App\Policies;

use App\Models\PatientReceivable;
use App\Models\User;

class PatientReceivablePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('patient-receivables.view');
    }

    public function view(User $user, PatientReceivable $patientReceivable): bool
    {
        return $user->hasPermission('patient-receivables.view')
            && $user->canAccessBranch($patientReceivable->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('patient-receivables.create');
    }

    public function update(User $user, PatientReceivable $patientReceivable): bool
    {
        return $user->hasPermission('patient-receivables.edit')
            && $user->canAccessBranch($patientReceivable->branch_id);
    }

    public function delete(User $user, PatientReceivable $patientReceivable): bool
    {
        return $user->hasPermission('patient-receivables.delete')
            && $user->canAccessBranch($patientReceivable->branch_id);
    }
}
