<?php

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\PolicyEvaluationMode;
use App\Enums\PolicyEvaluationResult;
use App\Enums\ProductType;
use App\Enums\PromotionType;
use App\Enums\SalePaymentMethod;
use App\Enums\TaxClass;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\MembershipLevel;
use App\Models\Patient;
use App\Models\PatientMembership;
use App\Models\Permission;
use App\Models\Promotion;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\EnterprisePolicyParityService;
use App\Services\Policy\PolicyDecisionGateway;
use App\Services\Policy\PolicyEvaluationRequestFactory;
use App\Services\Policy\Pricing\PricingSnapshotStore;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnterpriseDynamicPricingEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_near_expiry_strategy_prices_each_fefo_batch_independently(): void
    {
        $fixture = $this->fixture();
        $this->setting('dynamic_pricing_near_expiry_tiers', json_encode([
            ['max_days' => 45, 'discount_percent' => 20, 'label' => 'operational-test'],
        ], JSON_THROW_ON_ERROR));

        $decision = $this->decision($fixture, [
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 2,
                'unit_price' => null,
                'discount_percent' => 0,
            ]],
        ]);

        $lines = collect($decision->pricingDecision['lines'])->keyBy('medicine_stock_id');
        $this->assertSame(8000.0, (float) $lines[$fixture['near']->id]['unit_price']);
        $this->assertSame(10000.0, (float) $lines[$fixture['far']->id]['unit_price']);
        $this->assertSame(18000.0, (float) $decision->financialDecision['grand_total']);
        $this->assertTrue($decision->pricingDecision['automatic_near_expiry_discount']);
        $this->assertSame('dynamic_pricing:near_expired', $lines[$fixture['near']->id]['price_source']);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_batch_rule_is_specific_to_the_selected_stock_identity(): void
    {
        $fixture = $this->fixture();
        $this->setting('dynamic_pricing_batch_rules', json_encode([
            [
                'id' => 'batch-price-test',
                'medicine_id' => $fixture['medicine']->id,
                'medicine_stock_id' => $fixture['near']->id,
                'fixed_price' => 7500,
            ],
        ], JSON_THROW_ON_ERROR));

        $decision = $this->decision($fixture, [
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 2,
                'unit_price' => null,
                'discount_percent' => 0,
            ]],
        ]);

        $lines = collect($decision->pricingDecision['lines'])->keyBy('medicine_stock_id');
        $this->assertSame(7500.0, (float) $lines[$fixture['near']->id]['unit_price']);
        $this->assertSame('dynamic_batch_rule', $lines[$fixture['near']->id]['price_source']);
        $this->assertSame(10000.0, (float) $lines[$fixture['far']->id]['unit_price']);
    }

    public function test_expired_batch_is_not_eligible_for_dynamic_pricing_or_sale(): void
    {
        $fixture = $this->fixture();
        $fixture['near']->forceFill(['expired_at' => now()->subDay()->toDateString()])->save();
        $this->setting('dynamic_pricing_near_expiry_tiers', json_encode([
            ['max_days' => 45, 'discount_percent' => 20],
        ], JSON_THROW_ON_ERROR));

        $decision = $this->decision($fixture);

        $this->assertCount(1, $decision->pricingDecision['lines']);
        $this->assertSame($fixture['far']->id, $decision->pricingDecision['lines'][0]['medicine_stock_id']);
        $this->assertSame(10000.0, (float) $decision->pricingDecision['lines'][0]['unit_price']);
        $this->assertFalse($decision->pricingDecision['automatic_near_expiry_discount']);
    }

    public function test_shadow_mode_calculates_difference_without_authorizing_it(): void
    {
        $fixture = $this->fixture();
        $this->setting('dynamic_pricing_mode', 'shadow', 'select');
        $this->setting('dynamic_pricing_near_expiry_tiers', json_encode([
            ['max_days' => 45, 'discount_percent' => 25],
        ], JSON_THROW_ON_ERROR));
        $before = MedicineStock::query()->pluck('quantity', 'id')->all();

        $decision = $this->decision($fixture, [
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'unit_price' => null,
                'discount_percent' => 0,
            ]],
        ]);
        $line = $decision->pricingDecision['lines'][0];

        $this->assertSame(10000.0, (float) $line['unit_price']);
        $this->assertSame(7500.0, (float) $line['shadow_decision']['line']['unit_price']);
        $this->assertFalse($line['pricing_comparison']['matches']);
        $this->assertSame('shadow', $decision->pricingDecision['dynamic_pricing_mode']);
        $this->assertSame($before, MedicineStock::query()->pluck('quantity', 'id')->all());
        $this->assertDatabaseCount('sales', 0);
    }

    public function test_dynamic_price_only_applies_when_enabled_and_effective(): void
    {
        $fixture = $this->fixture();
        $this->setting('dynamic_pricing_near_expiry_tiers', json_encode([
            ['max_days' => 45, 'discount_percent' => 20],
        ], JSON_THROW_ON_ERROR));
        $this->setting('dynamic_pricing_enabled', '0', 'boolean');
        $disabled = $this->decision($fixture);

        $this->setting('dynamic_pricing_enabled', '1', 'boolean');
        $this->setting('dynamic_pricing_effective_from', now()->addDay()->toDateTimeString());
        $notEffective = $this->decision($fixture);

        $this->setting('dynamic_pricing_effective_from', now()->subDay()->toDateTimeString());
        $active = $this->decision($fixture);

        $this->assertSame(10000.0, (float) $disabled->pricingDecision['lines'][0]['unit_price']);
        $this->assertFalse($disabled->pricingDecision['dynamic_pricing_enabled']);
        $this->assertSame(10000.0, (float) $notEffective->pricingDecision['lines'][0]['unit_price']);
        $this->assertFalse($notEffective->pricingDecision['dynamic_pricing_enabled']);
        $this->assertSame(8000.0, (float) $active->pricingDecision['lines'][0]['unit_price']);
        $this->assertTrue($active->pricingDecision['dynamic_pricing_enabled']);
    }

    public function test_member_strategy_reuses_existing_membership_level(): void
    {
        $fixture = $this->fixture();
        $patient = Patient::factory()->create();
        $level = MembershipLevel::factory()->create([
            'discount_percent' => 10,
            'is_active' => true,
        ]);
        PatientMembership::factory()->create([
            'patient_id' => $patient->id,
            'membership_level_id' => $level->id,
            'status' => MembershipStatus::Active,
            'registered_at' => now()->subMonth()->toDateString(),
            'expired_at' => now()->addMonth()->toDateString(),
        ]);
        $this->setting('dynamic_pricing_member_enabled', '1', 'boolean');

        $decision = $this->decision($fixture, ['patient_id' => $patient->id]);
        $line = $decision->pricingDecision['lines'][0];

        $this->assertSame(9000.0, (float) $line['unit_price']);
        $this->assertContains('PRICING.MEMBER_PRICE_APPLIED', $line['reason_codes']);
        $this->assertSame($level->id, $line['applied_modifiers'][1]['metadata']['membership_level_id']);
    }

    public function test_margin_guardrail_requires_existing_sales_approval_and_approval_context_releases_it(): void
    {
        $fixture = $this->fixture([
            'manual_cost_reference' => 9000,
        ]);
        $this->setting('dynamic_pricing_min_margin_percent', '20', 'number');

        $pending = $this->decision($fixture, [
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'unit_price' => 10000,
                'discount_percent' => 0,
            ]],
        ]);

        $this->assertSame(PolicyEvaluationResult::RequiresApproval, $pending->outcome);
        $this->assertSame('sales', $pending->approvalDecision['module']);
        $this->assertSame('large-discount', $pending->approvalDecision['action']);
        $this->assertContains('PRICING.MINIMUM_MARGIN_VIOLATED', $pending->explanation['reason_codes']);

        $approved = $this->decision($fixture, [
            '_approval_context' => true,
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'unit_price' => 10000,
                'discount_percent' => 0,
            ]],
        ]);

        $this->assertSame(PolicyEvaluationResult::Allowed, $approved->outcome);
        $this->assertContains('PRICING.APPROVED_CONTEXT', $approved->explanation['reason_codes']);
    }

    public function test_guardrail_deny_blocks_transaction_without_side_effect(): void
    {
        $fixture = $this->fixture();
        $this->setting('dynamic_pricing_minimum_unit_price', '9000', 'number');
        $this->setting('dynamic_pricing_guardrail_action', 'deny', 'select');

        $this->actingAs($fixture['actor'])
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->payload($fixture, [
                'paid_amount' => 8000,
                'items' => [[
                    'medicine_id' => $fixture['medicine']->id,
                    'quantity' => 1,
                    'unit_price' => 8000,
                    'discount_percent' => 0,
                ]],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertSame('1.00', $fixture['near']->refresh()->quantity);
    }

    public function test_sales_approval_executes_same_price_and_persists_replayable_snapshot(): void
    {
        $fixture = $this->fixture();
        $this->setting('dynamic_pricing_approval_thresholds', json_encode([
            [
                'min_discount_percent' => 10,
                'module' => 'sales',
                'action' => 'large-discount',
                'level' => 'supervisor',
            ],
        ], JSON_THROW_ON_ERROR));
        $payload = $this->payload($fixture, [
            'sale_number' => 'SL-DYNAMIC-APPROVAL-001',
            'paid_amount' => 8000,
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'unit_price' => 8000,
                'discount_percent' => 0,
            ]],
        ]);

        $this->actingAs($fixture['actor'])
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $payload)
            ->assertAccepted()
            ->assertJsonPath('data.module', 'sales')
            ->assertJsonPath('data.action', 'large-discount');

        $approval = ApprovalRequest::query()->where('action', 'large-discount')->firstOrFail();
        $this->actingAs($fixture['actor'])
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.approvals.approve', ['approvalRequest' => $approval]), [
                'approval_notes' => 'Dynamic Pricing disetujui.',
            ])
            ->assertOk()
            ->assertJsonPath('data.grand_total', '8000.00');

        $sale = Sale::query()->where('sale_number', 'SL-DYNAMIC-APPROVAL-001')->firstOrFail();
        $snapshot = app(PricingSnapshotStore::class)->forSale($sale);
        $replay = app(PricingSnapshotStore::class)->replay($sale);

        $this->assertNotNull($snapshot);
        $this->assertTrue($snapshot->verify());
        $this->assertFalse($replay['replay']['reevaluated']);
        $this->assertSame(8000.0, (float) $replay['lines'][0]['unit_price']);
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'pricing.decision.committed',
            'auditable_type' => Sale::class,
            'auditable_id' => $sale->id,
        ]);
    }

    public function test_stock_only_approver_cannot_release_pricing_guardrail(): void
    {
        $fixture = $this->fixture();
        $role = Role::factory()->create([
            'name' => 'dynamic-stock-approver',
            'display_name' => 'Dynamic Stock Approver',
        ]);
        $role->permissions()->sync(Permission::query()
            ->whereIn('name', ['sales.create', 'stocks.approve'])
            ->pluck('id')
            ->all());
        $stockApprover = User::factory()->create();
        $stockApprover->roles()->attach($role);
        $stockApprover->branches()->attach($fixture['branch']->id, ['is_primary' => true]);
        $stockApprover->load('roles.permissions');
        $this->setting('stock_minus_policy', 'approval', 'select');
        $this->setting('dynamic_pricing_approval_thresholds', json_encode([
            [
                'min_discount_percent' => 10,
                'module' => 'sales',
                'action' => 'large-discount',
            ],
        ], JSON_THROW_ON_ERROR));

        $this->actingAs($fixture['actor'])
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->payload($fixture, [
                'sale_number' => 'SL-DYNAMIC-SCOPED-001',
                'paid_amount' => 1000000,
                'items' => [[
                    'medicine_id' => $fixture['medicine']->id,
                    'quantity' => 99,
                    'unit_price' => 8000,
                    'discount_percent' => 0,
                ]],
            ]))
            ->assertAccepted()
            ->assertJsonPath('data.action', 'stock-minus');

        $approval = ApprovalRequest::query()->where('action', 'stock-minus')->firstOrFail();
        $this->actingAs($stockApprover)
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.approvals.approve', ['approvalRequest' => $approval]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('approval_request');

        $this->assertSame('pending', $approval->fresh()->status);
        $this->assertDatabaseMissing('sales', ['sale_number' => 'SL-DYNAMIC-SCOPED-001']);

        $this->actingAs($fixture['actor'])
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.approvals.approve', ['approvalRequest' => $approval]))
            ->assertOk()
            ->assertJsonPath('data.sale_number', 'SL-DYNAMIC-SCOPED-001');
    }

    public function test_authority_sale_uses_batch_prices_and_historical_shadow_never_recalculates(): void
    {
        $fixture = $this->fixture();
        $this->setting('dynamic_pricing_near_expiry_tiers', json_encode([
            ['max_days' => 45, 'discount_percent' => 20],
        ], JSON_THROW_ON_ERROR));

        $this->actingAs($fixture['actor'])
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->payload($fixture, [
                'sale_number' => 'SL-DYNAMIC-BATCH-001',
                'paid_amount' => 18000,
                'items' => [[
                    'medicine_id' => $fixture['medicine']->id,
                    'quantity' => 2,
                    'unit_price' => null,
                    'discount_percent' => 0,
                ]],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.grand_total', '18000.00');

        $sale = Sale::query()
            ->with('items')
            ->where('sale_number', 'SL-DYNAMIC-BATCH-001')
            ->firstOrFail();
        $this->assertSame([8000.0, 10000.0], $sale->items->map(fn ($item): float => (float) $item->unit_price)->all());

        $this->setting('dynamic_pricing_near_expiry_tiers', json_encode([
            ['max_days' => 45, 'discount_percent' => 50],
        ], JSON_THROW_ON_ERROR));
        $shadow = app(EnterprisePolicyParityService::class)->shadowSale($sale, $fixture['actor']);
        $replay = app(PricingSnapshotStore::class)->replay($sale);

        $this->assertTrue($shadow->shadowComparison?->matches);
        $this->assertSame(18000.0, (float) $shadow->financialDecision['grand_total']);
        $this->assertSame(8000.0, (float) $replay['lines'][0]['unit_price']);
        $this->assertSame([8000.0, 10000.0], $sale->fresh('items')->items->map(fn ($item): float => (float) $item->unit_price)->all());
    }

    public function test_near_expiry_manual_discount_and_existing_promotion_stack_consistently(): void
    {
        $fixture = $this->fixture();
        $promotion = Promotion::factory()->create([
            'branch_id' => $fixture['branch']->id,
            'type' => PromotionType::Percent,
            'discount_percent' => 10,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'is_active' => true,
        ]);
        $this->setting('dynamic_pricing_near_expiry_tiers', json_encode([
            ['max_days' => 45, 'discount_percent' => 20],
        ], JSON_THROW_ON_ERROR));

        $this->actingAs($fixture['actor'])
            ->withSession(['auth_last_activity' => now()->timestamp])
            ->postJson(route('sales.store'), $this->payload($fixture, [
                'sale_number' => 'SL-DYNAMIC-STACK-001',
                'promotion_id' => $promotion->id,
                'paid_amount' => 6480,
                'items' => [[
                    'medicine_id' => $fixture['medicine']->id,
                    'quantity' => 1,
                    'unit_price' => null,
                    'discount_percent' => 10,
                ]],
            ]))
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '8000.00')
            ->assertJsonPath('data.promo_discount_amount', '720.00')
            ->assertJsonPath('data.discount_total', '1520.00')
            ->assertJsonPath('data.grand_total', '6480.00');

        $sale = Sale::query()->where('sale_number', 'SL-DYNAMIC-STACK-001')->firstOrFail();
        $this->assertSame('800.00', $sale->items()->firstOrFail()->discount_amount);
        $this->assertSame(1, $promotion->refresh()->usage_count);
    }

    public function test_configured_priority_changes_conflict_resolution_deterministically(): void
    {
        $fixture = $this->fixture();
        $this->setting('dynamic_pricing_campaign_enabled', '1', 'boolean');
        $this->setting('dynamic_pricing_near_expiry_tiers', json_encode([
            ['max_days' => 45, 'discount_percent' => 20],
        ], JSON_THROW_ON_ERROR));
        $adjustment = [
            '_pricing_strategy_adjustments' => [
                'campaign' => ['fixed_price' => 9000, 'reference' => 'campaign-test'],
            ],
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'unit_price' => null,
                'discount_percent' => 0,
            ]],
        ];
        $this->setting('dynamic_pricing_priority', json_encode([
            'standard', 'campaign', 'near_expired', 'manual_discount', 'promotion',
        ], JSON_THROW_ON_ERROR));
        $campaignFirst = $this->decision($fixture, $adjustment);

        $this->setting('dynamic_pricing_priority', json_encode([
            'standard', 'near_expired', 'campaign', 'manual_discount', 'promotion',
        ], JSON_THROW_ON_ERROR));
        $nearExpiryFirst = $this->decision($fixture, $adjustment);

        $this->assertSame(7200.0, (float) $campaignFirst->pricingDecision['lines'][0]['unit_price']);
        $this->assertSame(9000.0, (float) $nearExpiryFirst->pricingDecision['lines'][0]['unit_price']);
        $this->assertNotSame($campaignFirst->decisionId, $nearExpiryFirst->decisionId);
    }

    public function test_repeated_dynamic_evaluation_is_stable_and_read_only(): void
    {
        $fixture = $this->fixture();
        $this->setting('dynamic_pricing_near_expiry_tiers', json_encode([
            ['max_days' => 45, 'discount_percent' => 20],
        ], JSON_THROW_ON_ERROR));
        $payload = $this->payload($fixture, [
            'idempotency_key' => 'dynamic-pricing-retry-001',
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'unit_price' => null,
                'discount_percent' => 0,
            ]],
        ]);
        $request = app(PolicyEvaluationRequestFactory::class)
            ->fromSaleData($payload, $fixture['actor'], PolicyEvaluationMode::Shadow);
        $gateway = app(PolicyDecisionGateway::class);
        $decisions = collect(range(1, 20))->map(fn () => $gateway->evaluate($request));

        $this->assertCount(1, $decisions->pluck('decisionId')->unique());
        $this->assertCount(1, $decisions
            ->map(fn ($decision): string => hash('sha256', json_encode($decision->pricingDecision, JSON_THROW_ON_ERROR)))
            ->unique());
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    /**
     * @param  array<string, mixed>  $medicineOverrides
     * @return array<string, mixed>
     */
    private function fixture(array $medicineOverrides = []): array
    {
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
        $actor = User::factory()->create();
        $actor->roles()->attach(Role::query()->where('name', 'super-admin')->firstOrFail());
        $actor->load('roles.permissions');
        $branch = Branch::factory()->create();
        $medicine = Medicine::factory()->create(array_replace([
            'product_type' => ProductType::Medicine,
            'selling_price' => 10000,
            'manual_cost_reference' => null,
            'tax_class' => TaxClass::NonTaxable,
            'uses_batch' => true,
            'uses_expiry' => true,
            'requires_prescription' => false,
        ], $medicineOverrides));
        $near = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'DYN-NEAR',
            'expired_at' => now()->addDays(30)->toDateString(),
            'received_at' => now()->subDays(5)->toDateString(),
            'quantity' => 1,
        ]);
        $far = MedicineStock::factory()->create([
            'branch_id' => $branch->id,
            'medicine_id' => $medicine->id,
            'batch_number' => 'DYN-FAR',
            'expired_at' => now()->addDays(180)->toDateString(),
            'received_at' => now()->subDays(10)->toDateString(),
            'quantity' => 5,
        ]);
        $this->setting('dynamic_pricing_enabled', '1', 'boolean');
        $this->setting('dynamic_pricing_mode', 'authority', 'select');
        $this->setting('dynamic_pricing_effective_from', now()->subDay()->toDateTimeString());
        $this->setting('transaction_rounding', 'none', 'select');
        $this->setting('enable_sales_tax', '0', 'boolean');
        $this->setting('stock_minus_policy', 'deny', 'select');
        $this->setting('prescription_policy', 'approval', 'select');

        return compact('actor', 'branch', 'medicine', 'near', 'far');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function decision(array $fixture, array $overrides = []): PolicyDecision
    {
        $payload = $this->payload($fixture, $overrides);
        $request = app(PolicyEvaluationRequestFactory::class)
            ->fromSaleData($payload, $fixture['actor'], PolicyEvaluationMode::Preview);

        return app(PolicyDecisionGateway::class)->evaluate($request);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $fixture, array $overrides = []): array
    {
        return array_replace([
            'branch_id' => $fixture['branch']->id,
            'patient_id' => null,
            'prescription_id' => null,
            'transaction_type' => 'non_prescription',
            'cash_session_id' => null,
            'sale_number' => 'SL-DYNAMIC-TEST-001',
            'sale_date' => now()->toDateTimeString(),
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 100000,
            'notes' => 'Enterprise Dynamic Pricing test.',
            'items' => [[
                'medicine_id' => $fixture['medicine']->id,
                'quantity' => 1,
                'unit_price' => null,
                'discount_percent' => 0,
            ]],
        ], $overrides);
    }

    private function setting(string $key, string $value, string $type = 'textarea'): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'group' => 'pricing_policy',
                'label' => $key,
                'type' => $type,
                'value' => $value,
                'options' => null,
                'sort_order' => 1,
            ]
        );
    }
}
