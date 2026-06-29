<?php

namespace App\Services\Master;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    /**
     * @return Builder<PurchaseOrder>
     */
    public function query(?string $status = null, ?string $branchId = null, ?string $supplierId = null): Builder
    {
        return PurchaseOrder::query()
            ->with(['branch:id,code,name', 'supplier:id,code,name', 'creator:id,name,email', 'receiver:id,name,email'])
            ->withCount('items')
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->when($supplierId !== null && $supplierId !== '', fn (Builder $query) => $query->where('supplier_id', $supplierId))
            ->latest('id');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $actor): PurchaseOrder {
            $totals = $this->totals($data['items']);

            $purchase = PurchaseOrder::query()->create([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'created_by' => $actor->id,
                'purchase_number' => $data['purchase_number'],
                'purchase_date' => $data['purchase_date'],
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'grand_total' => $totals['grand_total'],
                'status' => PurchaseStatus::Draft,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->syncItems($purchase, $data['items']);

            return $purchase->load(['branch', 'supplier', 'creator', 'receiver', 'items.medicine.unit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PurchaseOrder $purchase, array $data): PurchaseOrder
    {
        if (! $purchase->isDraft()) {
            throw ValidationException::withMessages([
                'purchase_number' => 'Pembelian hanya bisa diperbarui saat status draft.',
            ]);
        }

        return DB::transaction(function () use ($purchase, $data): PurchaseOrder {
            $totals = $this->totals($data['items']);

            $purchase->fill([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'purchase_number' => $data['purchase_number'],
                'purchase_date' => $data['purchase_date'],
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'grand_total' => $totals['grand_total'],
                'notes' => $data['notes'] ?? null,
            ])->save();

            $purchase->items()->delete();
            $this->syncItems($purchase, $data['items']);

            return $purchase->load(['branch', 'supplier', 'creator', 'receiver', 'items.medicine.unit']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function receive(PurchaseOrder $purchase, array $data, User $actor): PurchaseOrder
    {
        if (! $purchase->isDraft()) {
            throw ValidationException::withMessages([
                'notes' => 'Pembelian hanya bisa diterima dari status draft.',
            ]);
        }

        return DB::transaction(function () use ($purchase, $data, $actor): PurchaseOrder {
            $purchase->load('items');

            foreach ($purchase->items as $item) {
                $stock = $this->receiveItem($purchase, $item, $actor, $data['notes'] ?? null);

                $item->fill([
                    'medicine_stock_id' => $stock->id,
                    'received_quantity' => $item->quantity,
                ])->save();
            }

            $purchase->fill([
                'received_by' => $actor->id,
                'received_at' => now(),
                'status' => PurchaseStatus::Received,
                'notes' => $data['notes'] ?? $purchase->notes,
            ])->save();

            return $purchase->load(['branch', 'supplier', 'creator', 'receiver', 'items.medicine.unit', 'items.stock']);
        });
    }

    public function cancel(PurchaseOrder $purchase): void
    {
        if (! $purchase->isDraft()) {
            throw ValidationException::withMessages([
                'purchase_number' => 'Pembelian hanya bisa dibatalkan saat status draft.',
            ]);
        }

        $purchase->fill([
            'status' => PurchaseStatus::Cancelled,
        ])->save();

        $purchase->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(PurchaseOrder $purchase, array $items): void
    {
        foreach ($items as $item) {
            $line = $this->calculateLine($item);

            $purchase->items()->create([
                'medicine_id' => $item['medicine_id'],
                'batch_number' => $item['batch_number'],
                'expired_at' => $item['expired_at'],
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'discount_percent' => $item['discount_percent'] ?? 0,
                'discount_amount' => $line['discount_amount'],
                'tax_percent' => $item['tax_percent'] ?? 0,
                'tax_amount' => $line['tax_amount'],
                'line_total' => $line['line_total'],
                'notes' => $item['notes'] ?? null,
            ]);
        }
    }

    private function receiveItem(PurchaseOrder $purchase, PurchaseOrderItem $item, User $actor, ?string $notes): MedicineStock
    {
        $stock = MedicineStock::query()
            ->where('branch_id', $purchase->branch_id)
            ->where('medicine_id', $item->medicine_id)
            ->where('batch_number', $item->batch_number)
            ->whereDate('expired_at', $item->expired_at)
            ->lockForUpdate()
            ->first();

        if ($stock === null) {
            $stock = MedicineStock::query()->create([
                'branch_id' => $purchase->branch_id,
                'medicine_id' => $item->medicine_id,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at,
                'received_at' => $purchase->received_at?->toDateString() ?? now()->toDateString(),
                'quantity' => 0,
            ]);
        }

        $before = (float) $stock->quantity;
        $change = (float) $item->quantity;
        $after = $before + $change;

        $stock->fill([
            'received_at' => $purchase->received_at?->toDateString() ?? now()->toDateString(),
            'quantity' => $after,
        ])->save();

        StockMovement::query()->create([
            'branch_id' => $purchase->branch_id,
            'medicine_id' => $item->medicine_id,
            'medicine_stock_id' => $stock->id,
            'created_by' => $actor->id,
            'movement_type' => StockMovementType::Purchase,
            'reference_number' => $purchase->purchase_number,
            'batch_number' => $item->batch_number,
            'expired_at' => $item->expired_at,
            'quantity_before' => $before,
            'quantity_change' => $change,
            'quantity_after' => $after,
            'movement_at' => now(),
            'notes' => $notes,
        ]);

        return $stock;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, float>
     */
    private function totals(array $items): array
    {
        return collect($items)->reduce(function (array $carry, array $item): array {
            $line = $this->calculateLine($item);

            $carry['subtotal'] += $line['subtotal'];
            $carry['discount_total'] += $line['discount_amount'];
            $carry['tax_total'] += $line['tax_amount'];
            $carry['grand_total'] += $line['line_total'];

            return $carry;
        }, [
            'subtotal' => 0.0,
            'discount_total' => 0.0,
            'tax_total' => 0.0,
            'grand_total' => 0.0,
        ]);
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, float>
     */
    private function calculateLine(array $item): array
    {
        $quantity = (float) $item['quantity'];
        $unitPrice = (float) $item['unit_price'];
        $discountPercent = (float) ($item['discount_percent'] ?? 0);
        $taxPercent = (float) ($item['tax_percent'] ?? 0);
        $subtotal = $quantity * $unitPrice;
        $discountAmount = $subtotal * ($discountPercent / 100);
        $taxable = $subtotal - $discountAmount;
        $taxAmount = $taxable * ($taxPercent / 100);

        return [
            'subtotal' => round($subtotal, 2),
            'discount_amount' => round($discountAmount, 2),
            'tax_amount' => round($taxAmount, 2),
            'line_total' => round($taxable + $taxAmount, 2),
        ];
    }
}
