<?php

namespace App\Services\Policy\Batch;

use App\Enums\BatchHealth;
use App\Enums\BatchLifecycleState;
use App\Enums\StockMovementType;
use DomainException;

final class BatchStateMachine
{
    /**
     * @return list<BatchLifecycleState>
     */
    public function planMovement(
        StockMovementType $movementType,
        ?BatchLifecycleState $current,
        BatchHealth $health,
        float $currentQuantity
    ): array {
        $steps = [];
        $validationFrom = $current;
        $bootstrapped = $current === null;

        if ($current === null) {
            $steps = match ($movementType) {
                StockMovementType::Purchase => [
                    BatchLifecycleState::Created,
                    BatchLifecycleState::Ordered,
                    BatchLifecycleState::Received,
                    BatchLifecycleState::QualityCheck,
                ],
                StockMovementType::TransferIn => [
                    BatchLifecycleState::Created,
                    BatchLifecycleState::Received,
                    BatchLifecycleState::QualityCheck,
                ],
                default => [
                    BatchLifecycleState::Created,
                ],
            };
            $validationFrom = $steps[0];
            $current = end($steps) ?: BatchLifecycleState::Created;
        }

        $final = $this->stateForHealth($health);
        $receivingSteps = ! $bootstrapped && in_array($current, [
            BatchLifecycleState::Created,
            BatchLifecycleState::Ordered,
            BatchLifecycleState::Destroyed,
            BatchLifecycleState::Archived,
        ], true)
            ? [
                BatchLifecycleState::Received,
                BatchLifecycleState::QualityCheck,
            ]
            : [];
        $movementSteps = match ($movementType) {
            StockMovementType::Purchase => [
                ...$receivingSteps,
                $final,
            ],
            StockMovementType::TransferIn => [
                ...$receivingSteps,
                $final,
            ],
            StockMovementType::TransferOut => [
                BatchLifecycleState::Allocated,
                BatchLifecycleState::Picked,
                $currentQuantity <= 0 ? BatchLifecycleState::Archived : $final,
            ],
            StockMovementType::Sale => [
                BatchLifecycleState::Allocated,
                BatchLifecycleState::Picked,
                BatchLifecycleState::Sold,
                ...($currentQuantity > 0 ? [$final] : []),
            ],
            StockMovementType::SaleReturn, StockMovementType::SaleVoid => [
                BatchLifecycleState::CustomerReturn,
                $final,
            ],
            StockMovementType::PurchaseReturn => [
                BatchLifecycleState::SupplierReturn,
                $currentQuantity <= 0 ? BatchLifecycleState::Archived : $final,
            ],
            StockMovementType::AdjustmentOut => [
                $currentQuantity <= 0 ? BatchLifecycleState::Archived : $final,
            ],
            default => [$final],
        };

        foreach ($movementSteps as $step) {
            if ($steps === [] || end($steps) !== $step) {
                $steps[] = $step;
            }
        }

        $this->assertPlan(
            $validationFrom ?? BatchLifecycleState::Created,
            $validationFrom === $steps[0] ? array_slice($steps, 1) : $steps
        );

        return $steps;
    }

    /**
     * @return list<BatchLifecycleState>
     */
    public function planState(
        ?BatchLifecycleState $current,
        BatchLifecycleState $target
    ): array {
        if ($current === null) {
            $steps = [BatchLifecycleState::Created];
            $current = BatchLifecycleState::Created;
            if ($target !== BatchLifecycleState::Created) {
                $steps[] = $target;
            }
            $this->assertPlan(BatchLifecycleState::Created, array_slice($steps, 1));

            return $steps;
        }

        $this->assertTransition($current, $target);

        return [$target];
    }

    public function stateForHealth(BatchHealth $health): BatchLifecycleState
    {
        return match ($health) {
            BatchHealth::NearExpired => BatchLifecycleState::NearExpired,
            BatchHealth::Expired => BatchLifecycleState::Expired,
            BatchHealth::Reserved => BatchLifecycleState::Reserved,
            BatchHealth::Blocked, BatchHealth::Quarantine => BatchLifecycleState::Quarantine,
            BatchHealth::Damaged => BatchLifecycleState::Damaged,
            BatchHealth::Destroyed => BatchLifecycleState::Destroyed,
            BatchHealth::Healthy, BatchHealth::Returned => BatchLifecycleState::Available,
        };
    }

    public function assertTransition(
        BatchLifecycleState $from,
        BatchLifecycleState $to
    ): void {
        if ($from === $to || in_array($to, $this->allowedFrom($from), true)) {
            return;
        }

        throw new DomainException("Invalid batch lifecycle transition: {$from->value} -> {$to->value}.");
    }

    /**
     * @param  list<BatchLifecycleState>  $steps
     */
    private function assertPlan(BatchLifecycleState $from, array $steps): void
    {
        foreach ($steps as $step) {
            $this->assertTransition($from, $step);
            $from = $step;
        }
    }

    /**
     * @return list<BatchLifecycleState>
     */
    private function allowedFrom(BatchLifecycleState $state): array
    {
        $postMutationStates = [
            BatchLifecycleState::Available,
            BatchLifecycleState::Reserved,
            BatchLifecycleState::Quarantine,
            BatchLifecycleState::Damaged,
            BatchLifecycleState::NearExpired,
            BatchLifecycleState::Expired,
            BatchLifecycleState::Destroyed,
            BatchLifecycleState::Archived,
        ];
        $safeStates = [
            BatchLifecycleState::Available,
            BatchLifecycleState::Reserved,
            BatchLifecycleState::Allocated,
            BatchLifecycleState::Picked,
            BatchLifecycleState::CustomerReturn,
            BatchLifecycleState::SupplierReturn,
            BatchLifecycleState::Quarantine,
            BatchLifecycleState::Damaged,
            BatchLifecycleState::NearExpired,
            BatchLifecycleState::Expired,
            BatchLifecycleState::Destroyed,
            BatchLifecycleState::Archived,
        ];

        return match ($state) {
            BatchLifecycleState::Created => [
                BatchLifecycleState::Ordered,
                BatchLifecycleState::Received,
                BatchLifecycleState::QualityCheck,
                ...$safeStates,
            ],
            BatchLifecycleState::Ordered => [
                BatchLifecycleState::Received,
                BatchLifecycleState::Archived,
            ],
            BatchLifecycleState::Received => [
                BatchLifecycleState::QualityCheck,
                BatchLifecycleState::Available,
                BatchLifecycleState::Quarantine,
                BatchLifecycleState::Damaged,
                BatchLifecycleState::Expired,
            ],
            BatchLifecycleState::QualityCheck => [
                BatchLifecycleState::Available,
                BatchLifecycleState::Quarantine,
                BatchLifecycleState::Damaged,
                BatchLifecycleState::NearExpired,
                BatchLifecycleState::Expired,
            ],
            BatchLifecycleState::Allocated => [
                BatchLifecycleState::Picked,
                ...$postMutationStates,
            ],
            BatchLifecycleState::Picked => [
                BatchLifecycleState::Sold,
                ...$postMutationStates,
            ],
            BatchLifecycleState::Sold => [
                BatchLifecycleState::CustomerReturn,
                ...$postMutationStates,
            ],
            BatchLifecycleState::CustomerReturn => [
                ...$postMutationStates,
            ],
            BatchLifecycleState::SupplierReturn => [
                ...$postMutationStates,
            ],
            BatchLifecycleState::Destroyed => [
                BatchLifecycleState::Archived,
                BatchLifecycleState::CustomerReturn,
                BatchLifecycleState::Received,
            ],
            BatchLifecycleState::Archived => [
                BatchLifecycleState::Received,
                BatchLifecycleState::Available,
                BatchLifecycleState::CustomerReturn,
            ],
            default => $safeStates,
        };
    }
}
