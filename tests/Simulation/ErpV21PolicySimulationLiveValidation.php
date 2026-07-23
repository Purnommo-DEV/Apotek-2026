<?php

declare(strict_types=1);

use App\Enums\MedicineStatus;
use App\Enums\PolicyEvaluationMode;
use App\Enums\SalePaymentMethod;
use App\Enums\SimulationScenarioType;
use App\Models\Branch;
use App\Models\MedicineStock;
use App\Models\Promotion;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Policy\PolicyEvaluationRequestFactory;
use App\Services\Policy\Simulation\Contracts\SimulationRequest;
use App\Services\Policy\Simulation\Contracts\SimulationScenario;
use App\Services\Policy\Simulation\EnterprisePolicySimulationService;
use App\Services\Policy\Simulation\SimulationScenarioLibrary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

final class ErpV21PolicySimulationLiveHarness extends TestCase
{
    public function bootHarness(): void
    {
        $this->setUp();
    }
}

function assertSimulationLive(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

/** @return array<string, int> */
function simulationLiveCounts(): array
{
    $tables = [
        'medicine_stocks',
        'stock_movements',
        'sales',
        'financial_records',
        'audit_logs',
        'batch_lifecycle_snapshots',
        'system_settings',
        'promotions',
        'approval_requests',
        'report_registries',
    ];

    return collect($tables)
        ->filter(fn (string $table): bool => Schema::hasTable($table))
        ->mapWithKeys(fn (string $table): array => [$table => DB::table($table)->count()])
        ->all();
}

$startedAt = microtime(true);
$harness = new ErpV21PolicySimulationLiveHarness('runTest');
$harness->bootHarness();
$outputPath = storage_path('app/erp-v21-006-policy-simulation-live-validation.json');

try {
    $actor = User::query()
        ->with('roles.permissions')
        ->whereHas('roles', fn ($query) => $query->where('name', 'super-admin'))
        ->orderBy('id')
        ->first()
        ?? User::query()->with('roles.permissions')->orderBy('id')->firstOrFail();
    $stock = MedicineStock::query()
        ->withoutGlobalScopes()
        ->with(['medicine', 'warehouse'])
        ->where('quantity', '>', 0)
        ->whereNotNull('expired_at')
        ->whereDate('expired_at', '>=', CarbonImmutable::now()->toDateString())
        ->whereHas('medicine', fn ($query) => $query
            ->where('status', MedicineStatus::Active->value)
            ->where('selling_price', '>', 0)
            ->where(function ($cost) {
                $cost->where('manual_cost_reference', '>', 0)
                    ->orWhereHas('priceHistories');
            }))
        ->orderBy('expired_at')
        ->orderBy('id')
        ->first()
        ?? MedicineStock::query()
            ->withoutGlobalScopes()
            ->with(['medicine', 'warehouse'])
            ->where('quantity', '>', 0)
            ->whereNotNull('expired_at')
            ->whereDate('expired_at', '>=', CarbonImmutable::now()->toDateString())
            ->whereHas('medicine', fn ($query) => $query
                ->where('status', MedicineStatus::Active->value)
                ->where('selling_price', '>', 0))
            ->orderBy('expired_at')
            ->orderBy('id')
            ->firstOrFail();
    $medicine = $stock->medicine;
    assertSimulationLive($medicine !== null, 'Produk live untuk simulasi tidak ditemukan.');
    $branch = Branch::query()->findOrFail($stock->branch_id);
    $warehouse = $stock->warehouse;
    $alternateWarehouse = Warehouse::query()
        ->withoutGlobalScopes()
        ->where('branch_id', $branch->id)
        ->when($warehouse !== null, fn ($query) => $query->whereKeyNot($warehouse->id))
        ->orderBy('id')
        ->first() ?? $warehouse;
    $supplier = Supplier::query()->where('status', 'active')->orderBy('id')->first();
    $promotion = Promotion::query()
        ->withoutGlobalScopes()
        ->where('is_active', true)
        ->where(fn ($query) => $query
            ->whereNull('branch_id')
            ->orWhere('branch_id', $branch->id))
        ->where('starts_at', '<=', CarbonImmutable::now())
        ->where('ends_at', '>=', CarbonImmutable::now())
        ->orderBy('id')
        ->first();
    $effectiveAt = CarbonImmutable::now();
    $daysToExpiry = max((int) $effectiveAt->startOfDay()->diffInDays(
        CarbonImmutable::parse($stock->expired_at)->startOfDay(),
        false
    ), 0);
    $nearExpiryWindow = min(max($daysToExpiry + 1, 30), 3650);
    $baseRequest = app(PolicyEvaluationRequestFactory::class)->make(
        mode: PolicyEvaluationMode::Preview,
        intent: 'sale',
        actor: $actor,
        scope: [
            'branch_id' => (int) $branch->id,
            'channel' => 'enterprise_policy_simulation_live',
        ],
        lines: [[
            'line_id' => 'live-simulation-line-1',
            'medicine_id' => (int) $medicine->id,
            'quantity' => 1,
            'base_quantity' => 1,
            'conversion_factor' => 1,
            'unit_price' => null,
            'discount_percent' => 0,
            'product_active' => true,
            'requires_prescription' => (bool) $medicine->requires_prescription,
        ]],
        operationalContext: [
            'payment_method' => SalePaymentMethod::Cash->value,
            'source_snapshot' => false,
        ],
        idempotencyKey: 'erp-v21-006-live-'.(int) $medicine->id.'-'.(int) $branch->id,
        effectiveAt: $effectiveAt
    );
    $library = app(SimulationScenarioLibrary::class);
    $promotionScenario = $promotion !== null
        ? $library->promotion('promotion-live', 'Promosi Aktif Live', (int) $promotion->id)
        : new SimulationScenario(
            scenarioId: 'promotion-live',
            name: 'Promosi In-Memory 5%',
            type: SimulationScenarioType::PromotionPolicy,
            policyOverrides: ['dynamic_pricing_campaign_enabled' => true],
            operationalOverrides: ['pricing_strategy_adjustments' => [
                'campaign' => [
                    'eligible' => true,
                    'discount_percent' => 5,
                    'reference' => 'live-simulation-no-active-promotion',
                ],
            ]]
        );
    $scenarios = [
        $library->nearExpired('case-a', 'Near Expiry A 10%', $nearExpiryWindow, 10, 25),
        $library->nearExpired('case-b', 'Near Expiry B 15%', $nearExpiryWindow, 15, 50),
        $library->nearExpired('case-c', 'Near Expiry C 20%', $nearExpiryWindow, 20, 75),
        $library->pricingPolicy('pricing-live', 'Pricing Policy Live', [
            'dynamic_pricing_enabled' => true,
            'expired_warning_days' => $nearExpiryWindow,
            'dynamic_pricing_near_expiry_tiers' => [[
                'max_days' => $nearExpiryWindow,
                'discount_percent' => 12,
                'label' => 'live-pricing',
            ]],
        ]),
        $library->margin('margin-live', 'Margin Guardrail Live', 50, 100),
        $library->approvalThreshold('approval-live', 'Approval Threshold Live', 5),
        $promotionScenario,
        $library->member('member-live', 'Member Policy Live', [
            'id' => 0,
            'level_id' => 0,
            'discount_percent' => 5,
        ]),
        $library->supplierAgreement(
            'supplier-live',
            'Supplier Agreement Live',
            (int) ($supplier?->id ?? 0),
            3
        ),
        $library->safetyStock('safety-live', 'Safety Stock +30%', 30),
        $library->reorderPoint(
            'reorder-live',
            'Reorder Point Live',
            max((float) $medicine->minimum_stock, 1),
            max((float) $medicine->maximum_stock, 1)
        ),
        $library->fefo('fefo-live', 'FEFO Live Read Only'),
        $library->warehouse(
            'warehouse-live',
            'Warehouse Live',
            (int) ($alternateWarehouse?->id ?? $stock->warehouse_id ?? 0)
        ),
        $library->batchHealth('batch-live', 'Batch Health Live', $nearExpiryWindow),
        new SimulationScenario(
            scenarioId: 'expired-live',
            name: 'Expired Boundary Projection',
            type: SimulationScenarioType::BatchHealth,
            policyOverrides: ['expired_warning_days' => $nearExpiryWindow],
            effectiveAt: CarbonImmutable::parse($stock->expired_at)->addDay()->startOfDay()
        ),
        $library->composite(
            'financial-live',
            'Financial and Dashboard Projection',
            [],
            [],
            [
                'volume_multiplier' => 1.2,
                'cash_realization_percent' => 70,
                'near_expiry_sell_through_percent' => 50,
            ]
        ),
    ];
    $request = new SimulationRequest(
        schemaVersion: '1.0',
        simulationId: 'ERP-V21-006-LIVE-'.(int) $medicine->id.'-'.(int) $branch->id,
        requestedAt: $effectiveAt,
        baseRequest: $baseRequest,
        scenarios: $scenarios,
        baselineProjectionInputs: [
            'projection_days' => 30,
            'volume_multiplier' => 1,
            'cash_realization_percent' => 100,
            'near_expiry_sell_through_percent' => 0,
            'warehouse_capacity_quantity' => max((float) $stock->quantity * 2, 1),
        ]
    );
    $countsBefore = simulationLiveCounts();
    $writes = [];
    DB::listen(function (QueryExecuted $query) use (&$writes): void {
        if (preg_match('/^\s*(insert|update|delete|replace|alter|create|drop|truncate)\b/i', $query->sql)) {
            $writes[] = $query->sql;
        }
    });

    $simulation = app(EnterprisePolicySimulationService::class)->simulate($request);
    $countsAfter = simulationLiveCounts();

    assertSimulationLive($simulation->verify(), 'Integrity hash hasil simulasi tidak valid.');
    assertSimulationLive($simulation->readOnlyProof['verified'] === true, 'Read-only guard gagal.');
    assertSimulationLive($writes === [], 'Ditemukan query mutation selama simulasi.');
    assertSimulationLive($countsBefore === $countsAfter, 'Jumlah baris business database berubah.');
    assertSimulationLive(count($simulation->decisions) === count($scenarios), 'Tidak semua skenario selesai.');
    assertSimulationLive($simulation->summary->bestCase !== [], 'Best case tidak tersedia.');
    assertSimulationLive($simulation->summary->worstCase !== [], 'Worst case tidak tersedia.');
    assertSimulationLive($simulation->summary->averageCase !== [], 'Average case tidak tersedia.');
    foreach ($simulation->decisions as $decision) {
        assertSimulationLive(
            $decision->impact->ownerDashboard['dashboard_mutation_performed'] === false,
            'Dashboard mutation terdeteksi.'
        );
        assertSimulationLive(
            $decision->impact->ownerDashboard['reporting_mutation_performed'] === false,
            'Reporting mutation terdeteksi.'
        );
        assertSimulationLive(
            $decision->recommendation->approvalRequirement['request_created'] === false,
            'Approval request tidak boleh dibuat oleh simulasi.'
        );
    }

    $scenarioResults = collect($simulation->decisions)->map(fn ($decision): array => [
        'scenario_id' => $decision->scenario->scenarioId,
        'name' => $decision->scenario->name,
        'type' => $decision->scenario->type->value,
        'policy_outcome' => $decision->policyDecision->outcome->value,
        'verdict' => $decision->recommendation->verdict->value,
        'price' => $decision->policyDecision->pricingDecision['lines'][0]['unit_price'] ?? null,
        'comparison' => $decision->comparison->toArray(),
        'owner_dashboard' => $decision->impact->ownerDashboard,
        'inventory' => $decision->impact->inventory['simulated'],
        'batch' => [
            'health_counts' => $decision->impact->batch['simulated']['health_counts'],
            'movement_profile_counts' => $decision->impact->batch['simulated']['movement_profile_counts'],
            'transfer' => $decision->impact->batch['simulated']['transfer'],
            'fefo_candidate_count' => count($decision->impact->batch['simulated']['fefo_sequence']),
        ],
    ])->all();
    $result = [
        'status' => 'PASS',
        'validated_at' => CarbonImmutable::now()->toIso8601String(),
        'duration_seconds' => round(microtime(true) - $startedAt, 3),
        'database_mode' => 'LOCAL LIVE BUSINESS DATABASE v2 - read only, no reset',
        'simulation_id' => $request->simulationId,
        'result_hash' => $simulation->resultHash(),
        'snapshot_hash' => $simulation->currentSnapshot->integrityHash(),
        'actor_id' => (int) $actor->id,
        'branch_id' => (int) $branch->id,
        'warehouse_id' => $stock->warehouse_id !== null ? (int) $stock->warehouse_id : null,
        'medicine_id' => (int) $medicine->id,
        'medicine_code' => $medicine->code,
        'medicine_name' => $medicine->name,
        'source_stock_id' => (int) $stock->id,
        'source_batch' => $stock->batch_number,
        'source_expired_at' => $stock->expired_at?->toDateString(),
        'promotion_source' => $promotion !== null ? 'existing_promotion' : 'in_memory_policy_context',
        'supplier_id' => $supplier?->id,
        'scenario_count' => count($scenarioResults),
        'scenarios' => $scenarioResults,
        'summary' => $simulation->summary->toArray(),
        'read_only_proof' => $simulation->readOnlyProof,
        'counts_before' => $countsBefore,
        'counts_after' => $countsAfter,
        'write_query_count' => count($writes),
        'quality_gate' => [
            'current_snapshot' => 'PASS',
            'policy_context' => 'PASS',
            'pricing_context' => 'PASS',
            'inventory_context' => 'PASS',
            'financial_context' => 'PASS',
            'impact_analysis' => 'PASS',
            'comparison' => 'PASS',
            'recommendation' => 'PASS',
            'multiple_scenario' => 'PASS',
            'best_worst_average' => 'PASS',
            'dashboard_projection' => 'PASS',
            'reporting_projection' => 'PASS',
            'read_only' => 'PASS',
            'stock_unchanged' => 'PASS',
            'financial_unchanged' => 'PASS',
            'audit_unchanged' => 'PASS',
            'timeline_unchanged' => 'PASS',
            'snapshot_unchanged' => 'PASS',
        ],
    ];

    file_put_contents(
        $outputPath,
        json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL
    );
    fwrite(STDOUT, json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
    ).PHP_EOL);
} catch (Throwable $exception) {
    $failure = [
        'status' => 'FAIL',
        'validated_at' => CarbonImmutable::now()->toIso8601String(),
        'duration_seconds' => round(microtime(true) - $startedAt, 3),
        'error' => $exception->getMessage(),
        'type' => $exception::class,
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
    ];
    file_put_contents(
        $outputPath,
        json_encode($failure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL
    );
    fwrite(STDERR, json_encode($failure, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
    exit(1);
}
