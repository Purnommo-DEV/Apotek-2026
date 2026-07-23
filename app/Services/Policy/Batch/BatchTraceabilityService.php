<?php

namespace App\Services\Policy\Batch;

use App\Enums\StockMovementType;
use App\Models\BatchLifecycleSnapshot as BatchLifecycleSnapshotModel;
use App\Models\CreditNote;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\MedicineStock;
use App\Models\OpeningStock;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\StockReservation;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Services\Policy\Batch\Contracts\BatchTraceability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

final class BatchTraceabilityService
{
    public function trace(MedicineStock $stock): BatchTraceability
    {
        $stock = MedicineStock::query()
            ->withoutGlobalScopes()
            ->with(['medicine', 'branch', 'warehouse'])
            ->findOrFail($stock->id);
        $nodes = [];
        $links = [];
        $orphans = [];
        $addNode = static function (array $node) use (&$nodes): void {
            $key = (string) ($node['key'] ?? '');
            if ($key !== '') {
                $nodes[$key] = $node;
            }
        };
        $addLink = static function (string $from, string $to, string $relation) use (&$links): void {
            $key = implode('|', [$from, $to, $relation]);
            $links[$key] = compact('from', 'to', 'relation');
        };
        $batchKey = 'batch:'.$stock->stock_identity;

        $addNode([
            'key' => $batchKey,
            'type' => 'batch_identity',
            'id' => (int) $stock->id,
            'reference' => $stock->stock_identity,
            'label' => $stock->batch_number,
        ]);
        $addNode([
            'key' => 'medicine:'.$stock->medicine_id,
            'type' => 'medicine',
            'id' => (int) $stock->medicine_id,
            'reference' => $stock->medicine?->code,
            'label' => $stock->medicine?->name,
        ]);
        $addLink($batchKey, 'medicine:'.$stock->medicine_id, 'identifies_product');

        if ($stock->warehouse_id !== null) {
            $addNode([
                'key' => 'warehouse:'.$stock->warehouse_id,
                'type' => 'warehouse',
                'id' => (int) $stock->warehouse_id,
                'reference' => $stock->warehouse?->code,
                'label' => $stock->warehouse?->name,
            ]);
            $addLink($batchKey, 'warehouse:'.$stock->warehouse_id, 'stored_at');
        }

        $receiptItems = GoodsReceiptItem::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->with(['receipt.purchaseOrder.supplier', 'supplierInvoiceItem.supplierInvoice'])
            ->get();
        foreach ($receiptItems as $item) {
            $receipt = $item->receipt;
            $purchase = $receipt?->purchaseOrder;
            $supplier = $purchase?->supplier;
            if ($supplier !== null) {
                $supplierKey = 'supplier:'.$supplier->id;
                $addNode([
                    'key' => $supplierKey,
                    'type' => 'supplier',
                    'id' => (int) $supplier->id,
                    'reference' => $supplier->code,
                    'label' => $supplier->name,
                ]);
            }
            if ($purchase !== null) {
                $purchaseKey = 'purchase:'.$purchase->id;
                $addNode($this->modelNode($purchaseKey, 'purchase', $purchase, $purchase->purchase_number));
                $addLink($batchKey, $purchaseKey, 'ordered_by');
                if ($supplier !== null) {
                    $addLink($purchaseKey, 'supplier:'.$supplier->id, 'ordered_from');
                }
            }
            if ($receipt !== null) {
                $receiptKey = 'receiving:'.$receipt->id;
                $addNode($this->modelNode($receiptKey, 'receiving', $receipt, $receipt->receipt_number));
                $addLink($batchKey, $receiptKey, 'received_by');
                if ($purchase !== null) {
                    $addLink($receiptKey, 'purchase:'.$purchase->id, 'receives');
                }
            }
            $invoice = $item->supplierInvoiceItem?->supplierInvoice;
            if ($invoice !== null) {
                $invoiceKey = 'supplier_invoice:'.$invoice->id;
                $addNode($this->modelNode($invoiceKey, 'supplier_invoice', $invoice, $invoice->invoice_number));
                $addLink($batchKey, $invoiceKey, 'invoiced_by');
                if ($receipt !== null) {
                    $addLink($invoiceKey, 'receiving:'.$receipt->id, 'invoices');
                }
            }
        }

        $invoiceIds = SupplierInvoice::query()
            ->withoutGlobalScopes()
            ->whereHas('items.goodsReceiptItem', fn ($query) => $query->where('medicine_stock_id', $stock->id))
            ->pluck('id');
        $payments = SupplierPayment::query()
            ->withoutGlobalScopes()
            ->whereIn('supplier_invoice_id', $invoiceIds)
            ->get();
        foreach ($payments as $payment) {
            $paymentKey = 'supplier_payment:'.$payment->id;
            $addNode($this->modelNode($paymentKey, 'supplier_payment', $payment, $payment->payment_number));
            $addLink($batchKey, $paymentKey, 'paid_by');
            $addLink($paymentKey, 'supplier_invoice:'.$payment->supplier_invoice_id, 'settles');
        }

        $transfers = WarehouseTransferItem::query()
            ->withoutGlobalScopes()
            ->where(fn ($query) => $query
                ->where('source_stock_id', $stock->id)
                ->orWhere('destination_stock_id', $stock->id))
            ->with('transfer')
            ->get();
        foreach ($transfers as $item) {
            $transfer = $item->transfer;
            if ($transfer === null) {
                continue;
            }
            $key = 'transfer:'.$transfer->id;
            $addNode($this->modelNode($key, 'transfer', $transfer, $transfer->transfer_number));
            $addLink($batchKey, $key, $item->source_stock_id === $stock->id ? 'transferred_out' : 'transferred_in');
            $otherStockId = $item->source_stock_id === $stock->id
                ? $item->destination_stock_id
                : $item->source_stock_id;
            if ($otherStockId !== null) {
                $otherIdentity = MedicineStock::query()
                    ->withoutGlobalScopes()
                    ->whereKey($otherStockId)
                    ->value('stock_identity');
                if (filled($otherIdentity)) {
                    $otherKey = 'batch:'.$otherIdentity;
                    $addNode([
                        'key' => $otherKey,
                        'type' => 'batch_identity',
                        'id' => (int) $otherStockId,
                        'reference' => $otherIdentity,
                        'label' => $item->batch_number,
                    ]);
                    $addLink($batchKey, $otherKey, 'transfer_lineage');
                }
            }
        }

        $saleItems = SaleItem::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->with('sale.patient')
            ->get();
        foreach ($saleItems as $item) {
            $sale = $item->sale;
            if ($sale === null) {
                continue;
            }
            $saleKey = 'sale:'.$sale->id;
            $addNode($this->modelNode($saleKey, 'pos', $sale, $sale->sale_number));
            $addLink($batchKey, $saleKey, 'sold_by');
            if ($sale->patient !== null) {
                $customerKey = 'customer:'.$sale->patient->id;
                $addNode([
                    'key' => $customerKey,
                    'type' => 'customer',
                    'id' => (int) $sale->patient->id,
                    'reference' => $sale->patient->patient_number,
                    'label' => $sale->patient->name,
                ]);
                $addLink($saleKey, $customerKey, 'sold_to');
            }
        }

        $returnItems = ReturnOrderItem::query()
            ->withoutGlobalScopes()
            ->where(function ($query) use ($stock): void {
                $query->where('medicine_stock_id', $stock->id);
                if ($stock->warehouse_id !== null) {
                    $query->orWhere(fn ($destination) => $destination
                        ->where('disposition_warehouse_id', $stock->warehouse_id)
                        ->where('medicine_id', $stock->medicine_id));
                }
            })
            ->with(['returnOrder', 'stock'])
            ->get()
            ->filter(fn (ReturnOrderItem $item): bool => (int) $item->medicine_stock_id === (int) $stock->id
                || ($item->stock !== null
                    && $item->stock->batch_number === $stock->batch_number
                    && $item->stock->expired_at?->toDateString() === $stock->expired_at?->toDateString()));
        foreach ($returnItems as $item) {
            $return = $item->returnOrder;
            if ($return === null) {
                continue;
            }
            $returnKey = 'return:'.$return->id;
            $addNode($this->modelNode($returnKey, 'return', $return, $return->return_number));
            $addLink($batchKey, $returnKey, 'returned_by');
            $creditNote = CreditNote::query()
                ->withoutGlobalScopes()
                ->where('return_order_id', $return->id)
                ->first();
            if ($creditNote !== null) {
                $creditKey = 'credit_note:'.$creditNote->id;
                $addNode($this->modelNode($creditKey, 'credit_note', $creditNote, $creditNote->credit_note_number));
                $addLink($returnKey, $creditKey, 'settled_by');
            }
        }

        $opnameItems = StockOpnameItem::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->with('opname')
            ->get();
        foreach ($opnameItems as $item) {
            if ($item->opname === null) {
                continue;
            }
            $key = 'stock_opname:'.$item->opname->id;
            $addNode($this->modelNode($key, 'stock_opname', $item->opname, $item->opname->opname_number));
            $addLink($batchKey, $key, 'counted_by');
        }

        $openingStocks = OpeningStock::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->get();
        foreach ($openingStocks as $opening) {
            $key = 'opening_stock:'.$opening->id;
            $addNode($this->modelNode($key, 'opening_stock', $opening, $opening->opening_number));
            $addLink($batchKey, $key, 'opened_by');
        }

        $reservations = StockReservation::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->get();
        foreach ($reservations as $reservation) {
            $key = 'reservation:'.$reservation->id;
            $addNode($this->modelNode($key, 'reservation', $reservation, $reservation->session_key));
            $addLink($batchKey, $key, 'reserved_by');
        }

        $movements = StockMovement::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->orderBy('movement_at')
            ->orderBy('id')
            ->get([
                'id',
                'medicine_stock_id',
                'movement_type',
                'reference_number',
                'movement_at',
                'quantity_change',
                'notes',
            ]);
        $referenceIndex = $this->referenceIndex($movements);
        foreach ($movements as $movement) {
            $key = 'stock_movement:'.$movement->id;
            $reference = $this->referenceFromIndex($movement, $referenceIndex);
            $addNode([
                'key' => $key,
                'type' => 'stock_movement',
                'id' => (int) $movement->id,
                'reference' => $movement->reference_number,
                'label' => $movement->movement_type->label(),
                'occurred_at' => $movement->movement_at?->toIso8601String(),
                'quantity_change' => round((float) $movement->quantity_change, 2),
            ]);
            $addLink($batchKey, $key, 'mutated_by');
            if (! $reference['resolved']) {
                $orphans[] = [
                    'movement_id' => (int) $movement->id,
                    'movement_type' => $movement->movement_type->value,
                    'reference_number' => $movement->reference_number,
                    'reason' => 'Movement reference cannot be resolved to an internal or declared external source.',
                ];
            }
        }

        $snapshots = BatchLifecycleSnapshotModel::query()
            ->withoutGlobalScopes()
            ->where('medicine_stock_id', $stock->id)
            ->orderBy('sequence')
            ->get([
                'id',
                'medicine_stock_id',
                'snapshot_uid',
                'state',
                'occurred_at',
            ]);
        foreach ($snapshots as $snapshot) {
            $key = 'lifecycle_snapshot:'.$snapshot->snapshot_uid;
            $addNode([
                'key' => $key,
                'type' => 'lifecycle_snapshot',
                'id' => (int) $snapshot->id,
                'reference' => $snapshot->snapshot_uid,
                'label' => $snapshot->state->value,
                'occurred_at' => $snapshot->occurred_at?->toIso8601String(),
            ]);
            $addLink($batchKey, $key, 'snapshotted_by');
        }

        return new BatchTraceability(
            stockIdentity: (string) $stock->stock_identity,
            nodes: array_values($nodes),
            links: array_values($links),
            orphanEvents: $orphans
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function reference(StockMovement $movement): array
    {
        return $this->referenceFromIndex(
            $movement,
            $this->referenceIndex(collect([$movement]))
        );
    }

    /**
     * Snapshot mutations only need evidence for the current event. The complete
     * historical graph remains available through trace() for audit screens.
     *
     * @param  array<string, mixed>|null  $reference
     * @return array<string, mixed>
     */
    public function checkpoint(
        MedicineStock $stock,
        ?StockMovement $movement = null,
        ?array $reference = null
    ): array {
        $batchKey = 'batch:'.$stock->stock_identity;
        $nodes = [[
            'key' => $batchKey,
            'type' => 'batch_identity',
            'id' => (int) $stock->id,
            'reference' => $stock->stock_identity,
            'label' => $stock->batch_number,
        ]];
        $links = [];
        $orphans = [];

        if ($movement !== null) {
            $movementKey = 'stock_movement:'.$movement->id;
            $reference ??= $this->reference($movement);
            $nodes[] = [
                'key' => $movementKey,
                'type' => 'stock_movement',
                'id' => (int) $movement->id,
                'reference' => $movement->reference_number,
                'label' => $movement->movement_type->label(),
                'occurred_at' => $movement->movement_at?->toIso8601String(),
                'quantity_change' => round((float) $movement->quantity_change, 2),
            ];
            $links[] = [
                'from' => $batchKey,
                'to' => $movementKey,
                'relation' => 'mutated_by',
            ];
            if (! (bool) ($reference['resolved'] ?? false)) {
                $orphans[] = [
                    'movement_id' => (int) $movement->id,
                    'movement_type' => $movement->movement_type->value,
                    'reference_number' => $movement->reference_number,
                    'reason' => 'Movement reference cannot be resolved to an internal or declared external source.',
                ];
            }
        }

        return [
            'stock_identity' => (string) $stock->stock_identity,
            'complete' => $stock->stock_identity !== '' && $orphans === [],
            'projection' => 'event_checkpoint',
            'node_count' => count($nodes),
            'link_count' => count($links),
            'orphan_event_count' => count($orphans),
            'nodes' => $nodes,
            'links' => $links,
            'orphan_events' => $orphans,
        ];
    }

    /**
     * @param  Collection<int, StockMovement>  $movements
     * @return array<string, array<string, mixed>>
     */
    private function referenceIndex(Collection $movements): array
    {
        $numbers = $movements
            ->pluck('reference_number')
            ->map(static fn (mixed $number): string => trim((string) $number))
            ->filter()
            ->unique()
            ->values();
        if ($numbers->isEmpty()) {
            return [];
        }

        $sources = [
            GoodsReceipt::class => ['receipt_number', 'receiving'],
            OpeningStock::class => ['opening_number', 'opening_stock'],
            Sale::class => ['sale_number', 'sale'],
            WarehouseTransfer::class => ['transfer_number', 'warehouse_transfer'],
            ReturnOrder::class => ['return_number', 'return'],
            StockOpname::class => ['opname_number', 'stock_opname'],
        ];
        $index = [];
        foreach ($sources as $class => [$column, $type]) {
            foreach ($class::query()->withoutGlobalScopes()->whereIn($column, $numbers)->get(['id', $column]) as $source) {
                $number = trim((string) $source->{$column});
                if ($number === '' || array_key_exists($number, $index)) {
                    continue;
                }
                $index[$number] = [
                    'resolved' => true,
                    'type' => $type,
                    'model_type' => $class,
                    'id' => (int) $source->id,
                    'number' => $number,
                ];
            }
        }

        return $index;
    }

    /**
     * @param  array<string, array<string, mixed>>  $index
     * @return array<string, mixed>
     */
    private function referenceFromIndex(StockMovement $movement, array $index): array
    {
        $number = trim((string) $movement->reference_number);
        if ($number === '' && $movement->movement_type === StockMovementType::Initial) {
            return [
                'resolved' => true,
                'type' => 'initial_stock',
                'id' => null,
                'number' => null,
            ];
        }

        if (array_key_exists($number, $index)) {
            return $index[$number];
        }

        if ($number !== '' && filled($movement->notes)) {
            return [
                'resolved' => true,
                'type' => 'external_reference',
                'id' => null,
                'number' => $number,
            ];
        }

        return [
            'resolved' => false,
            'type' => 'unresolved',
            'id' => null,
            'number' => $number !== '' ? $number : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function modelNode(string $key, string $type, Model $model, mixed $reference): array
    {
        return [
            'key' => $key,
            'type' => $type,
            'id' => (int) $model->getKey(),
            'reference' => $reference,
            'label' => $reference,
            'occurred_at' => $model->created_at?->toIso8601String(),
        ];
    }
}
