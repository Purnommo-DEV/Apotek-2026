<?php

namespace App\Services\DocumentPlatform\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class DocumentRenderContext implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $format,
        public ?string $documentNumber,
        public string $state,
        public CarbonImmutable $generatedAt,
        public array $actor,
        public array $metadata = []
    ) {}

    public function toArray(): array
    {
        return [
            'format' => $this->format,
            'document_number' => $this->documentNumber,
            'state' => $this->state,
            'generated_at' => $this->generatedAt->toIso8601String(),
            'actor' => $this->actor,
            'metadata' => $this->metadata,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
