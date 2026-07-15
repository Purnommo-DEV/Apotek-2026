<?php

namespace App\Http\Controllers\Master;

use App\Enums\BranchStatus;
use App\Enums\PharmacistStatus;
use App\Enums\ShiftSessionStatus;
use App\Enums\ShiftStatus;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Shift\CloseShiftSessionRequest;
use App\Http\Requests\Shift\OpenShiftSessionRequest;
use App\Http\Requests\Shift\StoreShiftRequest;
use App\Http\Requests\Shift\UpdateShiftRequest;
use App\Models\Branch;
use App\Models\Pharmacist;
use App\Models\Shift;
use App\Models\ShiftSession;
use App\Models\User;
use App\Services\Master\ShiftService;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class ShiftController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Shift::class);

        return view('master.shifts.index', [
            'statuses' => ShiftStatus::cases(),
            'sessionStatuses' => ShiftSessionStatus::cases(),
            'branches' => Branch::query()->accessibleTo(request()->user())
                ->where('status', BranchStatus::Active)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'activeShifts' => Shift::query()
                ->where('status', ShiftStatus::Active)
                ->orderBy('start_time')
                ->get(['id', 'code', 'name', 'start_time', 'end_time', 'is_cross_day']),
            'users' => User::query()->accessibleTo(request()->user())
                ->where('status', UserStatus::Active)
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'pharmacists' => Pharmacist::query()
                ->where('status', PharmacistStatus::Active)
                ->orderBy('name')
                ->get(['id', 'name', 'sip_number']),
        ]);
    }

    public function datatable(Request $request, ShiftService $shiftService): JsonResponse
    {
        Gate::authorize('viewAny', Shift::class);

        return DataTables::eloquent($shiftService->query($request->string('status')->toString()))
            ->addColumn('status_label', fn (Shift $shift): string => $shift->status->label())
            ->addColumn('start_time_label', fn (Shift $shift): string => $this->timeValue($shift->start_time) ?? '-')
            ->addColumn('end_time_label', fn (Shift $shift): string => $this->timeValue($shift->end_time) ?? '-')
            ->addColumn('duration_label', fn (Shift $shift): string => $this->durationLabel($shift))
            ->addColumn('can_edit', fn (Shift $shift): bool => $request->user()->can('update', $shift))
            ->addColumn('can_delete', fn (Shift $shift): bool => $request->user()->can('delete', $shift))
            ->toJson();
    }

    public function store(StoreShiftRequest $request, ShiftService $shiftService): JsonResponse
    {
        $shift = $shiftService->create($request->validated(), $request->user());

        return response()->json([
            'message' => 'Shift berhasil ditambahkan.',
            'data' => $this->shiftPayload($shift),
        ], 201);
    }

    public function show(Shift $shift): JsonResponse
    {
        Gate::authorize('view', $shift);

        return response()->json([
            'data' => $this->shiftPayload($shift),
        ]);
    }

    public function update(UpdateShiftRequest $request, Shift $shift, ShiftService $shiftService): JsonResponse
    {
        $shift = $shiftService->update($shift, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Shift berhasil diperbarui.',
            'data' => $this->shiftPayload($shift),
        ]);
    }

    public function destroy(Shift $shift, ShiftService $shiftService): JsonResponse
    {
        Gate::authorize('delete', $shift);

        $shiftService->delete($shift, request()->user());

        return response()->json([
            'message' => 'Shift berhasil dihapus.',
        ]);
    }

    public function sessionsDatatable(Request $request, ShiftService $shiftService): JsonResponse
    {
        Gate::authorize('viewAny', Shift::class);

        return DataTables::eloquent($shiftService->sessionQuery(
            $request->string('status')->toString(),
            $request->string('branch_id')->toString(),
            $request->string('shift_date')->toString()
        ))
            ->addColumn('shift_date_label', fn (ShiftSession $session): string => $session->shift_date?->format('d/m/Y') ?? '-')
            ->addColumn('branch_name', fn (ShiftSession $session): string => $session->branch?->name ?? '-')
            ->addColumn('shift_name', fn (ShiftSession $session): string => $session->shift?->name ?? '-')
            ->addColumn('shift_time_label', fn (ShiftSession $session): string => $this->sessionTimeLabel($session))
            ->addColumn('user_name', fn (ShiftSession $session): string => $session->user?->name ?? '-')
            ->addColumn('pharmacist_name', fn (ShiftSession $session): string => $session->pharmacist?->name ?? '-')
            ->addColumn('pharmacist_sip_number', fn (ShiftSession $session): string => $session->pharmacist?->sip_number ?? '-')
            ->addColumn('status_label', fn (ShiftSession $session): string => $session->status->label())
            ->addColumn('opened_at_label', fn (ShiftSession $session): string => $this->dateTimeValue($session->opened_at))
            ->addColumn('closed_at_label', fn (ShiftSession $session): string => $this->dateTimeValue($session->closed_at))
            ->addColumn('can_close', fn (ShiftSession $session): bool => $session->isOpen() && $request->user()->hasPermission('shifts.edit'))
            ->toJson();
    }

    public function openSession(OpenShiftSessionRequest $request, ShiftService $shiftService): JsonResponse
    {
        $session = $shiftService->openSession($request->validated(), $request->user());

        return response()->json([
            'message' => 'Shift harian berhasil dibuka.',
            'data' => $this->sessionPayload($session),
        ], 201);
    }

    public function showSession(ShiftSession $session): JsonResponse
    {
        Gate::authorize('viewAny', Shift::class);

        return response()->json([
            'data' => $this->sessionPayload($session->load(['branch', 'shift', 'user', 'pharmacist'])),
        ]);
    }

    public function closeSession(CloseShiftSessionRequest $request, ShiftSession $session, ShiftService $shiftService): JsonResponse
    {
        $session = $shiftService->closeSession($session, $request->validated(), $request->user());

        return response()->json([
            'message' => 'Shift harian berhasil ditutup.',
            'data' => $this->sessionPayload($session),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function shiftPayload(Shift $shift): array
    {
        return [
            'id' => $shift->id,
            'code' => $shift->code,
            'name' => $shift->name,
            'start_time' => $this->timeValue($shift->start_time),
            'end_time' => $this->timeValue($shift->end_time),
            'duration_label' => $this->durationLabel($shift),
            'is_cross_day' => (bool) $shift->is_cross_day,
            'status' => $shift->status->value,
            'status_label' => $shift->status->label(),
            'notes' => $shift->notes,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionPayload(ShiftSession $session): array
    {
        return [
            'id' => $session->id,
            'branch_id' => $session->branch_id,
            'branch_name' => $session->branch?->name,
            'branch_code' => $session->branch?->code,
            'shift_id' => $session->shift_id,
            'shift_name' => $session->shift?->name,
            'shift_code' => $session->shift?->code,
            'shift_time_label' => $this->sessionTimeLabel($session),
            'user_id' => $session->user_id,
            'user_name' => $session->user?->name,
            'pharmacist_id' => $session->pharmacist_id,
            'pharmacist_name' => $session->pharmacist?->name,
            'pharmacist_sip_number' => $session->pharmacist?->sip_number,
            'shift_date' => $session->shift_date?->toDateString(),
            'shift_date_label' => $session->shift_date?->format('d/m/Y'),
            'status' => $session->status->value,
            'status_label' => $session->status->label(),
            'opened_at' => $this->dateTimeValue($session->opened_at),
            'closed_at' => $this->dateTimeValue($session->closed_at),
            'opening_notes' => $session->opening_notes,
            'closing_notes' => $session->closing_notes,
            'can_close' => $session->isOpen() && auth()->user()?->hasPermission('shifts.edit'),
        ];
    }

    private function durationLabel(Shift $shift): string
    {
        $startTime = $this->timeValue($shift->start_time);
        $endTime = $this->timeValue($shift->end_time);

        if ($startTime === null || $endTime === null) {
            return '-';
        }

        return $startTime.' - '.$endTime.($shift->is_cross_day ? ' (+1)' : '');
    }

    private function sessionTimeLabel(ShiftSession $session): string
    {
        if ($session->shift === null) {
            return '-';
        }

        return $this->durationLabel($session->shift);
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
