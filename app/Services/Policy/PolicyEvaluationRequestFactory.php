<?php

namespace App\Services\Policy;

use App\Enums\MedicineStatus;
use App\Enums\MembershipStatus;
use App\Enums\PolicyEvaluationMode;
use App\Enums\ProductType;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\PatientMembership;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Foundation\ProductUnitConversionService;
use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;

final class PolicyEvaluationRequestFactory
{
    public function __construct(private readonly ProductUnitConversionService $unitConversion) {}

    /**
     * @param  array<string, mixed>  $scope
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $sourceContext
     * @param  array<string, mixed>  $parties
     * @param  array<string, mixed>  $operationalContext
     * @param  array<string, mixed>  $factEvidence
     */
    public function make(
        PolicyEvaluationMode $mode,
        string $intent,
        User $actor,
        array $scope,
        array $lines = [],
        array $sourceContext = [],
        array $parties = [],
        array $operationalContext = [],
        array $factEvidence = [],
        ?string $idempotencyKey = null,
        CarbonImmutable|string|null $effectiveAt = null
    ): PolicyEvaluationRequest {
        $effectiveAt = $effectiveAt instanceof CarbonImmutable
            ? $effectiveAt
            : CarbonImmutable::parse($effectiveAt ?? now());
        $actor->loadMissing('roles.permissions');
        $fingerprint = PolicyPayloadHasher::hash([
            'intent' => $intent,
            'scope' => $scope,
            'lines' => $lines,
            'source_context' => $sourceContext,
            'parties' => $parties,
            'operational_context' => $operationalContext,
        ]);
        $idempotencyKey ??= 'policy-'.$intent.'-'.substr($fingerprint, 0, 24);
        $requestId = 'PER-'.strtoupper(substr(hash('sha256', $idempotencyKey.'|'.$fingerprint), 0, 24));

        return new PolicyEvaluationRequest(
            schemaVersion: '1.0',
            requestId: $requestId,
            correlationId: $requestId,
            idempotencyKey: $idempotencyKey,
            mode: $mode,
            intent: $intent,
            requestedAt: CarbonImmutable::now(),
            effectiveAt: $effectiveAt,
            actor: [
                'id' => (int) $actor->id,
                'type' => User::class,
                'roles' => $actor->roles->pluck('name')->values()->all(),
                'permissions' => $actor->roles
                    ->flatMap(fn ($role) => $role->permissions->pluck('name'))
                    ->unique()
                    ->values()
                    ->all(),
            ],
            scope: $scope + [
                'company_id' => null,
                'warehouse_id' => null,
                'channel' => 'internal',
                'currency' => 'IDR',
                'timezone' => config('app.timezone'),
            ],
            sourceContext: $sourceContext,
            parties: $parties,
            lines: $lines,
            operationalContext: $operationalContext,
            factEvidence: $factEvidence + [
                'factory' => self::class,
                'fingerprint' => $fingerprint,
            ]
        );
    }

    public function fromSale(
        Sale $sale,
        User $actor,
        PolicyEvaluationMode $mode = PolicyEvaluationMode::Shadow
    ): PolicyEvaluationRequest {
        $sale->loadMissing([
            'items.medicine:id,status,product_type,classification,requires_prescription,medicine_category_id,selling_price,tax_class,manual_cost_reference,updated_at',
        ]);

        $lines = $sale->items->values()->map(function ($item, int $index): array {
            $medicine = $item->medicine;

            return [
                'line_id' => 'sale-item-'.($item->id ?? $index),
                'medicine_id' => (int) $item->medicine_id,
                'medicine_stock_id' => $item->medicine_stock_id !== null ? (int) $item->medicine_stock_id : null,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at?->toDateString(),
                'quantity' => round((float) $item->quantity, 2),
                'base_quantity' => round((float) $item->base_quantity, 2),
                'conversion_factor' => round((float) $item->conversion_factor, 6),
                'unit_price' => round((float) $item->unit_price, 2),
                'discount_percent' => round((float) $item->discount_percent, 2),
                'product_active' => $medicine?->status === MedicineStatus::Active,
                'requires_prescription' => $medicine !== null
                    ? $this->requiresPrescription($medicine->product_type, $medicine->classification, (bool) $medicine->requires_prescription)
                    : false,
                'explicit_source' => true,
                'source_on_hand' => round((float) $item->base_quantity, 2),
                'source_available' => round((float) $item->base_quantity, 2),
            ];
        })->all();

        return $this->make(
            mode: $mode,
            intent: 'sale',
            actor: $actor,
            scope: [
                'branch_id' => (int) $sale->branch_id,
                'channel' => 'pos',
            ],
            lines: $lines,
            sourceContext: [
                'source_type' => Sale::class,
                'source_id' => (int) $sale->id,
                'source_number' => $sale->sale_number,
                'prescription_id' => $sale->prescription_id,
            ],
            parties: [
                'customer_id' => $sale->patient_id,
                'customer_type_id' => $sale->customer_type_id,
            ],
            operationalContext: [
                'source_snapshot' => true,
                'promotion_id' => $sale->promotion_id,
                'payment_method' => $sale->payment_method?->value ?? $sale->getRawOriginal('payment_method'),
                'prescription_id' => $sale->prescription_id,
                'approval_context' => true,
            ],
            factEvidence: [
                'source_updated_at' => $sale->updated_at?->toIso8601String(),
                'line_count' => count($lines),
            ],
            idempotencyKey: 'policy-sale-'.$sale->id,
            effectiveAt: $sale->sale_date?->toDateString() ?? now()
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function fromSaleData(
        array $data,
        User $actor,
        PolicyEvaluationMode $mode = PolicyEvaluationMode::Commit
    ): PolicyEvaluationRequest {
        $medicineIds = collect($data['items'] ?? [])
            ->pluck('medicine_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();
        $medicines = Medicine::query()->whereIn('id', $medicineIds)->get()->keyBy('id');
        $lines = collect($data['items'] ?? [])->values()->map(function (array $item, int $index) use ($medicines): array {
            /** @var Medicine $medicine */
            $medicine = $medicines->get((int) ($item['medicine_id'] ?? 0))
                ?? Medicine::query()->findOrFail($item['medicine_id'] ?? null);
            $quantity = round((float) ($item['quantity'] ?? 0), 2);
            $unit = $this->unitConversion->toBase(
                $medicine,
                $quantity,
                $item['unit_id'] ?? null,
                'sale'
            );

            return [
                'line_id' => 'sale-line-'.$index,
                'medicine_id' => (int) $medicine->id,
                'quantity' => $quantity,
                'base_quantity' => round((float) $unit['base_quantity'], 2),
                'conversion_factor' => round((float) $unit['conversion_factor'], 6),
                'unit_id' => $unit['unit_id'],
                'unit_price' => array_key_exists('unit_price', $item) && $item['unit_price'] !== null
                    ? round((float) $item['unit_price'], 2)
                    : null,
                'discount_percent' => round((float) ($item['discount_percent'] ?? 0), 2),
                'product_active' => $medicine->status === MedicineStatus::Active,
                'requires_prescription' => $this->requiresPrescription(
                    $medicine->product_type,
                    $medicine->classification,
                    (bool) $medicine->requires_prescription
                ),
                'explicit_source' => false,
            ];
        })->all();
        $membership = $this->activeMembership($data['patient_id'] ?? null);

        return $this->make(
            mode: $mode,
            intent: 'sale',
            actor: $actor,
            scope: [
                'branch_id' => (int) ($data['branch_id'] ?? 0),
                'channel' => 'pos',
            ],
            lines: $lines,
            sourceContext: [
                'source_type' => 'sale_intent',
                'source_id' => null,
                'source_number' => $data['sale_number'] ?? null,
                'prescription_id' => $data['prescription_id'] ?? null,
            ],
            parties: [
                'customer_id' => isset($data['patient_id']) ? (int) $data['patient_id'] : null,
                'customer_type_id' => isset($data['customer_type_id']) ? (int) $data['customer_type_id'] : null,
                'membership' => $membership,
            ],
            operationalContext: [
                'source_snapshot' => false,
                'promotion_id' => $data['promotion_id'] ?? null,
                'payment_method' => $data['payment_method'] ?? null,
                'prescription_id' => $data['prescription_id'] ?? null,
                'approval_context' => (bool) ($data['_approval_context'] ?? false),
                'approval_module' => $data['_approval_module'] ?? null,
                'approval_action' => $data['_approval_action'] ?? null,
                'pricing_strategy_adjustments' => is_array($data['_pricing_strategy_adjustments'] ?? null)
                    ? $data['_pricing_strategy_adjustments']
                    : [],
            ],
            factEvidence: [
                'source' => 'sale_service',
                'line_count' => count($lines),
            ],
            idempotencyKey: filled($data['idempotency_key'] ?? null)
                ? 'policy-sale-create-'.$data['idempotency_key']
                : null,
            effectiveAt: $data['sale_date'] ?? now()
        );
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    public function fromBatch(
        MedicineStock $stock,
        User $actor,
        array $facts,
        ?StockMovement $movement = null,
        PolicyEvaluationMode $mode = PolicyEvaluationMode::Preview
    ): PolicyEvaluationRequest {
        $stock->loadMissing('medicine');
        $price = (array) ($facts['price'] ?? []);
        $effectiveAt = $movement?->movement_at?->toImmutable() ?? CarbonImmutable::now();

        return $this->make(
            mode: $mode,
            intent: 'batch_lifecycle',
            actor: $actor,
            scope: [
                'branch_id' => (int) $stock->branch_id,
                'warehouse_id' => $stock->warehouse_id !== null ? (int) $stock->warehouse_id : null,
                'channel' => 'internal',
            ],
            lines: [[
                'line_id' => 'batch-'.$stock->id,
                'medicine_id' => (int) $stock->medicine_id,
                'medicine_stock_id' => (int) $stock->id,
                'stock_identity' => $stock->stock_identity,
                'batch_number' => $stock->batch_number,
                'expired_at' => $stock->expired_at?->toDateString(),
                'warehouse_id' => $stock->warehouse_id,
                'quantity' => 1.0,
                'base_quantity' => 1.0,
                'conversion_factor' => 1.0,
                'unit_price' => round((float) ($price['unit_price'] ?? $stock->medicine?->selling_price ?? 0), 2),
                'discount_percent' => round((float) ($price['discount_percent'] ?? 0), 2),
                'product_active' => (bool) ($facts['product_active'] ?? true),
                'requires_prescription' => false,
                'explicit_source' => true,
                'source_on_hand' => round((float) ($facts['current_quantity'] ?? $stock->quantity), 2),
                'source_available' => round((float) ($facts['available_quantity'] ?? $stock->quantity), 2),
                'lifecycle_facts' => $facts,
            ]],
            sourceContext: [
                'source_type' => MedicineStock::class,
                'source_id' => (int) $stock->id,
                'source_number' => $stock->stock_identity,
                'stock_movement_id' => $movement?->id,
                'movement_reference' => $movement?->reference_number,
            ],
            operationalContext: [
                'source_snapshot' => true,
                'approval_context' => true,
                'batch_lifecycle' => true,
            ],
            factEvidence: [
                'source' => 'batch_lifecycle',
                'stock_identity' => $stock->stock_identity,
                'movement_id' => $movement?->id,
            ],
            idempotencyKey: $movement !== null
                ? 'policy-batch-movement-'.$movement->id
                : 'policy-batch-checkpoint-'.$stock->stock_identity,
            effectiveAt: $effectiveAt
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function activeMembership(mixed $patientId): array
    {
        if (! is_numeric($patientId)) {
            return [];
        }

        $membership = PatientMembership::query()
            ->with('level:id,discount_percent,is_active')
            ->where('patient_id', (int) $patientId)
            ->where('status', MembershipStatus::Active)
            ->where(function ($query): void {
                $query->whereNull('expired_at')->orWhereDate('expired_at', '>=', now()->toDateString());
            })
            ->latest('id')
            ->first();
        if ($membership === null || ! (bool) ($membership->level?->is_active ?? false)) {
            return [];
        }

        return [
            'id' => (int) $membership->id,
            'level_id' => (int) $membership->membership_level_id,
            'active' => $membership->isActive(),
            'discount_percent' => round((float) $membership->level->discount_percent, 2),
        ];
    }

    private function requiresPrescription(
        ProductType|string|null $productType,
        ?string $classification,
        bool $requiresPrescription
    ): bool {
        $productTypeValue = $productType instanceof ProductType ? $productType : ProductType::tryFrom((string) $productType);
        if ($productTypeValue !== ProductType::Medicine) {
            return false;
        }

        $normalized = str($classification ?? '')
            ->lower()
            ->replace([' ', '-'], '_')
            ->toString();

        return $requiresPrescription
            || in_array($normalized, ['antibiotik', 'oot', 'prekursor', 'psikotropika', 'narkotika'], true);
    }
}
