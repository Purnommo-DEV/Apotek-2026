<?php

namespace App\Http\Controllers\Master;

use App\Enums\WarehouseStatus;
use App\Enums\WarehouseTransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\WarehouseTransfer\RejectWarehouseTransferRequest;
use App\Http\Requests\WarehouseTransfer\StoreWarehouseTransferRequest;
use App\Models\MedicineStock;
use App\Models\Warehouse;
use App\Models\WarehouseTransfer;
use App\Models\WarehouseTransferItem;
use App\Services\Master\WarehouseTransferService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class WarehouseTransferController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', WarehouseTransfer::class);

        return view('master.warehouse-transfers.index', [
            'statuses' => WarehouseTransferStatus::cases(),
            'warehouses' => Warehouse::query()
                ->where('status', WarehouseStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'branch_id']),
            'stocks' => MedicineStock::query()
                ->with(['warehouse:id,code,name', 'medicine:id,barcode,name'])
                ->whereNotNull('warehouse_id')
                ->where('quantity', '>', 0)
                ->orderBy('warehouse_id')
                ->orderBy('medicine_id')
                ->limit(500)
                ->get(['id', 'branch_id', 'warehouse_id', 'medicine_id', 'batch_number', 'expired_at', 'quantity']),
        ]);
    }

    public function datatable(Request $request, WarehouseTransferService $transferService): JsonResponse
    {
        Gate::authorize('viewAny', WarehouseTransfer::class);

        return DataTables::eloquent($transferService->query(
            $request->string('status')->toString(),
            $request->string('warehouse_id')->toString()
        ))
            ->addColumn('requested_label', fn (WarehouseTransfer $transfer): string => $this->dateTimeValue($transfer->requested_at))
            ->addColumn('source_name', fn (WarehouseTransfer $transfer): string => $transfer->sourceWarehouse?->name ?? '-')
            ->addColumn('destination_name', fn (WarehouseTransfer $transfer): string => $transfer->destinationWarehouse?->name ?? '-')
            ->addColumn('status_label', fn (WarehouseTransfer $transfer): string => $transfer->status->label())
            ->addColumn('requested_by_name', fn (WarehouseTransfer $transfer): string => $transfer->requester?->name ?? '-')
            ->addColumn('can_approve', fn (WarehouseTransfer $transfer): bool => $transfer->status === WarehouseTransferStatus::Requested && $request->user()->can('approve', $transfer))
            ->addColumn('can_ship', fn (WarehouseTransfer $transfer): bool => $transfer->status === WarehouseTransferStatus::Approved && $request->user()->can('update', $transfer))
            ->addColumn('can_receive', fn (WarehouseTransfer $transfer): bool => $transfer->status === WarehouseTransferStatus::Shipped && $request->user()->can('update', $transfer))
            ->toJson();
    }

    public function store(StoreWarehouseTransferRequest $request, WarehouseTransferService $transferService): JsonResponse
    {
        $transfer = $transferService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Permintaan transfer gudang berhasil dibuat.',
            'data' => $this->payload($transfer),
        ], 201);
    }

    public function show(WarehouseTransfer $transfer): JsonResponse
    {
        Gate::authorize('view', $transfer);

        return response()->json([
            'data' => $this->payload($transfer->load([
                'sourceWarehouse',
                'destinationWarehouse',
                'requester',
                'approver',
                'shipper',
                'receiver',
                'items.medicine',
                'items.sourceStock',
                'items.destinationStock',
            ])),
        ]);
    }

    public function approve(WarehouseTransfer $transfer, WarehouseTransferService $transferService): JsonResponse
    {
        Gate::authorize('approve', $transfer);

        $transfer = $transferService->approve($transfer, request()->user());

        return response()->json([
            'message' => 'Transfer gudang berhasil disetujui.',
            'data' => $this->payload($transfer),
        ]);
    }

    public function reject(RejectWarehouseTransferRequest $request, WarehouseTransfer $transfer, WarehouseTransferService $transferService): JsonResponse
    {
        $transfer = $transferService->reject($transfer, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Transfer gudang berhasil ditolak.',
            'data' => $this->payload($transfer),
        ]);
    }

    public function ship(WarehouseTransfer $transfer, WarehouseTransferService $transferService): JsonResponse
    {
        Gate::authorize('update', $transfer);

        $transfer = $transferService->ship($transfer, request()->user());

        return response()->json([
            'message' => 'Transfer gudang berhasil dikirim.',
            'data' => $this->payload($transfer),
        ]);
    }

    public function receive(WarehouseTransfer $transfer, WarehouseTransferService $transferService): JsonResponse
    {
        Gate::authorize('update', $transfer);

        $transfer = $transferService->receive($transfer, request()->user());

        return response()->json([
            'message' => 'Transfer gudang berhasil diterima.',
            'data' => $this->payload($transfer),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(WarehouseTransfer $transfer): array
    {
        $requestedQuantity = round((float) $transfer->items->sum('requested_quantity'), 2);
        $shippedQuantity = round((float) $transfer->items->sum('shipped_quantity'), 2);
        $receivedQuantity = round((float) $transfer->items->sum('received_quantity'), 2);

        return [
            'id' => $transfer->id,
            'transfer_number' => $transfer->transfer_number,
            'source_warehouse_id' => $transfer->source_warehouse_id,
            'source_warehouse_name' => $transfer->sourceWarehouse?->name,
            'destination_warehouse_id' => $transfer->destination_warehouse_id,
            'destination_warehouse_name' => $transfer->destinationWarehouse?->name,
            'requested_at' => $transfer->requested_at?->format('Y-m-d\TH:i'),
            'requested_label' => $this->dateTimeValue($transfer->requested_at),
            'status' => $transfer->status->value,
            'status_label' => $transfer->status->label(),
            'requested_by_name' => $transfer->requester?->name,
            'approved_by_name' => $transfer->approver?->name,
            'shipped_by_name' => $transfer->shipper?->name,
            'received_by_name' => $transfer->receiver?->name,
            'notes' => $transfer->notes,
            'rejection_notes' => $transfer->rejection_notes,
            'requested_quantity' => $requestedQuantity,
            'shipped_quantity' => $shippedQuantity,
            'received_quantity' => $receivedQuantity,
            'outstanding_to_ship' => max(round($requestedQuantity - $shippedQuantity, 2), 0),
            'in_transit_quantity' => max(round($shippedQuantity - $receivedQuantity, 2), 0),
            'items' => $transfer->items->map(fn (WarehouseTransferItem $item): array => [
                'id' => $item->id,
                'medicine_name' => $item->medicine?->name,
                'source_stock_id' => $item->source_stock_id,
                'destination_stock_id' => $item->destination_stock_id,
                'batch_number' => $item->batch_number,
                'expired_at' => $item->expired_at?->toDateString(),
                'requested_quantity' => $item->requested_quantity,
                'shipped_quantity' => $item->shipped_quantity,
                'received_quantity' => $item->received_quantity,
                'outstanding_to_ship' => max(round((float) $item->requested_quantity - (float) $item->shipped_quantity, 2), 0),
                'in_transit_quantity' => max(round((float) $item->shipped_quantity - (float) $item->received_quantity, 2), 0),
                'notes' => $item->notes,
            ])->values(),
        ];
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }
}
