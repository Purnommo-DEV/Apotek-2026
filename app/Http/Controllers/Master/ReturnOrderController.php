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
            'purchases' => PurchaseOrder::query()->with('supplier:id,code,name')->latest('purchase_date')->limit(200)->get(['id', 'branch_id', 'supplier_id', 'purchase_number', 'purchase_date']),
            'saleItems' => SaleItem::query()->with(['sale:id,sale_number', 'medicine:id,name'])->latest('id')->limit(500)->get(['id', 'sale_id', 'medicine_id', 'quantity', 'unit_price']),
            'purchaseItems' => PurchaseOrderItem::query()->with(['purchaseOrder:id,purchase_number', 'medicine:id,name'])->latest('id')->limit(500)->get(['id', 'purchase_order_id', 'medicine_id', 'received_quantity', 'unit_price']),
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
            ->addColumn('return_date_label', fn (ReturnOrder $returnOrder): string => $returnOrder->return_date?->format('d/m/Y') ?? '-')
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
            'data' => $this->payload($returnOrder->load(['branch', 'sale', 'purchaseOrder', 'patient', 'supplier', 'creator', 'approver', 'items.medicine', 'items.stock'])),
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
            'return_date_label' => $returnOrder->return_date?->format('d/m/Y'),
            'status' => $returnOrder->status->value,
            'status_label' => $returnOrder->status->label(),
            'branch_name' => $returnOrder->branch?->name,
            'reference_number' => $returnOrder->sale?->sale_number ?? $returnOrder->purchaseOrder?->purchase_number,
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
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
                'reason' => $item->reason,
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
