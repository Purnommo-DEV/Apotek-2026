<?php

namespace App\Services\Policy\Adapters;

use App\Models\User;
use App\Services\Foundation\ApprovalEngine;
use App\Services\Policy\Contracts\ReadOnlyPolicyAdapter;
use App\Services\Policy\Support\PolicyFactCache;

final readonly class ApprovalPolicyAdapter implements ReadOnlyPolicyAdapter
{
    public function __construct(
        private ApprovalEngine $approvalEngine,
        private PolicyFactCache $factCache
    ) {}

    public function name(): string
    {
        return 'approval';
    }

    /**
     * @return array<string, mixed>
     */
    public function requirement(?string $module, ?string $action, ?int $actorId = null): array
    {
        if ($module === null || $module === '' || $action === null || $action === '') {
            return [
                'required' => false,
                'module' => $module,
                'action' => $action,
                'matrix_id' => null,
                'actor_can_approve' => false,
            ];
        }

        $matrix = $this->factCache->remember(
            "approval-matrix:{$module}:{$action}",
            fn () => $this->approvalEngine->matrixFor($module, $action)
        );
        $actor = $actorId !== null
            ? $this->factCache->remember(
                "approval-actor:{$actorId}",
                fn () => User::query()->with('roles.permissions')->find($actorId)
            )
            : null;

        return [
            'required' => $matrix !== null,
            'module' => $module,
            'action' => $action,
            'matrix_id' => $matrix?->id,
            'permission_name' => $matrix?->permission_name,
            'role_id' => $matrix?->role_id,
            'actor_can_approve' => $actor !== null && $this->factCache->remember(
                "approval-capability:{$actor->id}:{$module}:{$action}",
                fn (): bool => $this->approvalEngine->canApprove($actor, $module, $action)
            ),
        ];
    }
}
