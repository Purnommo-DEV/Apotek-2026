<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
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
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'from' => now()->subDays(6)->toDateString(),
            'to' => now()->toDateString(),
        ]);
    }

    public function summary(Request $request, AnalyticsService $service, ReportService $reportService): JsonResponse
    {
        $reportService->markGenerated('analytics.dashboard', $request->user());

        return response()->json([
            'data' => $service->summary(
                $request->string('from')->toString(),
                $request->string('to')->toString(),
                $request->string('branch_id')->toString()
            ),
        ]);
    }
}
