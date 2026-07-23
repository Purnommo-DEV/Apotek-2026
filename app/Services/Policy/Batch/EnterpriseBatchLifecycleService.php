<?php

namespace App\Services\Policy\Batch;

use App\Enums\BatchHealth;
use App\Enums\BatchLifecycleState;
use App\Enums\PolicyEvaluationMode;
use App\Enums\StockMovementType;
use App\Models\CreditNote;
use App\Models\MedicineStock;
use App\Models\ReturnOrderItem;
use App\Models\StockMovement;
use App\Models\StockOpnameItem;
use App\Models\StockReservation;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\Policy\Batch\Contracts\BatchIdentity;
use App\Services\Policy\Batch\Contracts\BatchLifecycleEvent;
use App\Services\Policy\Batch\Contracts\BatchSnapshot;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\PolicyDecisionGateway;
use App\Services\Policy\PolicyEvaluationRequestFactory;
use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

final readonly class EnterpriseBatchLifecycleService
{
    public function __construct(
        private BatchLifecycleConfiguration $configuration,
        private BatchEvidenceProjector $projector,
        private BatchTraceabilityService $traceability,
        private BatchRiskAssessor $riskAssessor,
        private BatchStateMachine $stateMachine,
        private BatchSnapshotStore $snapshots,
        private PolicyEvaluationRequestFactory $requestFactory,
        private PolicyDecisionGateway $policyGateway
    ) {}

    /**
     * @return list<BatchSnapshot>
     */
    public function recordMovement(StockMovement $movement): array
    {
        $movement->loadMissing(['stock', 'creator']);
        if ($movement->stock === null || $movement->creator === null) {
            return [];
        }

        $effectiveAt = $movement->movement_at?->toImmutable() ?? CarbonImmutable::now();
        if (! $this->configuration->enabled($effectiveAt) || ! $this->snapshots->ready()) {
            return [];
        }
        if ($this->snapshots->recorded($movement)) {
            return [];
        }

        $stock = $movement->stock->refresh();
        $reference = $this->traceability->reference($movement);
        $facts = $this->projector->project($stock, $movement, [
            'traceability_reference' => $reference,
        ]);
        $decision = $this->policyDecision($stock, $movement->creator, $facts, $movement);
        $health = $this->health($decision, $stock);
        $identity = $this->identityFrom($stock, $facts, $decision);
        $risks = $this->risks($facts, $health);
        $current = $this->snapshots->latest($stock)?->state;
        $steps = $this->stateMachine->planMovement(
            $movement->movement_type,
            $current,
            $health,
            (float) $facts['current_quantity']
        );
        $result = [];

        foreach ($steps as $index => $state) {
            $from = $current ?? $state;
            $event = new BatchLifecycleEvent(
                eventKey: implode(':', [
                    'movement',
                    $movement->id,
                    $index,
                    strtolower($state->value),
                ]),
                eventType: 'stock_movement.'.$movement->movement_type->value,
                fromState: $from,
                toState: $state,
                actorId: (int) $movement->creator->id,
                module: $this->moduleForMovement($movement),
                reference: $reference + ['stock_movement_id' => (int) $movement->id],
                reason: filled($movement->notes)
                    ? (string) $movement->notes
                    : $movement->movement_type->label(),
                occurredAt: $effectiveAt
            );
            $snapshot = $this->snapshots->commit(
                stock: $stock,
                movement: $movement,
                actor: $movement->creator,
                identity: $identity,
                state: $state,
                health: $health,
                quantities: $this->quantities($facts),
                price: $this->price($facts, $decision),
                policy: $this->policy($decision, $health),
                pricing: $this->pricing($decision),
                lifecycle: $this->lifecycle($state),
                risks: $risks,
                traceability: (array) $facts['traceability'],
                event: $event
            );
            if ($snapshot !== null) {
                $result[] = $snapshot;
            }
            $current = $state;
        }

        return $result;
    }

    /**
     * @return list<BatchSnapshot>
     */
    public function recordReservation(StockReservation $reservation): array
    {
        $occurredAt = CarbonImmutable::parse($reservation->updated_at ?? now());
        $stock = MedicineStock::query()
            ->withoutGlobalScopes()
            ->find($reservation->medicine_stock_id);
        $actor = User::query()->find($reservation->user_id);
        if ($stock === null
            || $actor === null
            || ! $this->configuration->enabled($occurredAt)
            || ! $this->snapshots->ready()) {
            return [];
        }

        $facts = $this->projector->project($stock, null, [
            'returned' => false,
        ]);
        $decision = $this->policyDecision($stock, $actor, $facts);
        $health = $this->health($decision, $stock);
        $target = $reservation->status === 'reserved'
            && ($reservation->expires_at === null || $reservation->expires_at->isFuture())
                ? BatchLifecycleState::Reserved
                : $this->stateMachine->stateForHealth($health);

        return $this->recordStateEvent(
            stock: $stock,
            actor: $actor,
            facts: $facts,
            decision: $decision,
            health: $health,
            target: $target,
            eventKey: 'reservation:'.$reservation->id.':'.PolicyPayloadHasher::hash([
                'status' => $reservation->status,
                'quantity' => (float) $reservation->reserved_quantity,
                'expires_at' => $reservation->expires_at?->toIso8601String(),
                'updated_at' => $reservation->updated_at?->toIso8601String(),
            ]),
            eventType: 'reservation.'.$reservation->status,
            module: 'inventory-reservation',
            reference: [
                'resolved' => true,
                'type' => 'reservation',
                'model_type' => StockReservation::class,
                'id' => (int) $reservation->id,
                'number' => $reservation->session_key,
            ],
            reason: 'Stock reservation '.$reservation->status.'.',
            occurredAt: $occurredAt
        );
    }

    /**
     * @return list<BatchSnapshot>
     */
    public function recordDisposition(ReturnOrderItem $item): array
    {
        $item->loadMissing(['stock', 'returnOrder', 'inventoryPoster']);
        $occurredAt = CarbonImmutable::parse($item->inventory_posted_at ?? now());
        if ($item->stock === null || $item->returnOrder === null || $item->inventoryPoster === null) {
            return [];
        }
        if (! $this->configuration->enabled($occurredAt) || ! $this->snapshots->ready()) {
            return [];
        }

        $stock = $this->dispositionStock($item);
        $stockExhausted = (float) $stock->quantity <= 0;
        $context = [
            'quarantined' => $item->disposition === 'quarantined',
            'destroyed' => $item->disposition === 'destroyed' && $stockExhausted,
            'damaged' => $stockExhausted && (
                str_contains(strtolower((string) $item->reason_code), 'damag')
                || str_contains(strtolower((string) $item->reason), 'rusak')
            ),
            'returned' => true,
        ];
        $facts = $this->projector->project($stock, null, $context);
        $decision = $this->policyDecision($stock, $item->inventoryPoster, $facts);
        $health = $this->health($decision, $stock);
        $target = $this->stateMachine->stateForHealth($health);

        return $this->recordStateEvent(
            stock: $stock,
            actor: $item->inventoryPoster,
            facts: $facts,
            decision: $decision,
            health: $health,
            target: $target,
            eventKey: 'return-disposition:'.$item->id.':'.strtolower((string) $item->disposition),
            eventType: 'return_disposition.'.strtolower((string) $item->disposition),
            module: 'returns',
            reference: [
                'resolved' => true,
                'type' => 'return',
                'model_type' => $item->returnOrder::class,
                'id' => (int) $item->returnOrder->id,
                'number' => $item->returnOrder->return_number,
                'return_order_item_id' => (int) $item->id,
            ],
            reason: (string) ($item->inspection_note ?: $item->reason ?: 'Return disposition recorded.'),
            occurredAt: $occurredAt
        );
    }

    /**
     * @return list<BatchSnapshot>
     */
    public function recordSupplierInvoice(SupplierInvoice $invoice): array
    {
        $stockIds = $invoice->items()
            ->with('goodsReceiptItem:id,medicine_stock_id')
            ->get()
            ->pluck('goodsReceiptItem.medicine_stock_id')
            ->filter()
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $this->recordDocumentEvent(
            stockIds: $stockIds,
            actor: $this->documentActor([
                $invoice->cancelled_by,
                $invoice->verified_by,
                $invoice->registered_by,
                $invoice->created_by,
            ]),
            eventType: 'supplier_invoice.'.strtolower($invoice->status->value),
            module: 'supplier-invoices',
            model: $invoice,
            number: $invoice->invoice_number,
            reason: 'Supplier Invoice '.$invoice->invoice_number.' status '.$invoice->status->value.'.',
            fingerprint: [
                'status' => $invoice->status->value,
                'payment_status' => $invoice->payment_status,
                'matching_status' => $invoice->matching_status,
                'grand_total' => (float) $invoice->grand_total,
                'credit_note_amount' => (float) $invoice->credit_note_amount,
                'paid_amount' => (float) $invoice->paid_amount,
                'outstanding_amount' => (float) $invoice->outstanding_amount,
            ],
            occurredAt: CarbonImmutable::parse($invoice->updated_at ?? now())
        );
    }

    /**
     * @return list<BatchSnapshot>
     */
    public function recordSupplierPayment(SupplierPayment $payment): array
    {
        $payment->loadMissing('supplierInvoice.items.goodsReceiptItem');
        $stockIds = $payment->supplierInvoice?->items
            ->pluck('goodsReceiptItem.medicine_stock_id')
            ->filter()
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all() ?? [];

        return $this->recordDocumentEvent(
            stockIds: $stockIds,
            actor: $this->documentActor([
                $payment->cancelled_by,
                $payment->settled_by,
                $payment->verified_by,
                $payment->created_by,
            ]),
            eventType: 'supplier_payment.'.strtolower($payment->status->value),
            module: 'supplier-payments',
            model: $payment,
            number: $payment->payment_number,
            reason: 'Supplier Payment '.$payment->payment_number.' status '.$payment->status->value.'.',
            fingerprint: [
                'status' => $payment->status->value,
                'amount' => (float) $payment->amount,
                'outstanding_before' => (float) $payment->outstanding_before,
                'outstanding_after' => (float) $payment->outstanding_after,
                'reference_number' => $payment->reference_number,
            ],
            occurredAt: CarbonImmutable::parse($payment->updated_at ?? now())
        );
    }

    /**
     * @return list<BatchSnapshot>
     */
    public function recordCreditNote(CreditNote $creditNote): array
    {
        $creditNote->loadMissing('returnOrder.items');
        $stockIds = $creditNote->returnOrder?->items
            ->pluck('medicine_stock_id')
            ->filter()
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all() ?? [];

        return $this->recordDocumentEvent(
            stockIds: $stockIds,
            actor: $this->documentActor([
                $creditNote->cancelled_by,
                $creditNote->registered_by,
            ]),
            eventType: 'credit_note.'.strtolower($creditNote->status->value),
            module: 'credit-notes',
            model: $creditNote,
            number: $creditNote->credit_note_number,
            reason: 'Credit Note '.$creditNote->credit_note_number.' status '.$creditNote->status->value.'.',
            fingerprint: [
                'status' => $creditNote->status->value,
                'initial_amount' => (float) $creditNote->initial_amount,
                'effective_date' => $creditNote->effective_date?->toDateString(),
                'expired_at' => $creditNote->expired_at?->toDateString(),
            ],
            occurredAt: CarbonImmutable::parse($creditNote->updated_at ?? now())
        );
    }

    /**
     * @return list<BatchSnapshot>
     */
    public function recordStockOpnameItem(StockOpnameItem $item): array
    {
        $item->loadMissing('opname');
        $opname = $item->opname;
        if ($opname === null) {
            return [];
        }

        return $this->recordDocumentEvent(
            stockIds: [(int) $item->medicine_stock_id],
            actor: $this->documentActor([$opname->created_by]),
            eventType: 'stock_opname.counted',
            module: 'stock-opname',
            model: $opname,
            number: $opname->opname_number,
            reason: (string) ($item->notes ?: $opname->notes ?: 'Physical stock counted.'),
            fingerprint: [
                'item_id' => (int) $item->id,
                'system_quantity' => (float) $item->system_quantity,
                'counted_quantity' => (float) $item->counted_quantity,
                'difference_quantity' => (float) $item->difference_quantity,
            ],
            occurredAt: CarbonImmutable::parse($opname->opname_date ?? $item->created_at ?? now())
        );
    }

    private function dispositionStock(ReturnOrderItem $item): MedicineStock
    {
        if ($item->disposition !== 'quarantined' || $item->disposition_warehouse_id === null) {
            return $item->stock;
        }

        return MedicineStock::query()
            ->withoutGlobalScopes()
            ->where('branch_id', $item->returnOrder->branch_id)
            ->where('warehouse_id', $item->disposition_warehouse_id)
            ->where('medicine_id', $item->medicine_id)
            ->where('batch_number', $item->stock->batch_number)
            ->whereDate('expired_at', $item->stock->expired_at)
            ->first() ?? $item->stock;
    }

    public function checkpoint(MedicineStock $stock, User $actor, string $reason): ?BatchSnapshot
    {
        if (! $this->configuration->enabled(CarbonImmutable::now()) || ! $this->snapshots->ready()) {
            return null;
        }

        $facts = $this->projector->project($stock, null, [
            'include_traceability_graph' => true,
        ]);
        $decision = $this->policyDecision($stock, $actor, $facts);
        $health = $this->health($decision, $stock);
        $target = $this->stateMachine->stateForHealth($health);
        $eventKey = 'checkpoint:'.PolicyPayloadHasher::hash([
            'stock_identity' => $stock->stock_identity,
            'target' => $target->value,
            'health' => $health->value,
            'current_quantity' => $facts['current_quantity'],
            'reserved_quantity' => $facts['reserved_quantity'],
            'policy_version' => $this->configuration->version(),
            'reason' => $reason,
        ]);

        return $this->recordStateEvent(
            stock: $stock,
            actor: $actor,
            facts: $facts,
            decision: $decision,
            health: $health,
            target: $target,
            eventKey: $eventKey,
            eventType: 'policy.checkpoint',
            module: 'batch-lifecycle',
            reference: [
                'resolved' => true,
                'type' => 'batch_identity',
                'model_type' => MedicineStock::class,
                'id' => (int) $stock->id,
                'number' => $stock->stock_identity,
            ],
            reason: $reason,
            occurredAt: CarbonImmutable::now()
        )[0] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function profile(MedicineStock $stock, User $actor): array
    {
        $facts = $this->projector->project($stock);
        $decision = $this->policyDecision($stock, $actor, $facts);
        $health = $this->health($decision, $stock);
        $identity = $this->identityFrom($stock, $facts, $decision);

        return [
            'identity' => $identity->toArray(),
            'state' => ($this->snapshots->latest($stock)?->state
                ?? $this->stateMachine->stateForHealth($health))->value,
            'health' => $health->value,
            'health_policy_decision' => $this->healthPayload($decision, $stock),
            'risks' => $this->risks($facts, $health),
            'traceability' => $facts['traceability'],
            'latest_snapshot' => $this->snapshots->latest($stock)?->toArray(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function timeline(MedicineStock $stock): array
    {
        return $this->snapshots->timeline($stock);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function replay(MedicineStock $stock, CarbonImmutable|string $at): ?array
    {
        return $this->snapshots->replay($stock, $at);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return list<BatchSnapshot>
     */
    private function recordStateEvent(
        MedicineStock $stock,
        User $actor,
        array $facts,
        PolicyDecision $decision,
        BatchHealth $health,
        BatchLifecycleState $target,
        string $eventKey,
        string $eventType,
        string $module,
        array $reference,
        string $reason,
        CarbonImmutable $occurredAt
    ): array {
        $current = $this->snapshots->latest($stock)?->state;
        $steps = $this->stateMachine->planState($current, $target);
        $identity = $this->identityFrom($stock, $facts, $decision);
        $risks = $this->risks($facts, $health);
        $result = [];

        foreach ($steps as $index => $state) {
            $from = $current ?? $state;
            $event = new BatchLifecycleEvent(
                eventKey: $eventKey.':'.$index.':'.strtolower($state->value),
                eventType: $eventType,
                fromState: $from,
                toState: $state,
                actorId: (int) $actor->id,
                module: $module,
                reference: $reference,
                reason: $reason,
                occurredAt: $occurredAt
            );
            $snapshot = $this->snapshots->commit(
                stock: $stock,
                movement: null,
                actor: $actor,
                identity: $identity,
                state: $state,
                health: $health,
                quantities: $this->quantities($facts),
                price: $this->price($facts, $decision),
                policy: $this->policy($decision, $health),
                pricing: $this->pricing($decision),
                lifecycle: $this->lifecycle($state),
                risks: $risks,
                traceability: (array) $facts['traceability'],
                event: $event
            );
            if ($snapshot !== null) {
                $result[] = $snapshot;
            }
            $current = $state;
        }

        return $result;
    }

    /**
     * @param  list<int>  $stockIds
     * @param  array<string, mixed>  $fingerprint
     * @return list<BatchSnapshot>
     */
    private function recordDocumentEvent(
        array $stockIds,
        ?User $actor,
        string $eventType,
        string $module,
        Model $model,
        string $number,
        string $reason,
        array $fingerprint,
        CarbonImmutable $occurredAt
    ): array {
        if ($actor === null
            || $stockIds === []
            || ! $this->configuration->enabled($occurredAt)
            || ! $this->snapshots->ready()) {
            return [];
        }

        $result = [];
        $stocks = MedicineStock::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $stockIds)
            ->get();
        foreach ($stocks as $stock) {
            $facts = $this->projector->project($stock);
            $decision = $this->policyDecision($stock, $actor, $facts);
            $health = $this->health($decision, $stock);
            $target = $this->snapshots->latest($stock)?->state
                ?? $this->stateMachine->stateForHealth($health);
            $eventKey = 'document:'.strtolower(class_basename($model)).':'.$model->id.':'
                .PolicyPayloadHasher::hash([
                    'stock_identity' => $stock->stock_identity,
                    'document' => $fingerprint,
                ]);

            array_push($result, ...$this->recordStateEvent(
                stock: $stock,
                actor: $actor,
                facts: $facts,
                decision: $decision,
                health: $health,
                target: $target,
                eventKey: $eventKey,
                eventType: $eventType,
                module: $module,
                reference: [
                    'resolved' => true,
                    'type' => strtolower(class_basename($model)),
                    'model_type' => $model::class,
                    'id' => (int) $model->id,
                    'number' => $number,
                ],
                reason: $reason,
                occurredAt: $occurredAt
            ));
        }

        return $result;
    }

    /**
     * @param  list<mixed>  $candidateIds
     */
    private function documentActor(array $candidateIds): ?User
    {
        $authenticated = auth()->user();
        if ($authenticated instanceof User) {
            return $authenticated;
        }

        $actorId = collect($candidateIds)
            ->first(static fn (mixed $id): bool => is_numeric($id) && (int) $id > 0);

        return $actorId === null ? null : User::query()->find((int) $actorId);
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function policyDecision(
        MedicineStock $stock,
        User $actor,
        array $facts,
        ?StockMovement $movement = null
    ): PolicyDecision {
        return $this->policyGateway->evaluate(
            $this->requestFactory->fromBatch(
                $stock,
                $actor,
                $facts,
                $movement,
                PolicyEvaluationMode::Preview
            )
        );
    }

    private function health(PolicyDecision $decision, MedicineStock $stock): BatchHealth
    {
        return BatchHealth::from(
            (string) ($this->healthPayload($decision, $stock)['health'] ?? BatchHealth::Healthy->value)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function healthPayload(PolicyDecision $decision, MedicineStock $stock): array
    {
        $lineId = 'batch-'.$stock->id;

        return (array) ($decision->batchDecision['health_decisions'][$lineId][0] ?? []);
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function identityFrom(
        MedicineStock $stock,
        array $facts,
        PolicyDecision $decision
    ): BatchIdentity {
        $healthPolicy = $this->healthPayload($decision, $stock);
        $pricingVersion = (array) ($decision->pricingDecision['pricing_version'] ?? []);

        return new BatchIdentity(
            medicineStockId: (int) $stock->id,
            batchIdentity: (string) $stock->stock_identity,
            stockIdentity: (string) $stock->stock_identity,
            batchNumber: (string) $stock->batch_number,
            lotNumber: (string) ($facts['lot_number'] ?? $stock->batch_number),
            medicineId: (int) $stock->medicine_id,
            supplierId: isset($facts['supplier_id']) ? (int) $facts['supplier_id'] : null,
            purchaseReference: $facts['purchase_reference'] ?? null,
            receivingReference: $facts['receiving_reference'] ?? null,
            supplierInvoiceReference: $facts['supplier_invoice_reference'] ?? null,
            supplierPaymentReferences: array_values((array) ($facts['supplier_payment_references'] ?? [])),
            warehouseId: $stock->warehouse_id !== null ? (int) $stock->warehouse_id : null,
            rackReference: $facts['rack_reference'] ?? null,
            manufacturedAt: $facts['manufactured_at'] ?? null,
            expiredAt: $stock->expired_at?->toDateString(),
            initialQuantity: (float) $facts['initial_quantity'],
            currentQuantity: (float) $facts['current_quantity'],
            reservedQuantity: (float) $facts['reserved_quantity'],
            soldQuantity: (float) $facts['sold_quantity'],
            returnedQuantity: (float) $facts['returned_quantity'],
            destroyedQuantity: (float) $facts['destroyed_quantity'],
            policyVersion: (string) ($healthPolicy['policy_version'] ?? $this->configuration->version()),
            pricingVersion: (string) ($pricingVersion['version'] ?? '2.0.0'),
            lifecycleVersion: $this->configuration->version()
        );
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return list<array<string, mixed>>
     */
    private function risks(array $facts, BatchHealth $health): array
    {
        return array_map(
            static fn ($risk): array => $risk->toArray(),
            $this->riskAssessor->assess($facts, $health)
        );
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, float>
     */
    private function quantities(array $facts): array
    {
        return [
            'initial' => round((float) $facts['initial_quantity'], 2),
            'current' => round((float) $facts['current_quantity'], 2),
            'reserved' => round((float) $facts['reserved_quantity'], 2),
            'available' => round((float) $facts['available_quantity'], 2),
            'sold' => round((float) $facts['sold_quantity'], 2),
            'returned' => round((float) $facts['returned_quantity'], 2),
            'destroyed' => round((float) $facts['destroyed_quantity'], 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, mixed>
     */
    private function price(array $facts, PolicyDecision $decision): array
    {
        $line = collect($decision->pricingDecision['lines'] ?? [])
            ->first();

        return array_replace(
            (array) ($facts['price'] ?? []),
            is_array($line) ? [
                'unit_price' => round((float) ($line['unit_price'] ?? 0), 2),
                'discount_percent' => round((float) ($line['discount_percent'] ?? 0), 2),
                'price_source' => $line['price_source'] ?? null,
                'decision_line_id' => $line['line_id'] ?? null,
            ] : []
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function policy(PolicyDecision $decision, BatchHealth $health): array
    {
        return [
            'decision_id' => $decision->decisionId,
            'snapshot_hash' => $decision->snapshotHash,
            'policy_set_hash' => $decision->policySetHash,
            'policy_versions' => $decision->policyVersions,
            'health' => $health->value,
            'health_decision' => $decision->batchDecision['health_decisions'] ?? [],
            'reevaluated' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function pricing(PolicyDecision $decision): array
    {
        return [
            'decision_id' => $decision->decisionId,
            'pricing_version' => $decision->pricingDecision['pricing_version'] ?? null,
            'lines' => $decision->pricingDecision['lines'] ?? [],
            'automatic_near_expiry_discount' => (bool) (
                $decision->pricingDecision['automatic_near_expiry_discount'] ?? false
            ),
            'mutation_performed' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lifecycle(BatchLifecycleState $state): array
    {
        return [
            'version' => $this->configuration->version(),
            'state' => $state->value,
            'identity_source' => 'medicine_stocks.stock_identity',
            'quantity_owner' => 'InventoryEngine',
            'selection_owner' => 'FEFO/BatchEvaluator',
            'mutation_performed' => false,
        ];
    }

    private function moduleForMovement(StockMovement $movement): string
    {
        return match ($movement->movement_type) {
            StockMovementType::Purchase => 'receiving',
            StockMovementType::TransferIn,
            StockMovementType::TransferOut => 'warehouse-transfer',
            StockMovementType::Sale,
            StockMovementType::SaleVoid => 'sales',
            StockMovementType::SaleReturn,
            StockMovementType::PurchaseReturn => 'returns',
            StockMovementType::OpeningStock => 'opening-stock',
            default => 'inventory',
        };
    }
}
