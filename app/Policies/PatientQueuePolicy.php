<?php

namespace App\Policies;

use App\Models\PatientQueue;
use App\Models\User;

class PatientQueuePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('queues.view');
    }

    public function view(User $user, PatientQueue $queue): bool
    {
        return $user->hasPermission('queues.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('queues.create');
    }

    public function update(User $user, PatientQueue $queue): bool
    {
        return $user->hasPermission('queues.edit');
    }

    public function delete(User $user, PatientQueue $queue): bool
    {
        return $user->hasPermission('queues.delete');
    }
}
