<?php

namespace App\Services\Master;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Medicine;
use App\Models\MedicineStock;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Foundation\DocumentNumberService;
use App\Services\Foundation\FinancialRecordingService;
use App\Services\Foundation\InventoryEngine;
use App\Services\Foundation\PricingEngine;
use App\Services\Foundation\ProductUnitConversionService;
use App\Services\Foundation\TaxEngine;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        private readonly DocumentNumberService $documentNumberService,
        private readonly ProductUnitConversionService $unitConversionService,
        private readonly InventoryEngine $inventoryEngine,
        private readonly PricingEngine $pricingEngine,
        private readonly TaxEngine $taxEngine,
        private readonly FinancialRecordingService $financialRecordingService
    ) {}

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
            $supplier = Supplier::query()->findOrFail($data['supplier_id']);
            $itemTotals = $this->totals($data['items'], $supplier);
            $charges = $this->charges($data);
            $totals = $this->purchaseTotals($itemTotals, $charges);
            $payment = $this->paymentAllocation($data, $totals['grand_total']);
            $purchaseNumber = $this->documentNumberService->resolve(
                'purchase',
                $data['purchase_number'] ?? null,
                'purchase_orders',
                'purchase_number',
                null,
                Carbon::parse($data['purchase_date'])
            );

            $purchase = PurchaseOrder::query()->create([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'created_by' => $actor->id,
                'purchase_number' => $purchaseNumber,
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'delivery_note_number' => $data['delivery_note_number'] ?? null,
                'purchase_date' => $data['purchase_date'],
                'invoice_date' => $data['invoice_date'] ?? $data['purchase_date'],
                'received_date' => $data['received_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'salesman_name' => $data['salesman_name'] ?? null,
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'grand_total' => $totals['grand_total'],
                'payment_method' => $data['payment_method'] ?? 'credit',
                'payment_status' => $this->paymentStatus($payment['paid_amount'], $totals['grand_total']),
                'paid_amount' => $payment['paid_amount'],
                'cash_amount' => $payment['cash_amount'],
                'bank_amount' => $payment['bank_amount'],
                'payment_reference_number' => $data['payment_reference_number'] ?? null,
                'admin_fee' => $charges['admin_fee'],
                'shipping_cost' => $charges['shipping_cost'],
                'status' => PurchaseStatus::Draft,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->syncItems($purchase, $data['items'], $supplier);

            return $purchase->load(['branch', 'supplier', 'creator', 'receiver', 'items.medicine.unit', 'items.unit']);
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
            $supplier = Supplier::query()->findOrFail($data['supplier_id']);
            $itemTotals = $this->totals($data['items'], $supplier);
            $charges = $this->charges($data);
            $totals = $this->purchaseTotals($itemTotals, $charges);
            $payment = $this->paymentAllocation($data, $totals['grand_total']);
            $preserveExistingPayment = $this->shouldPreserveExistingPayment($purchase, $payment);
            if ($preserveExistingPayment) {
                $payment = $this->existingPaymentAllocation($purchase);
            }
            $purchaseNumber = $this->documentNumberService->resolve(
                'purchase',
                $data['purchase_number'] ?? null,
                'purchase_orders',
                'purchase_number',
                $purchase->id,
                Carbon::parse($data['purchase_date'])
            );

            $purchase->fill([
                'branch_id' => $data['branch_id'],
                'supplier_id' => $data['supplier_id'],
                'purchase_number' => $purchaseNumber,
                'supplier_invoice_number' => $data['supplier_invoice_number'] ?? null,
                'delivery_note_number' => $data['delivery_note_number'] ?? null,
                'purchase_date' => $data['purchase_date'],
                'invoice_date' => $data['invoice_date'] ?? $data['purchase_date'],
                'received_date' => $data['received_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'salesman_name' => $data['salesman_name'] ?? null,
                'subtotal' => $totals['subtotal'],
                'discount_total' => $totals['discount_total'],
                'tax_total' => $totals['tax_total'],
                'grand_total' => $totals['grand_total'],
                'payment_method' => $preserveExistingPayment ? $purchase->payment_method : ($data['payment_method'] ?? $purchase->payment_method ?? 'credit'),
                'payment_status' => $this->paymentStatus($payment['paid_amount'], $totals['grand_total']),
                'paid_amount' => $payment['paid_amount'],
                'cash_amount' => $payment['cash_amount'],
                'bank_amount' => $payment['bank_amount'],
                'payment_reference_number' => $preserveExistingPayment ? $purchase->payment_reference_number : ($data['payment_reference_number'] ?? null),
                'admin_fee' => $charges['admin_fee'],
                'shipping_cost' => $charges['shipping_cost'],
                'notes' => $data['notes'] ?? null,
            ])->save();

            $purchase->items()->delete();
            $this->syncItems($purchase, $data['items'], $supplier);

            return $purchase->load(['branch', 'supplier', 'creator', 'receiver', 'items.medicine.unit', 'items.unit']);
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
            $purchase->load(['items', 'supplier']);

            foreach ($purchase->items as $item) {
                $stock = $this->receiveItem($purchase, $item, $actor, $data['notes'] ?? null);

                $item->fill([
                    'medicine_stock_id' => $stock->id,
                    'received_quantity' => $item->quantity,
                    'base_received_quantity' => $item->base_quantity ?? $item->quantity,
                ])->save();

                $this->pricingEngine->recordPurchasePrice(
                    $purchase,
                    $item->refresh(),
                    $actor,
                    $data['notes'] ?? 'Harga beli tercatat dari penerimaan pembelian.'
                );
            }

            $purchase->fill([
                'received_by' => $actor->id,
                'received_at' => now(),
                'received_date' => $purchase->received_date ?? now()->toDateString(),
                'status' => PurchaseStatus::Received,
                'notes' => $data['notes'] ?? $purchase->notes,
            ])->save();

            $this->financialRecordingService->recordPurchaseReceived($purchase->refresh(), $actor);

            return $purchase->load(['branch', 'supplier', 'creator', 'receiver', 'items.medicine.unit', 'items.unit', 'items.stock']);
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
            'payment_status' => 'cancelled',
        ])->save();

        $purchase->delete();
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function syncItems(PurchaseOrder $purchase, array $items, Supplier $supplier): void
    {
        foreach ($items as $item) {
            $medicine = Medicine::query()->findOrFail($item['medicine_id']);
            $unit = $this->unitConversionService->toBase($medicine, $item['quantity'], $item['unit_id'] ?? null, 'purchase');
            $line = $this->calculateLine($item, $supplier, $medicine);

            $purchase->items()->create([
                'medicine_id' => $item['medicine_id'],
                'unit_id' => $unit['unit_id'],
                'batch_number' => $item['batch_number'],
                'expired_at' => $item['expired_at'],
                'quantity' => $item['quantity'],
                'conversion_factor' => $unit['conversion_factor'],
                'base_quantity' => $unit['base_quantity'],
                'base_received_quantity' => 0,
                'unit_price' => $item['unit_price'],
                'discount_percent' => $item['discount_percent'] ?? 0,
                'discount_amount' => $line['discount_amount'],
                'tax_base' => $line['tax_base'],
                'tax_percent' => $line['tax_percent'],
                'tax_mode' => $line['tax_mode'],
                'tax_amount' => $line['tax_amount'],
                'line_total' => $line['line_total'],
                'notes' => $item['notes'] ?? null,
            ]);
        }
    }

    private function receiveItem(PurchaseOrder $purchase, PurchaseOrderItem $item, User $actor, ?string $notes): MedicineStock
    {
        return $this->inventoryEngine->increase([
            'branch_id' => $purchase->branch_id,
            'medicine_id' => $item->medicine_id,
            'unit_id' => $item->unit_id,
            'batch_number' => $item->batch_number,
            'expired_at' => $item->expired_at,
            'received_at' => $this->stockReceivedDate($purchase),
            'quantity' => (float) ($item->base_quantity ?? $item->quantity),
            'reference_number' => $purchase->purchase_number,
            'unit_quantity' => (float) $item->quantity,
            'conversion_factor' => (float) ($item->conversion_factor ?? 1),
            'notes' => $notes,
        ], StockMovementType::Purchase, $actor);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, float>
     */
    private function totals(array $items, Supplier $supplier): array
    {
        return collect($items)->reduce(function (array $carry, array $item) use ($supplier): array {
            $medicine = Medicine::query()->findOrFail($item['medicine_id']);
            $line = $this->calculateLine($item, $supplier, $medicine);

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
     * @param  array<string, mixed>  $data
     * @return array{admin_fee: float, shipping_cost: float}
     */
    private function charges(array $data): array
    {
        return [
            'admin_fee' => round((float) ($data['admin_fee'] ?? 0), 2),
            'shipping_cost' => round((float) ($data['shipping_cost'] ?? 0), 2),
        ];
    }

    /**
     * @param  array<string, float>  $itemTotals
     * @param  array{admin_fee: float, shipping_cost: float}  $charges
     * @return array{subtotal: float, discount_total: float, tax_total: float, grand_total: float}
     */
    private function purchaseTotals(array $itemTotals, array $charges): array
    {
        return [
            'subtotal' => round($itemTotals['subtotal'], 2),
            'discount_total' => round($itemTotals['discount_total'], 2),
            'tax_total' => round($itemTotals['tax_total'], 2),
            'grand_total' => round($itemTotals['grand_total'] + $charges['admin_fee'] + $charges['shipping_cost'], 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, float>
     */
    private function calculateLine(array $item, Supplier $supplier, Medicine $medicine): array
    {
        $quantity = (float) $item['quantity'];
        $unitPrice = (float) $item['unit_price'];
        $discountPercent = (float) ($item['discount_percent'] ?? 0);
        $subtotal = $quantity * $unitPrice;
        $discountAmount = $subtotal * ($discountPercent / 100);
        $tax = $this->taxEngine->purchaseLine($medicine, $supplier, $subtotal - $discountAmount);

        return [
            'subtotal' => round($subtotal, 2),
            'discount_amount' => round($discountAmount, 2),
            'tax_base' => $tax['tax_base'],
            'tax_percent' => $tax['tax_percent'],
            'tax_mode' => $tax['tax_mode'],
            'tax_amount' => $tax['tax_amount'],
            'line_total' => $tax['line_total'],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    /**
     * @param  array<string, mixed>  $data
     * @return array{paid_amount: float, cash_amount: float, bank_amount: float}
     */
    private function paymentAllocation(array $data, float $grandTotal): array
    {
        $method = (string) ($data['payment_method'] ?? 'credit');
        $paidAmount = round((float) ($data['paid_amount'] ?? 0), 2);
        $cashAmount = round((float) ($data['cash_amount'] ?? 0), 2);
        $bankAmount = round((float) ($data['bank_amount'] ?? 0), 2);

        if ($cashAmount + $bankAmount > 0) {
            $paidAmount = round($cashAmount + $bankAmount, 2);
        } elseif ($paidAmount > 0) {
            if ($this->isCashMethod($method)) {
                $cashAmount = $paidAmount;
            } elseif ($this->isBankMethod($method)) {
                $bankAmount = $paidAmount;
            }
        }

        if ($paidAmount > $grandTotal) {
            throw ValidationException::withMessages([
                'paid_amount' => 'Nominal dibayar tidak boleh lebih besar dari grand total pembelian.',
            ]);
        }

        return [
            'paid_amount' => $paidAmount,
            'cash_amount' => $cashAmount,
            'bank_amount' => $bankAmount,
        ];
    }

    private function paymentStatus(float $paidAmount, float $grandTotal): string
    {
        if ($paidAmount <= 0) {
            return 'unpaid';
        }

        if ($paidAmount + 0.000001 >= $grandTotal) {
            return 'paid';
        }

        return 'partial';
    }

    /**
     * Keep the last stored payment when an edit payload comes back blank.
     *
     * This prevents the edit form from turning a partially paid or paid draft
     * purchase into unpaid just because the browser submitted empty/zero payment
     * fields during a non-payment edit.
     *
     * @param  array{paid_amount: float, cash_amount: float, bank_amount: float}  $payment
     */
    private function shouldPreserveExistingPayment(PurchaseOrder $purchase, array $payment): bool
    {
        $hasExistingPayment = round((float) $purchase->paid_amount, 2) > 0;
        $submittedBlankPayment = round($payment['paid_amount'] + $payment['cash_amount'] + $payment['bank_amount'], 2) <= 0;

        return $hasExistingPayment && $submittedBlankPayment && in_array($purchase->payment_status, ['partial', 'paid'], true);
    }

    /**
     * @return array{paid_amount: float, cash_amount: float, bank_amount: float}
     */
    private function existingPaymentAllocation(PurchaseOrder $purchase): array
    {
        return [
            'paid_amount' => round((float) $purchase->paid_amount, 2),
            'cash_amount' => round((float) $purchase->cash_amount, 2),
            'bank_amount' => round((float) $purchase->bank_amount, 2),
        ];
    }

    private function stockReceivedDate(PurchaseOrder $purchase): string
    {
        return $purchase->received_date?->toDateString()
            ?? $purchase->received_at?->toDateString()
            ?? now()->toDateString();
    }

    private function isCashMethod(?string $method): bool
    {
        return $method === 'cash';
    }

    private function isBankMethod(?string $method): bool
    {
        return in_array($method, ['transfer', 'qris', 'debit_card', 'credit_card', 'e_wallet'], true);
    }
}
