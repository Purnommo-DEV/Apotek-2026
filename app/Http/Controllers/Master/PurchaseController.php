<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicineStatus;
use App\Enums\PurchaseStatus;
use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Purchase\ReceivePurchaseRequest;
use App\Http\Requests\Purchase\StorePurchaseRequest;
use App\Http\Requests\Purchase\UpdatePurchaseRequest;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Services\Master\PurchaseService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PurchaseController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        return view('master.purchases.index', [
            'statuses' => PurchaseStatus::cases(),
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'suppliers' => Supplier::query()
                ->where('status', SupplierStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'medicines' => Medicine::query()
                ->with('unit:id,name,symbol')
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'barcode', 'name', 'medicine_unit_id', 'purchase_price', 'tax_percent']),
        ]);
    }

    public function datatable(Request $request, PurchaseService $purchaseService): JsonResponse
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        return DataTables::eloquent($purchaseService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('supplier_id')->toString()
        ))
            ->addColumn('purchase_date_label', fn (PurchaseOrder $purchase): string => $purchase->purchase_date?->format('d/m/Y') ?? '-')
            ->addColumn('branch_name', fn (PurchaseOrder $purchase): string => $purchase->branch?->name ?? '-')
            ->addColumn('supplier_name', fn (PurchaseOrder $purchase): string => $purchase->supplier?->name ?? '-')
            ->addColumn('subtotal_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->subtotal))
            ->addColumn('discount_total_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->discount_total))
            ->addColumn('tax_total_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->tax_total))
            ->addColumn('grand_total_label', fn (PurchaseOrder $purchase): string => $this->money($purchase->grand_total))
            ->addColumn('status_label', fn (PurchaseOrder $purchase): string => $purchase->status->label())
            ->addColumn('received_at_label', fn (PurchaseOrder $purchase): string => $this->dateTimeValue($purchase->received_at))
            ->addColumn('can_edit', fn (PurchaseOrder $purchase): bool => $purchase->isDraft() && $request->user()->can('update', $purchase))
            ->addColumn('can_receive', fn (PurchaseOrder $purchase): bool => $purchase->isDraft() && $request->user()->can('receive', $purchase))
            ->addColumn('can_delete', fn (PurchaseOrder $purchase): bool => $purchase->isDraft() && $request->user()->can('delete', $purchase))
            ->toJson();
    }

    public function store(StorePurchaseRequest $request, PurchaseService $purchaseService): JsonResponse
    {
        $purchase = $purchaseService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Draft pembelian berhasil dibuat.',
            'data' => $this->payload($purchase),
        ], 201);
    }

    public function show(PurchaseOrder $purchase): JsonResponse
    {
        Gate::authorize('view', $purchase);

        return response()->json([
            'data' => $this->payload($purchase->load(['branch', 'supplier', 'creator', 'receiver', 'items.medicine.unit', 'items.stock'])),
        ]);
    }

    public function update(UpdatePurchaseRequest $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        $purchase = $purchaseService->update($purchase, $request->validated());

        return response()->json([
            'message' => 'Draft pembelian berhasil diperbarui.',
            'data' => $this->payload($purchase),
        ]);
    }

    public function receive(ReceivePurchaseRequest $request, PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        $purchase = $purchaseService->receive($purchase, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Pembelian berhasil diterima dan stok diperbarui.',
            'data' => $this->payload($purchase),
        ]);
    }

    public function destroy(PurchaseOrder $purchase, PurchaseService $purchaseService): JsonResponse
    {
        Gate::authorize('delete', $purchase);

        $purchaseService->cancel($purchase);

        return response()->json([
            'message' => 'Pembelian berhasil dibatalkan.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(PurchaseOrder $purchase): array
    {
        return [
            'id' => $purchase->id,
            'branch_id' => $purchase->branch_id,
            'branch_name' => $purchase->branch?->name,
            'branch_code' => $purchase->branch?->code,
            'supplier_id' => $purchase->supplier_id,
            'supplier_name' => $purchase->supplier?->name,
            'supplier_code' => $purchase->supplier?->code,
            'purchase_number' => $purchase->purchase_number,
            'purchase_date' => $purchase->purchase_date?->toDateString(),
            'purchase_date_label' => $purchase->purchase_date?->format('d/m/Y'),
            'received_at' => $this->dateTimeValue($purchase->received_at),
            'subtotal' => $purchase->subtotal,
            'subtotal_label' => $this->money($purchase->subtotal),
            'discount_total' => $purchase->discount_total,
            'discount_total_label' => $this->money($purchase->discount_total),
            'tax_total' => $purchase->tax_total,
            'tax_total_label' => $this->money($purchase->tax_total),
            'grand_total' => $purchase->grand_total,
            'grand_total_label' => $this->money($purchase->grand_total),
            'status' => $purchase->status->value,
            'status_label' => $purchase->status->label(),
            'created_by_name' => $purchase->creator?->name,
            'received_by_name' => $purchase->receiver?->name,
            'notes' => $purchase->notes,
            'items' => $purchase->items->map(fn (PurchaseOrderItem $item): array => [
                'id' => $item->id,
                'medicine_id' => $item->medicine_id,
                'medicine_name' => $item->medicine?->name,
                'medicine_barcode' => $item->medicine?->barcode,
                'unit_symbol' => $item->medicine?->unit?->symbol,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at?->toDateString(),
                'expired_at_label' => $item->expired_at?->format('d/m/Y'),
                'quantity' => $item->quantity,
                'received_quantity' => $item->received_quantity,
                'unit_price' => $item->unit_price,
                'unit_price_label' => $this->money($item->unit_price),
                'discount_percent' => $item->discount_percent,
                'discount_amount_label' => $this->money($item->discount_amount),
                'tax_percent' => $item->tax_percent,
                'tax_amount_label' => $this->money($item->tax_amount),
                'line_total' => $item->line_total,
                'line_total_label' => $this->money($item->line_total),
                'notes' => $item->notes,
            ])->values(),
        ];
    }

    private function money(mixed $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }
}
