<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\CashSessionStatus;
use App\Enums\ShiftSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cash\ApproveCashSessionRequest;
use App\Http\Requests\Cash\CloseCashSessionRequest;
use App\Http\Requests\Cash\OpenCashSessionRequest;
use App\Models\Branch;
use App\Models\CashSession;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Services\Master\CashService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class CashController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', CashSession::class);

        return view('master.cash.index', [
            'statuses' => CashSessionStatus::cases(),
            'branches' => Branch::query()
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'openShiftSessions' => ShiftSession::query()
                ->with(['branch:id,code,name', 'shift:id,code,name,start_time,end_time,is_cross_day', 'user:id,name,email'])
                ->where('status', ShiftSessionStatus::Open)
                ->whereDoesntHave('cashSession')
                ->latest('shift_date')
                ->latest('id')
                ->get(),
        ]);
    }

    public function datatable(Request $request, CashService $cashService): JsonResponse
    {
        Gate::authorize('viewAny', CashSession::class);

        return DataTables::eloquent($cashService->query(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('cash_date')->toString()
        ))
            ->addColumn('cash_date_label', fn (CashSession $cashSession): string => $cashSession->cash_date?->format('d/m/Y') ?? '-')
            ->addColumn('branch_name', fn (CashSession $cashSession): string => $cashSession->branch?->name ?? '-')
            ->addColumn('shift_name', fn (CashSession $cashSession): string => $cashSession->shiftSession?->shift?->name ?? '-')
            ->addColumn('shift_time_label', fn (CashSession $cashSession): string => $this->shiftTimeLabel($cashSession))
            ->addColumn('shift_user_name', fn (CashSession $cashSession): string => $cashSession->shiftSession?->user?->name ?? '-')
            ->addColumn('opening_cash_label', fn (CashSession $cashSession): string => $this->money($cashSession->opening_cash))
            ->addColumn('expected_cash_label', fn (CashSession $cashSession): string => $this->money($cashSession->expected_cash))
            ->addColumn('actual_cash_label', fn (CashSession $cashSession): string => $this->money($cashSession->actual_cash))
            ->addColumn('variance_label', fn (CashSession $cashSession): string => $this->money($cashSession->variance))
            ->addColumn('status_label', fn (CashSession $cashSession): string => $cashSession->status->label())
            ->addColumn('opened_at_label', fn (CashSession $cashSession): string => $this->dateTimeValue($cashSession->opened_at))
            ->addColumn('closed_at_label', fn (CashSession $cashSession): string => $this->dateTimeValue($cashSession->closed_at))
            ->addColumn('can_close', fn (CashSession $cashSession): bool => $request->user()->can('close', $cashSession) && $cashSession->isOpen())
            ->addColumn('can_approve', fn (CashSession $cashSession): bool => $request->user()->can('approve', $cashSession) && $cashSession->isPendingApproval())
            ->toJson();
    }

    public function store(OpenCashSessionRequest $request, CashService $cashService): JsonResponse
    {
        $cashSession = $cashService->open($request->validated(), $request->user());

        return response()->json([
            'message' => 'Kas berhasil dibuka.',
            'data' => $this->payload($cashSession),
        ], 201);
    }

    public function show(CashSession $cashSession): JsonResponse
    {
        Gate::authorize('view', $cashSession);

        return response()->json([
            'data' => $this->payload($cashSession->load(['branch', 'shiftSession.shift', 'shiftSession.user', 'opener', 'closer', 'approver'])),
        ]);
    }

    public function close(CloseCashSessionRequest $request, CashSession $cashSession, CashService $cashService): JsonResponse
    {
        $cashSession = $cashService->close($cashSession, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Kas berhasil ditutup dan menunggu approval.',
            'data' => $this->payload($cashSession),
        ]);
    }

    public function approve(ApproveCashSessionRequest $request, CashSession $cashSession, CashService $cashService): JsonResponse
    {
        Gate::authorize('approve', $cashSession);

        $cashSession = $cashService->approve($cashSession, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Kas berhasil disetujui.',
            'data' => $this->payload($cashSession),
        ]);
    }

    public function reject(ApproveCashSessionRequest $request, CashSession $cashSession, CashService $cashService): JsonResponse
    {
        Gate::authorize('approve', $cashSession);

        $cashSession = $cashService->reject($cashSession, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Kas berhasil ditolak.',
            'data' => $this->payload($cashSession),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(CashSession $cashSession): array
    {
        return [
            'id' => $cashSession->id,
            'branch_id' => $cashSession->branch_id,
            'branch_name' => $cashSession->branch?->name,
            'branch_code' => $cashSession->branch?->code,
            'shift_session_id' => $cashSession->shift_session_id,
            'shift_name' => $cashSession->shiftSession?->shift?->name,
            'shift_code' => $cashSession->shiftSession?->shift?->code,
            'shift_time_label' => $this->shiftTimeLabel($cashSession),
            'shift_user_name' => $cashSession->shiftSession?->user?->name,
            'cash_date' => $cashSession->cash_date?->toDateString(),
            'cash_date_label' => $cashSession->cash_date?->format('d/m/Y'),
            'opening_cash' => $cashSession->opening_cash,
            'opening_cash_label' => $this->money($cashSession->opening_cash),
            'expected_cash' => $cashSession->expected_cash,
            'expected_cash_label' => $this->money($cashSession->expected_cash),
            'actual_cash' => $cashSession->actual_cash,
            'actual_cash_label' => $this->money($cashSession->actual_cash),
            'variance' => $cashSession->variance,
            'variance_label' => $this->money($cashSession->variance),
            'status' => $cashSession->status->value,
            'status_label' => $cashSession->status->label(),
            'opened_by_name' => $cashSession->opener?->name,
            'closed_by_name' => $cashSession->closer?->name,
            'approved_by_name' => $cashSession->approver?->name,
            'opened_at' => $this->dateTimeValue($cashSession->opened_at),
            'closed_at' => $this->dateTimeValue($cashSession->closed_at),
            'approved_at' => $this->dateTimeValue($cashSession->approved_at),
            'rejected_at' => $this->dateTimeValue($cashSession->rejected_at),
            'opening_notes' => $cashSession->opening_notes,
            'closing_notes' => $cashSession->closing_notes,
            'approval_notes' => $cashSession->approval_notes,
            'can_close' => $cashSession->isOpen() && auth()->user()?->can('close', $cashSession),
            'can_approve' => $cashSession->isPendingApproval() && auth()->user()?->can('approve', $cashSession),
        ];
    }

    private function shiftTimeLabel(CashSession $cashSession): string
    {
        $shift = $cashSession->shiftSession?->shift;

        if (! $shift instanceof Shift) {
            return '-';
        }

        $start = $this->timeValue($shift->start_time);
        $end = $this->timeValue($shift->end_time);

        if ($start === null || $end === null) {
            return '-';
        }

        return $start.' - '.$end.($shift->is_cross_day ? ' (+1)' : '');
    }

    private function money(mixed $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    private function timeValue(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i');
        }

        if ($value === null || $value === '') {
            return null;
        }

        return substr((string) $value, 0, 5);
    }

    private function dateTimeValue(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('d/m/Y H:i');
        }

        return '-';
    }
}
