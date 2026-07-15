<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\MedicineStatus;
use App\Enums\ReturnOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Medicine;
use App\Models\ReturnReason;
use App\Models\User;
use App\Services\Master\AnalyticsService;
use App\Services\Master\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function index(): View
    {
        return view('master.analytics.index', [
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'cashiers' => User::query()->accessibleTo(request()->user())
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'pharmacists' => User::query()->accessibleTo(request()->user())
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'medicines' => Medicine::query()
                ->where('status', MedicineStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'barcode', 'name']),
            'returnReasons' => ReturnReason::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['code', 'name']),
            'returnStatuses' => [
                ReturnOrderStatus::Draft,
                ReturnOrderStatus::Submitted,
                ReturnOrderStatus::WaitingApproval,
                ReturnOrderStatus::WaitingPharmacistApproval,
                ReturnOrderStatus::WaitingOwnerApproval,
                ReturnOrderStatus::Pending,
                ReturnOrderStatus::Approved,
                ReturnOrderStatus::Completed,
                ReturnOrderStatus::Rejected,
                ReturnOrderStatus::Cancelled,
            ],
            'from' => now()->subDays(6)->toDateString(),
            'to' => now()->toDateString(),
        ]);
    }

    public function summary(Request $request, AnalyticsService $service, ReportService $reportService): JsonResponse
    {
        $filters = $this->customerReturnFilters($request);
        $reportService->markGenerated('analytics.dashboard', $request->user(), $filters);
        $reportService->recordPreview('analytics.customer-returns.dashboard', $request->user(), $filters);
        $reportService->markGenerated('analytics.customer-returns.insights', $request->user(), $filters);

        return response()->json([
            'data' => $service->summary(
                $request->string('from')->toString(),
                $request->string('to')->toString(),
                $request->string('branch_id')->toString(),
                $filters
            ),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function customerReturnFilters(Request $request): array
    {
        return collect($request->only([
            'branch_id',
            'cashier_id',
            'pharmacist_id',
            'medicine_id',
            'reason',
            'return_status',
        ]))
            ->map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '')
            ->filter(fn (string $value): bool => $value !== '')
            ->all();
    }
}
