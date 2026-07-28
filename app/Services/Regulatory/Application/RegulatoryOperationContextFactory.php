<?php

namespace App\Services\Regulatory\Application;

use App\Models\User;
use App\Services\Regulatory\Contracts\RegulatoryOperationContext;
use App\Support\Audit\EnterpriseActorContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

final readonly class RegulatoryOperationContextFactory
{
    public function __construct(private EnterpriseActorContext $actorContext) {}

    /**
     * @param  array<string, mixed>  $scope
     * @param  array<string, mixed>  $options
     */
    public function make(
        string $mode,
        string $intent,
        string $idempotencyKey,
        ?CarbonInterface $effectiveAt = null,
        array $scope = [],
        array $options = []
    ): RegulatoryOperationContext {
        $actor = $this->actorContext->current();
        $user = $actor->userId === null
            ? null
            : User::query()->with('roles.permissions')->find($actor->userId);
        $permissions = $this->permissions($user, $mode, $options);
        $scope = $this->scope($user, $scope);
        $now = CarbonImmutable::now();

        return new RegulatoryOperationContext(
            mode: $mode,
            intent: $intent,
            requestId: (string) Str::uuid(),
            correlationId: (string) ($options['correlation_id'] ?? Str::uuid()),
            idempotencyKey: $idempotencyKey,
            requestedAt: $now,
            effectiveAt: $effectiveAt === null
                ? $now
                : CarbonImmutable::instance($effectiveAt),
            actor: $actor->auditMetadata(),
            permissions: $permissions,
            scope: $scope,
            options: $options
        );
    }

    /**
     * @param  array<string, mixed>  $options
     * @return list<string>
     */
    private function permissions(?User $user, string $mode, array $options): array
    {
        if ($user?->isSuperAdmin()) {
            return ['*'];
        }

        if ($user instanceof User) {
            return $user->roles
                ->flatMap(fn ($role) => $role->permissions)
                ->pluck('name')
                ->unique()
                ->sort()
                ->values()
                ->all();
        }

        if (! (bool) ($options['trusted_system_operation'] ?? false)) {
            return [];
        }

        return array_values(array_unique(array_filter([
            config("regulatory.permissions.{$mode}"),
            config('regulatory.permissions.registry'),
            config('regulatory.permissions.audit'),
        ], fn (mixed $permission): bool => is_string($permission) && $permission !== '')));
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return array<string, mixed>
     */
    private function scope(?User $user, array $scope): array
    {
        if (! $user instanceof User) {
            return ['all_branches' => true, ...$scope];
        }

        return [
            'all_branches' => $user->canAccessAllBranches(),
            'branch_ids' => $user->accessibleBranchIds(),
            ...$scope,
        ];
    }
}
