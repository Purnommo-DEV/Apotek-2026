<?php

namespace App\Services\Policy\Contracts;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PolicyReason implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $subject
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        public string $code,
        public string $severity,
        public bool $blocking,
        public string $messageKey,
        public array $subject = [],
        public array $parameters = [],
        public ?string $policyId = null,
        public ?string $policyVersion = null,
        public bool $acknowledgementRequired = false
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'severity' => $this->severity,
            'blocking' => $this->blocking,
            'message_key' => $this->messageKey,
            'subject' => $this->subject,
            'parameters' => $this->parameters,
            'policy_id' => $this->policyId,
            'policy_version' => $this->policyVersion,
            'acknowledgement_required' => $this->acknowledgementRequired,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
