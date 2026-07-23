<?php

namespace Tests\Unit;

use App\Enums\BatchHealth;
use App\Enums\BatchLifecycleState;
use App\Enums\BatchRiskType;
use App\Enums\StockMovementType;
use App\Services\Policy\Batch\BatchRiskAssessor;
use App\Services\Policy\Batch\BatchStateMachine;
use App\Services\Policy\Batch\Contracts\BatchIdentity;
use App\Services\Policy\Batch\Contracts\BatchLifecycleEvent;
use App\Services\Policy\Batch\Contracts\BatchSnapshot;
use Carbon\CarbonImmutable;
use DomainException;
use RuntimeException;
use Tests\TestCase;

class EnterpriseBatchLifecycleContractTest extends TestCase
{
    public function test_lifecycle_exposes_the_complete_enterprise_state_contract(): void
    {
        $this->assertSame([
            'CREATED',
            'ORDERED',
            'RECEIVED',
            'QUALITY_CHECK',
            'AVAILABLE',
            'RESERVED',
            'ALLOCATED',
            'PICKED',
            'SOLD',
            'CUSTOMER_RETURN',
            'SUPPLIER_RETURN',
            'QUARANTINE',
            'DAMAGED',
            'NEAR_EXPIRED',
            'EXPIRED',
            'DESTROYED',
            'ARCHIVED',
        ], array_column(BatchLifecycleState::cases(), 'value'));
    }

    public function test_partial_sale_records_transaction_progress_and_returns_to_current_health(): void
    {
        $steps = (new BatchStateMachine)->planMovement(
            StockMovementType::Sale,
            BatchLifecycleState::Available,
            BatchHealth::NearExpired,
            4
        );

        $this->assertSame([
            BatchLifecycleState::Allocated,
            BatchLifecycleState::Picked,
            BatchLifecycleState::Sold,
            BatchLifecycleState::NearExpired,
        ], $steps);
    }

    public function test_destroyed_batch_cannot_be_reactivated(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('DESTROYED -> AVAILABLE');

        (new BatchStateMachine)->planState(
            BatchLifecycleState::Destroyed,
            BatchLifecycleState::Available
        );
    }

    public function test_additional_receiving_preserves_the_active_batch_health_state(): void
    {
        $steps = (new BatchStateMachine)->planMovement(
            StockMovementType::Purchase,
            BatchLifecycleState::Available,
            BatchHealth::Healthy,
            10
        );

        $this->assertSame([
            BatchLifecycleState::Available,
        ], $steps);
    }

    public function test_batch_identity_must_reuse_canonical_stock_identity(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('canonical stock identity');

        $this->identity('canonical', 'duplicate');
    }

    public function test_snapshot_round_trips_and_replays_without_policy_recalculation(): void
    {
        $snapshot = $this->snapshot();
        $restored = BatchSnapshot::fromArray($snapshot->toArray());
        $replay = $restored->replay();

        $this->assertTrue($restored->verify());
        $this->assertSame($snapshot->integrityHash(), $restored->integrityHash());
        $this->assertSame('batch-lifecycle-test', $replay['event']['module']);
        $this->assertSame(8.0, $replay['quantities']['current']);
        $this->assertFalse($replay['replay']['reevaluated']);
        $this->assertTrue($replay['replay']['integrity_verified']);
    }

    public function test_snapshot_rejects_tampered_historical_payload(): void
    {
        $payload = $this->snapshot()->toArray();
        $payload['quantities']['current'] = 999;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('integrity verification failed');

        BatchSnapshot::fromArray($payload);
    }

    public function test_risk_assessment_exposes_all_required_risk_dimensions_from_facts(): void
    {
        $risks = (new BatchRiskAssessor)->assess([
            'current_quantity' => 3,
            'initial_quantity' => 100,
            'sold_quantity' => 97,
            'returned_quantity' => 2,
            'destroyed_quantity' => 1,
            'minimum_stock' => 10,
            'maximum_stock' => 50,
            'days_in_stock' => 60,
            'supplier_active' => false,
            'supplier_id' => 7,
            'damaged' => true,
            'expired_at' => '2026-07-30',
        ], BatchHealth::NearExpired);

        $this->assertSame(
            array_column(BatchRiskType::cases(), 'value'),
            array_map(static fn ($risk): string => $risk->type->value, $risks)
        );
        $this->assertSame([
            'NEAR_EXPIRED_RISK',
            'SUPPLIER_RISK',
            'DAMAGE_RISK',
            'RETURN_RISK',
            'FAST_MOVING_RISK',
            'UNDERSTOCK_RISK',
        ], array_values(array_map(
            static fn ($risk): string => $risk->type->value,
            array_filter($risks, static fn ($risk): bool => $risk->active)
        )));
    }

    private function snapshot(): BatchSnapshot
    {
        $identity = $this->identity(str_repeat('a', 64), str_repeat('a', 64));
        $event = new BatchLifecycleEvent(
            eventKey: 'test:event:1',
            eventType: 'stock_movement.adjustment_in',
            fromState: BatchLifecycleState::Created,
            toState: BatchLifecycleState::Available,
            actorId: 10,
            module: 'batch-lifecycle-test',
            reference: ['resolved' => true, 'number' => 'TEST-001'],
            reason: 'Contract test.',
            occurredAt: CarbonImmutable::parse('2026-07-18 08:00:00')
        );

        return BatchSnapshot::capture(
            sequence: 1,
            identity: $identity,
            state: BatchLifecycleState::Available,
            health: BatchHealth::Healthy,
            quantities: [
                'initial' => 10.0,
                'current' => 8.0,
                'reserved' => 0.0,
                'available' => 8.0,
                'sold' => 2.0,
                'returned' => 0.0,
                'destroyed' => 0.0,
            ],
            price: ['unit_price' => 12500.0, 'currency' => 'IDR'],
            policy: ['version' => '4.0.0', 'reevaluated' => false],
            pricing: ['version' => '2.0.0', 'mutation_performed' => false],
            lifecycle: ['version' => '4.0.0', 'mutation_performed' => false],
            risks: [],
            traceability: ['complete' => true, 'orphan_events' => []],
            event: $event
        );
    }

    private function identity(string $batchIdentity, string $stockIdentity): BatchIdentity
    {
        return new BatchIdentity(
            medicineStockId: 1,
            batchIdentity: $batchIdentity,
            stockIdentity: $stockIdentity,
            batchNumber: 'BATCH-TEST',
            lotNumber: 'BATCH-TEST',
            medicineId: 2,
            supplierId: null,
            purchaseReference: null,
            receivingReference: null,
            supplierInvoiceReference: null,
            supplierPaymentReferences: [],
            warehouseId: 3,
            rackReference: null,
            manufacturedAt: null,
            expiredAt: '2027-07-18',
            initialQuantity: 10,
            currentQuantity: 8,
            reservedQuantity: 0,
            soldQuantity: 2,
            returnedQuantity: 0,
            destroyedQuantity: 0,
            policyVersion: '4.0.0',
            pricingVersion: '2.0.0',
            lifecycleVersion: '4.0.0'
        );
    }
}
