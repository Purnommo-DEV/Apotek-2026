<?php

namespace App\Policies;

use App\Models\MedicalRecordAttachment;
use App\Models\User;

class MedicalRecordAttachmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('medical-records.view');
    }

    public function view(User $user, MedicalRecordAttachment $attachment): bool
    {
        return $user->hasPermission('medical-records.view')
            && $user->canAccessBranch($attachment->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('medical-records.create');
    }

    public function update(User $user, MedicalRecordAttachment $attachment): bool
    {
        return $attachment->canBeEdited()
            && $user->hasPermission('medical-records.edit')
            && $user->canAccessBranch($attachment->branch_id);
    }

    public function delete(User $user, MedicalRecordAttachment $attachment): bool
    {
        return false;
    }
}
