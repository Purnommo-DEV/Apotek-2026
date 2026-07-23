<?php

namespace Tests\Feature;

use App\Enums\PolicyDecisionState;
use App\Enums\PolicyEvaluationMode;
use App\Enums\PolicyEvaluationResult;
use App\Enums\ProductType;
use App\Enums\SalePaymentMethod;
use App\Enums\TaxClass;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Patient;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Policy\EnterprisePolicyParityService;
use App\Services\Policy\PolicyDecisionGateway;
use App\Services\Policy\PolicyEvaluationRequestFactory;
use App\Services\Policy\PolicyShadowComparator;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EnterprisePolicyEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_reuses_v2_pricing_tax_inventory_and_fefo_without_mutation(): void
    {
        $fixture = $this->fixture();
        $request = app(PolicyEvaluationRequestFactory::class)->make(
            mode: PolicyEvaluationMode::Preview,
            intent: 'sale',
            actor: $fixture['actor'],
            scope: ['branch_id' => $fixture['branch']->id, 'channel' => 'pos'],
            lines: [[
                'line_id' => 'line-1',
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 4,
                'base_quantity' => 4,
                'conversion_factor' => 1,
                'unit_price' => null,
                'discount_percent' => 0,
                'product_active' => true,
                'requires_prescription' => false,
            ]],
            operationalContext: [
                'promotion_id' => null,
                'payment_method' => SalePaymentMethod::Cash->value,
            ]
        );
        $before = MedicineStock::query()->pluck('quantity', 'id')->all();
        $settingCountBefore = SystemSetting::query()->count();

        $decision = app(PolicyDecisionGateway::class)->evaluate($request);

        $this->assertSame(PolicyEvaluationResult::Allowed, $decision->outcome);
        $this->assertSame(PolicyDecisionState::NonCommittable, $decision->state);
        $this->assertSame('BATCH-NEAR', $decision->batchDecision['lines'][0]['allocations'][0]['batch_number']);
        $this->assertSame(3.0, $decision->batchDecision['lines'][0]['allocations'][0]['base_quantity']);
        $this->assertSame('BATCH-FAR', $decision->batchDecision['lines'][0]['allocations'][1]['batch_number']);
        $this->assertSame(1.0, $decision->batchDecision['lines'][0]['allocations'][1]['base_quantity']);
        $this->assertSame('2.0.0', $decision->batchDecision['strategy_version']);
        $this->assertFalse($decision->batchDecision['lines'][0]['explicit_source']);
        $this->assertSame($decision->factFingerprint, $decision->batchDecision['fact_fingerprint']);
        $this->assertSame(10000.0, $decision->pricingDecision['lines'][0]['unit_price']);
        $this->assertArrayHasKey('applied_modifiers', $decision->pricingDecision['lines'][0]);
        $this->assertArrayHasKey('tax_class', $decision->pricingDecision['lines'][0]);
        $this->assertSame(40000.0, $decision->financialDecision['grand_total']);
        $this->assertArrayHasKey('source_document_reference', $decision->financialDecision);
        $this->assertArrayHasKey('reconciliation_hash', $decision->financialDecision);
        $this->assertTrue($decision->pricingDecision['dynamic_pricing_enabled']);
        $this->assertSame('authority', $decision->pricingDecision['dynamic_pricing_mode']);
        $this->assertFalse($decision->pricingDecision['automatic_near_expiry_discount']);
        $this->assertSame($before, MedicineStock::query()->pluck('quantity', 'id')->all());
        $this->assertSame($settingCountBefore, SystemSetting::query()->count());
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('financial_records', 0);
    }

    public function test_commit_mode_is_committable_but_performs_no_direct_mutation(): void
    {
        $fixture = $this->fixture();
        $request = app(PolicyEvaluationRequestFactory::class)->make(
            mode: PolicyEvaluationMode::Commit,
            intent: 'sale',
            actor: $fixture['actor'],
            scope: ['branch_id' => $fixture['branch']->id],
            lines: [[
                'line_id' => 'line-commit',
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'base_quantity' => 1,
                'conversion_factor' => 1,
                'unit_price' => 10000,
                'discount_percent' => 0,
                'product_active' => true,
                'requires_prescription' => false,
            ]]
        );
        $before = MedicineStock::query()->sum('quantity');

        $decision = app(PolicyDecisionGateway::class)->evaluate($request);

        $this->assertSame(PolicyDecisionState::Committable, $decision->state);
        $this->assertFalse($decision->inventoryDecision['mutation_performed']);
        $this->assertFalse($decision->financialDecision['posting_performed']);
        $this->assertSame($before, MedicineStock::query()->sum('quantity'));
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('financial_records', 0);
    }

    public function test_shadow_mode_matches_an_existing_v2_sale_without_writing_again(): void
    {
        $fixture = $this->fixture();
        $this->actingAs($fixture['actor'])
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), [
                'branch_id' => $fixture['branch']->id,
                'patient_id' => $fixture['patient']->id,
                'prescription_id' => null,
                'cash_session_id' => null,
                'sale_number' => 'SL-POLICY-SHADOW-001',
                'sale_date' => '2026-07-17 10:00:00',
                'payment_method' => SalePaymentMethod::Cash->value,
                'paid_amount' => 20000,
                'notes' => 'Enterprise policy shadow parity.',
                'items' => [[
                    'medicine_id' => $fixture['medicine']->id,
                    'quantity' => 2,
                    'unit_price' => 10000,
                    'discount_percent' => 0,
                    'notes' => 'Shadow line.',
                ]],
            ])
            ->assertCreated();

        $sale = Sale::query()->where('sale_number', 'SL-POLICY-SHADOW-001')->firstOrFail();
        $movementCount = $sale->items()->count();
        $stockAfterSale = MedicineStock::query()->pluck('quantity', 'id')->all();

        $decision = app(EnterprisePolicyParityService::class)->shadowSale($sale, $fixture['actor']);

        $this->assertNotNull($decision->shadowComparison);
        $this->assertTrue(
            $decision->shadowComparison->matches,
            json_encode($decision->shadowComparison->differences)
        );
        $this->assertSame(0, $decision->shadowComparison->toArray()['difference_count']);
        $this->assertSame(20000.0, $decision->financialDecision['grand_total']);
        $this->assertSame($stockAfterSale, MedicineStock::query()->pluck('quantity', 'id')->all());
        $this->assertDatabaseCount('stock_movements', $movementCount);
        $this->assertDatabaseCount('financial_records', 1);
    }

    public function test_repeated_evaluation_has_stable_identity_and_no_race_side_effect(): void
    {
        $fixture = $this->fixture();
        $request = app(PolicyEvaluationRequestFactory::class)->make(
            mode: PolicyEvaluationMode::Shadow,
            intent: 'sale',
            actor: $fixture['actor'],
            scope: ['branch_id' => $fixture['branch']->id],
            lines: [[
                'line_id' => 'line-concurrent',
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 2,
                'base_quantity' => 2,
                'conversion_factor' => 1,
                'unit_price' => 10000,
                'discount_percent' => 0,
                'product_active' => true,
                'requires_prescription' => false,
            ]],
            idempotencyKey: 'policy-concurrency-001'
        );
        $gateway = app(PolicyDecisionGateway::class);
        $comparator = app(PolicyShadowComparator::class);
        $decisions = collect(range(1, 20))->map(fn () => $gateway->evaluate($request));
        $first = $decisions->first();

        $this->assertCount(1, $decisions->pluck('decisionId')->unique());
        foreach ($decisions as $decision) {
            $this->assertSame(
                $comparator->parityPayload($first),
                $comparator->parityPayload($decision)
            );
        }
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('financial_records', 0);
    }

    #[DataProvider('compatibilityIntentProvider')]
    public function test_compatibility_intents_share_one_policy_contract(string $intent): void
    {
        $fixture = $this->fixture();
        $request = app(PolicyEvaluationRequestFactory::class)->make(
            mode: PolicyEvaluationMode::Preview,
            intent: $intent,
            actor: $fixture['actor'],
            scope: ['branch_id' => $fixture['branch']->id],
            lines: []
        );

        $decision = app(PolicyDecisionGateway::class)->evaluate($request);
        $payload = $decision->toArray();

        $this->assertSame(PolicyEvaluationResult::Allowed, $decision->outcome);
        $this->assertArrayHasKey('batch_decision', $payload);
        $this->assertArrayHasKey('pricing_decision', $payload);
        $this->assertArrayHasKey('inventory_decision', $payload);
        $this->assertArrayHasKey('financial_decision', $payload);
        $this->assertArrayHasKey('approval_decision', $payload);
        $this->assertArrayHasKey('policy_versions', $payload);
        $this->assertArrayHasKey('explanation', $payload);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function compatibilityIntentProvider(): array
    {
        return [
            'POS/Sales' => ['sale'],
            'Purchase' => ['procure'],
            'Receiving' => ['receive'],
            'Supplier Return' => ['supplier_return'],
            'Sales Return' => ['sales_return'],
            'Stock Adjustment' => ['stock_adjustment'],
            'Stock Opname' => ['stock_opname'],
            'Finance' => ['financial_operation'],
        ];
    }

    public function test_repeated_product_lines_do_not_create_an_n_plus_one_query_pattern(): void
    {
        $fixture = $this->fixture();
        $lines = collect(range(1, 20))->map(fn (int $index): array => [
            'line_id' => "line-query-{$index}",
            'medicine_id' => $fixture['medicine']->id,
            'quantity' => 0.1,
            'base_quantity' => 0.1,
            'conversion_factor' => 1,
            'unit_price' => 10000,
            'discount_percent' => 0,
            'product_active' => true,
            'requires_prescription' => false,
        ])->all();
        $request = app(PolicyEvaluationRequestFactory::class)->make(
            mode: PolicyEvaluationMode::Preview,
            intent: 'sale',
            actor: $fixture['actor'],
            scope: ['branch_id' => $fixture['branch']->id],
            lines: $lines
        );

        DB::flushQueryLog();
        DB::enableQueryLog();
        app(PolicyDecisionGateway::class)->evaluate($request);
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(
            12,
            $queryCount,
            "Policy evaluation executed {$queryCount} queries for 20 repeated product lines."
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $actor = User::factory()->create();
        $actor->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $actor->load('roles.permissions');
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create([
            'product_type' => ProductType::Medicine,
            'selling_price' => 10000,
            'tax_class' => TaxClass::NonTaxable,
            'uses_batch' => true,
            'uses_expiry' => true,
            'requires_prescription' => false,
        ]);
        $near = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'BATCH-NEAR',
            'expired_at' => now()->addDays(30)->toDateString(),
            'received_at' => now()->subDays(5)->toDateString(),
            'quantity' => 3,
        ]);
        $far = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'BATCH-FAR',
            'expired_at' => now()->addDays(180)->toDateString(),
            'received_at' => now()->subDays(10)->toDateString(),
            'quantity' => 5,
        ]);
        $this->setting('transaction_rounding', 'none', 'select');
        $this->setting('stock_minus_policy', 'deny', 'select');
        $this->setting('prescription_policy', 'approval', 'select');
        $this->setting('enable_sales_discount', '1', 'boolean');
        $this->setting('enable_sales_tax', '1', 'boolean');

        return [
            'actor' => $actor,
            'branch' => $branch,
            'patient' => Patient::factory()->create(),
            'medicine' => $medicine,
            'near' => $near,
            'far' => $far,
        ];
    }

    private function setting(string $key, string $value, string $type): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'group' => 'policy_test',
                'label' => $key,
                'type' => $type,
                'value' => $value,
                'options' => null,
                'sort_order' => 1,
            ]
        );
    }
}
