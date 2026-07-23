<?php

namespace App\Support\Audit;

use App\Enums\EnterpriseActorType;
use App\Models\User;
use InvalidArgumentException;

final readonly class EnterpriseActor
{
    /**
     * @param  array<string, bool|float|int|string|null>  $metadata
     */
    public function __construct(
        public EnterpriseActorType $type,
        public string $identifier,
        public ?int $userId,
        public string $reason,
        public string $source,
        public array $metadata = []
    ) {
        if (trim($identifier) === '' || trim($reason) === '' || trim($source) === '') {
            throw new InvalidArgumentException('Enterprise actor identifier, reason, and source are required.');
        }
    }

    public static function human(User $user, string $source = 'authenticated-service'): self
    {
        return self::humanId((int) $user->id, $source);
    }

    public static function humanId(int $userId, string $source = 'explicit-service-actor'): self
    {
        return new self(
            EnterpriseActorType::Human,
            'USER:'.$userId,
            $userId,
            'Authenticated ERP operation',
            $source
        );
    }

    /** @param array<string, bool|float|int|string|null> $metadata */
    public static function system(string $identifier, string $reason, string $source, array $metadata = []): self
    {
        return new self(EnterpriseActorType::System, $identifier, null, $reason, $source, $metadata);
    }

    /** @param array<string, bool|float|int|string|null> $metadata */
    public static function simulation(string $identifier, string $reason, array $metadata = []): self
    {
        return new self(EnterpriseActorType::Simulation, $identifier, null, $reason, 'simulation', $metadata);
    }

    /** @param array<string, bool|float|int|string|null> $metadata */
    public static function automation(string $identifier, string $reason, array $metadata = []): self
    {
        return new self(EnterpriseActorType::Automation, $identifier, null, $reason, 'automation', $metadata);
    }

    /** @param array<string, bool|float|int|string|null> $metadata */
    public static function replay(string $identifier, string $reason, array $metadata = []): self
    {
        return new self(EnterpriseActorType::Replay, $identifier, null, $reason, 'replay', $metadata);
    }

    public function forUser(User $user): self
    {
        return new self(
            $this->type,
            $this->identifier,
            (int) $user->id,
            $this->reason,
            $this->source,
            $this->metadata
        );
    }

    /** @return array<string, mixed> */
    public function auditMetadata(?int $effectiveUserId = null): array
    {
        return [
            'type' => $this->type->value,
            'identifier' => $this->identifier,
            'user_id' => $effectiveUserId ?? $this->userId,
            'reason' => $this->reason,
            'source' => $this->source,
            'metadata' => $this->metadata,
        ];
    }
}
