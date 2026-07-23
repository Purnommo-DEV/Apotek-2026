<?php

namespace Tests\Unit;

use App\Services\Policy\Pricing\Contracts\PricingComparison;
use App\Services\Policy\Pricing\Contracts\PricingSnapshot;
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
use RuntimeException;
use Tests\TestCase;

class EnterpriseDynamicPricingContractTest extends TestCase
{
    public function test_all_required_pricing_strategies_are_modular_contracts(): void
    {
        $strategies = [
            'standard' => StandardPriceStrategy::class,
            'near_expired' => NearExpiredPriceStrategy::class,
            'promotion' => PromotionPriceStrategy::class,
            'member' => MemberPriceStrategy::class,
            'manual_discount' => ManualDiscountStrategy::class,
            'supplier_agreement' => SupplierAgreementPriceStrategy::class,
            'campaign' => CampaignPriceStrategy::class,
            'clearance' => ClearancePriceStrategy::class,
            'bundle' => BundlePriceStrategy::class,
            'future_extension' => FutureExtensionPricingStrategy::class,
        ];

        foreach ($strategies as $expectedName => $strategyClass) {
            $strategy = app($strategyClass);

            $this->assertInstanceOf(PricingStrategy::class, $strategy);
            $this->assertSame($expectedName, $strategy->name());
        }
    }

    public function test_pricing_comparison_is_deterministic_and_money_aware(): void
    {
        $matching = PricingComparison::compare(
            ['unit_price' => 10000, 'discount_percent' => 0, 'line_total' => 10000],
            ['unit_price' => 10000.0, 'discount_percent' => 0.0, 'line_total' => 10000.0]
        );
        $different = PricingComparison::compare(
            ['unit_price' => 10000, 'discount_percent' => 0, 'line_total' => 10000],
            ['unit_price' => 8000, 'discount_percent' => 0, 'line_total' => 8000]
        );

        $this->assertTrue($matching->matches);
        $this->assertFalse($different->matches);
        $this->assertSame(['unit_price', 'line_total'], array_column($different->differences, 'field'));
    }

    public function test_pricing_snapshot_round_trips_and_replays_without_recalculation(): void
    {
        $snapshot = PricingSnapshot::capture(
            decision: [
                'lines' => [
                    ['medicine_stock_id' => 10, 'unit_price' => 8000.0, 'line_total' => 8000.0],
                ],
                'grand_total' => 8000.0,
            ],
            source: ['sale_id' => 20, 'policy_decision_id' => 'PD-TEST']
        );
        $restored = PricingSnapshot::fromArray($snapshot->toArray());
        $replay = $restored->replay();

        $this->assertTrue($restored->verify());
        $this->assertSame($snapshot->integrityHash(), $restored->integrityHash());
        $this->assertSame(8000.0, $replay['lines'][0]['unit_price']);
        $this->assertFalse($replay['replay']['reevaluated']);
    }

    public function test_pricing_snapshot_rejects_tampered_payload(): void
    {
        $snapshot = PricingSnapshot::capture(
            decision: ['lines' => [['unit_price' => 8000.0]]],
            source: ['sale_id' => 20]
        );
        $payload = $snapshot->toArray();
        $payload['decision']['lines'][0]['unit_price'] = 1;

        $this->expectException(RuntimeException::class);

        PricingSnapshot::fromArray($payload);
    }
}
