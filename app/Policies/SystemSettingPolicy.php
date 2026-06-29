<?php

namespace App\Policies;

use App\Models\User;

class SystemSettingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('settings.view');
    }

    public function update(User $user): bool
    {
        return $user->hasPermission('settings.edit');
    }

    public function createBackup(User $user): bool
    {
        return $user->hasPermission('settings.export');
    }

    public function restoreBackup(User $user): bool
    {
        return $user->hasPermission('settings.import');
    }
}
