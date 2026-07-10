<?php

namespace App\Policies;

use App\Models\CreditNote;
use App\Models\User;

class CreditNotePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('credit-notes.view');
    }

    public function view(User $user, CreditNote $creditNote): bool
    {
        return $user->hasPermission('credit-notes.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('credit-notes.create');
    }

    public function update(User $user, CreditNote $creditNote): bool
    {
        return $user->hasPermission('credit-notes.edit');
    }

    public function delete(User $user, CreditNote $creditNote): bool
    {
        return $user->hasPermission('credit-notes.delete');
    }

    public function export(User $user): bool
    {
        return $user->hasPermission('credit-notes.export') || $user->hasPermission('reports.export');
    }
}
