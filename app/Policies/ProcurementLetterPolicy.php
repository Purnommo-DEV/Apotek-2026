<?php

namespace App\Policies;

use App\Models\ProcurementLetter;
use App\Models\User;

class ProcurementLetterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('procurement-letters.view');
    }

    public function view(User $user, ProcurementLetter $procurementLetter): bool
    {
        return $user->hasPermission('procurement-letters.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('procurement-letters.create');
    }

    public function update(User $user, ProcurementLetter $procurementLetter): bool
    {
        return $user->hasPermission('procurement-letters.edit');
    }

    public function delete(User $user, ProcurementLetter $procurementLetter): bool
    {
        return $user->hasPermission('procurement-letters.delete');
    }
}
