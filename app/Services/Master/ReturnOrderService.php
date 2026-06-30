<?php

namespace App\Services\Master;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\StockMovementType;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnOrder;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnOrderService
{
    public function query(?string $type = null, ?string $status = null, ?string $branchId = null): Builder
    {
        return ReturnOrder::query()
            ->with(['branch:id,code,name', 'sale:id,sale_number', 'purchaseOrder:id,purchase_number', 'patient:id,patient_number,name', 'supplier:id,code,name', 'creator:id,name', 'approver:id,name'])
            ->withCount('items')
            ->when($type !== null && $type !== '', fn (Builder $query) => $query->where('type', $type))
            ->when($status !== null && $status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($branchId !== null && $branchId !== '', fn (Builder $query) => $query->where('branch_id', $branchId))
            ->latest('id');
    }

    public function create(array $data, User $actor): ReturnOrder
    {
        return DB::transaction(function () use ($data, $actor): ReturnOrder {
            $type = ReturnOrderType::from($data['type']);
            $reference = $type === ReturnOrderType::Sale
                ? Sale::query()->with('patient')->findOrFail($data['sale_id'])
                : PurchaseOrder::query()->with('supplier')->findOrFail($data['purchase_order_id']);

            $returnOrder = ReturnOrder::query()->create([
                'branch_id' => $reference->branch_id,
                'sale_id' => $type === ReturnOrderType::Sale ? $reference->id : null,
                'purchase_order_id' => $type === ReturnOrderType::Purchase ? $reference->id : null,
                'patient_id' => $type === ReturnOrderType::Sale ? $reference->patient_id : null,
                'supplier_id' => $type === ReturnOrderType::Purchase ? $reference->supplier_id : null,
                'created_by' => $actor->id,
                'return_number' => $data['return_number'],
                'type' => $type,
                'return_date' => $data['return_date'],
                'status' => ReturnOrderStatus::Pending,
                'notes' => $data['notes'] ?? null,
            ]);

            $subtotal = 0.0;
            foreach ($data['items'] as $item) {
                $source = $type === ReturnOrderType::Sale
                    ? SaleItem::query()->findOrFail($item['sale_item_id'])
                    : PurchaseOrderItem::query()->findOrFail($item['purchase_order_item_id']);

                if ($type === ReturnOrderType::Sale && (int) $source->sale_id !== (int) $reference->id) {
                    throw ValidationException::withMessages(['items' => 'Item retur penjualan tidak sesuai dengan nomor penjualan.']);
                }

                if ($type === ReturnOrderType::Purchase && (int) $source->purchase_order_id !== (int) $reference->id) {
                    throw ValidationException::withMessages(['items' => 'Item retur pembelian tidak sesuai dengan nomor pembelian.']);
                }

                $quantity = round((float) $item['quantity'], 2);
                $maxQuantity = $type === ReturnOrderType::Sale ? (float) $source->quantity : (float) $source->received_quantity;
                if ($quantity > $maxQuantity) {
                    throw ValidationException::withMessages([
                        'items' => 'Qty retur tidak boleh melebihi qty transaksi sumber.',
                    ]);
                }

                $unitPrice = (float) $source->unit_price;
                $lineTotal = round($quantity * $unitPrice, 2);
                $subtotal += $lineTotal;

                $returnOrder->items()->create([
                    'sale_item_id' => $type === ReturnOrderType::Sale ? $source->id : null,
                    'purchase_order_item_id' => $type === ReturnOrderType::Purchase ? $source->id : null,
                    'medicine_id' => $source->medicine_id,
                    'medicine_stock_id' => $source->medicine_stock_id,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                    'reason' => $item['reason'] ?? null,
                ]);
            }

            $returnOrder->fill(['subtotal' => round($subtotal, 2)])->save();

            return $returnOrder->load(['branch', 'sale', 'purchaseOrder', 'patient', 'supplier', 'creator', 'approver', 'items.medicine', 'items.stock']);
        });
    }

    public function approve(ReturnOrder $returnOrder, User $actor, ?string $notes = null): ReturnOrder
    {
        if (! $returnOrder->isPending()) {
            throw ValidationException::withMessages(['status' => 'Retur sudah diproses.']);
        }

        return DB::transaction(function () use ($returnOrder, $actor, $notes): ReturnOrder {
            $returnOrder = ReturnOrder::query()->with('items')->lockForUpdate()->findOrFail($returnOrder->id);

            foreach ($returnOrder->items as $item) {
                $stock = $item->medicine_stock_id
                    ? MedicineStock::query()->lockForUpdate()->findOrFail($item->medicine_stock_id)
                    : null;

                if ($stock === null) {
                    throw ValidationException::withMessages(['items' => 'Stok sumber retur tidak ditemukan.']);
                }

                $before = (float) $stock->quantity;
                $change = $returnOrder->type === ReturnOrderType::Sale ? (float) $item->quantity : -(float) $item->quantity;
                $after = round($before + $change, 2);

                if ($after < 0) {
                    throw ValidationException::withMessages(['items' => 'Stok tidak mencukupi untuk retur pembelian.']);
                }

                $stock->fill(['quantity' => $after])->save();
                $this->movement($stock, $returnOrder, $actor, $before, $change, $after, $item->reason);
            }

            $returnOrder->fill([
                'status' => ReturnOrderStatus::Approved,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            return $returnOrder->load(['branch', 'sale', 'purchaseOrder', 'patient', 'supplier', 'creator', 'approver', 'items.medicine', 'items.stock']);
        });
    }

    public function reject(ReturnOrder $returnOrder, User $actor, ?string $notes = null): ReturnOrder
    {
        if (! $returnOrder->isPending()) {
            throw ValidationException::withMessages(['status' => 'Retur sudah diproses.']);
        }

        $returnOrder->fill([
            'status' => ReturnOrderStatus::Rejected,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'approval_notes' => $notes,
        ])->save();

        return $returnOrder->load(['branch', 'sale', 'purchaseOrder', 'patient', 'supplier', 'creator', 'approver', 'items.medicine', 'items.stock']);
    }

    public function cancel(ReturnOrder $returnOrder): void
    {
        if (! $returnOrder->isPending()) {
            throw ValidationException::withMessages(['status' => 'Hanya retur pending yang bisa dibatalkan.']);
        }

        $returnOrder->fill(['status' => ReturnOrderStatus::Cancelled])->save();
        $returnOrder->delete();
    }

    private function movement(MedicineStock $stock, ReturnOrder $returnOrder, User $actor, float $before, float $change, float $after, ?string $notes): StockMovement
    {
        return StockMovement::query()->create([
            'branch_id' => $stock->branch_id,
            'medicine_id' => $stock->medicine_id,
            'medicine_stock_id' => $stock->id,
            'created_by' => $actor->id,
            'movement_type' => $returnOrder->type === ReturnOrderType::Sale ? StockMovementType::SaleReturn : StockMovementType::PurchaseReturn,
            'reference_number' => $returnOrder->return_number,
            'batch_number' => $stock->batch_number,
            'expired_at' => $stock->expired_at,
            'quantity_before' => $before,
            'quantity_change' => $change,
            'quantity_after' => $after,
            'movement_at' => now(),
            'notes' => $notes,
        ]);
    }
}
