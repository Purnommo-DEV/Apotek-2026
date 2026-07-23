<?php

namespace App\Services\Policy\Adapters;

use App\Models\Medicine;
use App\Services\Foundation\CostReferenceEngine;
use App\Services\Foundation\PricingEngine;
use App\Services\Foundation\TaxEngine;
use App\Services\Policy\Contracts\ReadOnlyPolicyAdapter;
use App\Services\Policy\Support\PolicyFactCache;
use App\Services\Policy\Support\ReadOnlyPolicyEngine;

final readonly class PricingPolicyAdapter implements ReadOnlyPolicyAdapter
{
    private PricingEngine $pricingEngine;

    public function __construct(
        ReadOnlyPolicyEngine $policyEngine,
        CostReferenceEngine $costReferenceEngine,
        private PolicyFactCache $factCache
    ) {
        $this->pricingEngine = new PricingEngine(
            $policyEngine,
            $costReferenceEngine,
            new TaxEngine($policyEngine)
        );
    }

    public function name(): string
    {
        return 'pricing';
    }

    public function medicine(int $medicineId): Medicine
    {
        return $this->factCache->remember(
            "medicine:{$medicineId}",
            fn (): Medicine => Medicine::query()->findOrFail($medicineId)
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function sellingPrice(
        Medicine $medicine,
        ?int $customerTypeId = null,
        ?float $requestedUnitPrice = null
    ): array {
        if ($requestedUnitPrice !== null) {
            return [
                'unit_price' => round(max($requestedUnitPrice, 0), 2),
                'source' => 'requested_v2_compatible_price',
            ];
        }

        return $this->factCache->remember(
            'selling-price:'.$medicine->id.':'.($customerTypeId ?? 0),
            fn (): array => [
                'unit_price' => round($this->pricingEngine->sellingPriceFor($medicine, $customerTypeId), 2),
                'source' => 'pricing_engine',
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function simulation(Medicine $medicine): array
    {
        return $this->pricingEngine->simulate($medicine);
    }
}
