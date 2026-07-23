<?php

namespace App\Services\Policy\Pricing\Contracts;

use App\Models\Medicine;
use Carbon\CarbonImmutable;

final readonly class PricingContext
{
    /**
     * @param  array<string, mixed>  $allocation
     * @param  array<string, mixed>  $membership
     * @param  array<string, mixed>  $operationalContext
     * @param  array<string, mixed>  $costReference
     */
    public function __construct(
        public string $intent,
        public string $lineId,
        public int $allocationIndex,
        public Medicine $medicine,
        public array $allocation,
        public float $quantity,
        public float $baseQuantity,
        public float $conversionFactor,
        public float $referencePrice,
        public string $referenceSource,
        public ?float $requestedUnitPrice,
        public float $manualDiscountPercent,
        public ?int $customerTypeId,
        public ?int $patientId,
        public array $membership,
        public CarbonImmutable $effectiveAt,
        public array $operationalContext,
        public array $costReference,
        public bool $sourceSnapshot,
        public bool $approvalContext
    ) {}

    public function medicineStockId(): ?int
    {
        $value = $this->allocation['medicine_stock_id'] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    public function stockIdentity(): ?string
    {
        $value = $this->allocation['stock_identity'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function batchNumber(): ?string
    {
        $value = $this->allocation['batch_number'] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function expiredAt(): ?CarbonImmutable
    {
        $value = $this->allocation['expired_at'] ?? null;

        return filled($value) ? CarbonImmutable::parse($value) : null;
    }
}
