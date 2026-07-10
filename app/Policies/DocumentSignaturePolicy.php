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
        return $user->hasPermission('documents.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('documents.create');
    }

    public function update(User $user, DocumentSignature $documentSignature): bool
    {
        return $user->hasPermission('documents.edit');
    }

    public function delete(User $user, DocumentSignature $documentSignature): bool
    {
        return $user->hasPermission('documents.delete');
    }
}
