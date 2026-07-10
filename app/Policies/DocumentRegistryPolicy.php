<?php

namespace App\Policies;

use App\Models\DocumentRegistry;
use App\Models\User;

class DocumentRegistryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('documents.view');
    }

    public function view(User $user, DocumentRegistry $documentRegistry): bool
    {
        return $user->hasPermission('documents.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('documents.create');
    }

    public function update(User $user, DocumentRegistry $documentRegistry): bool
    {
        return $user->hasPermission('documents.edit');
    }

    public function delete(User $user, DocumentRegistry $documentRegistry): bool
    {
        return $user->hasPermission('documents.delete');
    }

    public function export(User $user): bool
    {
        return $user->hasPermission('documents.export') || $user->hasPermission('reports.export');
    }
}
