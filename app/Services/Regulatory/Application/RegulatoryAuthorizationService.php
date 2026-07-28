<?php

namespace App\Services\Regulatory\Application;

use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Services\Regulatory\Exceptions\RegulatoryException;

final class RegulatoryAuthorizationService
{
    public function authorize(
        RegulatoryOperationContext $context,
        ?int $branchId = null,
        ?string $permission = null
    ): void {
        $permission ??= (string) config("regulatory.permissions.{$context->mode}", '');

        if ($permission === '' || ! $context->allows($permission)) {
            throw new RegulatoryException(
                'REG.SECURITY.PERMISSION_DENIED',
                'The actor is not permitted to perform this regulatory action.',
                [
                    'permission' => $permission,
                    'actor' => $context->actorIdentifier(),
                    'mode' => $context->mode,
                ]
            );
        }

        if ($context->mode === 'issue' && ! config('regulatory.authoritative_enabled', false)) {
            throw new RegulatoryException(
                'REG.SECURITY.AUTHORITATIVE_DISABLED',
                'Authoritative regulatory issuance is disabled until document platform certification.',
                ['mode' => $context->mode]
            );
        }

        if ($branchId === null || (bool) ($context->scope['all_branches'] ?? false)) {
            return;
        }

        $branchIds = array_map('intval', is_array($context->scope['branch_ids'] ?? null)
            ? $context->scope['branch_ids']
            : []);

        if (! in_array($branchId, $branchIds, true)) {
            throw new RegulatoryException(
                'REG.SECURITY.BRANCH_SCOPE_DENIED',
                'The source is outside the actor regulatory branch scope.',
                ['branch_id' => $branchId, 'actor' => $context->actorIdentifier()]
            );
        }
    }
}
