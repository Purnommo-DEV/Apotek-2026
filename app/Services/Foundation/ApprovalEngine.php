<?php

namespace App\Services\Foundation;

use App\Models\ApprovalMatrix;
use App\Models\ApprovalRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ApprovalEngine
{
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
    public function request(string $module, string $action, ?User $actor, ?Model $approvable = null, ?array $payload = null, ?string $reason = null): ApprovalRequest
    {
        return DB::transaction(function () use ($module, $action, $actor, $approvable, $payload, $reason): ApprovalRequest {
            $matrix = $this->matrixFor($module, $action);

            return ApprovalRequest::query()->create([
                'approval_matrix_id' => $matrix?->id,
                'requested_by' => $actor?->id,
                'module' => $module,
                'action' => $action,
                'approvable_type' => $approvable?->getMorphClass(),
                'approvable_id' => $approvable?->getKey(),
                'status' => 'pending',
                'payload' => $payload,
                'reason' => $reason,
            ]);
        });
    }
}
