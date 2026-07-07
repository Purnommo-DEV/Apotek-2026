<?php

namespace App\Http\Controllers\Master;

use App\Enums\StockOpnameStatus;
use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\StockOpname;
use App\Models\User;
use App\Services\Master\SaleService;
use App\Services\Master\StockService;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class ApprovalController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeAccess($request->user());

        return view('master.approvals.index', [
            'statuses' => [
                'pending' => 'Menunggu Approval',
                'approved' => 'Approved',
                'rejected' => 'Rejected',
            ],
            'modules' => [
                'inventory' => 'Persediaan',
                'sales' => 'Penjualan',
            ],
        ]);
    }

    public function datatable(Request $request): JsonResponse
    {
        $this->authorizeAccess($request->user());

        return DataTables::eloquent($this->query($request))
            ->addColumn('module_label', fn (ApprovalRequest $approval): string => $this->moduleLabel($approval->module))
            ->addColumn('action_label', fn (ApprovalRequest $approval): string => $this->actionLabel($approval->module, $approval->action))
            ->addColumn('matrix_name', fn (ApprovalRequest $approval): string => $approval->matrix?->name ?? '-')
            ->addColumn('requested_by_name', fn (ApprovalRequest $approval): string => $approval->requester?->name ?? '-')
            ->addColumn('approved_by_name', fn (ApprovalRequest $approval): string => $approval->approver?->name ?? '-')
            ->addColumn('status_label', fn (ApprovalRequest $approval): string => $this->statusLabel($approval->status))
            ->addColumn('created_at_label', fn (ApprovalRequest $approval): string => $this->dateTimeValue($approval->created_at))
            ->addColumn('approved_at_label', fn (ApprovalRequest $approval): string => $this->dateTimeValue($approval->approved_at))
            ->addColumn('payload_preview', fn (ApprovalRequest $approval): string => $this->payloadPreview($approval))
            ->addColumn('can_process', fn (ApprovalRequest $approval): bool => $approval->status === 'pending' && $this->canProcess($request->user(), $approval))
            ->toJson();
    }

    public function show(Request $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        $this->authorizeApproval($request->user(), $approvalRequest);

        return response()->json([
            'data' => $this->payload($approvalRequest->load(['matrix', 'requester', 'approver'])),
        ]);
    }

    public function approve(
        Request $request,
        ApprovalRequest $approvalRequest,
        SaleService $saleService,
        StockService $stockService
    ): JsonResponse {
        $this->authorizeApproval($request->user(), $approvalRequest);
        $this->ensurePending($approvalRequest);

        $validated = $request->validate([
            'approval_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($this->isSaleApproval($approvalRequest)) {
            $sale = $saleService->approveSaleRequest($approvalRequest, $request->user(), $validated['approval_notes'] ?? null);

            return response()->json([
                'message' => 'Approval penjualan berhasil diproses.',
                'data' => [
                    'approval' => $this->payload($approvalRequest->refresh()->load(['matrix', 'requester', 'approver'])),
                    'sale_id' => $sale->id,
                    'sale_number' => $sale->sale_number,
                ],
            ]);
        }

        if ($approvalRequest->module === 'inventory' && $approvalRequest->action === 'stock-adjustment') {
            $stock = $stockService->approveAdjustmentRequest($approvalRequest, $request->user(), $validated['approval_notes'] ?? null);

            return response()->json([
                'message' => 'Approval penyesuaian stok berhasil diproses.',
                'data' => [
                    'approval' => $this->payload($approvalRequest->refresh()->load(['matrix', 'requester', 'approver'])),
                    'stock_id' => $stock->id,
                ],
            ]);
        }

        throw ValidationException::withMessages([
            'approval_request' => 'Jenis approval belum memiliki workflow approve.',
        ]);
    }

    public function reject(Request $request, ApprovalRequest $approvalRequest): JsonResponse
    {
        $this->authorizeApproval($request->user(), $approvalRequest);
        $this->ensurePending($approvalRequest);

        $validated = $request->validate([
            'approval_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($approvalRequest, $request, $validated): void {
            $approvalRequest->fill([
                'status' => 'rejected',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'approval_notes' => $validated['approval_notes'] ?? null,
            ])->save();

            if ($approvalRequest->approvable instanceof StockOpname) {
                $approvalRequest->approvable->fill([
                    'status' => StockOpnameStatus::Cancelled,
                    'completed_at' => now(),
                ])->save();
            }
        });

        return response()->json([
            'message' => 'Approval berhasil ditolak.',
            'data' => $this->payload($approvalRequest->refresh()->load(['matrix', 'requester', 'approver'])),
        ]);
    }

    /**
     * @return Builder<ApprovalRequest>
     */
    private function query(Request $request): Builder
    {
        return ApprovalRequest::query()
            ->with(['matrix:id,name,module,action,permission_name', 'requester:id,name,email', 'approver:id,name,email'])
            ->when($request->filled('status'), fn (Builder $query): Builder => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('module'), fn (Builder $query): Builder => $query->where('module', $request->string('module')->toString()))
            ->where(fn (Builder $query): Builder => $this->accessibleScope($query, $request->user()))
            ->latest('id');
    }

    private function accessibleScope(Builder $query, User $user): Builder
    {
        if ($user->hasPermission('stocks.approve')) {
            $query->orWhere(fn (Builder $item): Builder => $item
                ->where('module', 'inventory')
                ->whereIn('action', ['stock-minus', 'stock-adjustment']));
        }

        if ($user->hasPermission('sales.approve')) {
            $query->orWhere('module', 'sales');
        }

        return $query;
    }

    private function authorizeAccess(?User $user): void
    {
        abort_unless($user?->hasAnyPermission(['stocks.approve', 'sales.approve']), 403);
    }

    private function authorizeApproval(?User $user, ApprovalRequest $approval): void
    {
        $this->authorizeAccess($user);

        abort_unless($this->canProcess($user, $approval), 403);
    }

    private function canProcess(?User $user, ApprovalRequest $approval): bool
    {
        if ($user === null) {
            return false;
        }

        if ($approval->module === 'inventory' && in_array($approval->action, ['stock-minus', 'stock-adjustment'], true)) {
            return $user->hasPermission('stocks.approve');
        }

        if ($approval->module === 'sales') {
            return $user->hasPermission('sales.approve');
        }

        return false;
    }

    private function ensurePending(ApprovalRequest $approval): void
    {
        if ($approval->status !== 'pending') {
            throw ValidationException::withMessages([
                'approval_request' => 'Approval request sudah diproses.',
            ]);
        }
    }

    private function isSaleApproval(ApprovalRequest $approval): bool
    {
        return in_array([$approval->module, $approval->action], [
            ['inventory', 'stock-minus'],
            ['sales', 'prescription-product'],
        ], true);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ApprovalRequest $approval): array
    {
        return [
            'id' => $approval->id,
            'module' => $approval->module,
            'module_label' => $this->moduleLabel($approval->module),
            'action' => $approval->action,
            'action_label' => $this->actionLabel($approval->module, $approval->action),
            'matrix_name' => $approval->matrix?->name,
            'requested_by_name' => $approval->requester?->name,
            'approved_by_name' => $approval->approver?->name,
            'status' => $approval->status,
            'status_label' => $this->statusLabel($approval->status),
            'reason' => $approval->reason,
            'approval_notes' => $approval->approval_notes,
            'created_at' => $this->dateTimeValue($approval->created_at),
            'approved_at' => $this->dateTimeValue($approval->approved_at),
            'payload' => $this->payloadRows($approval),
        ];
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    private function payloadRows(ApprovalRequest $approval): array
    {
        $payload = (array) $approval->payload;
        $rows = [];

        foreach ([
            'branch_id' => 'Cabang ID',
            'sale_date' => 'Tanggal Transaksi',
            'cash_session_id' => 'Kas ID',
            'patient_id' => 'Pasien ID',
            'prescription_id' => 'Resep ID',
            'paid_amount' => 'Nominal Bayar',
        ] as $key => $label) {
            if (array_key_exists($key, $payload) && filled($payload[$key])) {
                $rows[] = ['label' => $label, 'value' => (string) $payload[$key]];
            }
        }

        if (isset($payload['items']) && is_array($payload['items'])) {
            $rows[] = ['label' => 'Jumlah Item', 'value' => (string) count($payload['items'])];
            foreach (array_slice($payload['items'], 0, 5) as $index => $item) {
                if (is_array($item)) {
                    $rows[] = [
                        'label' => 'Item '.($index + 1),
                        'value' => 'Produk ID '.($item['medicine_id'] ?? '-').', Qty '.($item['quantity'] ?? '-'),
                    ];
                }
            }
        }

        return $rows;
    }

    private function payloadPreview(ApprovalRequest $approval): string
    {
        $rows = $this->payloadRows($approval);

        if ($rows === []) {
            return '-';
        }

        return collect($rows)
            ->take(3)
            ->map(fn (array $row): string => $row['label'].': '.$row['value'])
            ->implode(' | ');
    }

    private function moduleLabel(string $module): string
    {
        return [
            'inventory' => 'Persediaan',
            'sales' => 'Penjualan',
        ][$module] ?? str($module)->headline()->toString();
    }

    private function actionLabel(string $module, string $action): string
    {
        return [
            'inventory.stock-minus' => 'Stock Minus POS',
            'inventory.stock-adjustment' => 'Penyesuaian Stok',
            'sales.prescription-product' => 'Produk Wajib Resep',
            'sales.large-discount' => 'Diskon Besar',
            'sales.void' => 'Void Transaksi',
        ][$module.'.'.$action] ?? str($action)->replace('-', ' ')->headline()->toString();
    }

    private function statusLabel(string $status): string
    {
        return [
            'pending' => 'Menunggu Approval',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
        ][$status] ?? str($status)->headline()->toString();
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return datetime_id($value);
        }

        return '-';
    }
}
