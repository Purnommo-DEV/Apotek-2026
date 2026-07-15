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
        return $user->hasPermission('credit-notes.view')
            && $user->canAccessBranch($creditNote->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('credit-notes.create');
    }

    public function update(User $user, CreditNote $creditNote): bool
    {
        return $user->hasPermission('credit-notes.edit')
            && $user->canAccessBranch($creditNote->branch_id);
    }

    public function delete(User $user, CreditNote $creditNote): bool
    {
        return $user->hasPermission('credit-notes.delete')
            && $user->canAccessBranch($creditNote->branch_id);
    }

    public function export(User $user): bool
    {
        return $user->hasPermission('credit-notes.export') || $user->hasPermission('reports.export');
    }
}
