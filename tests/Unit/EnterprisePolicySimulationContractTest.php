<?php

namespace Tests\Unit;

use App\Enums\PolicyEvaluationMode;
use App\Enums\SimulationScenarioType;
use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use App\Services\Policy\Simulation\Contracts\SimulationRequest;
use App\Services\Policy\Simulation\Contracts\SimulationScenario;
use App\Services\Policy\Simulation\Contracts\SimulationSnapshot;
use App\Services\Policy\Simulation\SimulationConfiguration;
use App\Services\Policy\Simulation\SimulationScenarioLibrary;
use App\Services\Policy\Support\PolicyFactCache;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class EnterprisePolicySimulationContractTest extends TestCase
{
    public function test_scenario_library_covers_every_enterprise_simulation_type(): void
    {
        $library = new SimulationScenarioLibrary;
        $scenarios = [
            $library->nearExpired('near', 'Near Expiry', 45, 20, 60),
            $library->pricingPolicy('pricing', 'Pricing', ['dynamic_pricing_max_discount_percent' => 25]),
            $library->margin('margin', 'Margin', 30, 25),
            $library->approvalThreshold('approval', 'Approval', 10),
            $library->promotion('promotion', 'Promotion', 1),
            $library->member('member', 'Member', ['id' => 1, 'discount_percent' => 5]),
            $library->supplierAgreement('supplier', 'Supplier', 1, 4),
            $library->safetyStock('safety', 'Safety Stock', 20),
            $library->reorderPoint('reorder', 'Reorder', 10, 25),
            $library->fefo('fefo', 'FEFO'),
            $library->warehouse('warehouse', 'Warehouse', 1),
            $library->batchHealth('batch', 'Batch Health', 30),
            $library->composite('composite', 'Composite', []),
        ];

        $this->assertCount(count(SimulationScenarioType::cases()), $scenarios);
        $this->assertEqualsCanonicalizing(
            array_map(fn (SimulationScenarioType $type): string => $type->value, SimulationScenarioType::cases()),
            array_map(fn (SimulationScenario $scenario): string => $scenario->type->value, $scenarios)
        );
        $this->assertCount(
            count($scenarios),
            collect($scenarios)->map(fn (SimulationScenario $scenario): string => $scenario->fingerprint())->unique()
        );
    }

    public function test_request_rejects_empty_duplicate_and_excessive_scenario_sets(): void
    {
        $base = $this->baseRequest();

        try {
            new SimulationRequest('1.0', 'SIM-EMPTY', CarbonImmutable::now(), $base, []);
            $this->fail('An empty simulation should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('between 1 and 100', $exception->getMessage());
        }

        try {
            new SimulationRequest(
                '1.0',
                'SIM-TOO-MANY',
                CarbonImmutable::now(),
                $base,
                collect(range(1, 101))->map(fn (int $index): SimulationScenario => new SimulationScenario(
                    "scenario-{$index}",
                    "Scenario {$index}",
                    SimulationScenarioType::FefoPolicy
                ))->all()
            );
            $this->fail('More than 100 scenarios should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('between 1 and 100', $exception->getMessage());
        }

        $duplicate = new SimulationScenario('same', 'A', SimulationScenarioType::FefoPolicy);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Duplicate simulation scenario ID');
        new SimulationRequest(
            '1.0',
            'SIM-DUPLICATE',
            CarbonImmutable::now(),
            $base,
            [$duplicate, new SimulationScenario('same', 'B', SimulationScenarioType::BatchHealth)]
        );
    }

    public function test_snapshot_is_in_memory_replayable_and_tamper_evident(): void
    {
        $snapshot = SimulationSnapshot::capture(
            sourceRequest: ['request_id' => 'REQ-001'],
            currentDecision: ['decision_id' => 'DEC-001'],
            operationalFacts: ['facts_hash' => 'facts-001', 'stock' => 10],
            databaseFingerprint: ['combined_hash' => 'db-001']
        );

        $this->assertTrue($snapshot->verify());
        $this->assertFalse($snapshot->toArray()['mutation_performed']);
        $this->assertFalse($snapshot->replay()['replay']['reevaluated']);

        $payload = $snapshot->toArray();
        $payload['operational_facts']['stock'] = 11;
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('integrity verification failed');
        SimulationSnapshot::fromArray($payload);
    }

    public function test_candidate_setting_overlay_is_scoped_nested_and_restored_after_failure(): void
    {
        $cache = new PolicyFactCache;

        $result = $cache->withSettingOverrides(['outer' => 1], function () use ($cache): array {
            $outer = $cache->settingOverrides();
            $inner = $cache->withSettingOverrides(['inner' => 2], fn (): array => $cache->settingOverrides());

            return compact('outer', 'inner');
        });

        $this->assertSame(['outer' => 1], $result['outer']);
        $this->assertSame(['outer' => 1, 'inner' => 2], $result['inner']);
        $this->assertSame([], $cache->settingOverrides());

        try {
            $cache->withSettingOverrides(['temporary' => true], fn (): never => throw new RuntimeException('stop'));
            $this->fail('The callback exception should be rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('stop', $exception->getMessage());
        }
        $this->assertSame([], $cache->settingOverrides());
    }

    public function test_configuration_rejects_unapproved_policy_keys(): void
    {
        $scenario = new SimulationScenario(
            'invalid',
            'Invalid Override',
            SimulationScenarioType::Composite,
            ['business_rule_override' => true]
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported simulation policy override');
        (new SimulationConfiguration)->policyOverrides($scenario);
    }

    public function test_simulation_layer_has_no_transaction_mutation_dependency_or_call(): void
    {
        $files = glob(app_path('Services/Policy/Simulation/*.php')) ?: [];
        $this->assertNotEmpty($files);
        $forbidden = [
            '->save(',
            '::create(',
            '->update(',
            '->delete(',
            '->insert(',
            '->increment(',
            '->decrement(',
            'lockForUpdate(',
            'DB::transaction(',
            'InventoryEngine',
            'FinancialRecordingService',
            'SaleService',
            'AuditTrailService',
            'PricingSnapshotStore',
        ];

        foreach ($files as $file) {
            $source = file_get_contents($file);
            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsString(
                    $needle,
                    $source,
                    basename($file)." contains forbidden dependency or call {$needle}"
                );
            }
        }
    }

    private function baseRequest(): PolicyEvaluationRequest
    {
        $now = CarbonImmutable::parse('2026-07-18 09:00:00');

        return new PolicyEvaluationRequest(
            schemaVersion: '1.0',
            requestId: 'REQ-SIM-001',
            correlationId: 'COR-SIM-001',
            idempotencyKey: 'simulation-contract-001',
            mode: PolicyEvaluationMode::Preview,
            intent: 'sale',
            requestedAt: $now,
            effectiveAt: $now,
            actor: ['id' => 1],
            scope: ['branch_id' => 1],
            lines: []
        );
    }
}
