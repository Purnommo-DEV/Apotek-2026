<?php

namespace App\Services\DocumentPlatform\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class DocumentTemplateProfile implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>|null  $branchScope
     * @param  array<string, mixed>|null  $distributorScope
     * @param  array<string, mixed>|null  $regulatoryScope
     * @param  list<string>  $supportedFormats
     * @param  array<string, mixed>  $layoutProfile
     * @param  array<string, mixed>  $mapping
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public int $id,
        public ?int $documentTypeId,
        public string $templateCode,
        public string $templateName,
        public string $templateVersion,
        public string $templateType,
        public bool $active,
        public CarbonImmutable $effectiveFrom,
        public ?CarbonImmutable $effectiveUntil,
        public ?array $branchScope,
        public ?array $distributorScope,
        public ?array $regulatoryScope,
        public string $layoutVersion,
        public array $supportedFormats,
        public string $paperSize,
        public string $orientation,
        public array $layoutProfile,
        public ?string $existingTemplateKey,
        public ?int $existingTemplateId,
        public array $mapping,
        public string $templateHash,
        public array $metadata = []
    ) {}

    public function supports(string $format): bool
    {
        return in_array($format, $this->supportedFormats, true);
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'document_type_id' => $this->documentTypeId,
            'template_code' => $this->templateCode,
            'template_name' => $this->templateName,
            'template_version' => $this->templateVersion,
            'template_type' => $this->templateType,
            'active' => $this->active,
            'effective_from' => $this->effectiveFrom->toDateString(),
            'effective_until' => $this->effectiveUntil?->toDateString(),
            'branch_scope' => $this->branchScope,
            'distributor_scope' => $this->distributorScope,
            'regulatory_scope' => $this->regulatoryScope,
            'layout_version' => $this->layoutVersion,
            'supported_formats' => $this->supportedFormats,
            'paper_size' => $this->paperSize,
            'orientation' => $this->orientation,
            'layout_profile' => $this->layoutProfile,
            'existing_template_key' => $this->existingTemplateKey,
            'existing_template_id' => $this->existingTemplateId,
            'mapping' => $this->mapping,
            'template_hash' => $this->templateHash,
            'metadata' => $this->metadata,
        ];
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
