<?php

namespace App\Services\Policy;

use App\Services\Policy\Contracts\PolicyDecision;
use App\Services\Policy\Contracts\PolicyShadowComparison;
use Carbon\CarbonImmutable;

final class PolicyShadowComparator
{
    public function compare(PolicyDecision $legacy, PolicyDecision $enterprise): PolicyShadowComparison
    {
        $differences = [];
        $this->diff(
            $this->parityPayload($legacy),
            $this->parityPayload($enterprise),
            '',
            $differences
        );

        return new PolicyShadowComparison(
            matches: $differences === [],
            differences: $differences,
            comparedAt: CarbonImmutable::now()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function parityPayload(PolicyDecision $decision): array
    {
        $allocations = collect($decision->batchDecision['lines'] ?? [])
            ->flatMap(fn (array $line) => collect($line['allocations'] ?? [])->map(
                fn (array $allocation): array => [
                    'medicine_stock_id' => $allocation['medicine_stock_id'] ?? null,
                    'batch_number' => $allocation['batch_number'] ?? null,
                    'expired_at' => $allocation['expired_at'] ?? null,
                    'base_quantity' => round((float) ($allocation['base_quantity'] ?? 0), 2),
                ]
            ))
            ->sortBy(fn (array $allocation): string => implode('|', [
                $allocation['medicine_stock_id'] ?? 0,
                $allocation['batch_number'] ?? '',
                $allocation['expired_at'] ?? '',
                $allocation['base_quantity'],
            ]))
            ->values()
            ->all();

        return [
            'outcome' => $decision->outcome->value,
            'batch_allocations' => $allocations,
            'pricing' => [
                'subtotal' => round((float) ($decision->pricingDecision['subtotal'] ?? 0), 2),
                'item_discount_total' => round((float) ($decision->pricingDecision['item_discount_total'] ?? 0), 2),
                'promotion_discount' => round((float) (
                    $decision->pricingDecision['promotion']['discount']
                    ?? $decision->financialDecision['promotion_discount']
                    ?? 0
                ), 2),
                'tax_total' => round((float) ($decision->pricingDecision['tax_total'] ?? 0), 2),
                'grand_total' => round((float) (
                    $decision->pricingDecision['grand_total']
                    ?? $decision->financialDecision['grand_total']
                    ?? 0
                ), 2),
            ],
            'financial' => [
                'subtotal' => round((float) ($decision->financialDecision['subtotal'] ?? 0), 2),
                'discount_total' => round((float) ($decision->financialDecision['discount_total'] ?? 0), 2),
                'tax_total' => round((float) ($decision->financialDecision['tax_total'] ?? 0), 2),
                'grand_total' => round((float) ($decision->financialDecision['grand_total'] ?? 0), 2),
            ],
            'approval_required' => (bool) ($decision->approvalDecision['required'] ?? false),
        ];
    }

    /**
     * @param  list<array{path: string, legacy: mixed, enterprise: mixed}>  $differences
     */
    private function diff(mixed $legacy, mixed $enterprise, string $path, array &$differences): void
    {
        if (is_array($legacy) && is_array($enterprise)) {
            $keys = array_values(array_unique([...array_keys($legacy), ...array_keys($enterprise)]));
            foreach ($keys as $key) {
                $childPath = $path === '' ? (string) $key : $path.'.'.$key;
                $this->diff(
                    array_key_exists($key, $legacy) ? $legacy[$key] : null,
                    array_key_exists($key, $enterprise) ? $enterprise[$key] : null,
                    $childPath,
                    $differences
                );
            }

            return;
        }

        if ($legacy !== $enterprise) {
            $differences[] = [
                'path' => $path,
                'legacy' => $legacy,
                'enterprise' => $enterprise,
            ];
        }
    }
}
