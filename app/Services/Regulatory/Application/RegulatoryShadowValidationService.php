<?php

namespace App\Services\Regulatory\Application;

use App\Models\PurchaseOrder;
use App\Services\Regulatory\Infrastructure\PurchaseOrderSnapshotProvider;
use App\Services\Regulatory\Support\RegulatoryPayloadHasher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final readonly class RegulatoryShadowValidationService
{
    public function __construct(
        private RegulatoryOperationContextFactory $contextFactory,
        private RegulatoryShadowService $shadowService
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function validate(
        bool $persist,
        ?int $limit = null,
        ?int $purchaseOrderId = null
    ): array {
        $before = $this->businessFingerprint();
        $query = PurchaseOrder::query()
            ->withoutGlobalScopes()
            ->whereIn('status', config('regulatory.eligible_purchase_statuses', []))
            ->when($purchaseOrderId !== null, fn (Builder $builder): Builder => $builder->whereKey($purchaseOrderId))
            ->oldest('id');
        if ($limit !== null) {
            $query->limit(max(1, $limit));
        }

        $counts = ['match' => 0, 'mismatch' => 0, 'blocked' => 0, 'error' => 0];
        $failures = [];
        foreach ($query->get(['id', 'updated_at']) as $purchaseOrder) {
            try {
                $context = $this->contextFactory->make(
                    mode: 'shadow',
                    intent: PurchaseOrderSnapshotProvider::INTENT,
                    idempotencyKey: implode(':', [
                        'regulatory-shadow',
                        $purchaseOrder->id,
                        $purchaseOrder->updated_at?->format('YmdHis.u') ?? 'unknown',
                    ]),
                    options: [
                        'trusted_system_operation' => true,
                        'persist' => $persist,
                        'persist_shadow' => $persist,
                    ]
                );
                $result = $this->shadowService->comparePurchaseOrder((int) $purchaseOrder->id, $context);
                $counts[$result->status]++;
            } catch (Throwable $exception) {
                $counts['error']++;
                $failures[] = [
                    'purchase_order_id' => (int) $purchaseOrder->id,
                    'exception' => $exception::class,
                    'message' => $exception->getMessage(),
                ];
            }
        }

        $after = $this->businessFingerprint();
        $businessUnchanged = hash_equals($before['hash'], $after['hash']);

        return [
            'status' => $counts['error'] === 0 && $businessUnchanged ? 'PASS' : 'FAIL',
            'authoritative' => false,
            'persisted' => $persist,
            'processed' => array_sum($counts),
            'match' => $counts['match'],
            'mismatch' => $counts['mismatch'],
            'blocked' => $counts['blocked'],
            'error' => $counts['error'],
            'parity_complete' => $counts['mismatch'] === 0 && $counts['blocked'] === 0 && $counts['error'] === 0,
            'business_data_unchanged' => $businessUnchanged,
            'business_fingerprint_before' => $before,
            'business_fingerprint_after' => $after,
            'failures' => $failures,
        ];
    }

    /**
     * @return array{hash: string, facts: array<string, mixed>}
     */
    private function businessFingerprint(): array
    {
        $facts = [];
        foreach ([
            'purchase_orders' => ['grand_total', 'paid_amount'],
            'purchase_order_items' => ['quantity', 'received_quantity', 'line_total'],
            'medicine_stocks' => ['quantity'],
            'stock_movements' => ['quantity'],
            'financial_records' => ['grand_total', 'paid_amount', 'outstanding_amount', 'inventory_amount'],
            'document_registries' => ['print_count'],
            'document_number_sequences' => ['last_number'],
        ] as $table => $sumColumns) {
            if (! Schema::hasTable($table)) {
                $facts[$table] = ['exists' => false];

                continue;
            }

            $row = DB::table($table)
                ->selectRaw('COUNT(*) AS row_count')
                ->selectRaw('MAX(updated_at) AS max_updated_at');
            foreach ($sumColumns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    $row->selectRaw("COALESCE(SUM({$column}), 0) AS sum_{$column}");
                }
            }
            $facts[$table] = (array) $row->first();
        }

        return [
            'hash' => RegulatoryPayloadHasher::hash($facts),
            'facts' => $facts,
        ];
    }
}
