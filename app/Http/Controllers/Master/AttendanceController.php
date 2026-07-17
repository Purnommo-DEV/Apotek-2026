<?php

namespace App\Http\Controllers\Master;

use App\Enums\AttendanceRecordStatus;
use App\Enums\AttendanceRequestStatus;
use App\Enums\AttendanceRequestType;
use App\Enums\BranchStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ApproveAttendanceRequestRequest;
use App\Http\Requests\Attendance\CheckInAttendanceRequest;
use App\Http\Requests\Attendance\CheckOutAttendanceRequest;
use App\Http\Requests\Attendance\StoreAttendanceRequestRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use App\Models\Branch;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\User;
use App\Services\Master\AttendanceService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class AttendanceController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', AttendanceRecord::class);

        return view('master.attendance.index', [
            'recordStatuses' => AttendanceRecordStatus::cases(),
            'requestTypes' => AttendanceRequestType::cases(),
            'requestStatuses' => AttendanceRequestStatus::cases(),
            'today' => now()->toDateString(),
            'now' => now()->format('Y-m-d\TH:i'),
            'users' => User::query()->accessibleTo(request()->user())->orderBy('name')->get(['id', 'name', 'email']),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'shifts' => Shift::query()->orderBy('name')->get(['id', 'code', 'name']),
            'shiftSessions' => ShiftSession::query()
                ->with(['branch:id,code,name', 'shift:id,code,name'])
                ->latest('shift_date')
                ->limit(100)
                ->get(['id', 'branch_id', 'shift_id', 'shift_date', 'status']),
        ]);
    }

    public function recordsDatatable(Request $request, AttendanceService $service): JsonResponse
    {
        Gate::authorize('viewAny', AttendanceRecord::class);

        return DataTables::eloquent($service->recordsQuery(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('user_id')->toString(),
            $request->string('date')->toString()
        ))
            ->addColumn('attendance_date_label', fn (AttendanceRecord $record): string => $record->attendance_date?->format('d/m/Y') ?? '-')
            ->addColumn('user_name', fn (AttendanceRecord $record): string => $record->user?->name ?? '-')
            ->addColumn('branch_name', fn (AttendanceRecord $record): string => $record->branch?->name ?? '-')
            ->addColumn('shift_name', fn (AttendanceRecord $record): string => $record->shift?->name ?? '-')
            ->addColumn('check_in_label', fn (AttendanceRecord $record): string => $this->dateTimeValue($record->check_in_at))
            ->addColumn('break_label', fn (AttendanceRecord $record): string => $record->break_minutes.' menit')
            ->addColumn('check_out_label', fn (AttendanceRecord $record): string => $this->dateTimeValue($record->check_out_at))
            ->addColumn('overtime_label', fn (AttendanceRecord $record): string => $record->overtime_minutes.' menit')
            ->addColumn('status_label', fn (AttendanceRecord $record): string => $record->status->label())
            ->addColumn('can_start_break', fn (AttendanceRecord $record): bool => $record->canStartBreak() && $request->user()->can('update', $record))
            ->addColumn('can_end_break', fn (AttendanceRecord $record): bool => $record->canEndBreak() && $request->user()->can('update', $record))
            ->addColumn('can_check_out', fn (AttendanceRecord $record): bool => $record->canCheckOut() && $request->user()->can('update', $record))
            ->toJson();
    }

    public function requestsDatatable(Request $request, AttendanceService $service): JsonResponse
    {
        Gate::authorize('viewAny', AttendanceRequest::class);

        return DataTables::eloquent($service->requestsQuery(
            $request->string('status')->toString(),
            $request->string('type')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('user_id')->toString()
        ))
            ->addColumn('user_name', fn (AttendanceRequest $attendanceRequest): string => $attendanceRequest->user?->name ?? '-')
            ->addColumn('branch_name', fn (AttendanceRequest $attendanceRequest): string => $attendanceRequest->branch?->name ?? '-')
            ->addColumn('type_label', fn (AttendanceRequest $attendanceRequest): string => $attendanceRequest->type->label())
            ->addColumn('period_label', fn (AttendanceRequest $attendanceRequest): string => $attendanceRequest->start_date?->format('d/m/Y').' - '.$attendanceRequest->end_date?->format('d/m/Y'))
            ->addColumn('time_label', fn (AttendanceRequest $attendanceRequest): string => trim(($attendanceRequest->start_time ?? '-').' - '.($attendanceRequest->end_time ?? '-')))
            ->addColumn('status_label', fn (AttendanceRequest $attendanceRequest): string => $attendanceRequest->status->label())
            ->addColumn('approver_name', fn (AttendanceRequest $attendanceRequest): string => $attendanceRequest->approver?->name ?? '-')
            ->addColumn('approved_at_label', fn (AttendanceRequest $attendanceRequest): string => $this->dateTimeValue($attendanceRequest->approved_at))
            ->addColumn('can_approve', fn (AttendanceRequest $attendanceRequest): bool => $request->user()->can('approve', $attendanceRequest))
            ->toJson();
    }

    public function checkIn(CheckInAttendanceRequest $request, AttendanceService $service): JsonResponse
    {
        $record = $service->checkIn($request->validated(), $request->user());

        return response()->json([
            'message' => 'Absen masuk berhasil dicatat.',
            'data' => $this->recordPayload($record),
        ], 201);
    }

    public function startBreak(AttendanceRecord $record, AttendanceService $service): JsonResponse
    {
        Gate::authorize('update', $record);

        $record = $service->startBreak($record, request()->user());

        return response()->json([
            'message' => 'Istirahat dimulai.',
            'data' => $this->recordPayload($record),
        ]);
    }

    public function endBreak(AttendanceRecord $record, AttendanceService $service): JsonResponse
    {
        Gate::authorize('update', $record);

        $record = $service->endBreak($record, request()->user());

        return response()->json([
            'message' => 'Istirahat selesai.',
            'data' => $this->recordPayload($record),
        ]);
    }

    public function checkOut(CheckOutAttendanceRequest $request, AttendanceRecord $record, AttendanceService $service): JsonResponse
    {
        $record = $service->checkOut($record, $request->user(), $request->validated());

        return response()->json([
            'message' => 'Absen pulang berhasil dicatat.',
            'data' => $this->recordPayload($record),
        ]);
    }

    public function storeRequest(StoreAttendanceRequestRequest $request, AttendanceService $service): JsonResponse
    {
        $attendanceRequest = $service->createRequest($request->validated(), $request->user());

        return response()->json([
            'message' => 'Pengajuan absensi berhasil dibuat.',
            'data' => $this->requestPayload($attendanceRequest),
        ], 201);
    }

    public function approve(ApproveAttendanceRequestRequest $request, AttendanceRequest $attendanceRequest, AttendanceService $service): JsonResponse
    {
        $attendanceRequest = $service->approve($attendanceRequest, $request->user(), $request->validated('approval_notes'));

        return response()->json([
            'message' => 'Pengajuan absensi disetujui.',
            'data' => $this->requestPayload($attendanceRequest),
        ]);
    }

    public function reject(ApproveAttendanceRequestRequest $request, AttendanceRequest $attendanceRequest, AttendanceService $service): JsonResponse
    {
        $attendanceRequest = $service->reject($attendanceRequest, $request->user(), $request->validated('approval_notes'));

        return response()->json([
            'message' => 'Pengajuan absensi ditolak.',
            'data' => $this->requestPayload($attendanceRequest),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function recordPayload(AttendanceRecord $record): array
    {
        return [
            'id' => $record->id,
            'user_id' => $record->user_id,
            'user_name' => $record->user?->name,
            'branch_id' => $record->branch_id,
            'branch_name' => $record->branch?->name,
            'shift_id' => $record->shift_id,
            'shift_name' => $record->shift?->name,
            'shift_session_id' => $record->shift_session_id,
            'attendance_date' => $record->attendance_date?->toDateString(),
            'attendance_date_label' => $record->attendance_date?->format('d/m/Y'),
            'status' => $record->status->value,
            'status_label' => $record->status->label(),
            'check_in_at' => $this->dateTimeValue($record->check_in_at),
            'break_minutes' => $record->break_minutes,
            'check_out_at' => $this->dateTimeValue($record->check_out_at),
            'overtime_minutes' => $record->overtime_minutes,
            'notes' => $record->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPayload(AttendanceRequest $attendanceRequest): array
    {
        return [
            'id' => $attendanceRequest->id,
            'user_id' => $attendanceRequest->user_id,
            'user_name' => $attendanceRequest->user?->name,
            'branch_id' => $attendanceRequest->branch_id,
            'branch_name' => $attendanceRequest->branch?->name,
            'type' => $attendanceRequest->type->value,
            'type_label' => $attendanceRequest->type->label(),
            'start_date' => $attendanceRequest->start_date?->toDateString(),
            'end_date' => $attendanceRequest->end_date?->toDateString(),
            'start_time' => $attendanceRequest->start_time,
            'end_time' => $attendanceRequest->end_time,
            'total_minutes' => $attendanceRequest->total_minutes,
            'reason' => $attendanceRequest->reason,
            'status' => $attendanceRequest->status->value,
            'status_label' => $attendanceRequest->status->label(),
            'approved_by_name' => $attendanceRequest->approver?->name,
            'approved_at' => $this->dateTimeValue($attendanceRequest->approved_at),
            'approval_notes' => $attendanceRequest->approval_notes,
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
