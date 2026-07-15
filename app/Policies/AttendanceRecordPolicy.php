<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('attendance.view');
    }

    public function view(User $user, AttendanceRecord $record): bool
    {
        return $user->hasPermission('attendance.view')
            && $user->canAccessBranch($record->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('attendance.create');
    }

    public function update(User $user, AttendanceRecord $record): bool
    {
        return $user->canAccessBranch($record->branch_id)
            && ($user->hasPermission('attendance.edit')
                || ((int) $record->user_id === (int) $user->id && $user->hasPermission('attendance.create')));
    }

    public function delete(User $user, AttendanceRecord $record): bool
    {
        return false;
    }
}
