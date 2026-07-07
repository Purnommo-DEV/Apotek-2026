<?php

namespace App\Services\Master;

use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\TaxEngine;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnOrderService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly FinancialRecordingService $financialRecordingService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly TaxEngine $taxEngine
    ) {}

    public function query(?string $type = null, ?string $status = null, ?string $branchId = null): Builder
    {
        return ReturnOrder::query()
            ->with(['branch:id,code,name', 'sale:id,sale_number', 'exchangeSale:id,sale_number', 'purchaseOrder:id,purchase_number', 'patient:id,patient_number,name', 'supplier:id,code,name', 'creator:id,name', 'approver:id,name'])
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
            $exchangeSale = $type === ReturnOrderType::Sale
                ? $this->exchangeSale($reference, $data['exchange_sale_id'] ?? null)
                : null;

            $returnOrder = ReturnOrder::query()->create([
                'branch_id' => $reference->branch_id,
                'sale_id' => $type === ReturnOrderType::Sale ? $reference->id : null,
                'exchange_sale_id' => $exchangeSale?->id,
                'purchase_order_id' => $type === ReturnOrderType::Purchase ? $reference->id : null,
                'patient_id' => $type === ReturnOrderType::Sale ? $reference->patient_id : null,
                'supplier_id' => $type === ReturnOrderType::Purchase ? $reference->supplier_id : null,
                'created_by' => $actor->id,
                'return_number' => $this->documentNumberService->resolve(
                    $type === ReturnOrderType::Sale ? 'sale-return' : 'purchase-return',
                    $data['return_number'] ?? null,
                    'return_orders',
                    'return_number',
                    null,
                    Carbon::parse($data['return_date'])
                ),
                'type' => $type,
                'return_date' => $data['return_date'],
                'status' => ReturnOrderStatus::Pending,
                'notes' => $data['notes'] ?? null,
            ]);

            $subtotal = 0.0;
            $requestedBySource = [];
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
                $sourceKey = $type->value.':'.$source->id;
                $sourceQuantity = $type === ReturnOrderType::Sale ? (float) $source->quantity : (float) $source->received_quantity;
                $alreadyReturned = $this->returnedQuantity($type, (int) $source->id) + (float) ($requestedBySource[$sourceKey] ?? 0);
                $maxQuantity = max(round($sourceQuantity - $alreadyReturned, 2), 0);

                if ($quantity > $maxQuantity) {
                    throw ValidationException::withMessages([
                        'items' => 'Qty retur tidak boleh melebihi sisa qty yang dapat diretur. Maksimum saat ini '.$maxQuantity.'.',
                    ]);
                }

                $requestedBySource[$sourceKey] = round((float) ($requestedBySource[$sourceKey] ?? 0) + $quantity, 2);

                $unitPrice = (float) $source->unit_price;
                $conversionFactor = (float) ($source->conversion_factor ?? 1);
                $baseQuantity = round($quantity * $conversionFactor, 2);
                $taxSnapshot = $this->taxEngine->prorateSnapshot(
                    $quantity,
                    $sourceQuantity,
                    (float) ($source->discount_amount ?? 0),
                    (float) ($source->tax_base ?? max(((float) $source->line_total) - ((float) ($source->tax_amount ?? 0)), 0)),
                    (float) ($source->tax_percent ?? 0),
                    (string) ($source->tax_mode ?? 'none'),
                    (float) ($source->tax_amount ?? 0),
                    (float) $source->line_total
                );
                $subtotal += $taxSnapshot['line_total'];

                $returnOrder->items()->create([
                    'sale_item_id' => $type === ReturnOrderType::Sale ? $source->id : null,
                    'purchase_order_item_id' => $type === ReturnOrderType::Purchase ? $source->id : null,
                    'medicine_id' => $source->medicine_id,
                    'unit_id' => $source->unit_id,
                    'medicine_stock_id' => $source->medicine_stock_id,
                    'quantity' => $quantity,
                    'conversion_factor' => $conversionFactor,
                    'base_quantity' => $baseQuantity,
                    'unit_price' => $unitPrice,
                    'discount_amount' => $taxSnapshot['discount_amount'],
                    'tax_base' => $taxSnapshot['tax_base'],
                    'tax_percent' => $taxSnapshot['tax_percent'],
                    'tax_mode' => $taxSnapshot['tax_mode'],
                    'tax_amount' => $taxSnapshot['tax_amount'],
                    'line_total' => $taxSnapshot['line_total'],
                    'reason' => $item['reason'] ?? null,
                ]);
            }

            $returnOrder->fill(['subtotal' => round($subtotal, 2)])->save();

            return $returnOrder->load(['branch', 'sale', 'exchangeSale', 'purchaseOrder', 'patient', 'supplier', 'creator', 'approver', 'items.medicine', 'items.stock']);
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

                $baseQuantity = (float) ($item->base_quantity ?? $item->quantity);
                $change = $returnOrder->type === ReturnOrderType::Sale ? $baseQuantity : -$baseQuantity;
                $this->inventoryEngine->applyToStock(
                    $stock,
                    $returnOrder->type === ReturnOrderType::Sale ? StockMovementType::SaleReturn : StockMovementType::PurchaseReturn,
                    $change,
                    $actor,
                    [
                        'reference_number' => $returnOrder->return_number,
                        'notes' => $item->reason,
                        'unit_id' => $item->unit_id,
                        'unit_quantity' => (float) $item->quantity,
                        'conversion_factor' => (float) ($item->conversion_factor ?? 1),
                    ]
                );
            }

            $returnOrder->fill([
                'status' => ReturnOrderStatus::Approved,
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            $this->financialRecordingService->recordReturnApproved($returnOrder->refresh(), $actor);

            return $returnOrder->load(['branch', 'sale', 'exchangeSale', 'purchaseOrder', 'patient', 'supplier', 'creator', 'approver', 'items.medicine', 'items.stock']);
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

        return $returnOrder->load(['branch', 'sale', 'exchangeSale', 'purchaseOrder', 'patient', 'supplier', 'creator', 'approver', 'items.medicine', 'items.stock']);
    }

    public function cancel(ReturnOrder $returnOrder): void
    {
        if (! $returnOrder->isPending()) {
            throw ValidationException::withMessages(['status' => 'Hanya retur pending yang bisa dibatalkan.']);
        }

        $returnOrder->fill(['status' => ReturnOrderStatus::Cancelled])->save();
        $returnOrder->delete();
    }

    private function exchangeSale(Sale $sourceSale, mixed $exchangeSaleId): Sale
    {
        if ($exchangeSaleId === null || $exchangeSaleId === '') {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Retur penjualan wajib memilih transaksi exchange pengganti.',
            ]);
        }

        $exchangeSale = Sale::query()->findOrFail($exchangeSaleId);

        if ($exchangeSale->status !== SaleStatus::Paid) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Transaksi exchange harus berstatus lunas.',
            ]);
        }

        if ((int) $exchangeSale->branch_id !== (int) $sourceSale->branch_id) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Transaksi exchange harus berada di cabang yang sama.',
            ]);
        }

        if ($sourceSale->patient_id !== null && (int) $exchangeSale->patient_id !== (int) $sourceSale->patient_id) {
            throw ValidationException::withMessages([
                'exchange_sale_id' => 'Transaksi exchange harus untuk pasien yang sama.',
            ]);
        }

        return $exchangeSale;
    }

    private function returnedQuantity(ReturnOrderType $type, int $sourceId): float
    {
        $sourceColumn = $type === ReturnOrderType::Sale ? 'sale_item_id' : 'purchase_order_item_id';

        return (float) ReturnOrderItem::query()
            ->where($sourceColumn, $sourceId)
            ->whereHas('returnOrder', fn ($query) => $query->whereIn('status', [
                ReturnOrderStatus::Pending->value,
                ReturnOrderStatus::Approved->value,
            ]))
            ->sum('quantity');
    }
}
