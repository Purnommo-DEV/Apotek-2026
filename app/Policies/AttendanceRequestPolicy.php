<?php

namespace App\Policies;

use App\Models\AttendanceRequest;
use App\Models\User;

class AttendanceRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('attendance.view');
    }

    public function view(User $user, AttendanceRequest $attendanceRequest): bool
    {
        return $user->hasPermission('attendance.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('attendance.create');
    }

    public function update(User $user, AttendanceRequest $attendanceRequest): bool
    {
        return $attendanceRequest->isPending() && (
            $user->hasPermission('attendance.edit')
            || ((int) $attendanceRequest->user_id === (int) $user->id && $user->hasPermission('attendance.create'))
        );
    }

    public function approve(User $user, AttendanceRequest $attendanceRequest): bool
    {
        return $attendanceRequest->isPending() && $user->hasPermission('attendance.approve');
    }
}
