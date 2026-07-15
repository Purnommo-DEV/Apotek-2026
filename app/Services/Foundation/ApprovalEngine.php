<?php

namespace App\Services\Foundation;

use App\Models\ApprovalMatrix;
use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

class ApprovalEngine
{
    public function __construct(private readonly IdempotencyService $idempotencyService) {}

    public function matrixFor(string $module, string $action): ?ApprovalMatrix
    {
        return ApprovalMatrix::query()
            ->where('module', $module)
            ->where('action', $action)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    public function canApprove(User $user, string $module, string $action): bool
    {
        $matrix = $this->matrixFor($module, $action);

        if ($matrix === null) {
            return false;
        }

        if ($matrix->permission_name !== null && $user->hasPermission($matrix->permission_name)) {
            return true;
        }

        return $matrix->role_id !== null && $user->roles->contains('id', $matrix->role_id);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function request(string $module, string $action, User $actor, ?Model $approvable = null, ?array $payload = null, ?string $reason = null): ApprovalRequest
    {
        $payload ??= [];

        if (! array_key_exists('branch_id', $payload) && $approvable instanceof Model && is_numeric($approvable->getAttribute('branch_id'))) {
            $payload['branch_id'] = (int) $approvable->getAttribute('branch_id');
        }

        $hashPayload = $payload + [
            '_approvable_type' => $approvable?->getMorphClass(),
            '_approvable_id' => $approvable?->getKey(),
        ];

        /** @var ApprovalRequest $approvalRequest */
        $approvalRequest = $this->idempotencyService->execute(
            'approval:'.$module.':'.$action,
            $payload['idempotency_key'] ?? null,
            $actor,
            $hashPayload,
            function () use ($module, $action, $actor, $approvable, $payload, $reason): ApprovalRequest {
                $matrix = $this->matrixFor($module, $action);

                if (! $actor->canAccessAllBranches() && ! array_key_exists('branch_id', $payload)) {
                    throw new AuthorizationException('Approval cabang wajib memiliki konteks cabang.');
                }

                if (array_key_exists('branch_id', $payload)) {
                    $actor->authorizeBranch($payload['branch_id']);
                }

                if ($approvable instanceof Model
                    && method_exists($approvable, 'isAccessibleTo')
                    && ! $approvable->isAccessibleTo($actor)) {
                    throw new AuthorizationException('Resource approval berada di luar cabang yang dapat diakses.');
                }

                return ApprovalRequest::query()->create([
                    'approval_matrix_id' => $matrix?->id,
                    'requested_by' => $actor->id,
                    'module' => $module,
                    'action' => $action,
                    'approvable_type' => $approvable?->getMorphClass(),
                    'approvable_id' => $approvable?->getKey(),
                    'status' => 'pending',
                    'payload' => $payload,
                    'reason' => $reason,
                ]);
            },
            'approval_request'
        );

        return $approvalRequest;
    }
}
