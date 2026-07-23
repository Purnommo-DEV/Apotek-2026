<?php

namespace App\Services\Policy\Adapters;

use App\Models\Medicine;
use App\Models\Supplier;
use App\Services\Foundation\TaxEngine;
use App\Services\Policy\Contracts\ReadOnlyPolicyAdapter;
use App\Services\Policy\Support\PolicyFactCache;
use App\Services\Policy\Support\ReadOnlyPolicyEngine;

final readonly class TaxPolicyAdapter implements ReadOnlyPolicyAdapter
{
    private TaxEngine $taxEngine;

    public function __construct(
        ReadOnlyPolicyEngine $policyEngine,
        private PolicyFactCache $factCache
    ) {
        $this->taxEngine = new TaxEngine($policyEngine);
    }

    public function name(): string
    {
        return 'tax';
    }

    /**
     * @return array<string, mixed>
     */
    public function line(
        string $intent,
        Medicine $medicine,
        float $amountAfterDiscount,
        Supplier|int|null $supplier = null
    ): array {
        if (in_array($intent, ['procure', 'receive', 'supplier_return'], true) && $supplier !== null) {
            if (is_int($supplier)) {
                $supplier = $this->factCache->remember(
                    "supplier:{$supplier}",
                    fn (): Supplier => Supplier::query()->findOrFail($supplier)
                );
            }

            return $this->taxEngine->purchaseLine($medicine, $supplier, $amountAfterDiscount);
        }

        return $this->taxEngine->saleLine($medicine, $amountAfterDiscount);
    }

    /**
     * @return array<string, mixed>
     */
    public function prorate(
        float $returnQuantity,
        float $sourceQuantity,
        float $sourceDiscountAmount,
        float $sourceTaxBase,
        float $sourceTaxPercent,
        string $sourceTaxMode,
        float $sourceTaxAmount,
        float $sourceLineTotal
    ): array {
        return $this->taxEngine->prorateSnapshot(
            $returnQuantity,
            $sourceQuantity,
            $sourceDiscountAmount,
            $sourceTaxBase,
            $sourceTaxPercent,
            $sourceTaxMode,
            $sourceTaxAmount,
            $sourceLineTotal
        );
    }
}
