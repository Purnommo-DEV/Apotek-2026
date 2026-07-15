<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Services\Master\AuditTrailService;
use App\Services\Master\DocumentRegistryService;
use App\Services\Master\ImportExportService;
use App\Services\Master\ProcurementDashboardService;
use App\Services\Master\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ProcurementDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $branches = $this->accessibleBranches($request->user());
        $defaultBranchId = $this->defaultBranchId($request->user(), $branches);

        return view('master.procurement-dashboard.index', [
            'branches' => $branches,
            'defaultBranchId' => $defaultBranchId,
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
        ]);
    }

    public function summary(Request $request, ProcurementDashboardService $service, ReportService $reportService): JsonResponse
    {
        $filters = $this->filters($request);
        $reportService->markGenerated('procurement.operational', $request->user(), $filters);

        return response()->json(['data' => $service->summary($filters)]);
    }

    public function export(
        Request $request,
        string $format,
        ProcurementDashboardService $service,
        ImportExportService $exportService,
        ReportService $reportService,
        DocumentRegistryService $registryService
    ) {
        abort_unless(in_array($format, ['excel', 'pdf'], true), 404);
        $filters = $this->filters($request);
        $summary = $service->summary($filters);
        $export = $service->exportRows($summary);
        $options = [
            'title' => 'Enterprise Procurement Command Center',
            'filters' => $this->exportFilters($summary),
            'orientation' => 'landscape',
        ];
        $binary = $format === 'excel'
            ? $exportService->excelHtml($export['headers'], $export['rows'], $options)
            : $exportService->pdf($export['headers'], $export['rows'], $options);

        $reportService->recordExport('procurement.operational', $format, $request->user(), $filters);
        if ($format === 'pdf') {
            $registry = $registryService->ensureFromPrintDocument($service->documentPayload($summary, $filters), $request->user());
            $registryService->storePdf($registry, $binary, $request->user());
        }

        return response($binary, 200, [
            'Content-Type' => $format === 'excel' ? ImportExportService::EXCEL_MIME_TYPE : 'application/pdf',
            'Content-Disposition' => 'attachment; filename="procurement-dashboard-'.now()->format('YmdHis').'.'.($format === 'excel' ? ImportExportService::EXCEL_EXTENSION : 'pdf').'"',
        ]);
    }

    public function preview(
        Request $request,
        ProcurementDashboardService $service,
        ReportService $reportService,
        DocumentRegistryService $registryService
    ): View {
        $filters = $this->filters($request);
        $summary = $service->summary($filters);
        $reportService->recordPreview('procurement.operational', $request->user(), $filters);
        $registry = $registryService->ensureFromPrintDocument($service->documentPayload($summary, $filters), $request->user());

        return view('master.procurement-dashboard.print', compact('summary', 'registry') + ['autoPrint' => false]);
    }

    public function print(
        Request $request,
        ProcurementDashboardService $service,
        ReportService $reportService,
        DocumentRegistryService $registryService,
        AuditTrailService $auditTrailService
    ): View {
        $filters = $this->filters($request);
        $summary = $service->summary($filters);
        $reportService->recordPreview('procurement.operational', $request->user(), $filters);
        $registry = $registryService->ensureFromPrintDocument($service->documentPayload($summary, $filters), $request->user());
        $registryService->recordPrintActivity($registry, $request->user(), [
            'action' => 'print',
            'status' => 'success',
            'printer' => 'Browser Print',
            'copy_count' => 1,
        ]);
        $auditTrailService->record(
            'procurement_dashboard.printed',
            'printed',
            $request->user()->id,
            'procurement-dashboard',
            $registry,
            null,
            ['filters' => $filters, 'document_registry_id' => $registry->id],
            'Dashboard Procurement dicetak.'
        );

        return view('master.procurement-dashboard.print', compact('summary', 'registry') + ['autoPrint' => true]);
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date', 'before_or_equal:to'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'period' => ['nullable', 'in:daily,weekly,monthly,yearly'],
        ]);
        $user = $request->user();
        $branches = $this->accessibleBranches($user);
        $branchId = filled($validated['branch_id'] ?? null) ? (int) $validated['branch_id'] : null;

        if ($branchId !== null) {
            abort_unless($branches->contains('id', $branchId), 403);
        }

        if (! $this->canViewAllBranches($user)) {
            abort_if($branches->isEmpty(), 403, 'Pengguna belum memiliki akses cabang.');
            $branchId ??= $this->defaultBranchId($user, $branches);
            abort_unless($branches->contains('id', $branchId), 403);
        }

        $branch = $branchId ? $branches->firstWhere('id', $branchId) : null;

        return [
            'from' => $validated['from'] ?? now()->startOfMonth()->toDateString(),
            'to' => $validated['to'] ?? now()->toDateString(),
            'branch_id' => $branchId,
            'branch_name' => $branch?->name ?? 'Semua Cabang',
            'period' => $validated['period'] ?? 'daily',
        ];
    }

    /** @return Collection<int, Branch> */
    private function accessibleBranches(User $user): Collection
    {
        if ($this->canViewAllBranches($user)) {
            return Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']);
        }

        return $user->branches()
            ->where('branches.status', BranchStatus::Active)
            ->orderBy('branches.name')
            ->get(['branches.id', 'branches.code', 'branches.name']);
    }

    private function defaultBranchId(User $user, Collection $branches): ?int
    {
        if ($this->canViewAllBranches($user)) {
            return null;
        }

        $primaryId = $user->branches()
            ->wherePivot('is_primary', true)
            ->whereIn('branches.id', $branches->pluck('id'))
            ->value('branches.id');

        return $primaryId ? (int) $primaryId : ($branches->first()?->id ? (int) $branches->first()->id : null);
    }

    private function canViewAllBranches(User $user): bool
    {
        return $user->hasRole('super-admin') || $user->hasRole('admin-pusat') || $user->hasRole('owner');
    }

    /** @return array<string, mixed> */
    private function exportFilters(array $summary): array
    {
        return [
            'periode' => ($summary['meta']['from'] ?? '-').' s.d. '.($summary['meta']['to'] ?? '-'),
            'cabang' => $summary['meta']['branch_name'] ?? 'Semua Cabang',
            'tren' => $summary['meta']['period'] ?? 'daily',
        ];
    }
}
