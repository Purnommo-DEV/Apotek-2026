<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\ReturnOrderStatus;
use App\Enums\ReturnOrderType;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReturnOrder\ApproveReturnOrderRequest;
use App\Http\Requests\ReturnOrder\StoreReturnOrderRequest;
use App\Models\Branch;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnOrder;
use App\Models\ReturnOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\Master\ReturnOrderService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class ReturnOrderController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', ReturnOrder::class);

        return view('master.returns.index', [
            'types' => ReturnOrderType::cases(),
            'statuses' => ReturnOrderStatus::cases(),
            'today' => now()->toDateString(),
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'sales' => Sale::query()->with('patient:id,patient_number,name')->latest('sale_date')->limit(200)->get(['id', 'branch_id', 'patient_id', 'sale_number', 'sale_date']),
            'exchangeSales' => Sale::query()->with('patient:id,patient_number,name')->latest('sale_date')->limit(200)->get(['id', 'branch_id', 'patient_id', 'sale_number', 'sale_date']),
            'purchases' => PurchaseOrder::query()->with('supplier:id,code,name')->latest('purchase_date')->limit(200)->get(['id', 'branch_id', 'supplier_id', 'purchase_number', 'purchase_date']),
            'saleItems' => $this->saleItemOptions(),
            'purchaseItems' => $this->purchaseItemOptions(),
        ]);
    }

    public function datatable(Request $request, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('viewAny', ReturnOrder::class);

        return DataTables::eloquent($service->query(
            $request->string('type')->toString(),
            $request->string('status')->toString(),
            $request->string('branch_id')->toString()
        ))
            ->addColumn('return_date_label', fn (ReturnOrder $returnOrder): string => date_id($returnOrder->return_date))
            ->addColumn('type_label', fn (ReturnOrder $returnOrder): string => $returnOrder->type->label())
            ->addColumn('status_label', fn (ReturnOrder $returnOrder): string => $returnOrder->status->label())
            ->addColumn('branch_name', fn (ReturnOrder $returnOrder): string => $returnOrder->branch?->name ?? '-')
            ->addColumn('reference_number', fn (ReturnOrder $returnOrder): string => $returnOrder->sale?->sale_number ?? $returnOrder->purchaseOrder?->purchase_number ?? '-')
            ->addColumn('party_name', fn (ReturnOrder $returnOrder): string => $returnOrder->patient?->name ?? $returnOrder->supplier?->name ?? '-')
            ->addColumn('subtotal_label', fn (ReturnOrder $returnOrder): string => $this->money($returnOrder->subtotal))
            ->addColumn('approved_at_label', fn (ReturnOrder $returnOrder): string => $this->dateTimeValue($returnOrder->approved_at))
            ->addColumn('can_approve', fn (ReturnOrder $returnOrder): bool => $request->user()->can('approve', $returnOrder))
            ->addColumn('can_delete', fn (ReturnOrder $returnOrder): bool => $request->user()->can('delete', $returnOrder))
            ->toJson();
    }

    public function store(StoreReturnOrderRequest $request, ReturnOrderService $service): JsonResponse
    {
        $returnOrder = $service->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Retur berhasil dibuat.',
            'data' => $this->payload($returnOrder),
        ], 201);
    }

    public function show(ReturnOrder $returnOrder): JsonResponse
    {
        Gate::authorize('view', $returnOrder);

        return response()->json([
            'data' => $this->payload($returnOrder->load(['branch', 'sale', 'exchangeSale', 'purchaseOrder', 'patient', 'supplier', 'creator', 'approver', 'items.medicine', 'items.stock'])),
        ]);
    }

    public function approve(ApproveReturnOrderRequest $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        $returnOrder = $service->approve($returnOrder, $request->user(), $request->validated('approval_notes'));

        return response()->json([
            'message' => 'Retur berhasil disetujui dan stok diperbarui.',
            'data' => $this->payload($returnOrder),
        ]);
    }

    public function reject(ApproveReturnOrderRequest $request, ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        $returnOrder = $service->reject($returnOrder, $request->user(), $request->validated('approval_notes'));

        return response()->json([
            'message' => 'Retur berhasil ditolak.',
            'data' => $this->payload($returnOrder),
        ]);
    }

    public function destroy(ReturnOrder $returnOrder, ReturnOrderService $service): JsonResponse
    {
        Gate::authorize('delete', $returnOrder);

        $service->cancel($returnOrder);

        return response()->json([
            'message' => 'Retur berhasil dibatalkan.',
        ]);
    }

    private function payload(ReturnOrder $returnOrder): array
    {
        return [
            'id' => $returnOrder->id,
            'return_number' => $returnOrder->return_number,
            'type' => $returnOrder->type->value,
            'type_label' => $returnOrder->type->label(),
            'return_date' => $returnOrder->return_date?->toDateString(),
            'return_date_label' => date_id($returnOrder->return_date),
            'status' => $returnOrder->status->value,
            'status_label' => $returnOrder->status->label(),
            'branch_name' => $returnOrder->branch?->name,
            'reference_number' => $returnOrder->sale?->sale_number ?? $returnOrder->purchaseOrder?->purchase_number,
            'exchange_sale_number' => $returnOrder->exchangeSale?->sale_number,
            'party_name' => $returnOrder->patient?->name ?? $returnOrder->supplier?->name,
            'subtotal' => $returnOrder->subtotal,
            'subtotal_label' => $this->money($returnOrder->subtotal),
            'approved_by_name' => $returnOrder->approver?->name,
            'approved_at' => $this->dateTimeValue($returnOrder->approved_at),
            'notes' => $returnOrder->notes,
            'approval_notes' => $returnOrder->approval_notes,
            'items' => $returnOrder->items->map(fn (ReturnOrderItem $item): array => [
                'id' => $item->id,
                'medicine_name' => $item->medicine?->name,
                'quantity' => $item->quantity,
                'batch_number' => $item->stock?->batch_number,
                'expired_at_label' => $item->stock?->expired_at ? date_id($item->stock->expired_at) : '-',
                'unit_price' => $item->unit_price,
                'unit_price_label' => $this->money($item->unit_price),
                'discount_amount' => $item->discount_amount,
                'discount_amount_label' => $this->money($item->discount_amount),
                'tax_base' => $item->tax_base,
                'tax_base_label' => $this->money($item->tax_base),
                'tax_percent' => $item->tax_percent,
                'tax_mode' => $item->tax_mode,
                'tax_amount' => $item->tax_amount,
                'tax_amount_label' => $this->money($item->tax_amount),
                'line_total' => $item->line_total,
                'line_total_label' => $this->money($item->line_total),
                'reason' => $item->reason,
            ])->values(),
        ];
    }

    private function saleItemOptions()
    {
        $returned = $this->returnedQuantities('sale_item_id');

        return SaleItem::query()
            ->with(['sale:id,sale_number,sale_date', 'medicine:id,name', 'unit:id,name,symbol', 'stock:id,batch_number,expired_at'])
            ->latest('id')
            ->limit(500)
            ->get(['id', 'sale_id', 'medicine_id', 'unit_id', 'medicine_stock_id', 'batch_number', 'expired_at', 'quantity', 'unit_price'])
            ->map(function (SaleItem $item) use ($returned): array {
                $returnedQuantity = round((float) ($returned[$item->id] ?? 0), 2);
                $sourceQuantity = round((float) $item->quantity, 2);
                $maxQuantity = max(round($sourceQuantity - $returnedQuantity, 2), 0);

                return [
                    'id' => $item->id,
                    'reference_id' => $item->sale_id,
                    'reference_number' => $item->sale?->sale_number,
                    'reference_date_label' => $item->sale?->sale_date ? date_id($item->sale->sale_date) : '-',
                    'medicine_name' => $item->medicine?->name,
                    'quantity' => $sourceQuantity,
                    'quantity_label' => number($sourceQuantity, 2),
                    'returned_quantity' => $returnedQuantity,
                    'returned_quantity_label' => number($returnedQuantity, 2),
                    'max_return_quantity' => $maxQuantity,
                    'max_return_quantity_label' => number($maxQuantity, 2),
                    'unit_symbol' => $item->unit?->symbol,
                    'unit_price' => (float) $item->unit_price,
                    'unit_price_label' => $this->money($item->unit_price),
                    'batch_number' => $item->batch_number ?: $item->stock?->batch_number,
                    'expired_at_label' => $item->expired_at ? date_id($item->expired_at) : ($item->stock?->expired_at ? date_id($item->stock->expired_at) : '-'),
                ];
            })
            ->filter(fn (array $item): bool => $item['max_return_quantity'] > 0)
            ->values();
    }

    private function purchaseItemOptions()
    {
        $returned = $this->returnedQuantities('purchase_order_item_id');

        return PurchaseOrderItem::query()
            ->with(['purchaseOrder:id,purchase_number,purchase_date', 'medicine:id,name', 'unit:id,name,symbol', 'stock:id,batch_number,expired_at'])
            ->latest('id')
            ->limit(500)
            ->get(['id', 'purchase_order_id', 'medicine_id', 'unit_id', 'medicine_stock_id', 'batch_number', 'expired_at', 'received_quantity', 'unit_price'])
            ->map(function (PurchaseOrderItem $item) use ($returned): array {
                $returnedQuantity = round((float) ($returned[$item->id] ?? 0), 2);
                $sourceQuantity = round((float) $item->received_quantity, 2);
                $maxQuantity = max(round($sourceQuantity - $returnedQuantity, 2), 0);

                return [
                    'id' => $item->id,
                    'reference_id' => $item->purchase_order_id,
                    'reference_number' => $item->purchaseOrder?->purchase_number,
                    'reference_date_label' => $item->purchaseOrder?->purchase_date ? date_id($item->purchaseOrder->purchase_date) : '-',
                    'medicine_name' => $item->medicine?->name,
                    'quantity' => $sourceQuantity,
                    'quantity_label' => number($sourceQuantity, 2),
                    'returned_quantity' => $returnedQuantity,
                    'returned_quantity_label' => number($returnedQuantity, 2),
                    'max_return_quantity' => $maxQuantity,
                    'max_return_quantity_label' => number($maxQuantity, 2),
                    'unit_symbol' => $item->unit?->symbol,
                    'unit_price' => (float) $item->unit_price,
                    'unit_price_label' => $this->money($item->unit_price),
                    'batch_number' => $item->batch_number ?: $item->stock?->batch_number,
                    'expired_at_label' => $item->expired_at ? date_id($item->expired_at) : ($item->stock?->expired_at ? date_id($item->stock->expired_at) : '-'),
                ];
            })
            ->filter(fn (array $item): bool => $item['max_return_quantity'] > 0)
            ->values();
    }

    private function returnedQuantities(string $sourceColumn)
    {
        return ReturnOrderItem::query()
            ->selectRaw($sourceColumn.', SUM(quantity) as returned_quantity')
            ->whereNotNull($sourceColumn)
            ->whereHas('returnOrder', fn ($query) => $query->whereIn('status', [
                ReturnOrderStatus::Pending->value,
                ReturnOrderStatus::Approved->value,
            ]))
            ->groupBy($sourceColumn)
            ->pluck('returned_quantity', $sourceColumn);
    }

    private function money(mixed $value): string
    {
        return currency($value);
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }
}
