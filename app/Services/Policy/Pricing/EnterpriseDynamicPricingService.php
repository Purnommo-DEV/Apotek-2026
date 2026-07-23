<?php

namespace App\Services\Policy\Pricing;

use App\Services\Policy\Adapters\CostReferencePolicyAdapter;
use App\Services\Policy\Adapters\PricingPolicyAdapter;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Pricing\Contracts\PricingContext;
use App\Services\Policy\Pricing\Contracts\PricingDecision;
use App\Services\Policy\Pricing\Contracts\PricingStrategy;
use App\Services\Policy\Pricing\Strategies\BundlePriceStrategy;
use App\Services\Policy\Pricing\Strategies\CampaignPriceStrategy;
use App\Services\Policy\Pricing\Strategies\ClearancePriceStrategy;
use App\Services\Policy\Pricing\Strategies\FutureExtensionPricingStrategy;
use App\Services\Policy\Pricing\Strategies\ManualDiscountStrategy;
use App\Services\Policy\Pricing\Strategies\MemberPriceStrategy;
use App\Services\Policy\Pricing\Strategies\NearExpiredPriceStrategy;
use App\Services\Policy\Pricing\Strategies\PromotionPriceStrategy;
use App\Services\Policy\Pricing\Strategies\StandardPriceStrategy;
use App\Services\Policy\Pricing\Strategies\SupplierAgreementPriceStrategy;

final readonly class EnterpriseDynamicPricingService
{
    public function __construct(
        private PricingPolicyAdapter $pricing,
        private CostReferencePolicyAdapter $costReference,
        private PricingConfiguration $configuration,
        private DynamicPricingResolver $resolver,
        private StandardPriceStrategy $standard,
        private NearExpiredPriceStrategy $nearExpired,
        private PromotionPriceStrategy $promotion,
        private MemberPriceStrategy $member,
        private ManualDiscountStrategy $manualDiscount,
        private SupplierAgreementPriceStrategy $supplierAgreement,
        private CampaignPriceStrategy $campaign,
        private ClearancePriceStrategy $clearance,
        private BundlePriceStrategy $bundle,
        private FutureExtensionPricingStrategy $futureExtension
    ) {}

    /**
     * @param  array<string, mixed>  $batchDecision
     * @return list<PricingDecision>
     */
    public function evaluate(PolicyContext $policyContext, array $batchDecision): array
    {
        $batchLines = collect($batchDecision['lines'] ?? [])->keyBy('line_id');
        $customerTypeId = isset($policyContext->request->parties['customer_type_id'])
            ? (int) $policyContext->request->parties['customer_type_id']
            : null;
        $patientId = isset($policyContext->request->parties['customer_id'])
            ? (int) $policyContext->request->parties['customer_id']
            : null;
        $membership = is_array($policyContext->request->parties['membership'] ?? null)
            ? $policyContext->request->parties['membership']
            : [];
        $sourceSnapshot = (bool) ($policyContext->request->operationalContext['source_snapshot'] ?? false);
        $approvalContext = (bool) ($policyContext->request->operationalContext['approval_context'] ?? false)
            && (
                ($policyContext->request->operationalContext['approval_action'] ?? null) === 'large-discount'
                || in_array('sales.approve', $policyContext->request->actor['permissions'] ?? [], true)
            );
        $decisions = [];

        foreach ($policyContext->request->lines as $index => $line) {
            $lineId = (string) ($line['line_id'] ?? $index);
            $medicineId = (int) ($line['medicine_id'] ?? 0);
            if ($medicineId <= 0) {
                continue;
            }

            $medicine = $this->pricing->medicine($medicineId);
            $requestedPrice = array_key_exists('unit_price', $line) && $line['unit_price'] !== null
                ? (float) $line['unit_price']
                : null;
            $reference = $this->pricing->sellingPrice($medicine, $customerTypeId);
            $conversionFactor = max((float) ($line['conversion_factor'] ?? 1), 0.000001);
            $allocations = $batchLines->get($lineId)['allocations'] ?? [];
            if ($allocations === []) {
                $allocations = [[
                    'medicine_stock_id' => $line['medicine_stock_id'] ?? null,
                    'stock_identity' => $line['stock_identity'] ?? null,
                    'batch_number' => $line['batch_number'] ?? null,
                    'expired_at' => $line['expired_at'] ?? null,
                    'base_quantity' => (float) ($line['base_quantity'] ?? $line['quantity'] ?? 0),
                    'synthetic' => false,
                ]];
            }

            foreach ($allocations as $allocationIndex => $allocation) {
                $baseQuantity = round((float) ($allocation['base_quantity'] ?? 0), 2);
                $pricingContext = new PricingContext(
                    intent: $policyContext->request->intent,
                    lineId: $lineId,
                    allocationIndex: (int) $allocationIndex,
                    medicine: $medicine,
                    allocation: $allocation,
                    quantity: round($baseQuantity / $conversionFactor, 2),
                    baseQuantity: $baseQuantity,
                    conversionFactor: $conversionFactor,
                    referencePrice: round((float) $reference['unit_price'], 2),
                    referenceSource: (string) $reference['source'],
                    requestedUnitPrice: $requestedPrice,
                    manualDiscountPercent: round((float) ($line['discount_percent'] ?? 0), 2),
                    customerTypeId: $customerTypeId,
                    patientId: $patientId,
                    membership: $membership,
                    effectiveAt: $policyContext->request->effectiveAt,
                    operationalContext: $policyContext->request->operationalContext,
                    costReference: $this->costReference->reference($medicine),
                    sourceSnapshot: $sourceSnapshot,
                    approvalContext: $approvalContext
                );
                $version = $this->configuration->version($policyContext->request->effectiveAt);
                $candidates = collect($this->strategies())
                    ->map(fn (PricingStrategy $strategy) => $strategy->candidate($pricingContext))
                    ->filter()
                    ->values()
                    ->all();
                $decisions[] = $this->resolver->resolve($pricingContext, $candidates, $version);
            }
        }

        return $decisions;
    }

    /**
     * @return list<PricingStrategy>
     */
    private function strategies(): array
    {
        return [
            $this->standard,
            $this->nearExpired,
            $this->promotion,
            $this->member,
            $this->manualDiscount,
            $this->supplierAgreement,
            $this->campaign,
            $this->clearance,
            $this->bundle,
            $this->futureExtension,
        ];
    }
}
