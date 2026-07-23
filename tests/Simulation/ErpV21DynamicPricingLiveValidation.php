<?php

declare(strict_types=1);

use App\Enums\MedicineStatus;
use App\Enums\PolicyEvaluationMode;
use App\Enums\PolicyEvaluationResult;
use App\Enums\SalePaymentMethod;
use App\Models\AuditLog;
use App\Models\FinancialRecord;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\ProductUnitConversionService;
use App\Services\Master\SaleService;
use App\Services\Policy\EnterprisePolicyParityService;
use App\Services\Policy\PolicyDecisionGateway;
use App\Services\Policy\PolicyEvaluationRequestFactory;
use App\Services\Policy\Pricing\PricingSnapshotStore;
use App\Services\System\SystemSettingService;
use Carbon\CarbonImmutable;
use Tests\TestCase;

require dirname(__DIR__, 2).'/vendor/autoload.php';

final class ErpV21DynamicPricingLiveHarness extends TestCase
{
    public function bootHarness(): void
    {
        $this->setUp();
    }
}

$harness = new ErpV21DynamicPricingLiveHarness('runTest');
$harness->bootHarness();
$saleNumber = 'SL-V21-DP-LIVE-20260717-001';
$idempotencyKey = 'erp-v21-dynamic-pricing-live-20260717-001';
$settingKeys = [
    'dynamic_pricing_enabled',
    'dynamic_pricing_mode',
    'dynamic_pricing_effective_from',
    'dynamic_pricing_near_expiry_tiers',
];
$previousSettings = [];
$countsBefore = [
    'sales' => Sale::query()->withoutGlobalScopes()->count(),
    'stock_movements' => StockMovement::query()->withoutGlobalScopes()->count(),
    'financial_records' => FinancialRecord::query()->withoutGlobalScopes()->count(),
    'audit_logs' => AuditLog::query()->withoutGlobalScopes()->count(),
    'system_settings' => SystemSetting::query()->count(),
];

try {
    app(SystemSettingService::class)->seedDefaults();
    foreach ($settingKeys as $key) {
        $previousSettings[$key] = SystemSetting::query()->where('key', $key)->value('value');
    }

    $actor = User::query()
        ->with('roles.permissions')
        ->whereHas('roles', fn ($query) => $query->where('name', 'super-admin'))
        ->orderBy('id')
        ->firstOrFail();

    $sale = Sale::query()
        ->withoutGlobalScopes()
        ->with('items.medicine')
        ->where('sale_number', $saleNumber)
        ->first();
    $candidate = $sale instanceof Sale
        ? [
            'medicine' => $sale->items->firstOrFail()->medicine,
            'first' => $sale->items->firstOrFail(),
            'second' => $sale->items->values()->get(1),
            'firstDays' => now()->startOfDay()->diffInDays(
                $sale->items->firstOrFail()->expired_at->startOfDay(),
                false
            ),
            'secondDays' => now()->startOfDay()->diffInDays(
                $sale->items->values()->get(1)->expired_at->startOfDay(),
                false
            ),
            'factor' => (float) $sale->items->firstOrFail()->conversion_factor,
            'minimumSaleQuantity' => (float) $sale->items->sum('quantity'),
            'branch_id' => (int) $sale->branch_id,
        ]
        : null;
    $groups = $sale instanceof Sale
        ? collect()
        : MedicineStock::query()
            ->withoutGlobalScopes()
            ->join('medicines', 'medicines.id', '=', 'medicine_stocks.medicine_id')
            ->where('medicine_stocks.quantity', '>', 0)
            ->whereDate('medicine_stocks.expired_at', '>=', now()->toDateString())
            ->where('medicines.status', MedicineStatus::Active->value)
            ->where('medicines.requires_prescription', false)
            ->whereNull('medicines.deleted_at')
            ->selectRaw('medicine_stocks.branch_id, medicine_stocks.medicine_id, COUNT(*) AS batch_count')
            ->groupBy('medicine_stocks.branch_id', 'medicine_stocks.medicine_id')
            ->havingRaw('COUNT(*) >= 2')
            ->orderByDesc('batch_count')
            ->limit(200)
            ->get();

    foreach ($groups as $group) {
        $medicine = Medicine::query()->find((int) $group->medicine_id);
        if (! $medicine instanceof Medicine) {
            continue;
        }
        $classification = str($medicine->classification ?? '')
            ->lower()
            ->replace([' ', '-'], '_')
            ->toString();
        if (in_array($classification, ['antibiotik', 'oot', 'prekursor', 'psikotropika', 'narkotika'], true)) {
            continue;
        }

        $stocks = app(InventoryEngine::class)
            ->sellableStockQuery((int) $group->branch_id, $medicine)
            ->orderBy('expired_at')
            ->orderByRaw('received_at is null')
            ->orderBy('received_at')
            ->orderBy('id')
            ->get();
        if ($stocks->count() < 2) {
            continue;
        }

        $first = $stocks->values()->get(0);
        $second = $stocks->values()->get(1);
        $firstDays = now()->startOfDay()->diffInDays($first->expired_at->startOfDay(), false);
        $secondDays = now()->startOfDay()->diffInDays($second->expired_at->startOfDay(), false);
        if ($firstDays < 0 || $secondDays <= $firstDays) {
            continue;
        }

        $unit = app(ProductUnitConversionService::class)->toBase($medicine, 1, null, 'sale');
        $factor = max((float) $unit['conversion_factor'], 0.000001);
        $minimumSaleQuantity = (int) floor((float) $first->quantity / $factor) + 1;
        $maximumSaleQuantity = (int) floor(
            ((float) $first->quantity + (float) $second->quantity) / $factor
        );
        if ($minimumSaleQuantity < 1 || $minimumSaleQuantity > $maximumSaleQuantity || $minimumSaleQuantity > 25) {
            continue;
        }

        $candidate = compact(
            'medicine',
            'first',
            'second',
            'firstDays',
            'secondDays',
            'factor',
            'minimumSaleQuantity'
        ) + ['branch_id' => (int) $group->branch_id];
        break;
    }

    if (! is_array($candidate)) {
        throw new RuntimeException('Tidak ditemukan produk aktif multi-batch yang aman untuk live Dynamic Pricing validation.');
    }

    if (! $sale instanceof Sale) {
        SystemSetting::query()->where('key', 'dynamic_pricing_enabled')->update(['value' => '1']);
        SystemSetting::query()->where('key', 'dynamic_pricing_mode')->update(['value' => 'authority']);
        SystemSetting::query()->where('key', 'dynamic_pricing_effective_from')->update([
            'value' => now()->subDay()->toDateTimeString(),
        ]);
        SystemSetting::query()->where('key', 'dynamic_pricing_near_expiry_tiers')->update([
            'value' => json_encode([
                [
                    'max_days' => $candidate['firstDays'],
                    'discount_percent' => 3,
                    'label' => 'ERP-V21-004 live validation',
                ],
            ], JSON_THROW_ON_ERROR),
        ]);

        $payload = [
            'idempotency_key' => $idempotencyKey,
            'branch_id' => $candidate['branch_id'],
            'patient_id' => null,
            'customer_type_id' => null,
            'prescription_id' => null,
            'transaction_type' => 'non_prescription',
            'promotion_id' => null,
            'cash_session_id' => null,
            'sale_number' => $saleNumber,
            'sale_date' => now()->toDateTimeString(),
            'payment_method' => SalePaymentMethod::Cash->value,
            'paid_amount' => 0,
            'notes' => 'ERP-V21-004 Dynamic Pricing live validation.',
            'items' => [[
                'medicine_id' => $candidate['medicine']->id,
                'unit_id' => null,
                'quantity' => $candidate['minimumSaleQuantity'],
                'unit_price' => null,
                'discount_percent' => 0,
                'notes' => 'Multi-batch near-expired authority validation.',
            ]],
        ];
        $previewRequest = app(PolicyEvaluationRequestFactory::class)->fromSaleData(
            $payload,
            $actor,
            PolicyEvaluationMode::Preview
        );
        $preview = app(PolicyDecisionGateway::class)->evaluate($previewRequest);
        if ($preview->outcome !== PolicyEvaluationResult::Allowed) {
            throw new RuntimeException('Preview Dynamic Pricing tidak allowed: '.json_encode(
                $preview->explanation['reason_codes'] ?? [],
                JSON_THROW_ON_ERROR
            ));
        }
        if (count($preview->pricingDecision['lines'] ?? []) < 2) {
            throw new RuntimeException('Preview tidak menghasilkan mixed-batch pricing.');
        }
        if (! (bool) ($preview->pricingDecision['automatic_near_expiry_discount'] ?? false)) {
            throw new RuntimeException('Preview tidak menerapkan tier near-expired sementara.');
        }

        $payload['paid_amount'] = (float) $preview->financialDecision['grand_total'];
        $sale = app(SaleService::class)->create($payload, $actor);
    }
    $sale->load('items');
    $snapshot = app(PricingSnapshotStore::class)->forSale($sale);
    if ($snapshot === null || ! $snapshot->verify()) {
        throw new RuntimeException('Pricing snapshot live tidak tersedia atau gagal integrity check.');
    }

    foreach ($previousSettings as $key => $value) {
        SystemSetting::query()->where('key', $key)->update(['value' => $value]);
    }

    $shadow = app(EnterprisePolicyParityService::class)->shadowSale($sale, $actor);
    $replay = app(PricingSnapshotStore::class)->replay($sale);
    if (! (bool) ($shadow->shadowComparison?->matches ?? false)) {
        throw new RuntimeException('Historical shadow mismatch: '.json_encode(
            $shadow->shadowComparison?->differences,
            JSON_THROW_ON_ERROR
        ));
    }
    if (! is_array($replay) || (bool) ($replay['replay']['reevaluated'] ?? true)) {
        throw new RuntimeException('Historical replay mencoba reevaluasi current policy.');
    }

    $stockMovementQuantity = (float) StockMovement::query()
        ->withoutGlobalScopes()
        ->where('movement_type', 'sale')
        ->where('reference_number', $sale->sale_number)
        ->sum('quantity_change');
    $soldBaseQuantity = (float) $sale->items->sum('base_quantity');
    if (abs(abs($stockMovementQuantity) - $soldBaseQuantity) > 0.009) {
        throw new RuntimeException('Inventory mismatch pada live Dynamic Pricing sale.');
    }
    $financialAmount = (float) FinancialRecord::query()
        ->withoutGlobalScopes()
        ->where('reference_type', Sale::class)
        ->where('reference_id', $sale->id)
        ->sum('grand_total');
    if (abs($financialAmount - (float) $sale->grand_total) > 0.009) {
        throw new RuntimeException('Financial mismatch pada live Dynamic Pricing sale.');
    }

    $countsAfter = [
        'sales' => Sale::query()->withoutGlobalScopes()->count(),
        'stock_movements' => StockMovement::query()->withoutGlobalScopes()->count(),
        'financial_records' => FinancialRecord::query()->withoutGlobalScopes()->count(),
        'audit_logs' => AuditLog::query()->withoutGlobalScopes()->count(),
        'system_settings' => SystemSetting::query()->count(),
    ];
    $result = [
        'status' => 'PASS',
        'validated_at' => CarbonImmutable::now()->toIso8601String(),
        'sale_id' => (int) $sale->id,
        'sale_number' => $sale->sale_number,
        'policy_decision_id' => $snapshot->source['policy_decision_id'] ?? null,
        'snapshot_hash' => $snapshot->integrityHash(),
        'shadow_difference_count' => $shadow->shadowComparison?->toArray()['difference_count'] ?? null,
        'replay_reevaluated' => $replay['replay']['reevaluated'],
        'medicine_id' => (int) $candidate['medicine']->id,
        'medicine_code' => $candidate['medicine']->code,
        'medicine_name' => $candidate['medicine']->name,
        'branch_id' => $candidate['branch_id'],
        'requested_quantity' => $candidate['minimumSaleQuantity'],
        'requested_base_quantity' => $soldBaseQuantity,
        'pricing_lines' => $sale->items->map(fn ($item): array => [
            'medicine_stock_id' => (int) $item->medicine_stock_id,
            'batch_number' => $item->batch_number,
            'expired_at' => $item->expired_at?->toDateString(),
            'base_quantity' => (float) $item->base_quantity,
            'unit_price' => (float) $item->unit_price,
            'discount_percent' => (float) $item->discount_percent,
            'line_total' => (float) $item->line_total,
        ])->values()->all(),
        'sale_totals' => [
            'subtotal' => (float) $sale->subtotal,
            'discount_total' => (float) $sale->discount_total,
            'tax_total' => (float) $sale->tax_total,
            'grand_total' => (float) $sale->grand_total,
        ],
        'stock_movement_quantity' => $stockMovementQuantity,
        'financial_amount' => $financialAmount,
        'transaction_effects' => [
            'sale_rows' => 1,
            'sale_item_rows' => $sale->items->count(),
            'stock_movement_rows' => StockMovement::query()
                ->withoutGlobalScopes()
                ->where('movement_type', 'sale')
                ->where('reference_number', $sale->sale_number)
                ->count(),
            'financial_record_rows' => FinancialRecord::query()
                ->withoutGlobalScopes()
                ->where('reference_type', Sale::class)
                ->where('reference_id', $sale->id)
                ->count(),
            'pricing_snapshot_rows' => AuditLog::query()
                ->withoutGlobalScopes()
                ->where('event', 'pricing.decision.committed')
                ->where('auditable_type', Sale::class)
                ->where('auditable_id', $sale->id)
                ->count(),
        ],
        'sales_before_this_transaction' => Sale::query()
            ->withoutGlobalScopes()
            ->where('id', '<', $sale->id)
            ->count(),
        'counts_before' => $countsBefore,
        'counts_after' => $countsAfter,
        'temporary_tier_restored' => SystemSetting::query()
            ->where('key', 'dynamic_pricing_near_expiry_tiers')
            ->value('value') === $previousSettings['dynamic_pricing_near_expiry_tiers'],
    ];

    file_put_contents(
        storage_path('app/erp-v21-004-dynamic-pricing-live-validation.json'),
        json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES).PHP_EOL
    );
    fwrite(STDOUT, json_encode(
        $result,
        JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES
    ).PHP_EOL);
} catch (Throwable $exception) {
    foreach ($previousSettings as $key => $value) {
        SystemSetting::query()->where('key', $key)->update(['value' => $value]);
    }

    fwrite(STDERR, json_encode([
        'status' => 'FAIL',
        'error' => $exception->getMessage(),
        'type' => $exception::class,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
    exit(1);
}
