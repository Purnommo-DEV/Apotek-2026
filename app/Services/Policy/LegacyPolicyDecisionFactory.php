<?php

namespace App\Services\Policy;

use App\Enums\PolicyDecisionState;
use App\Enums\PolicyEvaluationResult;
use App\Models\Sale;
use App\Services\Policy\Contracts\PolicyContext;
use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Contracts\PolicyEvaluationRequest;
use App\Services\Policy\Contracts\PolicyVersion;
use App\Services\Policy\Support\PolicyPayloadHasher;
use Carbon\CarbonImmutable;

final class LegacyPolicyDecisionFactory
{
    public function fromSale(Sale $sale, PolicyEvaluationRequest $request): PolicyDecision
    {
        $sale->loadMissing('items');
        $context = PolicyContext::fromRequest($request);
        $versions = collect([
            'eligibility',
            'inventory',
            'batch',
            'pricing',
            'promotion',
            'approval',
            'financial',
        ])->map(fn (string $domain): array => PolicyVersion::compatibility($domain)->toArray())->all();
        $allocations = $sale->items->values()->map(fn ($item, int $index): array => [
            'line_id' => 'sale-item-'.($item->id ?? $index),
            'medicine_id' => (int) $item->medicine_id,
            'strategy' => 'explicit_source',
            'requested_base_quantity' => round((float) $item->base_quantity, 2),
            'allocated_base_quantity' => round((float) $item->base_quantity, 2),
            'shortage' => 0.0,
            'allocations' => [[
                'medicine_stock_id' => $item->medicine_stock_id !== null ? (int) $item->medicine_stock_id : null,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at?->toDateString(),
                'base_quantity' => round((float) $item->base_quantity, 2),
                'synthetic' => $item->batch_number === 'STOCK-MINUS',
            ]],
        ])->all();
        $pricedLines = $sale->items->values()->map(fn ($item, int $index): array => [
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
            'subtotal' => round((float) $item->quantity * (float) $item->unit_price, 2),
            'discount_amount' => round((float) $item->discount_amount, 2),
            'tax_base' => round((float) $item->tax_base, 2),
            'tax_percent' => round((float) $item->tax_percent, 2),
            'tax_mode' => $item->tax_mode,
            'tax_amount' => round((float) $item->tax_amount, 2),
            'line_total' => round((float) $item->line_total, 2),
        ])->all();
        $itemDiscount = max(round((float) $sale->discount_total - (float) $sale->promo_discount_amount, 2), 0);
        $policySetHash = PolicyPayloadHasher::hash(['versions' => $versions]);
        $decision = new PolicyDecision(
            schemaVersion: $request->schemaVersion,
            decisionId: 'LEGACY-SALE-'.$sale->id,
            requestId: $request->requestId,
            correlationId: $request->correlationId,
            idempotencyKey: $request->idempotencyKey,
            mode: $request->mode,
            state: PolicyDecisionState::NonCommittable,
            outcome: PolicyEvaluationResult::Allowed,
            evaluatedAt: CarbonImmutable::now(),
            validUntil: null,
            scope: $request->scope,
            contextHash: $context->contextHash,
            factFingerprint: $context->factFingerprint,
            policySetHash: $policySetHash,
            snapshotHash: null,
            policyVersions: $versions,
            eligibility: ['result' => PolicyEvaluationResult::Allowed->value],
            restrictions: [],
            warnings: [],
            batchDecision: ['strategy' => 'erp_v2_source_snapshot', 'lines' => $allocations],
            pricingDecision: [
                'lines' => $pricedLines,
                'subtotal' => round((float) $sale->subtotal, 2),
                'item_discount_total' => $itemDiscount,
                'promotion' => [
                    'promotion_id' => $sale->promotion_id,
                    'discount' => round((float) $sale->promo_discount_amount, 2),
                ],
                'tax_total' => round((float) $sale->tax_total, 2),
                'grand_total' => round((float) $sale->grand_total, 2),
            ],
            inventoryDecision: [
                'source' => 'erp_v2_stock_movements',
                'mutation_performed' => true,
            ],
            financialDecision: [
                'currency' => 'IDR',
                'subtotal' => round((float) $sale->subtotal, 2),
                'item_discount' => $itemDiscount,
                'promotion_discount' => round((float) $sale->promo_discount_amount, 2),
                'discount_total' => round((float) $sale->discount_total, 2),
                'tax_total' => round((float) $sale->tax_total, 2),
                'grand_total' => round((float) $sale->grand_total, 2),
                'posting_performed' => true,
            ],
            approvalDecision: ['required' => false],
            explanation: [
                'intent' => 'sale',
                'source' => 'erp_v2_transaction_snapshot',
                'reevaluated' => false,
            ]
        );

        return $decision->withSnapshotHash(PolicyPayloadHasher::hash([
            'decision' => $decision->toArray(),
        ]));
    }
}
