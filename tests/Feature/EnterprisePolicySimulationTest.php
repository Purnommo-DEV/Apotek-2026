<?php

namespace Tests\Feature;

use App\Enums\PolicyDecisionState;
use App\Enums\PolicyEvaluationMode;
use App\Enums\ProductType;
use App\Enums\PromotionType;
use App\Enums\SalePaymentMethod;
use App\Enums\TaxClass;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Promotion;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Policy\PolicyEvaluationRequestFactory;
use App\Services\Policy\Simulation\Contracts\SimulationRequest;
use App\Services\Policy\Simulation\Contracts\SimulationScenario;
use App\Services\Policy\Simulation\EnterprisePolicySimulationService;
use App\Services\Policy\Simulation\SimulationReadOnlyGuard;
use App\Services\Policy\Simulation\SimulationScenarioLibrary;
use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnterprisePolicySimulationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-07-18 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_all_enterprise_scenarios_project_business_impact_without_write_query(): void
    {
        $fixture = $this->fixture();
        $request = $this->simulationRequest($fixture, $this->allScenarios($fixture));
        $writes = [];
        DB::listen(function (QueryExecuted $query) use (&$writes): void {
            if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $query->sql)) {
                $writes[] = $query->sql;
            }
        });
        $settingsBefore = SystemSetting::query()->orderBy('id')->pluck('value', 'key')->all();

        $result = app(EnterprisePolicySimulationService::class)->simulate($request);

        $this->assertTrue($result->verify());
        $this->assertTrue($result->readOnlyProof['verified']);
        $this->assertFalse($result->readOnlyProof['mutation_detected']);
        $this->assertSame([], $writes, implode(PHP_EOL, $writes));
        $this->assertCount(13, $result->decisions);
        $this->assertSame(13, $result->summary->scenarioCount);
        $this->assertTrue($result->summary->executiveSummary['all_results_advisory_only']);
        $this->assertFalse($result->summary->executiveSummary['policy_activation_performed']);
        $this->assertSame($settingsBefore, SystemSetting::query()->orderBy('id')->pluck('value', 'key')->all());

        foreach ($result->decisions as $decision) {
            $this->assertSame(PolicyDecisionState::NonCommittable, $decision->policyDecision->state);
            $this->assertFalse($decision->toArray()['committable']);
            $this->assertFalse($decision->impact->inventory['stock_mutation_performed']);
            $this->assertFalse($decision->impact->financial['posting_performed']);
            $this->assertFalse($decision->recommendation->toArray()['activation_performed']);
        }

        $near = collect($result->decisions)->firstWhere('scenario.scenarioId', 'near-expiry');
        $this->assertNotNull($near);
        $this->assertSame(8000.0, (float) $near->policyDecision->pricingDecision['lines'][0]['unit_price']);
        $this->assertTrue($near->policyDecision->pricingDecision['automatic_near_expiry_discount']);
        $this->assertGreaterThan(
            0,
            (float) $near->impact->ownerDashboard['expected_expiry_loss_saving']
        );

        $batch = collect($result->decisions)->firstWhere('scenario.scenarioId', 'batch-health');
        $this->assertSame(
            0,
            (int) ($batch->impact->batch['simulated']['health_counts']['NEAR_EXPIRED'] ?? 0)
        );
        $warehouse = collect($result->decisions)->firstWhere('scenario.scenarioId', 'warehouse-policy');
        $this->assertSame(0.0, (float) $warehouse->comparison->nominalDifferences['expiry_loss']);
        $this->assertFalse($result->currentSnapshot->replay()['replay']['reevaluated']);
    }

    public function test_a_b_c_policy_projection_is_deterministic_and_ranks_the_best_case(): void
    {
        $fixture = $this->fixture();
        $library = app(SimulationScenarioLibrary::class);
        $scenarios = [
            $library->nearExpired('case-a', 'Case A', 45, 10, 20),
            $library->nearExpired('case-b', 'Case B', 45, 20, 50),
            $library->nearExpired('case-c', 'Case C', 45, 30, 80),
        ];
        $request = $this->simulationRequest($fixture, $scenarios, 'SIM-ABC-001');
        $service = app(EnterprisePolicySimulationService::class);

        $first = $service->simulate($request);
        $second = $service->simulate($request);

        $this->assertSame($first->resultHash(), $second->resultHash());
        $this->assertSame(
            collect($first->decisions)->pluck('policyDecision.decisionId')->all(),
            collect($second->decisions)->pluck('policyDecision.decisionId')->all()
        );
        $prices = collect($first->decisions)->map(
            fn ($decision): float => (float) $decision->policyDecision->pricingDecision['lines'][0]['unit_price']
        )->all();
        $losses = collect($first->decisions)->map(
            fn ($decision): float => (float) $decision->impact->financial['simulated']['projected_expiry_loss']
        )->all();

        $this->assertSame([9000.0, 8000.0, 7000.0], $prices);
        $this->assertGreaterThan($losses[1], $losses[0]);
        $this->assertGreaterThan($losses[2], $losses[1]);
        $this->assertContains(
            $first->summary->bestCase['scenario_id'],
            ['case-a', 'case-b', 'case-c']
        );
        $this->assertTrue($first->readOnlyProof['verified']);
    }

    public function test_maximum_100_scenarios_remains_read_only_and_completes_in_bounded_time(): void
    {
        $fixture = $this->fixture();
        $library = app(SimulationScenarioLibrary::class);
        $scenarios = collect(range(1, 100))->map(
            fn (int $index): SimulationScenario => $library->safetyStock(
                "load-{$index}",
                "Safety Stock {$index}",
                ($index % 25) - 5
            )
        )->all();
        $startedAt = microtime(true);

        $result = app(EnterprisePolicySimulationService::class)->simulate(
            $this->simulationRequest($fixture, $scenarios, 'SIM-LOAD-100')
        );
        $duration = microtime(true) - $startedAt;

        $this->assertCount(100, $result->decisions);
        $this->assertCount(100, collect($result->decisions)->pluck('scenario.scenarioId')->unique());
        $this->assertTrue($result->readOnlyProof['verified']);
        $this->assertFalse($result->readOnlyProof['mutation_detected']);
        $this->assertLessThan(30.0, $duration, "100 scenarios took {$duration} seconds.");
    }

    public function test_read_only_guard_streams_large_tables_with_stable_mutation_detection(): void
    {
        $rows = collect(range(1, 1201))->map(fn (int $index): array => [
            'event' => 'simulation.guard',
            'module' => 'policy_simulation',
            'action' => 'fingerprint',
            'description' => "Fingerprint row {$index}",
            'created_at' => now(),
        ]);
        $rows->chunk(200)->each(fn ($chunk) => DB::table('audit_logs')->insert($chunk->all()));

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (preg_match('/\bfrom\s+["`]?audit_logs["`]?\b/i', $query->sql)) {
                $queries[] = $query->sql;
            }
        });

        $guard = app(SimulationReadOnlyGuard::class);
        $before = $guard->capture();
        $same = $guard->capture();
        $fingerprintQueries = $queries;
        $expectedRows = DB::table('audit_logs')
            ->select(['id', 'event', 'auditable_type', 'auditable_id'])
            ->orderBy('id')
            ->get()
            ->map(static fn (object $row): array => (array) $row)
            ->all();

        $this->assertSame(1201, $before['tables']['audit_logs']['row_count']);
        $this->assertSame(
            PolicyPayloadHasher::hash(['rows' => $expectedRows]),
            $before['tables']['audit_logs']['hash']
        );
        $this->assertSame($before['combined_hash'], $same['combined_hash']);
        $this->assertGreaterThanOrEqual(6, count($fingerprintQueries));
        $this->assertTrue(collect($fingerprintQueries)->every(
            fn (string $sql): bool => str_contains(strtolower($sql), 'limit')
        ));

        DB::table('audit_logs')->where('id', 1201)->update(['event' => 'simulation.changed']);
        $changed = $guard->capture();

        $this->assertNotSame($before['combined_hash'], $changed['combined_hash']);
        $this->expectException(\RuntimeException::class);
        $guard->verify($before, $changed);
    }

    /** @return array<string, mixed> */
    private function fixture(): array
    {
        $actor = User::factory()->create();
        $branch = Branch::factory()->create();
        $primaryWarehouse = Warehouse::factory()->create([
            'branch_id' => $branch->id,
            'code' => 'SIM-WH-PRIMARY',
            'name' => 'Gudang Simulasi Utama',
            'is_default' => true,
        ]);
        $secondaryWarehouse = Warehouse::factory()->create([
            'branch_id' => $branch->id,
            'code' => 'SIM-WH-SECONDARY',
            'name' => 'Gudang Simulasi Sekunder',
        ]);
        $medicine = Medicine::factory()->create([
            'product_type' => ProductType::Medicine,
            'selling_price' => 10000,
            'manual_cost_reference' => 6000,
            'minimum_stock' => 2,
            'maximum_stock' => 20,
            'tax_class' => TaxClass::NonTaxable,
            'uses_batch' => true,
            'uses_expiry' => true,
            'requires_prescription' => false,
        ]);
        $near = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'warehouse_id' => $primaryWarehouse->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'SIM-NEAR',
            'expired_at' => now()->addDays(30)->toDateString(),
            'received_at' => now()->subDays(10)->toDateString(),
            'quantity' => 4,
        ]);
        $far = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'warehouse_id' => $secondaryWarehouse->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'SIM-FAR',
            'expired_at' => now()->addDays(240)->toDateString(),
            'received_at' => now()->subDays(20)->toDateString(),
            'quantity' => 8,
        ]);
        $expired = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'warehouse_id' => $primaryWarehouse->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'SIM-EXPIRED',
            'expired_at' => now()->subDay()->toDateString(),
            'received_at' => now()->subDays(200)->toDateString(),
            'quantity' => 2,
        ]);
        $supplier = Supplier::factory()->create();
        $promotion = Promotion::factory()->create([
            'branch_id' => $branch->id,
            'type' => PromotionType::Percent,
            'discount_percent' => 5,
            'minimum_purchase' => 0,
            'is_active' => true,
        ]);
        $this->setting('dynamic_pricing_enabled', '0', 'boolean');
        $this->setting('dynamic_pricing_mode', 'authority', 'select');
        $this->setting('dynamic_pricing_effective_from', now()->subYear()->toDateTimeString());
        $this->setting('expired_warning_days', '90', 'number');
        $this->setting('stock_minus_policy', 'deny', 'select');
        $this->setting('enable_sales_tax', '0', 'boolean');
        $this->setting('transaction_rounding', 'none', 'select');

        return compact(
            'actor',
            'branch',
            'primaryWarehouse',
            'secondaryWarehouse',
            'medicine',
            'near',
            'far',
            'expired',
            'supplier',
            'promotion'
        );
    }

    /**
     * @param  array<string, mixed>  $fixture
     * @return list<SimulationScenario>
     */
    private function allScenarios(array $fixture): array
    {
        $library = app(SimulationScenarioLibrary::class);

        return [
            $library->nearExpired('near-expiry', 'Diskon Near Expiry', 45, 20, 60),
            $library->pricingPolicy('pricing-policy', 'Pricing Policy', [
                'dynamic_pricing_enabled' => true,
                'dynamic_pricing_near_expiry_tiers' => [[
                    'max_days' => 45,
                    'discount_percent' => 10,
                ]],
            ]),
            $library->margin('margin-policy', 'Margin Policy', 50, 100),
            $library->approvalThreshold('approval-policy', 'Approval Threshold', 5),
            $library->promotion('promotion-policy', 'Promotion Policy', $fixture['promotion']->id),
            $library->member('member-policy', 'Member Policy', [
                'id' => 1,
                'level_id' => 1,
                'discount_percent' => 7,
            ]),
            $library->supplierAgreement(
                'supplier-policy',
                'Supplier Agreement',
                $fixture['supplier']->id,
                4
            ),
            $library->safetyStock('safety-stock', 'Safety Stock', 25),
            $library->reorderPoint('reorder-point', 'Reorder Point', 6, 12),
            $library->fefo('fefo-policy', 'FEFO Policy'),
            $library->warehouse(
                'warehouse-policy',
                'Warehouse Policy',
                $fixture['secondaryWarehouse']->id
            ),
            $library->batchHealth('batch-health', 'Batch Health', 15),
            $library->composite(
                'composite-policy',
                'Composite Policy',
                ['dynamic_pricing_campaign_enabled' => true],
                ['pricing_strategy_adjustments' => [
                    'campaign' => [
                        'eligible' => true,
                        'discount_percent' => 3,
                        'reference' => 'simulation-composite',
                    ],
                ]],
                ['volume_multiplier' => 1.1]
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $fixture
     * @param  list<SimulationScenario>  $scenarios
     */
    private function simulationRequest(
        array $fixture,
        array $scenarios,
        string $simulationId = 'SIM-ENTERPRISE-001'
    ): SimulationRequest {
        $base = app(PolicyEvaluationRequestFactory::class)->make(
            mode: PolicyEvaluationMode::Preview,
            intent: 'sale',
            actor: $fixture['actor'],
            scope: [
                'branch_id' => $fixture['branch']->id,
                'channel' => 'simulation',
            ],
            lines: [[
                'line_id' => 'simulation-line-1',
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'base_quantity' => 1,
                'conversion_factor' => 1,
                'unit_price' => null,
                'discount_percent' => 0,
                'product_active' => true,
                'requires_prescription' => false,
            ]],
            operationalContext: [
                'payment_method' => SalePaymentMethod::Cash->value,
                'source_snapshot' => false,
            ],
            idempotencyKey: strtolower($simulationId).'-base',
            effectiveAt: CarbonImmutable::now()
        );

        return new SimulationRequest(
            schemaVersion: '1.0',
            simulationId: $simulationId,
            requestedAt: CarbonImmutable::now(),
            baseRequest: $base,
            scenarios: $scenarios,
            baselineProjectionInputs: [
                'projection_days' => 30,
                'demand_units' => 4,
                'volume_multiplier' => 1,
                'cash_realization_percent' => 80,
                'near_expiry_sell_through_percent' => 0,
                'warehouse_capacity_quantity' => 20,
            ]
        );
    }

    private function setting(string $key, string $value, string $type = 'text'): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'group' => 'simulation_test',
                'label' => $key,
                'type' => $type,
                'value' => $value,
                'options' => null,
                'sort_order' => 1,
            ]
        );
    }
}
