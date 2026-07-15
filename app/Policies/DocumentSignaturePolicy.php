<?php

namespace App\Policies;

use App\Models\DocumentSignature;
use App\Models\User;

class DocumentSignaturePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('documents.view');
    }

    public function view(User $user, DocumentSignature $documentSignature): bool
    {
        return $user->hasPermission('documents.view')
            && ($documentSignature->user === null
                ? $user->canAccessAllBranches()
                : $user->canAccessUser($documentSignature->user));
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('documents.create');
    }

    public function update(User $user, DocumentSignature $documentSignature): bool
    {
        return $user->hasPermission('documents.edit')
            && ($documentSignature->user === null
                ? $user->canAccessAllBranches()
                : $user->canAccessUser($documentSignature->user));
    }

    public function delete(User $user, DocumentSignature $documentSignature): bool
    {
        return $user->hasPermission('documents.delete')
            && ($documentSignature->user === null
                ? $user->canAccessAllBranches()
                : $user->canAccessUser($documentSignature->user));
    }
}
