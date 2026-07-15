<?php

namespace App\Services\Master;

use App\Enums\CreditNoteStatus;
use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SupplierDebtStatus;
use App\Models\CreditNote;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\ReturnOrder;
use App\Models\Supplier;
use App\Models\SupplierDebt;
use App\Models\User;
use App\Services\Foundation\CodeGeneratorService;
use App\Services\Foundation\PolicyEngine;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class SupplierService
{
    public function __construct(
        private readonly CodeGeneratorService $codeGenerator,
        private readonly PolicyEngine $policyEngine
    ) {}

    /**
     * @return Builder<Supplier>
     */
    public function query(?string $status = null, ?string $city = null): Builder
    {
        return Supplier::query()
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($city !== null && $city !== '', fn (Builder $query) => $query->where('city', 'like', "%{$city}%"))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Supplier
    {
        $this->authorizePermission($actor, 'suppliers.create');

        return Supplier::query()->create($this->supplierAttributes($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Supplier $supplier, array $data, User $actor): Supplier
    {
        $this->authorizePermission($actor, 'suppliers.edit');
        $supplier->fill($this->supplierAttributes($data, $supplier))->save();

        return $supplier;
    }

    public function delete(Supplier $supplier, User $actor): void
    {
        $this->authorizePermission($actor, 'suppliers.delete');
        $supplier->delete();
    }

    /**
     * Readonly procurement information assembled from existing transaction history.
     *
     * @param  Collection<int, Supplier>  $suppliers
     * @return array<int, array<string, mixed>>
     */
    public function procurementSnapshots(Collection $suppliers): array
    {
        $supplierIds = $suppliers->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if ($supplierIds === []) {
            return [];
        }

        $purchases = PurchaseOrder::query()
            ->whereIn('supplier_id', $supplierIds)
            ->get(['id', 'supplier_id', 'purchase_date', 'grand_total', 'status'])
            ->groupBy('supplier_id');
        $debts = SupplierDebt::query()
            ->whereIn('supplier_id', $supplierIds)
            ->get(['id', 'supplier_id', 'remaining_amount', 'status'])
            ->groupBy('supplier_id');
        $creditNotes = CreditNote::query()
            ->whereIn('supplier_id', $supplierIds)
            ->get(['id', 'supplier_id', 'status', 'expired_at'])
            ->groupBy('supplier_id');
        $returns = ReturnOrder::query()
            ->whereIn('supplier_id', $supplierIds)
            ->where('type', ReturnOrderType::Purchase->value)
            ->get(['id', 'supplier_id', 'subtotal', 'status'])
            ->groupBy('supplier_id');
        $receipts = GoodsReceipt::query()
            ->with('purchaseOrder:id,purchase_date')
            ->whereIn('supplier_id', $supplierIds)
            ->latest('receipt_date')
            ->latest('id')
            ->limit(5000)
            ->get(['id', 'purchase_order_id', 'supplier_id', 'receipt_date', 'verification_checklist', 'total_ordered_qty', 'total_previous_received_qty', 'total_received_qty'])
            ->groupBy('supplier_id');

        return $suppliers
            ->mapWithKeys(function (Supplier $supplier) use ($purchases, $debts, $creditNotes, $returns, $receipts): array {
                $supplierPurchases = $purchases->get($supplier->id, collect());
                $supplierDebts = $debts->get($supplier->id, collect());
                $supplierCredits = $creditNotes->get($supplier->id, collect());
                $supplierReturns = $returns->get($supplier->id, collect())
                    ->reject(fn (ReturnOrder $return): bool => $return->status === ReturnOrderStatus::Cancelled);
                $supplierReceipts = $receipts->get($supplier->id, collect());
                $receivedPurchases = $supplierPurchases
                    ->filter(fn (PurchaseOrder $purchase): bool => in_array($purchase->status->value, PurchaseStatus::receivedValues(), true));
                $activePurchases = $supplierPurchases
                    ->filter(fn (PurchaseOrder $purchase): bool => in_array($purchase->status, [
                        PurchaseStatus::Draft,
                        PurchaseStatus::Submitted,
                        PurchaseStatus::Approved,
                        PurchaseStatus::Ordered,
                        PurchaseStatus::PartiallyReceived,
                    ], true));
                $openDebts = $supplierDebts
                    ->filter(fn (SupplierDebt $debt): bool => in_array($debt->status, [
                        SupplierDebtStatus::Unpaid,
                        SupplierDebtStatus::Partial,
                        SupplierDebtStatus::Overdue,
                    ], true) && (float) $debt->remaining_amount > 0);
                $activeCredits = $supplierCredits
                    ->filter(fn (CreditNote $creditNote): bool => in_array($creditNote->status, [CreditNoteStatus::Active, CreditNoteStatus::Partial], true)
                        && ($creditNote->expired_at === null || $creditNote->expired_at->toDateString() >= now()->toDateString()));
                $leadTimes = $supplierReceipts
                    ->map(fn (GoodsReceipt $receipt): ?int => $receipt->purchaseOrder?->purchase_date && $receipt->receipt_date
                        ? max($receipt->purchaseOrder->purchase_date->diffInDays($receipt->receipt_date), 0)
                        : null)
                    ->filter(fn (?int $days): bool => $days !== null)
                    ->values();
                $deliveryStatuses = $supplierReceipts
                    ->map(fn (GoodsReceipt $receipt): string => $this->receiptDeliveryStatus($receipt));
                $accurateDeliveries = $deliveryStatuses->filter(fn (string $status): bool => $status === 'completed')->count();
                $deliveryAccuracy = $deliveryStatuses->isEmpty()
                    ? 0.0
                    : round(($accurateDeliveries / $deliveryStatuses->count()) * 100, 2);
                $purchaseValue = round((float) $receivedPurchases->sum('grand_total'), 2);
                $returnValue = round((float) $supplierReturns->sum('subtotal'), 2);
                $returnRate = $purchaseValue > 0 ? round(($returnValue / $purchaseValue) * 100, 2) : 0.0;
                $performance = $this->procurementPerformance(
                    $deliveryStatuses->isEmpty() ? min((float) ($supplier->priority_score ?? 0), 75) : $deliveryAccuracy,
                    $returnRate
                );
                $lastPurchase = $supplierPurchases
                    ->reject(fn (PurchaseOrder $purchase): bool => $purchase->status === PurchaseStatus::Cancelled)
                    ->sortByDesc('purchase_date')
                    ->first();
                $averageLeadTime = $leadTimes->isEmpty()
                    ? (float) ($supplier->lead_time_days ?? 0)
                    : round((float) $leadTimes->average(), 1);

                return [$supplier->id => [
                    'supplier_id' => $supplier->id,
                    'supplier_code' => $supplier->code,
                    'supplier_name' => $supplier->name,
                    'status' => $supplier->status?->value ?? (string) $supplier->getRawOriginal('status'),
                    'status_label' => $supplier->status?->label() ?? '-',
                    'last_purchase_date' => $lastPurchase?->purchase_date?->toDateString(),
                    'last_purchase_date_label' => date_id($lastPurchase?->purchase_date),
                    'active_purchase_orders' => $activePurchases->count(),
                    'outstanding_invoices' => $openDebts->count(),
                    'outstanding_amount' => round((float) $openDebts->sum('remaining_amount'), 2),
                    'outstanding_amount_label' => currency($openDebts->sum('remaining_amount')),
                    'active_credit_notes' => $activeCredits->count(),
                    'average_lead_time_days' => $averageLeadTime,
                    'average_lead_time_label' => number($averageLeadTime, 1).' hari',
                    'delivery_accuracy' => $deliveryAccuracy,
                    'delivery_accuracy_label' => $deliveryStatuses->isEmpty() ? '-' : number($deliveryAccuracy, 2).'%',
                    'supplier_returns' => $supplierReturns->count(),
                    'return_rate' => $returnRate,
                    'return_rate_label' => number($returnRate, 2).'%',
                    'rating' => $performance['rating'],
                    'rating_label' => $performance['rating_label'],
                    'performance_key' => $performance['key'],
                    'performance_label' => $performance['label'],
                    'purchase_count' => $supplierPurchases->count(),
                    'receipt_sample_count' => $supplierReceipts->count(),
                ]];
            })
            ->all();
    }

    /** @return array<string, mixed> */
    public function procurementSnapshot(Supplier $supplier): array
    {
        return $this->procurementSnapshots(collect([$supplier]))[$supplier->id] ?? [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function supplierAttributes(array $data, ?Supplier $supplier = null): array
    {
        return [
            'code' => $this->codeGenerator->resolve('supplier', $data['code'] ?? null, 'suppliers', 'code', $supplier?->id),
            'name' => $data['name'],
            'pic_name' => $data['pic_name'] ?? null,
            'phone' => $data['phone'] ?? null,
            'email' => $data['email'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'province' => $data['province'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
            'tax_number' => $data['tax_number'] ?? null,
            'is_pkp' => $data['is_pkp'] ?? $supplier?->is_pkp ?? $this->policyEngine->defaultSupplierIsPkp(),
            'default_tax_mode' => $data['default_tax_mode'] ?? $supplier?->default_tax_mode,
            'supports_expired_return' => $data['supports_expired_return'] ?? false,
            'return_expired_allowed' => $data['return_expired_allowed'] ?? false,
            'minimal_remaining_ed_days' => $data['minimal_remaining_ed_days'] ?? 0,
            'return_window_days' => $data['return_window_days'] ?? 0,
            'maximum_return_days' => $data['maximum_return_days'] ?? 0,
            'required_return_documents' => $data['required_return_documents'] ?? [],
            'special_return_note' => $data['special_return_note'] ?? null,
            'lead_time_days' => $data['lead_time_days'] ?? 0,
            'is_favorite' => $data['is_favorite'] ?? false,
            'priority_score' => $data['priority_score'] ?? 100,
            'payment_term_days' => $data['payment_term_days'] ?? 0,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
        ];
    }

    private function receiptDeliveryStatus(GoodsReceipt $receipt): string
    {
        $stored = (string) data_get($receipt->verification_checklist, 'delivery_exception_status', '');

        if ($stored !== '') {
            return $stored;
        }

        $ordered = round((float) $receipt->total_ordered_qty, 2);
        $received = round((float) $receipt->total_previous_received_qty + (float) $receipt->total_received_qty, 2);

        if ($received > $ordered + 0.000001) {
            return 'over_received';
        }

        if ($received + 0.000001 < $ordered) {
            return 'partial_receive';
        }

        return 'completed';
    }

    private function authorizePermission(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('User tidak memiliki izin untuk mengelola pemasok.');
        }
    }

    /** @return array{key: string, label: string, rating: float, rating_label: string} */
    private function procurementPerformance(float $baseScore, float $returnRate): array
    {
        $score = max(min($baseScore - min($returnRate * 2, 30), 100), 0);
        [$key, $label] = match (true) {
            $score >= 90 => ['very_good', 'Sangat Baik'],
            $score >= 75 => ['good', 'Baik'],
            $score >= 55 => ['attention', 'Perlu Perhatian'],
            default => ['low', 'Performa Rendah'],
        };
        $rating = round($score / 20, 1);

        return [
            'key' => $key,
            'label' => $label,
            'rating' => $rating,
            'rating_label' => number($rating, 1).' / 5',
        ];
    }
}
