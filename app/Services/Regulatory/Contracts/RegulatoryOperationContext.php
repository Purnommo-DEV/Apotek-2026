<?php

namespace App\Services\Regulatory\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class RegulatoryOperationContext implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $actor
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $scope
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $mode,
        public string $intent,
        public string $requestId,
        public string $correlationId,
        public string $idempotencyKey,
        public CarbonImmutable $requestedAt,
        public CarbonImmutable $effectiveAt,
        public array $actor,
        public array $permissions,
        public array $scope = [],
        public array $options = []
    ) {
        if (! in_array($mode, ['preview', 'shadow', 'generate', 'issue', 'replay'], true)) {
            throw new InvalidArgumentException('Regulatory operation mode is invalid.');
        }

        foreach ([
            'intent' => $intent,
            'requestId' => $requestId,
            'correlationId' => $correlationId,
            'idempotencyKey' => $idempotencyKey,
        ] as $field => $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException("Regulatory operation {$field} is required.");
            }
        }
    }

    public function allows(string $permission): bool
    {
        return in_array('*', $this->permissions, true)
            || in_array($permission, $this->permissions, true);
    }

    public function actorType(): string
    {
        return (string) ($this->actor['type'] ?? 'system');
    }

    public function actorIdentifier(): string
    {
        return (string) ($this->actor['identifier'] ?? 'SYSTEM_UNATTENDED');
    }

    public function actorUserId(): ?int
    {
        $userId = $this->actor['user_id'] ?? null;

        return $userId === null ? null : (int) $userId;
    }

    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'intent' => $this->intent,
            'request_id' => $this->requestId,
            'correlation_id' => $this->correlationId,
            'idempotency_key' => $this->idempotencyKey,
            'requested_at' => $this->requestedAt->toIso8601String(),
            'effective_at' => $this->effectiveAt->toIso8601String(),
            'actor' => $this->actor,
            'permissions' => $this->permissions,
            'scope' => $this->scope,
            'options' => $this->options,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
