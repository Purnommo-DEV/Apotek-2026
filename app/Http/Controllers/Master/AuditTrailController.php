<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Master\AuditTrailService;
use App\Services\Master\ReportService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class AuditTrailController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', AuditLog::class);

        return view('master.audit-trails.index', [
            'events' => AuditLog::query()->select('event')->distinct()->orderBy('event')->pluck('event'),
            'modules' => AuditLog::query()->select('module')->whereNotNull('module')->distinct()->orderBy('module')->pluck('module'),
            'users' => User::query()->accessibleTo(request()->user())->orderBy('name')->get(['id', 'name', 'email']),
            'today' => now()->toDateString(),
        ]);
    }

    public function datatable(Request $request, AuditTrailService $service, ReportService $reportService): JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);
        $reportService->markGenerated('audit.viewer', $request->user());

        return DataTables::eloquent($service->query(
            $request->string('event')->toString(),
            $request->string('module')->toString(),
            $request->string('user_id')->toString(),
            $request->string('from')->toString(),
            $request->string('to')->toString()
        ))
            ->addColumn('created_at_label', fn (AuditLog $auditLog): string => $this->dateTimeValue($auditLog->created_at))
            ->addColumn('user_name', fn (AuditLog $auditLog): string => $auditLog->user?->name ?? 'System')
            ->addColumn('auditable_label', fn (AuditLog $auditLog): string => $auditLog->auditable_type ? class_basename($auditLog->auditable_type).' #'.$auditLog->auditable_id : '-')
            ->addColumn('changes_count', fn (AuditLog $auditLog): int => count($auditLog->after ?? []))
            ->toJson();
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }
}
