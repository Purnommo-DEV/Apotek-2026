<?php

namespace App\Policies;

use App\Models\DocumentTemplate;
use App\Models\User;

class DocumentTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('documents.view');
    }

    public function view(User $user, DocumentTemplate $documentTemplate): bool
    {
        return $user->hasPermission('documents.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('documents.create');
    }

    public function update(User $user, DocumentTemplate $documentTemplate): bool
    {
        return $user->hasPermission('documents.edit');
    }

    public function delete(User $user, DocumentTemplate $documentTemplate): bool
    {
        return $user->hasPermission('documents.delete');
    }

    public function export(User $user): bool
    {
        return $user->hasPermission('documents.export') || $user->hasPermission('reports.export');
    }
}
