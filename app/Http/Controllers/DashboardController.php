<?php

namespace App\Http\Controllers;

use App\Enums\PurchaseStatus;
use App\Enums\ReturnOrderType;
use App\Models\ApprovalRequest;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\ReturnOrder;
use App\Models\Sale;
use App\Services\Master\ReportService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(ReportService $reportService): View
    {
        $user = request()->user();
        $reportService->markGenerated('dashboard.enterprise', $user);
        $user->loadMissing('branches');
        $primaryBranch = $user->branches->first(fn ($branch): bool => (bool) ($branch->pivot?->is_primary ?? false))
            ?? $user->branches->first();
        $branchId = $primaryBranch?->id;
        $today = now()->toDateString();
        $branchScope = fn ($query) => $branchId ? $query->where('branch_id', $branchId) : $query;

        $purchases = PurchaseOrder::query()->whereDate('purchase_date', $today);
        $receipts = GoodsReceipt::query()->whereDate('receipt_date', $today);
        $sales = Sale::query()->whereDate('sale_date', $today);
        $supplierReturns = ReturnOrder::query()->where('type', ReturnOrderType::Purchase->value)->whereDate('return_date', $today);
        $customerReturns = ReturnOrder::query()->where('type', ReturnOrderType::Sale->value)->whereDate('return_date', $today);
        foreach ([$purchases, $receipts, $sales, $supplierReturns, $customerReturns] as $query) {
            $branchScope($query);
        }

        $outstandingReceive = (float) PurchaseOrderItem::query()
            ->whereHas('purchaseOrder', function ($query) use ($branchId): void {
                $query->whereIn('status', [PurchaseStatus::Ordered->value, PurchaseStatus::PartiallyReceived->value])
                    ->when($branchId, fn ($nested) => $nested->where('branch_id', $branchId));
            })
            ->selectRaw('COALESCE(SUM(CASE WHEN quantity > received_quantity THEN quantity - received_quantity ELSE 0 END), 0) AS outstanding')
            ->value('outstanding');

        $operationalSummary = [
            'purchases' => (clone $purchases)->count(),
            'receipts' => (clone $receipts)->count(),
            'sales' => (clone $sales)->count(),
            'supplier_returns' => (clone $supplierReturns)->count(),
            'customer_returns' => (clone $customerReturns)->count(),
            'pending_approvals' => ApprovalRequest::query()->accessibleTo($user)->where('status', 'pending')->count(),
            'outstanding_receive' => $outstandingReceive,
        ];

        return view('dashboard', compact('operationalSummary'));
    }
}
