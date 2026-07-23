<?php

namespace App\Services\Policy\Contracts;

use App\Enums\PolicyEvaluationMode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class PolicyEvaluationRequest implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $scope
     * @param  array<string, mixed>  $sourceContext
     * @param  array<string, mixed>  $parties
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $operationalContext
     * @param  array<string, mixed>  $factEvidence
     * @param  array<string, mixed>  $clientExpectation
     */
    public function __construct(
        public string $schemaVersion,
        public string $requestId,
        public string $correlationId,
        public string $idempotencyKey,
        public PolicyEvaluationMode $mode,
        public string $intent,
        public CarbonImmutable $requestedAt,
        public CarbonImmutable $effectiveAt,
        public array $actor,
        public array $scope,
        public array $sourceContext = [],
        public array $parties = [],
        public array $lines = [],
        public array $operationalContext = [],
        public array $factEvidence = [],
        public array $clientExpectation = []
    ) {
        foreach ([
            'schemaVersion' => $schemaVersion,
            'requestId' => $requestId,
            'correlationId' => $correlationId,
            'idempotencyKey' => $idempotencyKey,
            'intent' => $intent,
        ] as $field => $value) {
            if (trim($value) === '') {
                throw new InvalidArgumentException("Policy evaluation {$field} is required.");
            }
        }

        if (! $mode->isEvaluation()) {
            throw new InvalidArgumentException('Replay and reversal require their dedicated gateway operation.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        $required = [
            'schema_version',
            'request_id',
            'correlation_id',
            'idempotency_key',
            'mode',
            'intent',
            'requested_at',
            'effective_at',
            'actor',
            'scope',
        ];

        foreach ($required as $field) {
            if (! array_key_exists($field, $payload)) {
                throw new InvalidArgumentException("Policy evaluation {$field} is required.");
            }
        }

        $mode = $payload['mode'] instanceof PolicyEvaluationMode
            ? $payload['mode']
            : PolicyEvaluationMode::tryFrom((string) $payload['mode']);

        if ($mode === null) {
            throw new InvalidArgumentException('Policy evaluation mode is invalid.');
        }

        return new self(
            schemaVersion: (string) $payload['schema_version'],
            requestId: (string) $payload['request_id'],
            correlationId: (string) $payload['correlation_id'],
            idempotencyKey: (string) $payload['idempotency_key'],
            mode: $mode,
            intent: (string) $payload['intent'],
            requestedAt: CarbonImmutable::parse($payload['requested_at']),
            effectiveAt: CarbonImmutable::parse($payload['effective_at']),
            actor: is_array($payload['actor']) ? $payload['actor'] : [],
            scope: is_array($payload['scope']) ? $payload['scope'] : [],
            sourceContext: is_array($payload['source_context'] ?? null) ? $payload['source_context'] : [],
            parties: is_array($payload['parties'] ?? null) ? $payload['parties'] : [],
            lines: is_array($payload['lines'] ?? null) ? array_values($payload['lines']) : [],
            operationalContext: is_array($payload['operational_context'] ?? null) ? $payload['operational_context'] : [],
            factEvidence: is_array($payload['fact_evidence'] ?? null) ? $payload['fact_evidence'] : [],
            clientExpectation: is_array($payload['client_expectation'] ?? null) ? $payload['client_expectation'] : []
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'schema_version' => $this->schemaVersion,
            'request_id' => $this->requestId,
            'correlation_id' => $this->correlationId,
            'idempotency_key' => $this->idempotencyKey,
            'mode' => $this->mode->value,
            'intent' => $this->intent,
            'requested_at' => $this->requestedAt->toIso8601String(),
            'effective_at' => $this->effectiveAt->toIso8601String(),
            'actor' => $this->actor,
            'scope' => $this->scope,
            'source_context' => $this->sourceContext,
            'parties' => $this->parties,
            'lines' => $this->lines,
            'operational_context' => $this->operationalContext,
            'fact_evidence' => $this->factEvidence,
            'client_expectation' => $this->clientExpectation,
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
