<?php

namespace App\Services\System;

use App\Enums\FinancialRecordType;
use App\Enums\StockMovementType;
use App\Models\AuditLog;
use App\Models\FinancialRecord;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\Master\AuditTrailService;
use App\Support\Audit\EnterpriseActor;
use App\Support\Audit\EnterpriseActorContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final readonly class SalesAuditReconciliationService
{
    public const EVENT = 'sales.audit_reconciled';

    public const REASON = 'Historical Audit Reconstruction';

    public function __construct(
        private AuditTrailService $auditTrail,
        private EnterpriseActorContext $actorContext
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function reconcile(bool $commit = false, ?int $limit = null): array
    {
        $limit = $limit !== null ? max(1, $limit) : null;
        $auditRowsBefore = AuditLog::query()->withoutGlobalScopes()->count();
        $businessFingerprintBefore = $this->businessFingerprint();
        $ids = $this->missingSalesQuery()
            ->orderBy('sales.id')
            ->when($limit !== null, fn (Builder $query): Builder => $query->limit($limit))
            ->pluck('sales.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $evidence = [];
        $failures = [];
        foreach (array_chunk($ids, 200) as $chunk) {
            foreach ($this->salesWithEvidence($chunk) as $saleEvidence) {
                $saleId = (int) $saleEvidence['sale_id'];
                $evidence[$saleId] = $saleEvidence;
                if ($saleEvidence['errors'] !== []) {
                    $failures[$saleId] = $saleEvidence['errors'];
                }
            }
        }

        $reconciled = 0;
        $skippedExisting = 0;
        if ($commit && $failures === [] && $ids !== []) {
            [$reconciled, $skippedExisting] = $this->commit($ids, $evidence);
        }

        $businessFingerprintAfter = $this->businessFingerprint();
        $missingAfter = $this->missingSalesQuery()->count();
        $duplicateReconciliations = AuditLog::query()
            ->withoutGlobalScopes()
            ->where('event', self::EVENT)
            ->where('auditable_type', Sale::class)
            ->select('auditable_id')
            ->groupBy('auditable_id')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();
        $businessUnchanged = hash_equals($businessFingerprintBefore['hash'], $businessFingerprintAfter['hash']);
        $complete = $commit && $missingAfter === 0;
        $status = $failures !== [] || ! $businessUnchanged || $duplicateReconciliations > 0
            ? 'FAIL'
            : ($commit && ! $complete ? 'PARTIAL' : 'PASS');

        return [
            'status' => $status,
            'mode' => $commit ? 'commit' : 'dry-run',
            'selected' => count($ids),
            'validated' => count($evidence) - count($failures),
            'reconciled' => $reconciled,
            'skipped_existing' => $skippedExisting,
            'failed' => count($failures),
            'failures' => $failures,
            'missing_after' => $missingAfter,
            'duplicate_reconciliations' => $duplicateReconciliations,
            'audit_rows_before' => $auditRowsBefore,
            'audit_rows_after' => AuditLog::query()->withoutGlobalScopes()->count(),
            'business_fingerprint_before' => $businessFingerprintBefore,
            'business_fingerprint_after' => $businessFingerprintAfter,
            'business_data_unchanged' => $businessUnchanged,
            'complete' => $complete,
        ];
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int, array<string, mixed>>  $validatedEvidence
     * @return array{0: int, 1: int}
     */
    private function commit(array $ids, array $validatedEvidence): array
    {
        return DB::transaction(function () use ($ids, $validatedEvidence): array {
            $sales = Sale::query()
                ->withoutGlobalScopes()
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            $alreadyAudited = AuditLog::query()
                ->withoutGlobalScopes()
                ->where('auditable_type', Sale::class)
                ->whereIn('auditable_id', $ids)
                ->pluck('auditable_id')
                ->map(fn ($id): int => (int) $id)
                ->all();
            $reconciled = 0;
            $skipped = 0;
            $actor = EnterpriseActor::system(
                'SYSTEM_RECONCILIATION',
                self::REASON,
                'historical-audit-reconciliation',
                ['release' => 'ERP-V21-006B-01']
            );

            return $this->actorContext->run($actor, function () use (
                $sales,
                $alreadyAudited,
                $validatedEvidence,
                &$reconciled,
                &$skipped
            ): array {
                foreach ($sales as $sale) {
                    if (in_array((int) $sale->id, $alreadyAudited, true)) {
                        $skipped++;

                        continue;
                    }

                    $currentEvidence = $this->evidence($sale);
                    $validated = $validatedEvidence[(int) $sale->id] ?? null;
                    if (! is_array($validated)
                        || $currentEvidence['errors'] !== []
                        || ! hash_equals((string) $validated['integrity_hash'], (string) $currentEvidence['integrity_hash'])) {
                        throw new RuntimeException("Sales audit reconciliation evidence changed for sale {$sale->id}.");
                    }

                    $this->auditTrail->record(
                        self::EVENT,
                        'reconciled',
                        null,
                        'sales',
                        $sale,
                        null,
                        [
                            'reconciliation' => [
                                'reason' => self::REASON,
                                'original_transaction_date' => $sale->sale_date?->toIso8601String(),
                                'original_created_at' => $sale->created_at?->toIso8601String(),
                                'original_cashier_id' => $sale->cashier_id,
                                'reconciled_at' => now()->toIso8601String(),
                                'evidence' => [
                                    'integrity_hash' => $currentEvidence['integrity_hash'],
                                    'sale_item_count' => $currentEvidence['sale_item_count'],
                                    'payment_count' => $currentEvidence['payment_count'],
                                    'financial_record_count' => $currentEvidence['financial_record_count'],
                                    'stock_movement_count' => $currentEvidence['stock_movement_count'],
                                    'financial_totals_match' => true,
                                    'inventory_quantity_matches' => true,
                                ],
                            ],
                        ],
                        'Historical Sales audit reconstructed transparently from verified transaction evidence.'
                    );
                    $reconciled++;
                }

                return [$reconciled, $skipped];
            });
        }, 3);
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function salesWithEvidence(array $ids): array
    {
        return Sale::query()
            ->withoutGlobalScopes()
            ->with(['items', 'payments'])
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->map(fn (Sale $sale): array => $this->evidence($sale))
            ->all();
    }

    /** @return array<string, mixed> */
    private function evidence(Sale $sale): array
    {
        $sale->loadMissing(['items', 'payments']);
        $financial = FinancialRecord::query()
            ->withoutGlobalScopes()
            ->where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->where('transaction_type', FinancialRecordType::SalePaid->value)
            ->orderBy('id')
            ->get();
        $movements = StockMovement::query()
            ->withoutGlobalScopes()
            ->where('reference_number', $sale->sale_number)
            ->where('movement_type', StockMovementType::Sale->value)
            ->orderBy('id')
            ->get();
        $itemSubtotal = round($sale->items->sum(fn ($item): float => (float) $item->quantity * (float) $item->unit_price), 2);
        $itemDiscount = round($sale->items->sum(fn ($item): float => (float) $item->discount_amount), 2);
        $itemTax = round($sale->items->sum(fn ($item): float => (float) $item->tax_amount), 2);
        $itemBaseQuantity = round($sale->items->sum(fn ($item): float => (float) ($item->base_quantity ?? $item->quantity)), 2);
        $movementQuantity = round(-$movements->sum(fn (StockMovement $movement): float => (float) $movement->quantity_change), 2);
        $errors = [];

        if (blank($sale->sale_number) || $sale->sale_date === null) {
            $errors[] = 'Sale number or original transaction date is missing.';
        }
        if ($sale->cashier_id === null || ! DB::table('users')->where('id', $sale->cashier_id)->exists()) {
            $errors[] = 'Original cashier reference is missing.';
        }
        if ($sale->items->isEmpty()) {
            $errors[] = 'Sale has no item evidence.';
        }
        if ($financial->count() !== 1) {
            $errors[] = 'Sale must have exactly one sale_paid financial record.';
        }
        if ($movements->isEmpty()) {
            $errors[] = 'Sale has no inventory movement evidence.';
        }
        if (! $this->sameMoney($itemSubtotal, (float) $sale->subtotal)) {
            $errors[] = 'Sale item subtotal does not match the Sales transaction.';
        }
        if (! $this->sameMoney($itemDiscount + (float) ($sale->promo_discount_amount ?? 0), (float) $sale->discount_total)) {
            $errors[] = 'Sale item and promotion discounts do not match the Sales transaction.';
        }
        if (! $this->sameMoney($itemTax, (float) $sale->tax_total)) {
            $errors[] = 'Sale item tax does not match the Sales transaction.';
        }
        if (! $this->sameMoney($itemBaseQuantity, $movementQuantity)) {
            $errors[] = 'Sale item base quantity does not match inventory movements.';
        }

        $financialRecord = $financial->first();
        if ($financialRecord instanceof FinancialRecord) {
            foreach (['subtotal', 'discount_total', 'tax_total', 'grand_total'] as $field) {
                if (! $this->sameMoney((float) $financialRecord->{$field}, (float) $sale->{$field})) {
                    $errors[] = "Financial {$field} does not match the Sales transaction.";
                }
            }
        }

        $integrityPayload = [
            'sale' => $sale->getRawOriginal(),
            'items' => $this->rawRows($sale->items),
            'payments' => $this->rawRows($sale->payments),
            'financial' => $this->rawRows($financial),
            'movements' => $this->rawRows($movements),
        ];

        return [
            'sale_id' => (int) $sale->id,
            'sale_number' => $sale->sale_number,
            'sale_item_count' => $sale->items->count(),
            'payment_count' => $sale->payments->count(),
            'financial_record_count' => $financial->count(),
            'stock_movement_count' => $movements->count(),
            'integrity_hash' => hash('sha256', json_encode(
                $integrityPayload,
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
            )),
            'errors' => $errors,
        ];
    }

    /**
     * @param  Collection<int, \Illuminate\Database\Eloquent\Model>  $models
     * @return list<array<string, mixed>>
     */
    private function rawRows(Collection $models): array
    {
        return $models
            ->sortBy(fn ($model) => $model->getKey())
            ->map(fn ($model): array => $model->getRawOriginal())
            ->values()
            ->all();
    }

    /** @return Builder<Sale> */
    private function missingSalesQuery(): Builder
    {
        return Sale::query()
            ->withoutGlobalScopes()
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('audit_logs')
                    ->whereColumn('audit_logs.auditable_id', 'sales.id')
                    ->where('audit_logs.auditable_type', Sale::class);
            });
    }

    /** @return array{hash: string, tables: array<string, array{count: int, hash: string}>} */
    private function businessFingerprint(): array
    {
        $tables = [];
        foreach (['sales', 'sale_items', 'sale_payments', 'financial_records', 'stock_movements'] as $table) {
            $context = hash_init('sha256');
            $count = 0;
            DB::table($table)->orderBy('id')->chunkById(500, function ($rows) use ($context, &$count): void {
                foreach ($rows as $row) {
                    hash_update($context, json_encode(
                        (array) $row,
                        JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
                    )."\n");
                    $count++;
                }
            });
            $tables[$table] = ['count' => $count, 'hash' => hash_final($context)];
        }

        return [
            'hash' => hash('sha256', json_encode($tables, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)),
            'tables' => $tables,
        ];
    }

    private function sameMoney(float $left, float $right): bool
    {
        return abs(round($left, 2) - round($right, 2)) < 0.01;
    }
}
