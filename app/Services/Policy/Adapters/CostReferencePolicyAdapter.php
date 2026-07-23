<?php

namespace App\Services\Policy\Adapters;

use App\Models\Medicine;
use App\Services\Foundation\CostReferenceEngine;
use App\Services\Policy\Contracts\ReadOnlyPolicyAdapter;
use App\Services\Policy\Support\PolicyFactCache;

final readonly class CostReferencePolicyAdapter implements ReadOnlyPolicyAdapter
{
    public function __construct(
        private CostReferenceEngine $costReferenceEngine,
        private PolicyFactCache $factCache
    ) {}

    public function name(): string
    {
        return 'cost_reference';
    }

    /**
     * @return array<string, mixed>
     */
    public function reference(Medicine|int $medicine): array
    {
        $medicineId = $medicine instanceof Medicine ? (int) $medicine->id : $medicine;

        return $this->factCache->remember(
            "cost-reference:{$medicineId}",
            fn (): array => $this->costReferenceEngine->forMedicine($medicine)
        );
    }
}
