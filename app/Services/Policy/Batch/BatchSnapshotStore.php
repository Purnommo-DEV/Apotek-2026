<?php

namespace App\Services\Policy\Batch;

use App\Enums\BatchHealth;
use App\Enums\BatchLifecycleState;
use App\Models\BatchLifecycleSnapshot as BatchLifecycleSnapshotModel;
use App\Models\MedicineStock;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Policy\Batch\Contracts\BatchIdentity;
use App\Services\Policy\Batch\Contracts\BatchLifecycleEvent;
use App\Services\Policy\Batch\Contracts\BatchSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class BatchSnapshotStore
{
    /**
     * @param  array<string, float>  $quantities
     * @param  array<string, mixed>  $price
     * @param  array<string, mixed>  $policy
     * @param  array<string, mixed>  $pricing
     * @param  array<string, mixed>  $lifecycle
     * @param  list<array<string, mixed>>  $risks
     * @param  array<string, mixed>  $traceability
     */
    public function commit(
        MedicineStock $stock,
        ?StockMovement $movement,
        User $actor,
        BatchIdentity $identity,
        BatchLifecycleState $state,
        BatchHealth $health,
        array $quantities,
        array $price,
        array $policy,
        array $pricing,
        array $lifecycle,
        array $risks,
        array $traceability,
        BatchLifecycleEvent $event
    ): ?BatchSnapshot {
        if (! $this->ready()) {
            return null;
        }

        return DB::transaction(function () use (
            $stock,
            $movement,
            $actor,
            $identity,
            $state,
            $health,
            $quantities,
            $price,
            $policy,
            $pricing,
            $lifecycle,
            $risks,
            $traceability,
            $event
        ): BatchSnapshot {
            $lockedStock = MedicineStock::query()
                ->withoutGlobalScopes()
                ->lockForUpdate()
                ->findOrFail($stock->id);
            if (! hash_equals((string) $lockedStock->stock_identity, $identity->stockIdentity)) {
                throw new RuntimeException('Batch snapshot stock identity mismatch.');
            }

            $existing = BatchLifecycleSnapshotModel::query()
                ->withoutGlobalScopes()
                ->where('event_key', $event->eventKey)
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                return BatchSnapshot::fromArray((array) $existing->payload);
            }

            // A locking read bypasses a stale REPEATABLE READ snapshot after
            // this transaction waited for the canonical stock row lock.
            $latestSequence = BatchLifecycleSnapshotModel::query()
                ->withoutGlobalScopes()
                ->where('medicine_stock_id', $stock->id)
                ->orderByDesc('sequence')
                ->lockForUpdate()
                ->value('sequence');
            $sequence = (int) $latestSequence + 1;
            $snapshot = BatchSnapshot::capture(
                sequence: $sequence,
                identity: $identity,
                state: $state,
                health: $health,
                quantities: $quantities,
                price: $price,
                policy: $policy,
                pricing: $pricing,
                lifecycle: $lifecycle,
                risks: $risks,
                traceability: $traceability,
                event: $event
            );
            BatchLifecycleSnapshotModel::query()->create([
                'medicine_stock_id' => $stock->id,
                'stock_movement_id' => $movement?->id,
                'actor_id' => $actor->id,
                'stock_identity' => $identity->stockIdentity,
                'snapshot_uid' => $snapshot->snapshotUid,
                'sequence' => $snapshot->sequence,
                'state' => $snapshot->state,
                'health' => $snapshot->health,
                'event_key' => $event->eventKey,
                'event_type' => $event->eventType,
                'module' => $event->module,
                'reference_type' => $event->reference['model_type'] ?? null,
                'reference_id' => $event->reference['id'] ?? null,
                'reference_number' => $event->reference['number'] ?? null,
                'reason' => $event->reason,
                'payload' => $snapshot->toArray(),
                'integrity_hash' => $snapshot->integrityHash(),
                'occurred_at' => $event->occurredAt,
                'created_at' => now(),
            ]);

            return $snapshot;
        });
    }

    public function latest(MedicineStock $stock): ?BatchSnapshot
    {
        if (! $this->ready()) {
            return null;
        }

        $query = BatchLifecycleSnapshotModel::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->latest('sequence');

        if (DB::transactionLevel() > 0) {
            $query->lockForUpdate();
        }

        $model = $query->first();

        return $model === null ? null : $this->restore($model);
    }

    public function recorded(StockMovement $movement): bool
    {
        return $this->ready() && BatchLifecycleSnapshotModel::query()
            ->withoutGlobalScopes()
            ->where('stock_movement_id', $movement->id)
            ->exists();
    }

    /**
     * @return list<BatchSnapshot>
     */
    public function all(MedicineStock $stock): array
    {
        if (! $this->ready()) {
            return [];
        }

        return BatchLifecycleSnapshotModel::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->orderBy('sequence')
            ->get()
            ->map(fn (BatchLifecycleSnapshotModel $model): BatchSnapshot => $this->restore($model))
            ->all();
    }

    public function at(MedicineStock $stock, CarbonImmutable|string $at): ?BatchSnapshot
    {
        if (! $this->ready()) {
            return null;
        }

        $at = $at instanceof CarbonImmutable ? $at : CarbonImmutable::parse($at);
        $model = BatchLifecycleSnapshotModel::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->where('occurred_at', '<=', $at)
            ->latest('occurred_at')
            ->latest('sequence')
            ->first();

        return $model === null ? null : $this->restore($model);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function replay(MedicineStock $stock, CarbonImmutable|string $at): ?array
    {
        return $this->at($stock, $at)?->replay();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function timeline(MedicineStock $stock): array
    {
        return array_map(
            static fn (BatchSnapshot $snapshot): array => [
                'snapshot_uid' => $snapshot->snapshotUid,
                'sequence' => $snapshot->sequence,
                'state' => $snapshot->state->value,
                'health' => $snapshot->health->value,
                'event' => $snapshot->event->toArray(),
                'integrity_hash' => $snapshot->integrityHash(),
            ],
            $this->all($stock)
        );
    }

    public function ready(): bool
    {
        try {
            return Schema::hasTable('batch_lifecycle_snapshots');
        } catch (\Throwable) {
            return false;
        }
    }

    private function restore(BatchLifecycleSnapshotModel $model): BatchSnapshot
    {
        $snapshot = BatchSnapshot::fromArray((array) $model->payload);
        if (! $snapshot->verify()
            || ! hash_equals($snapshot->integrityHash(), (string) $model->integrity_hash)
            || ! hash_equals($snapshot->snapshotUid, (string) $model->snapshot_uid)) {
            throw new RuntimeException('Persisted batch lifecycle snapshot integrity verification failed.');
        }

        return $snapshot;
    }
}
