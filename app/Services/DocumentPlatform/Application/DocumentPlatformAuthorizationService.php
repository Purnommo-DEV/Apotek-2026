<?php

namespace App\Services\DocumentPlatform\Application;

use App\Services\DocumentPlatform\Exceptions\DocumentPlatformException;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;

final class DocumentPlatformAuthorizationService
{
    public function authorize(
        RegulatoryOperationContext $context,
        string $permission,
        ?int $branchId = null,
        bool $requireAuthoritative = false
    ): void {
        if (! $context->allows($permission)) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.PERMISSION_DENIED',
                'Actor tidak memiliki izin untuk aksi Document Platform.',
                [
                    'permission' => $permission,
                    'actor' => $context->actorIdentifier(),
                    'action' => $context->intent,
                ]
            );
        }

        if ($requireAuthoritative && ! config('document_platform.authoritative_enabled', false)) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.AUTHORITATIVE_DISABLED',
                'Penerbitan dokumen resmi masih dinonaktifkan sampai konfigurasi authoritative diaktifkan.',
                ['intent' => $context->intent]
            );
        }

        if ($requireAuthoritative && $context->actorUserId() === null) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.HUMAN_ACTOR_REQUIRED',
                'Penerbitan dokumen resmi memerlukan actor manusia yang dapat dipertanggungjawabkan.'
            );
        }

        if ($branchId === null || (bool) ($context->scope['all_branches'] ?? false)) {
            return;
        }

        $branchIds = array_map(
            'intval',
            is_array($context->scope['branch_ids'] ?? null) ? $context->scope['branch_ids'] : []
        );
        if (! in_array($branchId, $branchIds, true)) {
            throw new DocumentPlatformException(
                'DOC.SECURITY.BRANCH_SCOPE_DENIED',
                'Dokumen berada di luar cakupan cabang actor.',
                ['branch_id' => $branchId]
            );
        }
    }
}
